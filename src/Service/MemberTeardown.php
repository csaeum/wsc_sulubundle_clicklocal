<?php

declare(strict_types=1);

/*
 * This file is part of WSC Sulu ClickLocal Bundle.
 *
 * (c) Christian Säum <Christian.Saeum@Web-SEO-Consulting.eu> - Web-SEO-Consulting.eu
 *
 * This source file is subject to the GNU Affero General Public License v3
 * that is bundled with this source code in the file LICENSE.
 */

namespace WSC\SuluClickLocal\Service;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Sulu\Bundle\ContactBundle\Entity\AccountContact;
use Sulu\Bundle\ContactBundle\Entity\ContactInterface;
use Sulu\Bundle\MediaBundle\Collection\Manager\CollectionManagerInterface;
use Sulu\Bundle\MediaBundle\Entity\Media;
use Sulu\Bundle\MediaBundle\Media\Exception\CollectionNotFoundException;
use Sulu\Bundle\MediaBundle\Media\Exception\MediaNotFoundException;
use Sulu\Bundle\MediaBundle\Media\Manager\MediaManagerInterface;
use Sulu\Bundle\SecurityBundle\Entity\Role;
use Sulu\Bundle\SecurityBundle\Entity\User;
use Sulu\Bundle\TrashBundle\Application\TrashManager\TrashManagerInterface;
use Sulu\Bundle\TrashBundle\Domain\Model\TrashItemInterface;
use Sulu\Page\Domain\Exception\PageNotFoundException;
use Sulu\Page\Domain\Model\Page;
use Sulu\Page\Domain\Repository\PageRepositoryInterface;
use WSC\SuluClickLocal\Entity\Mitglied;

/**
 * Deletes a member with everything that belongs to them: page, media folder with all files and thumbnails,
 * the logins with their contacts, the role with its rights, the organisation, and what other features
 * registered ({@see MemberDataRemoverInterface}).
 *
 * Sulu keeps deleted pages and media in its trash (the original files are moved to a trash folder) and logs
 * who did what with names and titles. For a deletion that is meant to remove personal data both are removed as
 * well. The member record goes last, so a deletion that stopped halfway can be run again.
 */
class MemberTeardown
{
    public const RESOURCE_KEY = 'wsc_clicklocal_mitglied_daten';

    /**
     * @param iterable<MemberDataRemoverInterface> $removers
     */
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly Connection $connection,
        private readonly MemberUsers $users,
        private readonly PageRepositoryInterface $pages,
        private readonly MediaManagerInterface $mediaManager,
        private readonly CollectionManagerInterface $collectionManager,
        private readonly iterable $removers = [],
        private readonly ?TrashManagerInterface $trashManager = null,
    ) {
    }

    /**
     * What a deletion removes, for the confirmation: one line per thing.
     *
     * @return list<string>
     */
    public function describe(Mitglied $mitglied): array
    {
        $lines = [];

        $name = $mitglied->getAccount()->getName();
        if (null !== $mitglied->getPageUuid()) {
            $lines[] = \sprintf('Seite „%s“', $name);
        }

        $users = $this->users->of($mitglied);
        foreach ($users as $user) {
            $lines[] = \sprintf('Benutzer %s', $user->getEmail() ?: $user->getUsername());
        }
        if (null !== $mitglied->getRoleId()) {
            $lines[] = 'Rolle mit den Rechten des Mitglieds';
        }

        $collectionId = $this->collectionId($mitglied);
        if (null !== $collectionId) {
            $lines[] = \sprintf('Medien-Ordner samt Unterordnern mit %d Dateien und allen Vorschaubildern', \count($this->mediaIds($collectionId)));
        }

        $lines[] = \sprintf('Organisation „%s“ mit Adresse, Kontaktdaten und Branchen', $name);
        $contacts = \count($this->ownContacts($mitglied, $users));
        if ($contacts > 0) {
            $lines[] = \sprintf('%d Kontaktperson%s', $contacts, 1 === $contacts ? '' : 'en');
        }

        foreach ($this->removers as $remover) {
            $lines = [...$lines, ...$remover->describe($mitglied)];
        }

        return $lines;
    }

    /**
     * @throws \Throwable when a step fails; what was deleted before stays deleted and the call can be repeated
     */
    public function remove(Mitglied $mitglied): void
    {
        $account = $mitglied->getAccount();
        $users = $this->users->of($mitglied);
        $userIds = \array_map(static fn (User $user): int => (int) $user->getId(), $users);
        $contacts = $this->ownContacts($mitglied, $users);
        $contactIds = \array_map(static fn (ContactInterface $contact): int => (int) $contact->getId(), $contacts);
        $accountId = (int) $account->getId();
        $roleId = $mitglied->getRoleId();
        $pageUuid = $mitglied->getPageUuid();
        $collectionId = $this->collectionId($mitglied);
        // The own folder and all subfolders the member made: collected before anything is deleted
        $collectionIds = null === $collectionId ? [] : $this->treeIds($collectionId);
        $mediaIds = null === $collectionId ? [] : $this->mediaIds($collectionId);

        foreach ($this->removers as $remover) {
            $remover->remove($mitglied);
        }

        // 1. page
        if (null !== $pageUuid) {
            $this->removePage($pageUuid);
        }

        // 2. media (the logo of the organisation points into the folder, the database sets that link to null)
        foreach ($mediaIds as $mediaId) {
            try {
                $this->mediaManager->delete($mediaId);
            } catch (MediaNotFoundException) {
                // gone already, e.g. in a repeated run
            }
        }
        if (null !== $collectionId) {
            try {
                $this->collectionManager->delete($collectionId, true);
            } catch (CollectionNotFoundException) {
                // gone already
            }
        }

        // 3. logins, their contacts, the role with its rights
        foreach ($users as $user) {
            $this->entityManager->remove($user);
        }
        $this->entityManager->flush();

        if (null !== $roleId) {
            $this->connection->executeStatement('DELETE FROM se_access_controls WHERE idRoles = ?', [$roleId], [ParameterType::INTEGER]);
            $role = $this->entityManager->find(Role::class, $roleId);
            if ($role instanceof Role) {
                $this->entityManager->remove($role);
                $this->entityManager->flush();
            }
        }

        // 4. the member record, then the organisation and the contacts that belonged only to it
        foreach ($account->getAccountContacts()->toArray() as $accountContact) {
            $this->entityManager->remove($accountContact);
        }
        $this->entityManager->remove($mitglied);
        $this->entityManager->flush();
        foreach ($contacts as $contact) {
            $this->entityManager->remove($contact);
        }
        $this->entityManager->remove($account);
        $this->entityManager->flush();

        // 5. what Sulu keeps besides the data itself
        $this->purgeTrash('media', $mediaIds);
        $this->purgeTrashRows('pages', null === $pageUuid ? [] : [$pageUuid]);
        $this->purgeTrashRows('collections', $collectionIds);
        $this->purgeActivities($pageUuid, $mediaIds, $collectionIds, $userIds, $contactIds, $accountId, $roleId);
    }

    private function removePage(string $uuid): void
    {
        try {
            $page = $this->pages->getOneBy(['uuid' => $uuid]);
        } catch (PageNotFoundException) {
            $page = null;
        }

        // The repository directly, not Sulu's remove message: that one would put the page into the trash
        if (null !== $page) {
            $this->pages->remove($page);
            $this->entityManager->flush();
        }
        $this->connection->executeStatement('DELETE FROM se_access_controls WHERE entityClass = ? AND entityId = ?', [Page::class, $uuid]);
    }

    /**
     * The contacts that go with the member: those of the logins and the others of the organisation, as long as
     * they belong to no other organisation.
     *
     * @param list<User> $users
     *
     * @return list<ContactInterface>
     */
    private function ownContacts(Mitglied $mitglied, array $users): array
    {
        $candidates = [];
        foreach ($users as $user) {
            if (null !== $user->getContact()) {
                $candidates[] = $user->getContact();
            }
        }
        foreach ($mitglied->getAccount()->getAccountContacts() as $accountContact) {
            $candidates[] = $accountContact->getContact();
        }

        $own = [];
        foreach ($candidates as $contact) {
            $others = $contact->getAccountContacts()->filter(static fn (AccountContact $link): bool => $link->getAccount()->getId() !== $mitglied->getAccount()->getId());
            if ($others->isEmpty()) {
                $own[(int) $contact->getId()] = $contact;
            }
        }

        return \array_values($own);
    }

    /**
     * The own folder, found by its key "mitglied-<id>" (set when the member was created).
     */
    private function collectionId(Mitglied $mitglied): ?int
    {
        if (null === $mitglied->getId()) {
            return null;
        }

        $id = $this->connection->fetchOne('SELECT id FROM me_collections WHERE collection_key = ?', [MemberCollectionResolver::FOLDER_KEY_PREFIX . $mitglied->getId()]);

        return false === $id || null === $id ? null : (int) $id;
    }

    /**
     * The folder and all folders below it.
     *
     * @return list<int>
     */
    private function treeIds(int $collectionId): array
    {
        $ids = $this->connection->fetchFirstColumn(
            'SELECT c.id FROM me_collections c JOIN me_collections r ON r.id = ? WHERE c.lft >= r.lft AND c.rgt <= r.rgt',
            [$collectionId],
            [ParameterType::INTEGER],
        );

        return \array_map('intval', $ids);
    }

    /**
     * Media in the folder and in its sub folders.
     *
     * @return list<int>
     */
    private function mediaIds(int $collectionId): array
    {
        $ids = $this->connection->fetchFirstColumn(
            'SELECT m.id FROM me_media m JOIN me_collections c ON c.id = m.idCollections JOIN me_collections r ON r.id = ?'
            .' WHERE c.lft >= r.lft AND c.rgt <= r.rgt',
            [$collectionId],
            [ParameterType::INTEGER],
        );

        return \array_map('intval', $ids);
    }

    /**
     * Media: through Sulu's trash manager, which also removes the original file Sulu moved into its trash folder.
     *
     * @param list<int|string> $ids
     */
    private function purgeTrash(string $resourceKey, array $ids): void
    {
        if (null === $this->trashManager) {
            return;
        }

        foreach ($ids as $id) {
            $items = $this->entityManager->getRepository(TrashItemInterface::class)->findBy(['resourceKey' => $resourceKey, 'resourceId' => (string) $id]);
            foreach ($items as $item) {
                $this->trashManager->remove($item);
            }
        }
        $this->entityManager->flush();
    }

    /**
     * Trash items without files of their own (folders, pages): only the rows.
     *
     * @param list<int|string> $ids
     */
    private function purgeTrashRows(string $resourceKey, array $ids): void
    {
        foreach ($ids as $id) {
            $this->connection->executeStatement(
                'DELETE FROM tr_trash_item_translations WHERE trashItemId IN (SELECT id FROM tr_trash_items WHERE resourceKey = ? AND resourceId = ?)',
                [$resourceKey, (string) $id],
            );
            $this->connection->executeStatement('DELETE FROM tr_trash_items WHERE resourceKey = ? AND resourceId = ?', [$resourceKey, (string) $id]);
        }
    }

    /**
     * @param list<int> $mediaIds
     * @param list<int> $collectionIds
     * @param list<int> $userIds
     * @param list<int> $contactIds
     */
    private function purgeActivities(?string $pageUuid, array $mediaIds, array $collectionIds, array $userIds, array $contactIds, int $accountId, ?int $roleId): void
    {
        if (!$this->connection->createSchemaManager()->tablesExist(['ac_activities'])) {
            return;
        }

        $byResource = [
            'pages' => null === $pageUuid ? [] : [$pageUuid],
            'media' => $mediaIds,
            'collections' => $collectionIds,
            'users' => $userIds,
            'contacts' => $contactIds,
            'accounts' => [$accountId],
            'roles' => null === $roleId ? [] : [$roleId],
        ];
        foreach ($byResource as $key => $ids) {
            if ([] !== $ids) {
                $this->connection->executeStatement(
                    'DELETE FROM ac_activities WHERE resourceKey = ? AND resourceId IN (?)',
                    [$key, \array_map('strval', $ids)],
                    [ParameterType::STRING, ArrayParameterType::STRING],
                );
            }
        }
        if ([] !== $userIds) {
            // what the member's logins did themselves (saved pages, uploads, ...)
            $this->connection->executeStatement('DELETE FROM ac_activities WHERE userId IN (?)', [$userIds], [ArrayParameterType::INTEGER]);
        }
    }
}

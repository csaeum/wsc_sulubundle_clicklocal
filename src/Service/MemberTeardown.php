<?php

declare(strict_types=1);

/*
 * This file is part of WSC Sulu Schaufenster Bundle.
 *
 * (c) Christian Säum <Christian.Saeum@Web-SEO-Consulting.eu> - Web-SEO-Consulting.eu
 *
 * This source file is subject to the GNU Affero General Public License v3
 * that is bundled with this source code in the file LICENSE.
 */

namespace WSC\SuluSchaufenster\Service;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Sulu\Bundle\ContactBundle\Entity\AccountContact;
use Sulu\Bundle\ContactBundle\Entity\ContactInterface;
use Sulu\Bundle\MediaBundle\Collection\Manager\CollectionManagerInterface;
use Sulu\Bundle\MediaBundle\Entity\Collection;
use Sulu\Bundle\MediaBundle\Entity\Media;
use Sulu\Bundle\MediaBundle\Media\Exception\CollectionNotFoundException;
use Sulu\Bundle\MediaBundle\Media\Exception\MediaNotFoundException;
use Sulu\Bundle\MediaBundle\Media\Manager\MediaManagerInterface;
use Sulu\Bundle\SecurityBundle\Entity\Role;
use Sulu\Bundle\SecurityBundle\Entity\User;
use Sulu\Bundle\TrashBundle\Application\TrashManager\TrashManagerInterface;
use Sulu\Bundle\TrashBundle\Domain\Model\TrashItemInterface;
use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Page\Domain\Exception\PageNotFoundException;
use Sulu\Page\Domain\Model\Page;
use Sulu\Page\Domain\Repository\PageRepositoryInterface;
use WSC\SuluSchaufenster\Entity\Mitglied;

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
    public const RESOURCE_KEY = 'wsc_schaufenster_mitglied_daten';

    /**
     * @param array<string, int> $permissions the bit values of Sulu's permission types (parameter sulu_security.permissions)
     * @param iterable<MemberDataRemoverInterface> $removers
     */
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly Connection $connection,
        private readonly PageRepositoryInterface $pages,
        private readonly MediaManagerInterface $mediaManager,
        private readonly CollectionManagerInterface $collectionManager,
        private readonly array $permissions,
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

        $users = $this->users($mitglied);
        foreach ($users as $user) {
            $lines[] = \sprintf('Benutzer %s', $user->getEmail() ?: $user->getUsername());
        }
        if (null !== $mitglied->getRoleId()) {
            $lines[] = 'Rolle mit den Rechten des Mitglieds';
        }

        $collectionId = $this->collectionId($mitglied);
        if (null !== $collectionId) {
            $lines[] = \sprintf('Medien-Ordner mit %d Dateien samt allen Vorschaubildern', \count($this->mediaIds($collectionId)));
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
        $users = $this->users($mitglied);
        $userIds = \array_map(static fn (User $user): int => (int) $user->getId(), $users);
        $contacts = $this->ownContacts($mitglied, $users);
        $contactIds = \array_map(static fn (ContactInterface $contact): int => (int) $contact->getId(), $contacts);
        $accountId = (int) $account->getId();
        $roleId = $mitglied->getRoleId();
        $pageUuid = $mitglied->getPageUuid();
        $collectionId = $this->collectionId($mitglied);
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
        $this->purgeTrashRows('collections', null === $collectionId ? [] : [$collectionId]);
        $this->purgeActivities($pageUuid, $mediaIds, $collectionId, $userIds, $contactIds, $accountId, $roleId);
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
     * @return list<User>
     */
    private function users(Mitglied $mitglied): array
    {
        if (null === $mitglied->getRoleId()) {
            return [];
        }

        /** @var list<User> $users */
        $users = $this->entityManager->createQuery(
            'SELECT u FROM '.User::class.' u JOIN u.userRoles ur WHERE IDENTITY(ur.role) = :role'
        )->setParameter('role', $mitglied->getRoleId())->getResult();

        return $users;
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
     * The own folder: the one the role of the member may add media to.
     */
    private function collectionId(Mitglied $mitglied): ?int
    {
        if (null === $mitglied->getRoleId()) {
            return null;
        }

        $ids = $this->connection->fetchFirstColumn(
            'SELECT DISTINCT entityIdInteger FROM se_access_controls WHERE entityClass = ? AND idRoles = ? AND (permissions & ?) > 0',
            [Collection::class, $mitglied->getRoleId(), $this->permissions[PermissionTypes::ADD]],
            [ParameterType::STRING, ParameterType::INTEGER, ParameterType::INTEGER],
        );

        return 1 === \count($ids) && null !== $ids[0] ? (int) $ids[0] : null;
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
     * @param list<int> $userIds
     * @param list<int> $contactIds
     */
    private function purgeActivities(?string $pageUuid, array $mediaIds, ?int $collectionId, array $userIds, array $contactIds, int $accountId, ?int $roleId): void
    {
        if (!$this->connection->createSchemaManager()->tablesExist(['ac_activities'])) {
            return;
        }

        $byResource = [
            'pages' => null === $pageUuid ? [] : [$pageUuid],
            'media' => $mediaIds,
            'collections' => null === $collectionId ? [] : [$collectionId],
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

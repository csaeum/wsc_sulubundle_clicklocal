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

use Doctrine\ORM\EntityManagerInterface;
use Sulu\Bundle\ContactBundle\Entity\AccountContact;
use Sulu\Bundle\ContactBundle\Entity\Contact;
use Sulu\Bundle\MediaBundle\Collection\Manager\CollectionManagerInterface;
use Sulu\Bundle\MediaBundle\Entity\Collection;
use Sulu\Bundle\SecurityBundle\Entity\Permission;
use Sulu\Bundle\SecurityBundle\Entity\Role;
use Sulu\Bundle\SecurityBundle\Entity\User;
use Sulu\Bundle\SecurityBundle\UserManager\UserManager;
use Sulu\Component\Security\Authorization\AccessControl\AccessControlManagerInterface;
use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Messenger\Infrastructure\Symfony\Messenger\FlushMiddleware\EnableFlushStamp;
use Sulu\Page\Application\Message\ApplyWorkflowTransitionPageMessage;
use Sulu\Page\Application\Message\CreatePageMessage;
use Sulu\Page\Domain\Model\Page;
use Sulu\Page\Domain\Model\PageInterface;
use Sulu\Route\Domain\Repository\RouteRepositoryInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\HandleTrait;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\String\Slugger\AsciiSlugger;
use WSC\SuluSchaufenster\Admin\MeineOrganisationAdmin;
use WSC\SuluSchaufenster\Admin\MeineSeiteAdmin;
use WSC\SuluSchaufenster\Dto\NewMember;
use WSC\SuluSchaufenster\Dto\ProvisioningResult;
use WSC\SuluSchaufenster\Entity\Mitglied;

/**
 * Creates everything a member needs, in one transaction: media folder, role with rights only on the own objects,
 * page, contact and login with an invitation. Called by the admin and by the CSV import, so there is one way.
 *
 * The rights are one object entry per member and nothing else: the role may use the own folder and the own page,
 * and see the parent folder to reach the own one. Other members' objects are never listed, so no entry has to be
 * added to the objects of others when a member is created.
 */
class MitgliedProvisioner
{
    use HandleTrait;

    private const MAX_SLUG_TRIES = 200;

    /**
     * @param array<string, int> $permissions the bit values of Sulu's permission types
     */
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly CollectionManagerInterface $collectionManager,
        private readonly AccessControlManagerInterface $accessControlManager,
        private readonly UserManager $userManager,
        private readonly RouteRepositoryInterface $routeRepository,
        private readonly MemberInvitation $invitation,
        MessageBusInterface $messageBus,
        private readonly array $permissions,
        private readonly string $webspaceKey,
        private readonly string $parentPageUuid,
        private readonly string $urlPrefix,
        private readonly string $pageTemplate,
        private readonly string $collectionKey,
    ) {
        $this->messageBus = $messageBus;
    }

    /**
     * @param list<int> $categoryIds industries to put on the new page (excerpt tab), the caller has checked them
     *
     * @throws \InvalidArgumentException when the member was provisioned before or the setup is incomplete
     */
    public function provision(Mitglied $mitglied, NewMember $person, bool $sendInvitation = true, array $categoryIds = []): ProvisioningResult
    {
        if ('' === $this->parentPageUuid) {
            throw new \InvalidArgumentException('Die Einrichtung ist unvollständig: Der Parameter wsc_sulu_schaufenster.members_parent_page_uuid (Seite, unter der die Mitglieder-Seiten liegen) ist nicht gesetzt.');
        }
        if (null !== $mitglied->getPageUuid() || null !== $mitglied->getRoleId()) {
            throw new \InvalidArgumentException('Für dieses Mitglied wurden Seite, Rolle und Benutzer schon angelegt.');
        }
        if ($sendInvitation && '' === $this->invitation->senderAddress()) {
            throw new \InvalidArgumentException('Es ist keine Absenderadresse für die Einladung eingestellt: Parameter wsc_sulu_schaufenster.mail_sender (oder sulu_security.reset_password.mail.sender) setzen.');
        }
        if (!$this->userManager->isUsernameUnique($person->email)) {
            throw new \InvalidArgumentException('Es gibt schon einen Benutzer mit dieser E-Mail-Adresse.');
        }

        $name = $mitglied->getAccount()->getName();
        $locale = $person->locale;

        /** @var array{0: ProvisioningResult, 1: User, 2: string} $created */
        $created = $this->entityManager->wrapInTransaction(function () use ($mitglied, $person, $name, $locale, $categoryIds): array {
            [$parentFolderId, $collectionId] = $this->createFolder($mitglied, $name, $locale);
            $role = $this->createRole($mitglied, $name);
            $this->grantFolder($parentFolderId, $collectionId, (int) $role->getId());
            $pageUuid = $this->createPage($name, $locale, $categoryIds);
            $this->accessControlManager->setPermissions(Page::class, $pageUuid, [
                (int) $role->getId() => $this->grants([PermissionTypes::VIEW, PermissionTypes::EDIT, PermissionTypes::LIVE]),
            ]);
            $user = $this->createUser($mitglied, $person, (int) $role->getId());
            $link = $this->invitation->prepare($user);

            $mitglied->setPageUuid($pageUuid);
            $mitglied->setRoleId($role->getId());
            $mitglied->touch();
            $this->entityManager->flush();

            return [new ProvisioningResult($pageUuid, $collectionId, (int) $role->getId(), (int) $user->getId(), $link, false), $user, $link];
        });

        [$result, $user, $link] = $created;
        if ($sendInvitation) {
            $this->invitation->send($user, $name, $link, $person->email);
            $result = new ProvisioningResult($result->pageUuid, $result->collectionId, $result->roleId, $result->userId, $link, true);
        }

        return $result;
    }

    /**
     * @return array{0: int, 1: int} the id of the parent folder and of the member's own folder
     */
    private function createFolder(Mitglied $mitglied, string $name, string $locale): array
    {
        /** @var \Sulu\Bundle\MediaBundle\Api\Collection|null $parent getByKey returns null when the folder does not exist yet */
        $parent = $this->collectionManager->getByKey($this->collectionKey, $locale);
        if (null === $parent) {
            $parent = $this->collectionManager->save(['title' => 'Mitgliederdaten', 'key' => $this->collectionKey, 'type' => ['id' => 1], 'locale' => $locale]);
        }

        $collection = $this->collectionManager->save([
            'title' => $name,
            'key' => 'mitglied-' . $mitglied->getId(),
            'parent' => $parent->getId(),
            'type' => ['id' => 1],
            'locale' => $locale,
        ]);

        return [(int) $parent->getId(), (int) $collection->getId()];
    }

    private function createRole(Mitglied $mitglied, string $name): Role
    {
        $role = new Role();
        $role->setName('Mitglied: ' . $name . ' (#' . $mitglied->getId() . ')');
        $role->setKey('schaufenster_mitglied_' . $mitglied->getId());
        $role->setSystem('Sulu');

        foreach ([
            MeineOrganisationAdmin::SECURITY_CONTEXT => [PermissionTypes::VIEW, PermissionTypes::EDIT],
            MeineSeiteAdmin::SECURITY_CONTEXT => [PermissionTypes::VIEW, PermissionTypes::EDIT, PermissionTypes::LIVE],
            'sulu.settings.categories' => [PermissionTypes::VIEW],
        ] as $context => $types) {
            $permission = new Permission();
            $permission->setContext($context);
            $permission->setPermissions($this->bits($types));
            $permission->setRole($role);
            $role->addPermission($permission);
        }

        $this->entityManager->persist($role);
        $this->entityManager->flush();

        return $role;
    }

    private function grantFolder(int $parentFolderId, int $collectionId, int $roleId): void
    {
        // Own folder: work with files. Folder changes are blocked separately by MemberMediaRootListener.
        $this->accessControlManager->setPermissions(Collection::class, (string) $collectionId, [
            $roleId => $this->grants([PermissionTypes::VIEW, PermissionTypes::ADD, PermissionTypes::EDIT, PermissionTypes::DELETE]),
        ]);

        // Parent folder: view only, keeps the entries of the other members
        $existing = $this->accessControlManager->getPermissions(Collection::class, (string) $parentFolderId);
        $existing[$roleId] = $this->grants([PermissionTypes::VIEW]);
        $this->accessControlManager->setPermissions(Collection::class, (string) $parentFolderId, $existing);
    }

    /**
     * @param list<int> $categoryIds
     */
    private function createPage(string $name, string $locale, array $categoryIds): string
    {
        $url = $this->freeUrl($name, $locale);

        /** @var PageInterface $page */
        $page = $this->handle(new Envelope(
            new CreatePageMessage($this->webspaceKey, $this->parentPageUuid, [
                'locale' => $locale,
                'template' => $this->pageTemplate,
                'title' => $name,
                'url' => $url,
            ] + ([] === $categoryIds ? [] : ['excerptCategories' => $categoryIds])),
            [new EnableFlushStamp()],
        ));
        $uuid = $page->getUuid();

        $this->handle(new Envelope(
            new ApplyWorkflowTransitionPageMessage(['uuid' => $uuid], $locale, 'publish'),
            [new EnableFlushStamp()],
        ));

        return $uuid;
    }

    /**
     * The page address from the name, with a counter if it exists already. The member cannot change it.
     */
    private function freeUrl(string $name, string $locale): string
    {
        $slug = (new AsciiSlugger('de'))->slug($name)->lower()->toString();
        if ('' === $slug) {
            $slug = 'mitglied';
        }

        for ($i = 1; $i <= self::MAX_SLUG_TRIES; ++$i) {
            $url = \rtrim($this->urlPrefix, '/') . '/' . $slug . (1 === $i ? '' : '-' . $i);
            if (!$this->routeRepository->existBy(['webspace' => $this->webspaceKey, 'locale' => $locale, 'slug' => $url])) {
                return $url;
            }
        }

        throw new \RuntimeException('No free page address found for "' . $name . '".');
    }

    private function createUser(Mitglied $mitglied, NewMember $person, int $roleId): User
    {
        $contact = new Contact();
        $contact->setFirstName($person->firstName);
        $contact->setLastName($person->lastName);
        $contact->setFormOfAddress(0);
        $this->entityManager->persist($contact);

        $accountContact = new AccountContact();
        $accountContact->setContact($contact);
        $accountContact->setAccount($mitglied->getAccount());
        $accountContact->setMain(true);
        $this->entityManager->persist($accountContact);
        $this->entityManager->flush();

        /** @var User $user */
        $user = $this->userManager->save([
            'username' => $person->email,
            'email' => $person->email,
            // Random and never shown: the member sets the own password with the invitation link
            'password' => \bin2hex(\random_bytes(24)),
            'locale' => $person->locale,
            'enabled' => true,
            'contact' => ['id' => $contact->getId()],
            'userRoles' => [['role' => ['id' => $roleId], 'locales' => [$person->locale]]],
        ], $person->locale);

        return $user;
    }

    /**
     * @param list<string> $types
     */
    private function bits(array $types): int
    {
        return \array_sum(\array_map(fn (string $type): int => $this->permissions[$type], $types));
    }

    /**
     * @param list<string> $types
     *
     * @return array<string, bool>
     */
    private function grants(array $types): array
    {
        $grants = [];
        foreach (\array_keys($this->permissions) as $type) {
            $grants[$type] = \in_array($type, $types, true);
        }

        return $grants;
    }
}

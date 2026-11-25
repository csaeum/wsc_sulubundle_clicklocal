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

namespace WSC\SuluSchaufenster\EventListener;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Sulu\Bundle\MediaBundle\Entity\Collection;
use Sulu\Component\Security\Authentication\UserInterface;
use Sulu\Component\Security\Authorization\PermissionTypes;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * SPIKE (issue #11): lets a member open the media overlay without a right on all media.
 *
 * Sulu checks the collection list and the root media list against the context permission, because the request names
 * no collection. A member only has an ACL entry on their own collection. For such users this listener adds their
 * collection to the request, so Sulu's own check runs against that one collection. It grants nothing itself:
 * a user without an ACL view entry on exactly one collection is left untouched, and Sulu still filters the tree
 * and checks every action against the ACL.
 */
final class MemberMediaRootListener implements EventSubscriberInterface
{
    private const COLLECTION_LIST_ROUTE = 'sulu_media.get_collections';

    private const MEDIA_LIST_ROUTE = 'sulu_media.cget_media';

    /**
     * Routes of a single media item: Sulu's first check names no collection for them either.
     */
    private const MEDIA_ITEM_ROUTES = ['sulu_media.get_media', 'sulu_media.put_media', 'sulu_media.delete_media'];

    /**
     * @param array<string, int> $permissions the bit values of Sulu's permission types (parameter sulu_security.permissions)
     */
    public function __construct(
        private readonly Security $security,
        private readonly Connection $connection,
        private readonly array $permissions,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        // Before Sulu's SuluSecurityListener (priority 0) reads the secured object id from the request
        return [KernelEvents::CONTROLLER => ['onKernelController', 10]];
    }

    public function onKernelController(ControllerEvent $event): void
    {
        $request = $event->getRequest();
        $route = $request->attributes->get('_route');

        if (!\in_array($route, [self::COLLECTION_LIST_ROUTE, self::MEDIA_LIST_ROUTE, ...self::MEDIA_ITEM_ROUTES], true)) {
            return;
        }

        $parameter = self::COLLECTION_LIST_ROUTE === $route ? 'parent' : 'collection';
        if ('' !== $request->query->getString($parameter) || '' !== $request->query->getString('parentId')) {
            return;
        }
        if ('' !== $request->getPayload()->getString('collection')) {
            return;
        }

        $user = $this->security->getUser();
        if (!$user instanceof UserInterface) {
            return;
        }

        $ownCollectionId = $this->ownCollectionId($user);
        if (null === $ownCollectionId) {
            return;
        }

        if (\in_array($route, self::MEDIA_ITEM_ROUTES, true)) {
            // The check must run against the collection the media really lives in, not against the member's own one
            $collectionId = $this->collectionOfMedia((int) $request->attributes->get('id'));
            if (null === $collectionId) {
                return;
            }
        } else {
            $collectionId = $ownCollectionId;
        }

        $request->query->set($parameter, (string) $collectionId);
    }

    private function collectionOfMedia(int $mediaId): ?int
    {
        $id = $this->connection->fetchOne('SELECT idCollections FROM me_media WHERE id = ?', [$mediaId], [ParameterType::INTEGER]);

        return false === $id || null === $id ? null : (int) $id;
    }

    /**
     * The one collection the user may view through an ACL entry of one of their roles, otherwise null
     * (also null when the user has the context permission, so admins are never changed).
     */
    private function ownCollectionId(UserInterface $user): ?int
    {
        $roleIds = [];
        foreach ($user->getRoleObjects() as $role) {
            $roleIds[] = $role->getId();
        }
        if ([] === $roleIds) {
            return null;
        }

        $ids = $this->connection->fetchFirstColumn(
            'SELECT DISTINCT entityIdInteger FROM se_access_controls'
            . ' WHERE entityClass = ? AND idRoles IN (?) AND (permissions & ?) > 0',
            [Collection::class, $roleIds, $this->permissions[PermissionTypes::VIEW]],
            [ParameterType::STRING, ArrayParameterType::INTEGER, ParameterType::INTEGER],
        );

        return 1 === \count($ids) && null !== $ids[0] ? (int) $ids[0] : null;
    }
}

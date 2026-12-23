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

namespace WSC\SuluClickLocal\EventListener;

use Sulu\Bundle\MediaBundle\Collection\Manager\CollectionManagerInterface;
use Sulu\Component\Security\Authentication\UserInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\KernelEvents;
use WSC\SuluClickLocal\Service\MemberCollectionResolver;
use WSC\SuluClickLocal\Service\MemberFolderAccess;

/**
 * Lets a member open the media overlay without a right on all media.
 *
 * Sulu checks the collection list and the root media list against the context permission, because the request names
 * no collection. A member only has an ACL entry on their own collection. For such users this listener adds their
 * collection to the request, so Sulu's own check runs against that one collection. It grants nothing itself:
 * a user without an ACL add entry on exactly one collection is left untouched, and Sulu still filters the tree
 * and checks every action against the ACL.
 *
 * A member may create own subfolders below the own folder and rename, move and delete them. This listener checks
 * that every folder change stays inside the own tree, keeps the root folder and the standard folder "Slides" as
 * they are and gives each new folder the rights of the member (Sulu does not pass rights on to subfolders).
 */
final class MemberMediaRootListener implements EventSubscriberInterface
{
    private const COLLECTION_LIST_ROUTE = 'sulu_media.get_collections';

    private const COLLECTION_CREATE_ROUTE = 'sulu_media.post_collection';

    private const COLLECTION_CHANGE_ROUTE = 'sulu_media.put_collection';

    private const COLLECTION_DELETE_ROUTE = 'sulu_media.delete_collection';

    private const COLLECTION_MOVE_ROUTE = 'sulu_media.post_collection_trigger';

    /**
     * Request attribute: the role that gets the rights on the folder that this request creates.
     */
    private const GRANT_ROLE_ATTRIBUTE = '_wsc_clicklocal_grant_role';

    private const MEDIA_LIST_ROUTE = 'sulu_media.cget_media';

    /**
     * Routes of a single media item: Sulu's first check names no collection for them either.
     */
    private const MEDIA_ITEM_ROUTES = ['sulu_media.get_media', 'sulu_media.put_media', 'sulu_media.delete_media'];

    public function __construct(
        private readonly Security $security,
        private readonly MemberCollectionResolver $resolver,
        private readonly MemberFolderAccess $folderAccess,
        private readonly CollectionManagerInterface $collectionManager,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        // Before Sulu's SuluSecurityListener (priority 0) reads the secured object id from the request
        return [
            KernelEvents::CONTROLLER => ['onKernelController', 10],
            KernelEvents::RESPONSE => 'onKernelResponse',
        ];
    }

    /**
     * Sulu's flat folder list (used by the media overlay) is not filtered by rights and would show other members'
     * folders, which then fail with 403 and leave the overlay stuck. A member only gets the path to the own folder.
     */
    public function onKernelResponse(ResponseEvent $event): void
    {
        $request = $event->getRequest();
        if (self::COLLECTION_CREATE_ROUTE === $request->attributes->get('_route')) {
            $this->grantNewFolder($event);

            return;
        }

        if (self::COLLECTION_LIST_ROUTE !== $request->attributes->get('_route') || !$request->query->getBoolean('flat')) {
            return;
        }

        $user = $this->security->getUser();
        $ownCollectionId = $user instanceof UserInterface ? $this->resolver->ownCollectionId($user) : null;
        if (null === $ownCollectionId || 200 !== $event->getResponse()->getStatusCode()) {
            return;
        }

        $data = \json_decode((string) $event->getResponse()->getContent(), true);
        if (!\is_array($data) || !isset($data['_embedded']['collections']) || !\is_array($data['_embedded']['collections'])) {
            return;
        }

        $visible = $this->resolver->visibleCollectionIds($ownCollectionId);
        $kept = \array_values(\array_filter(
            $data['_embedded']['collections'],
            static fn (mixed $collection): bool => \is_array($collection) && \in_array($collection['id'] ?? null, $visible, true),
        ));
        $data['_embedded']['collections'] = $kept;
        $data['total'] = \count($kept);
        $data['pages'] = 1;

        $event->getResponse()->setContent((string) \json_encode($data));
    }

    public function onKernelController(ControllerEvent $event): void
    {
        $request = $event->getRequest();
        $route = $request->attributes->get('_route');

        if (\in_array($route, [self::COLLECTION_CREATE_ROUTE, self::COLLECTION_CHANGE_ROUTE, self::COLLECTION_DELETE_ROUTE, self::COLLECTION_MOVE_ROUTE], true)) {
            $this->checkFolderChange((string) $route, $request);

            return;
        }

        if (!\in_array($route, [self::COLLECTION_LIST_ROUTE, self::MEDIA_LIST_ROUTE, ...self::MEDIA_ITEM_ROUTES], true)) {
            return;
        }

        $parameter = self::COLLECTION_LIST_ROUTE === $route ? 'parent' : 'collection';
        $parentId = $request->query->getString('parentId');
        if (self::COLLECTION_LIST_ROUTE === $route && '' === $request->query->getString('parent') && \ctype_digit($parentId)) {
            // The flat list names its folder "parentId", Sulu's right check only reads "parent": without this the
            // check would run against the whole media context instead of the folder that is opened
            $request->query->set('parent', $parentId);
        }
        if ('' !== $request->query->getString($parameter) || '' !== $parentId) {
            return;
        }
        if ('' !== $request->getPayload()->getString('collection')) {
            return;
        }

        $user = $this->security->getUser();
        if (!$user instanceof UserInterface) {
            return;
        }

        $ownCollectionId = $this->resolver->ownCollectionId($user);
        if (null === $ownCollectionId) {
            return;
        }

        if (\in_array($route, self::MEDIA_ITEM_ROUTES, true)) {
            // The check must run against the collection the media really lives in, not against the member's own one
            $collectionId = $this->resolver->collectionOfMedia((int) $request->attributes->get('id'));
            if (null === $collectionId) {
                return;
            }
        } else {
            $collectionId = $ownCollectionId;
        }

        $request->query->set($parameter, (string) $collectionId);
    }

    /**
     * Folder changes of members: only inside the own tree, never on the root folder and the standard folder.
     * Users without an own folder (admins) are not changed.
     */
    private function checkFolderChange(string $route, Request $request): void
    {
        $user = $this->security->getUser();
        $ownCollectionId = $user instanceof UserInterface ? $this->resolver->ownCollectionId($user) : null;
        if (!$user instanceof UserInterface || null === $ownCollectionId) {
            return;
        }

        if (self::COLLECTION_CREATE_ROUTE === $route) {
            $parent = $this->idOf($request->request->get('parent'));
            if (null === $parent || !$this->resolver->isInOwnTree($parent, $ownCollectionId)) {
                throw new AccessDeniedHttpException('Folders can only be created inside the own folder.');
            }
            $roleId = $this->resolver->memberRoleId($user);
            if (null === $roleId) {
                throw new AccessDeniedHttpException('Folders can only be created inside the own folder.');
            }
            // Never take over the folder type from the request
            $request->request->remove('type');
            $request->attributes->set(self::GRANT_ROLE_ATTRIBUTE, $roleId);

            return;
        }

        $id = $this->idOf($request->attributes->get('id'));
        if (null === $id || !$this->resolver->isInOwnTree($id, $ownCollectionId) || $this->resolver->isProtectedFolder($id, $ownCollectionId)) {
            throw new AccessDeniedHttpException('This folder cannot be changed.');
        }

        if (self::COLLECTION_CHANGE_ROUTE === $route) {
            // Moving is a separate action: the parent and the type of the request are ignored
            $request->request->remove('parent');
            $request->request->remove('type');
        }

        if (self::COLLECTION_MOVE_ROUTE === $route) {
            $destination = $this->idOf($request->query->get('destination'));
            if (null === $destination || !$this->resolver->isInOwnTree($destination, $ownCollectionId)) {
                throw new AccessDeniedHttpException('Folders can only be moved inside the own folder.');
            }
        }
    }

    /**
     * Sulu's folder tree has no rights on new folders: the member gets them here. If that fails, the new folder is
     * removed again, so there is no folder the member cannot use.
     */
    private function grantNewFolder(ResponseEvent $event): void
    {
        $request = $event->getRequest();
        $roleId = $request->attributes->get(self::GRANT_ROLE_ATTRIBUTE);
        $response = $event->getResponse();
        if (!\is_int($roleId) || $response->getStatusCode() >= 300) {
            return;
        }

        $data = \json_decode((string) $response->getContent(), true);
        $id = \is_array($data) ? $this->idOf($data['id'] ?? null) : null;
        if (null === $id) {
            return;
        }

        try {
            $this->folderAccess->grant($id, $roleId);
        } catch (\Throwable) {
            try {
                $this->collectionManager->delete($id);
            } catch (\Throwable) {
                // Nothing more to do: the folder stays without rights for the member and an admin can remove it
            }

            $event->setResponse(new JsonResponse(['code' => 0, 'message' => 'The folder could not be created.'], 500));
        }
    }

    private function idOf(mixed $value): ?int
    {
        if (\is_array($value)) {
            $value = $value['id'] ?? null;
        }

        return (\is_int($value) || (\is_string($value) && \ctype_digit($value))) && (int) $value > 0 ? (int) $value : null;
    }
}

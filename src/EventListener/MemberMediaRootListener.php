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

use Sulu\Component\Security\Authentication\UserInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\KernelEvents;
use WSC\SuluSchaufenster\Service\MemberCollectionResolver;

/**
 * Lets a member open the media overlay without a right on all media.
 *
 * Sulu checks the collection list and the root media list against the context permission, because the request names
 * no collection. A member only has an ACL entry on their own collection. For such users this listener adds their
 * collection to the request, so Sulu's own check runs against that one collection. It grants nothing itself:
 * a user without an ACL add entry on exactly one collection is left untouched, and Sulu still filters the tree
 * and checks every action against the ACL.
 */
final class MemberMediaRootListener implements EventSubscriberInterface
{
    private const COLLECTION_LIST_ROUTE = 'sulu_media.get_collections';

    /**
     * A member never creates, renames, moves or deletes folders: the folder tree is managed by the provisioner.
     */
    private const COLLECTION_WRITE_ROUTES = ['sulu_media.post_collection', 'sulu_media.put_collection', 'sulu_media.delete_collection', 'sulu_media.post_collection_trigger'];

    private const MEDIA_LIST_ROUTE = 'sulu_media.cget_media';

    /**
     * Routes of a single media item: Sulu's first check names no collection for them either.
     */
    private const MEDIA_ITEM_ROUTES = ['sulu_media.get_media', 'sulu_media.put_media', 'sulu_media.delete_media'];

    public function __construct(
        private readonly Security $security,
        private readonly MemberCollectionResolver $resolver,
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

        if (\in_array($route, self::COLLECTION_WRITE_ROUTES, true)) {
            $this->denyFolderChangesForMembers();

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

    private function denyFolderChangesForMembers(): void
    {
        $user = $this->security->getUser();
        if ($user instanceof UserInterface && null !== $this->resolver->ownCollectionId($user)) {
            throw new AccessDeniedHttpException('Members cannot change the folder structure.');
        }
    }
}

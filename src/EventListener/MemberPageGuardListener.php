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
use Sulu\Content\Application\ContentManager\ContentManagerInterface;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Page\Domain\Repository\PageRepositoryInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\KernelEvents;
use WSC\SuluSchaufenster\Service\MemberAccountResolver;

/**
 * A member edits the content of the own page, nothing else. Sulu's page API would also let them change the address,
 * the template and the title, delete, copy or move the page or take it offline, as soon as they may edit it.
 * For members this listener blocks those actions and puts the current values back into the protected fields:
 *
 * - address: fixed, made from the name when the member was created (decision: the member cannot change it)
 * - template: given by the admin
 * - title: the name of the organisation, kept in "Meine Organisation"
 *
 * Which page a member may open is not decided here: that is the object entry of their role.
 */
final class MemberPageGuardListener implements EventSubscriberInterface
{
    private const SAVE_ROUTE = 'sulu_page.put_page';

    private const BLOCKED_ROUTES = ['sulu_page.post_page', 'sulu_page.delete_page', 'sulu_page.post_page_trigger'];

    /**
     * Saving as draft or publishing: not "unpublish", "remove draft" or any other action.
     */
    private const ALLOWED_ACTIONS = ['', 'draft', 'publish'];

    private const PROTECTED_FIELDS = ['url', 'template', 'title'];

    public function __construct(
        private readonly Security $security,
        private readonly MemberAccountResolver $members,
        private readonly PageRepositoryInterface $pages,
        private readonly ContentManagerInterface $contentManager,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        // Before Sulu's security check and before the controller reads the data
        return [KernelEvents::CONTROLLER => ['onKernelController', 10]];
    }

    public function onKernelController(ControllerEvent $event): void
    {
        $request = $event->getRequest();
        $route = (string) $request->attributes->get('_route');
        if (self::SAVE_ROUTE !== $route && !\in_array($route, self::BLOCKED_ROUTES, true)) {
            return;
        }

        $user = $this->security->getUser();
        if (!$user instanceof UserInterface || null === $this->members->findMitglied($user)) {
            return;
        }

        if (self::SAVE_ROUTE !== $route || !\in_array($request->query->getString('action'), self::ALLOWED_ACTIONS, true)) {
            throw new AccessDeniedHttpException('Members may only save and publish the content of their own page.');
        }

        $data = $request->request->count() > 0 ? $request->request->all() : \json_decode($request->getContent(), true);
        if (!\is_array($data)) {
            return;
        }

        $current = $this->currentValues((string) $request->attributes->get('id'), $request->query->getString('locale', $request->getLocale()));
        foreach (self::PROTECTED_FIELDS as $field) {
            // Sulu needs the fields in every save, so they are set back, not removed
            if (\array_key_exists($field, $current)) {
                $data[$field] = $current[$field];
            } else {
                unset($data[$field]);
            }
        }
        $request->request->replace($data);
    }

    /**
     * @return array<string, mixed>
     */
    private function currentValues(string $uuid, string $locale): array
    {
        $attributes = ['locale' => $locale, 'stage' => DimensionContentInterface::STAGE_DRAFT];

        try {
            $page = $this->pages->getOneBy(['uuid' => $uuid, 'loadGhost' => true] + $attributes, [PageRepositoryInterface::GROUP_SELECT_PAGE_ADMIN => true]);
            $normalized = $this->contentManager->normalize($this->contentManager->resolve($page, $attributes));
        } catch (\Throwable) {
            return [];
        }

        return \array_intersect_key($normalized, \array_flip(self::PROTECTED_FIELDS));
    }
}

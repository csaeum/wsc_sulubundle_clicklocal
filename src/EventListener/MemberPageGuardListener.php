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

use Sulu\Component\Security\Authentication\UserInterface;
use Sulu\Content\Application\ContentManager\ContentManagerInterface;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Page\Domain\Repository\PageRepositoryInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\KernelEvents;
use WSC\SuluClickLocal\Service\BranchenMerge;
use WSC\SuluClickLocal\Service\BranchenTree;
use WSC\SuluClickLocal\Service\LocationTitle;
use WSC\SuluClickLocal\Service\MemberAccountResolver;

/**
 * A member edits the content of the own page, nothing else. Sulu's page API would also let them change the address,
 * the template and the title, delete, copy or move the page or take it offline, as soon as they may edit it.
 * For members this listener blocks those actions and puts the current values back into the protected fields:
 *
 * - address: fixed, made from the name when the member was created (decision: the member cannot change it)
 * - template: given by the admin
 * - title: the name of the organisation, kept in "Meine Organisation"
 * - industries in the excerpt: always those of the organisation (issue #135), other categories stay as the member sets them
 * - logo, address, phone, website: always as they are, they come from the organisation (issue #134)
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

    private const READ_ROUTES = ['sulu_page.get_page', self::SAVE_ROUTE];

    /**
     * Marker in the page data for the admin form: the page templates disable the protected fields with
     * disabledCondition="_member", so a member sees them locked instead of typing into a field that is reset.
     */
    public const MEMBER_FLAG = '_member';

    private const PROTECTED_FIELDS = ['url', 'template', 'title'];

    /**
     * Fields of the page that come from the organisation (issue #134): the member edits them in "Meine Organisation"
     * only, a saved page always keeps the value it has (the page form shows them read-only, this is the server side).
     */
    private const ORGANISATION_FIELDS = ['logo', 'street', 'postal_code', 'city', 'phone', 'website'];

    public function __construct(
        private readonly Security $security,
        private readonly MemberAccountResolver $members,
        private readonly PageRepositoryInterface $pages,
        private readonly ContentManagerInterface $contentManager,
        private readonly BranchenTree $branchen,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        // Before Sulu's security check and before the controller reads the data
        return [
            KernelEvents::CONTROLLER => ['onKernelController', 10],
            KernelEvents::RESPONSE => 'onKernelResponse',
        ];
    }

    public function onKernelController(ControllerEvent $event): void
    {
        $request = $event->getRequest();
        $route = (string) $request->attributes->get('_route');
        if (self::SAVE_ROUTE !== $route && !\in_array($route, self::BLOCKED_ROUTES, true)) {
            return;
        }

        $user = $this->security->getUser();
        $mitglied = $user instanceof UserInterface ? $this->members->findMitglied($user) : null;
        if (null === $mitglied) {
            return;
        }

        // Members who need a review only save drafts: an admin publishes (the missing "live" right hides the button too)
        if ($mitglied->isReviewRequired() && 'publish' === $request->query->getString('action')) {
            throw new AccessDeniedHttpException('This member may only save drafts, an admin publishes the page.');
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
        // Only when the page could be read: a failed read must not clear logo and address
        foreach ([] === $current ? [] : self::ORGANISATION_FIELDS as $field) {
            $data[$field] = $current[$field] ?? null;
        }
        // The industries of the page are those of the organisation: the member sets them in one place only
        if (\array_key_exists('excerptCategories', $data)) {
            $wanted = \array_values($mitglied->getAccount()->getCategories()->map(static fn ($category): int => $category->getId())->toArray());
            $data['excerptCategories'] = BranchenMerge::merge(BranchenMerge::idsFrom($data['excerptCategories']), $this->branchen->industryIds(), $wanted);
        }
        // The pin on the member map shows the name, not the text of the address search (issue #95)
        if (isset($data['location']) && \is_string($current['title'] ?? null)) {
            $data['location'] = LocationTitle::apply($data['location'], $current['title'], null, true);
        }
        $request->request->replace($data);
    }

    public function onKernelResponse(ResponseEvent $event): void
    {
        $response = $event->getResponse();
        if (!$response instanceof JsonResponse || !\in_array($event->getRequest()->attributes->get('_route'), self::READ_ROUTES, true)) {
            return;
        }

        $user = $this->security->getUser();
        if (!$user instanceof UserInterface || null === $this->members->findMitglied($user)) {
            return;
        }

        $data = \json_decode((string) $response->getContent(), true);
        if (!\is_array($data)) {
            return;
        }

        $data[self::MEMBER_FLAG] = true;
        $response->setData($data);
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

        return \array_intersect_key($normalized, \array_flip([...self::PROTECTED_FIELDS, ...self::ORGANISATION_FIELDS]));
    }
}

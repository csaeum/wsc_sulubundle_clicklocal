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
use Sulu\Component\Security\Authentication\UserInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\KernelEvents;
use WSC\SuluSchaufenster\Service\MemberAccountResolver;

/**
 * Sulu has one right for all categories, none per category. A member needs the read right so that the industry
 * field works, but must only see the industries (children of the root category), not e.g. news categories.
 * For members this listener narrows every category request to that branch and blocks all changes.
 */
final class MemberCategoryScopeListener implements EventSubscriberInterface
{
    private const LIST_ROUTE = 'sulu_category.get_categories';

    private const ITEM_ROUTE = 'sulu_category.get_category';

    public function __construct(
        private readonly Security $security,
        private readonly MemberAccountResolver $members,
        private readonly Connection $connection,
        private readonly string $rootKey,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        // Before Sulu's security check, so a denied request never reaches the controller
        return [KernelEvents::CONTROLLER => ['onKernelController', 10]];
    }

    public function onKernelController(ControllerEvent $event): void
    {
        $request = $event->getRequest();
        $route = (string) $request->attributes->get('_route');
        if (!\str_starts_with($route, 'sulu_category.')) {
            return;
        }

        $user = $this->security->getUser();
        if (!$user instanceof UserInterface || null === $this->members->findMitglied($user)) {
            return;
        }

        if (self::LIST_ROUTE === $route) {
            $this->narrowList($request);

            return;
        }

        if (self::ITEM_ROUTE === $route && $this->inBranch([(int) $request->attributes->get('id')])) {
            return;
        }

        throw new AccessDeniedHttpException('Members may only read the industry categories.');
    }

    private function narrowList(Request $request): void
    {
        $ids = $request->query->getString('ids');
        if ('' !== $ids) {
            $requested = \array_values(\array_map('intval', \array_filter(\explode(',', $ids))));
            if (!$this->inBranch($requested)) {
                throw new AccessDeniedHttpException('Members may only read the industry categories.');
            }

            return;
        }

        $parentId = $request->query->getString('parentId');
        if ('' !== $parentId && 'root' !== $parentId && !$this->inBranch([(int) $parentId], true)) {
            throw new AccessDeniedHttpException('Members may only read the industry categories.');
        }

        // The branch root is the only entry point, whatever the request asks for
        $request->query->set('rootKey', $this->rootKey);
        $request->query->set('includeRoot', 'false');
    }

    /**
     * @param list<int> $ids
     * @param bool      $withRoot the root itself counts as inside (needed as a parent to list its children)
     */
    private function inBranch(array $ids, bool $withRoot = false): bool
    {
        if ([] === $ids || \in_array(0, $ids, true)) {
            return false;
        }

        $inside = (int) $this->connection->fetchOne(
            'SELECT COUNT(DISTINCT c.id) FROM ca_categories c JOIN ca_categories r ON r.category_key = ?'
            . ' WHERE c.id IN (?) AND c.lft ' . ($withRoot ? '>=' : '>') . ' r.lft AND c.rgt ' . ($withRoot ? '<=' : '<') . ' r.rgt',
            [$this->rootKey, $ids],
            [ParameterType::STRING, ArrayParameterType::INTEGER],
        );

        return $inside === \count(\array_unique($ids));
    }
}

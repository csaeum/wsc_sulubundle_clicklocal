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

namespace WSC\SuluSchaufenster\Controller\Admin;

use Doctrine\ORM\EntityManagerInterface;
use FOS\RestBundle\View\ViewHandlerInterface;
use Sulu\Component\Rest\AbstractRestController;
use Sulu\Component\Rest\ListBuilder\PaginatedRepresentation;
use Sulu\Component\Security\SecuredControllerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use WSC\SuluSchaufenster\Admin\ProtokollAdmin;
use WSC\SuluSchaufenster\Entity\Protokoll;

/**
 * Admin API of the log: read only, newest first, only for users with the right of ProtokollAdmin.
 */
final class ProtokollController extends AbstractRestController implements SecuredControllerInterface
{
    private const ACTION_LABELS = [
        'freigegeben' => 'Freigegeben',
        'abgelehnt' => 'Abgelehnt',
        'gesperrt' => 'Gesperrt',
    ];

    public function __construct(
        ViewHandlerInterface $viewHandler,
        private readonly EntityManagerInterface $entityManager,
    ) {
        parent::__construct($viewHandler);
    }

    public function cgetAction(Request $request): Response
    {
        $page = \max(1, $request->query->getInt('page', 1));
        $limit = \max(1, \min(100, $request->query->getInt('limit', 10)));

        /** @var list<Protokoll> $entries */
        $entries = $this->entityManager->createQueryBuilder()
            ->select('p', 'm')
            ->from(Protokoll::class, 'p')
            ->leftJoin('p.mitglied', 'm')
            ->orderBy('p.createdAt', 'DESC')
            ->addOrderBy('p.id', 'DESC')
            ->setFirstResult(($page - 1) * $limit)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        $total = (int) $this->entityManager->createQueryBuilder()
            ->select('COUNT(p.id)')
            ->from(Protokoll::class, 'p')
            ->getQuery()
            ->getSingleScalarResult();

        $items = \array_map(static fn (Protokoll $entry): array => [
            'id' => $entry->getId(),
            'created' => $entry->getCreatedAt()->format(\DATE_ATOM),
            'organisation' => $entry->getMitglied()?->getAccount()->getName(),
            'objectTitle' => $entry->getObjectTitle(),
            'actionLabel' => self::ACTION_LABELS[$entry->getAction()->value],
            'userName' => $entry->getUserName(),
            'reason' => $entry->getReason(),
        ], $entries);

        return $this->handleView($this->view(new PaginatedRepresentation($items, ProtokollAdmin::RESOURCE_KEY, $page, $limit, $total)));
    }

    public function getSecurityContext(): string
    {
        return ProtokollAdmin::SECURITY_CONTEXT;
    }

    public function getLocale(Request $request): ?string
    {
        return null;
    }
}

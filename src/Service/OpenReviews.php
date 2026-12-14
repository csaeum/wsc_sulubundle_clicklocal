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

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use WSC\SuluSchaufenster\Entity\Slide;
use WSC\SuluSchaufenster\Entity\SlideStatus;

/**
 * How much waits for an admin: slides in review and member pages with an open draft. Shown as a number in the
 * navigation ("Slides prüfen (3)"), read when the admin is loaded.
 */
class OpenReviews
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly Connection $connection,
        private readonly ReviewPending $pending,
    ) {
    }

    public function slides(): int
    {
        return (int) $this->entityManager->createQueryBuilder()
            ->select('COUNT(s.id)')
            ->from(Slide::class, 's')
            ->where('s.status = :status')
            ->andWhere('s.mitglied IS NOT NULL')
            ->setParameter('status', SlideStatus::ZurPruefung)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function pages(): int
    {
        $ids = $this->connection->fetchFirstColumn(
            'SELECT id FROM wsc_schaufenster_mitglieder WHERE status = \'aktiv\' AND review_required = 1 AND page_uuid IS NOT NULL',
        );

        return \count($this->pending->among(\array_map('intval', $ids)));
    }
}

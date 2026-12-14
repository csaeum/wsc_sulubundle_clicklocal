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

namespace WSC\SuluSchaufenster\Playlist;

use Doctrine\ORM\EntityManagerInterface;
use WSC\SuluSchaufenster\Entity\Monitor;
use WSC\SuluSchaufenster\Entity\SlideMonitor;
use WSC\SuluSchaufenster\Entity\SlideStatus;

/**
 * Reads what may run on a monitor from the database. The order and the final check are in Playlist.
 */
class PlaylistBuilder
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    public function build(Monitor $monitor, ?\DateTimeImmutable $now = null): Playlist
    {
        $now ??= new \DateTimeImmutable();

        /** @var list<SlideMonitor> $links */
        $links = $this->entityManager->createQueryBuilder()
            ->select('sm', 's', 'm')
            ->from(SlideMonitor::class, 'sm')
            ->join('sm.slide', 's')
            ->leftJoin('s.mitglied', 'm')
            ->where('sm.monitor = :monitor')
            ->andWhere('s.status = :status')
            ->andWhere('s.active = true')
            ->andWhere('s.validFrom IS NULL OR s.validFrom <= :now')
            ->andWhere('s.validTo IS NULL OR s.validTo >= :now')
            ->setParameter('monitor', $monitor)
            ->setParameter('status', SlideStatus::Freigegeben->value)
            ->setParameter('now', $now)
            ->getQuery()
            ->getResult();

        return $monitor->isActive() ? Playlist::fromLinks($links, $monitor, $now) : Playlist::fromLinks([], $monitor, $now);
    }
}

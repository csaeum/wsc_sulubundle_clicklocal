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
use WSC\SuluSchaufenster\Entity\Mitglied;
use WSC\SuluSchaufenster\Entity\Monitor;
use WSC\SuluSchaufenster\Entity\Slide;
use WSC\SuluSchaufenster\Entity\SlideMonitor;
use WSC\SuluSchaufenster\Entity\SlideStatus;

/**
 * Counts what a member has, for the quotas. Only the numbers are read here, the decision is in SlideQuota.
 */
class SlideCounter
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    /**
     * All slides the member uploaded, in every state (quota X).
     */
    public function uploads(Mitglied $mitglied): int
    {
        return (int) $this->entityManager->createQueryBuilder()
            ->select('COUNT(s.id)')
            ->from(Slide::class, 's')
            ->where('s.mitglied = :mitglied')
            ->setParameter('mitglied', $mitglied)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * The place after the last one on a monitor.
     */
    public function nextPosition(Monitor $monitor): int
    {
        $max = $this->entityManager->createQueryBuilder()
            ->select('MAX(sm.position)')
            ->from(SlideMonitor::class, 'sm')
            ->where('sm.monitor = :monitor')
            ->setParameter('monitor', $monitor)
            ->getQuery()
            ->getSingleScalarResult();

        return null === $max ? 0 : (int) $max + 1;
    }

    /**
     * Slides of the member that are active on this monitor or will be after the review (quota Y): handed in
     * or approved, and switched on. Drafts and rejected slides do not take a place.
     *
     * @param int|null $exceptSlideId a slide that is being changed and must not count against itself
     */
    public function onMonitor(Mitglied $mitglied, Monitor $monitor, ?int $exceptSlideId = null): int
    {
        $query = $this->entityManager->createQueryBuilder()
            ->select('COUNT(sm.id)')
            ->from(SlideMonitor::class, 'sm')
            ->join('sm.slide', 's')
            ->where('s.mitglied = :mitglied')
            ->andWhere('sm.monitor = :monitor')
            ->andWhere('s.status IN (:states)')
            ->andWhere('s.active = true')
            ->setParameter('mitglied', $mitglied)
            ->setParameter('monitor', $monitor)
            ->setParameter('states', [SlideStatus::ZurPruefung->value, SlideStatus::Freigegeben->value]);

        if (null !== $exceptSlideId) {
            $query->andWhere('s.id <> :except')->setParameter('except', $exceptSlideId);
        }

        return (int) $query->getQuery()->getSingleScalarResult();
    }
}

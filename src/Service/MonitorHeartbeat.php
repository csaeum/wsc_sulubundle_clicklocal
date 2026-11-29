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
use WSC\SuluSchaufenster\Entity\Monitor;

/**
 * Notes that a monitor asked for its page ("last seen" in the admin). The database is written at most once per
 * interval, so a monitor that reloads often does not cause a write every time.
 */
class MonitorHeartbeat
{
    public const MIN_SECONDS_BETWEEN_WRITES = 30;

    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    public function beat(Monitor $monitor, ?\DateTimeImmutable $now = null): bool
    {
        $now ??= new \DateTimeImmutable();
        $last = $monitor->getLastSeenAt();
        if (null !== $last && $now->getTimestamp() - $last->getTimestamp() < self::MIN_SECONDS_BETWEEN_WRITES) {
            return false;
        }

        $monitor->seen($now);
        $this->entityManager->flush();

        return true;
    }
}

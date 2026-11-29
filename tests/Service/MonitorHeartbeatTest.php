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

namespace WSC\SuluSchaufenster\Tests\Service;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use WSC\SuluSchaufenster\Entity\Ausrichtung;
use WSC\SuluSchaufenster\Entity\Monitor;
use WSC\SuluSchaufenster\Service\MonitorHeartbeat;

final class MonitorHeartbeatTest extends TestCase
{
    public function testWritesOnlyOncePerInterval(): void
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::exactly(2))->method('flush');
        $heartbeat = new MonitorHeartbeat($entityManager);
        $monitor = (new Monitor())->apply('Rathaus', 'rathaus', 5, Ausrichtung::Quer, 1920, 1080, null, true);
        $start = new \DateTimeImmutable('2026-12-01 10:00:00');

        self::assertTrue($heartbeat->beat($monitor, $start), 'never seen before');
        self::assertFalse($heartbeat->beat($monitor, $start->modify('+10 seconds')), 'too soon');
        self::assertFalse($heartbeat->beat($monitor, $start->modify('+29 seconds')));
        self::assertTrue($heartbeat->beat($monitor, $start->modify('+31 seconds')));
        self::assertSame('2026-12-01 10:00:31', $monitor->getLastSeenAt()?->format('Y-m-d H:i:s'));
    }
}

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

namespace WSC\SuluSchaufenster\Tests\Entity;

use PHPUnit\Framework\TestCase;
use WSC\SuluSchaufenster\Entity\Ausrichtung;
use WSC\SuluSchaufenster\Entity\Monitor;

final class MonitorTest extends TestCase
{
    public function testNewMonitorIsActiveWithDefaultIntervalAndNeverSeen(): void
    {
        $monitor = new Monitor();

        self::assertTrue($monitor->isActive());
        self::assertSame(5, $monitor->getIntervalSeconds());
        self::assertNull($monitor->getLastSeenAt());
        self::assertNull($monitor->getMaxSlidesPerMember());
    }

    public function testTheOutageNoticeIsClearedWhenTheMonitorIsSeenAgain(): void
    {
        $monitor = new Monitor();
        self::assertNull($monitor->getOutageNotifiedAt());

        $monitor->markOutageNotified(new \DateTimeImmutable('2026-12-15 12:00:00'));
        self::assertNotNull($monitor->getOutageNotifiedAt());

        $monitor->seen(new \DateTimeImmutable('2026-12-15 13:00:00'));
        self::assertNull($monitor->getOutageNotifiedAt());
    }

    public function testImageRequirementsFollowFromTheResolution(): void
    {
        $monitor = (new Monitor())->apply('Rathaus', 'rathaus', 8, Ausrichtung::Hoch, 1080, 1920, 3, true);

        self::assertSame(['width' => 1080, 'height' => 1920], $monitor->recommendedSize());
        self::assertSame(['width' => 540, 'height' => 960], $monitor->minimumSize());
        self::assertSame(3, $monitor->getMaxSlidesPerMember());
    }

    public function testMinimumSizeRoundsUp(): void
    {
        $monitor = (new Monitor())->apply('X', 'x', 5, Ausrichtung::Quer, 1367, 769, null, true);

        self::assertSame(['width' => 684, 'height' => 385], $monitor->minimumSize());
    }
}

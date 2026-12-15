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

use PHPUnit\Framework\TestCase;
use WSC\SuluSchaufenster\Service\MonitorStatus;

final class MonitorStatusTest extends TestCase
{
    private const NOW = '2026-12-15 12:00:00';

    public function testSeenRecentlyIsOnline(): void
    {
        $status = (new MonitorStatus())->of(new \DateTimeImmutable('2026-12-15 11:45:00'), true, new \DateTimeImmutable(self::NOW));

        self::assertSame(['state' => MonitorStatus::ONLINE, 'offlineSeconds' => null], $status);
    }

    public function testStillOnlineAtTheLongestReloadPauseWithGrace(): void
    {
        // 1800 s longest pause between two loads + 300 s grace
        $status = (new MonitorStatus())->of(new \DateTimeImmutable('2026-12-15 11:25:00'), true, new \DateTimeImmutable(self::NOW));

        self::assertSame(MonitorStatus::ONLINE, $status['state']);
    }

    public function testSilentLongerThanThatIsOfflineWithTheSilentTime(): void
    {
        $status = (new MonitorStatus())->of(new \DateTimeImmutable('2026-12-15 11:24:59'), true, new \DateTimeImmutable(self::NOW));

        self::assertSame(['state' => MonitorStatus::OFFLINE, 'offlineSeconds' => 2101], $status);
    }

    public function testNeverSeenActiveMonitor(): void
    {
        self::assertSame(MonitorStatus::NEVER, (new MonitorStatus())->of(null, true, new \DateTimeImmutable(self::NOW))['state']);
    }

    public function testPausedMonitorIsNeverReportedOffline(): void
    {
        $old = new \DateTimeImmutable('2026-01-01 00:00:00');

        self::assertSame(MonitorStatus::PAUSED, (new MonitorStatus())->of($old, false, new \DateTimeImmutable(self::NOW))['state']);
        self::assertSame(MonitorStatus::PAUSED, (new MonitorStatus())->of(null, false, new \DateTimeImmutable(self::NOW))['state']);
    }

    public function testClockSkewIntoTheFutureCountsAsOnline(): void
    {
        $status = (new MonitorStatus())->of(new \DateTimeImmutable('2026-12-15 12:00:30'), true, new \DateTimeImmutable(self::NOW));

        self::assertSame(MonitorStatus::ONLINE, $status['state']);
    }

    public function testDurationUsesMinutesHoursOrDays(): void
    {
        $status = new MonitorStatus();

        self::assertSame('35 Min.', $status->duration(2101));
        self::assertSame('2 Std.', $status->duration(7300));
        self::assertSame('3 d', $status->duration(3 * 86400 + 5));
    }
}

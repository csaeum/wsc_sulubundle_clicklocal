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
use Psr\Log\LoggerInterface;
use WSC\SuluSchaufenster\Service\CronJobs;
use WSC\SuluSchaufenster\Service\EntryRetention;
use WSC\SuluSchaufenster\Service\GeneralSettings;
use WSC\SuluSchaufenster\Service\MonitorOutage;
use WSC\SuluSchaufenster\Service\ReviewNotifier;
use WSC\SuluSchaufenster\Service\SlideExpiry;

final class CronJobsTest extends TestCase
{
    public function testAllJobsRunAndNothingFails(): void
    {
        $expiry = $this->createMock(SlideExpiry::class);
        $expiry->expects(self::once())->method('notify')->willReturn(['sent' => 2, 'failed' => 0]);
        $notifier = $this->createMock(ReviewNotifier::class);
        $notifier->expects(self::once())->method('sendSummaries')->willReturn(['pages' => 0, 'slides' => 0]);
        $outage = $this->createMock(MonitorOutage::class);
        $outage->expects(self::once())->method('notify')->willReturn(['monitors' => 0, 'failed' => false]);
        $retention = $this->createMock(EntryRetention::class);
        $retention->expects(self::once())->method('purge')->with(30)->willReturn(4);

        $jobs = new CronJobs($expiry, $notifier, $outage, $retention, $this->settings(30), $this->createStub(LoggerInterface::class));

        self::assertSame([], $jobs->run(new \DateTimeImmutable()));
    }

    public function testNothingIsDeletedWithoutRetentionPeriod(): void
    {
        $retention = $this->createMock(EntryRetention::class);
        $retention->expects(self::never())->method('purge');

        $jobs = new CronJobs($this->okExpiry(), $this->okNotifier(), $this->okOutage(), $retention, $this->settings(0), $this->createStub(LoggerInterface::class));

        self::assertSame([], $jobs->run(new \DateTimeImmutable()));
    }

    public function testAFailingJobDoesNotStopTheOthers(): void
    {
        $expiry = $this->createStub(SlideExpiry::class);
        $expiry->method('notify')->willThrowException(new \RuntimeException('smtp down'));
        $retention = $this->createMock(EntryRetention::class);
        $retention->expects(self::once())->method('purge')->willReturn(0);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error');

        $jobs = new CronJobs($expiry, $this->okNotifier(), $this->okOutage(), $retention, $this->settings(7), $logger);

        self::assertSame([CronJobs::SLIDE_EXPIRY], $jobs->run(new \DateTimeImmutable()));
    }

    public function testFailedMailsCountAsFailure(): void
    {
        $expiry = $this->createStub(SlideExpiry::class);
        $expiry->method('notify')->willReturn(['sent' => 0, 'failed' => 1]);
        $outage = $this->createStub(MonitorOutage::class);
        $outage->method('notify')->willReturn(['monitors' => 1, 'failed' => true]);

        $jobs = new CronJobs($expiry, $this->okNotifier(), $outage, $this->createStub(EntryRetention::class), $this->settings(0), $this->createStub(LoggerInterface::class));

        self::assertSame([CronJobs::SLIDE_EXPIRY, CronJobs::MONITOR_OUTAGE], $jobs->run(new \DateTimeImmutable()));
    }

    private function settings(int $days): GeneralSettings
    {
        $settings = $this->createStub(GeneralSettings::class);
        $settings->method('entryRetentionDays')->willReturn($days);

        return $settings;
    }

    private function okExpiry(): SlideExpiry
    {
        $expiry = $this->createStub(SlideExpiry::class);
        $expiry->method('notify')->willReturn(['sent' => 0, 'failed' => 0]);

        return $expiry;
    }

    private function okNotifier(): ReviewNotifier
    {
        $notifier = $this->createStub(ReviewNotifier::class);
        $notifier->method('sendSummaries')->willReturn(['pages' => 0, 'slides' => 0]);

        return $notifier;
    }

    private function okOutage(): MonitorOutage
    {
        $outage = $this->createStub(MonitorOutage::class);
        $outage->method('notify')->willReturn(['monitors' => 0, 'failed' => false]);

        return $outage;
    }
}

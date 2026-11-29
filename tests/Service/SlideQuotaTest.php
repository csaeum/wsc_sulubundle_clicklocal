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
use Sulu\Bundle\ContactBundle\Entity\Account;
use WSC\SuluSchaufenster\Entity\Ausrichtung;
use WSC\SuluSchaufenster\Entity\Einstellungen;
use WSC\SuluSchaufenster\Entity\Mitglied;
use WSC\SuluSchaufenster\Entity\Monitor;
use WSC\SuluSchaufenster\Entity\Slide;
use WSC\SuluSchaufenster\Service\GeneralSettings;
use WSC\SuluSchaufenster\Service\QuotaExceededException;
use WSC\SuluSchaufenster\Service\SlideCounter;
use WSC\SuluSchaufenster\Service\SlideQuota;

final class SlideQuotaTest extends TestCase
{
    public function testUploadIsAllowedBelowX(): void
    {
        $quota = $this->quota(uploads: 99, general: (new Einstellungen())->apply(100, null, null, null));

        $quota->assertCanUpload(new Mitglied(new Account()));

        self::assertSame(1, $quota->remainingUploads(new Mitglied(new Account())));
    }

    public function testUploadIsRefusedAtX(): void
    {
        $quota = $this->quota(uploads: 100);

        $this->expectException(QuotaExceededException::class);
        $this->expectExceptionMessage('100 von 100');
        $quota->assertCanUpload(new Mitglied(new Account()));
    }

    public function testOwnValueOfTheMemberCountsAndZeroMeansNoSlides(): void
    {
        $quota = $this->quota(uploads: 0);
        $none = (new Mitglied(new Account()))->setMaxSlides(0);

        $this->expectException(QuotaExceededException::class);
        $this->expectExceptionMessage('keine Slides freigeschaltet');
        $quota->assertCanUpload($none);
    }

    public function testChangedGeneralValueReachesTheMemberAtOnce(): void
    {
        $general = new Einstellungen();
        $quota = $this->quota(uploads: 30, general: $general);
        $mitglied = new Mitglied(new Account());

        $quota->assertCanUpload($mitglied);

        $general->apply(30, null, null, null);
        $this->expectException(QuotaExceededException::class);
        $quota->assertCanUpload($mitglied);
    }

    public function testShowOnMonitorIsRefusedAtY(): void
    {
        $quota = $this->quota(onMonitor: 5);
        $slide = new Slide(new Mitglied(new Account()), 1);

        $this->expectException(QuotaExceededException::class);
        $this->expectExceptionMessage('Auf dem Monitor „Rathaus“ laufen schon 5 von 5');
        $quota->assertCanShow($slide, $this->monitor(null));
    }

    public function testMonitorValueLimitsAndMemberValueBeatsIt(): void
    {
        $quota = $this->quota(onMonitor: 2);
        $monitor = $this->monitor(2);

        try {
            $quota->assertCanShow(new Slide(new Mitglied(new Account()), 1), $monitor);
            self::fail('the monitor allows only 2');
        } catch (QuotaExceededException) {
        }

        $quota->assertCanShow(new Slide((new Mitglied(new Account()))->setMaxSlidesPerMonitor(3), 1), $monitor);
        self::assertSame(1, $quota->remainingOnMonitor((new Mitglied(new Account()))->setMaxSlidesPerMonitor(3), $monitor));
    }

    public function testCommunitySlidesHaveNoQuota(): void
    {
        $quota = $this->quota(uploads: 1000, onMonitor: 1000);

        $quota->assertCanShow(new Slide(null, 1), $this->monitor(0));

        self::addToAssertionCount(1);
    }

    private function monitor(?int $max): Monitor
    {
        return (new Monitor())->apply('Rathaus', 'rathaus', 5, Ausrichtung::Quer, 1920, 1080, $max, true);
    }

    private function quota(int $uploads = 0, int $onMonitor = 0, ?Einstellungen $general = null): SlideQuota
    {
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('find')->willReturn($general);

        $counter = $this->createStub(SlideCounter::class);
        $counter->method('uploads')->willReturn($uploads);
        $counter->method('onMonitor')->willReturn($onMonitor);

        return new SlideQuota(new GeneralSettings($entityManager, 0, 3), $counter);
    }
}

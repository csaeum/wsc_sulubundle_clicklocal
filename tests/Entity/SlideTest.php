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
use Sulu\Bundle\ContactBundle\Entity\AccountInterface;
use WSC\SuluSchaufenster\Entity\Ausrichtung;
use WSC\SuluSchaufenster\Entity\Mitglied;
use WSC\SuluSchaufenster\Entity\Monitor;
use WSC\SuluSchaufenster\Entity\Slide;
use WSC\SuluSchaufenster\Entity\SlideMonitor;
use WSC\SuluSchaufenster\Entity\SlideStatus;

final class SlideTest extends TestCase
{
    private function memberSlide(): Slide
    {
        return (new Slide(new Mitglied($this->createStub(AccountInterface::class)), 7))
            ->apply('Sommerfest', 7, true, null, null, true, false, false);
    }

    public function testNewSlideIsADraftAndDoesNotRun(): void
    {
        $slide = $this->memberSlide();

        self::assertSame(SlideStatus::Entwurf, $slide->getStatus());
        self::assertFalse($slide->isRunning(new \DateTimeImmutable()));
        self::assertFalse($slide->isCommunity());
    }

    public function testMemberMustConfirmRights(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new Slide(new Mitglied($this->createStub(AccountInterface::class)), 7))
            ->apply('Sommerfest', 7, true, null, null, false, false, false);
    }

    public function testShownPeopleNeedConsent(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new Slide(new Mitglied($this->createStub(AccountInterface::class)), 7))
            ->apply('Sommerfest', 7, true, null, null, true, true, false);
    }

    public function testConsentIsDroppedWhenNoPeopleAreShown(): void
    {
        $slide = (new Slide(new Mitglied($this->createStub(AccountInterface::class)), 7))
            ->apply('Sommerfest', 7, true, null, null, true, false, true);

        self::assertFalse($slide->isPeopleConsent());
    }

    public function testCommunitySlideNeedsNoConfirmations(): void
    {
        $slide = (new Slide(null, 3))->apply('Weihnachtsmarkt', 3, true, null, null, false, false, false);

        self::assertTrue($slide->isCommunity());
        self::assertNull($slide->getTermsConfirmedAt(), 'a community slide has nothing to confirm');
    }

    public function testConfirmationTimeIsStoredAndRenewedOnEveryApply(): void
    {
        $slide = new Slide(new Mitglied($this->createStub(AccountInterface::class)), 7);
        $slide->apply('Sommerfest', 7, true, null, null, true, false, false);
        $first = $slide->getTermsConfirmedAt();
        self::assertNotNull($first);

        $slide->apply('Sommerfest', 8, true, null, null, true, false, false);
        self::assertGreaterThanOrEqual($first, $slide->getTermsConfirmedAt());
    }

    public function testEndBeforeStartIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new Slide(null, 3))->apply('X', 3, true, new \DateTimeImmutable('2026-12-02'), new \DateTimeImmutable('2026-12-01'), false, false, false);
    }

    public function testApprovalFlow(): void
    {
        $slide = $this->memberSlide()->submit();
        self::assertSame(SlideStatus::ZurPruefung, $slide->getStatus());

        $at = new \DateTimeImmutable('2026-12-01 10:00');
        $slide->approve(5, $at);
        self::assertSame(SlideStatus::Freigegeben, $slide->getStatus());
        self::assertSame(5, $slide->getReviewedBy());
        self::assertSame($at, $slide->getReviewedAt());
        self::assertTrue($slide->isRunning($at));
    }

    public function testRejectNeedsReasonAndStopsTheSlide(): void
    {
        $at = new \DateTimeImmutable('2026-12-01 10:00');
        $slide = $this->memberSlide()->approve(null, $at);

        try {
            $slide->reject('  ', 5, $at);
            self::fail('A reason is required');
        } catch (\InvalidArgumentException) {
        }

        $slide->reject(' Bild unscharf ', 5, $at);
        self::assertSame(SlideStatus::Abgelehnt, $slide->getStatus());
        self::assertSame('Bild unscharf', $slide->getRejectionReason());
        self::assertFalse($slide->isRunning($at));

        $slide->submit();
        self::assertNull($slide->getRejectionReason());
    }

    public function testOnlyDraftOrRejectedCanBeSubmitted(): void
    {
        $this->expectException(\LogicException::class);
        $this->memberSlide()->approve(null, new \DateTimeImmutable())->submit();
    }

    public function testChangedContentFallsBackToReviewOnlyWhenReviewIsRequired(): void
    {
        $at = new \DateTimeImmutable('2026-12-01 10:00');
        $slide = $this->memberSlide()->approve(null, $at);

        $slide->apply('Sommerfest', 7, false, null, null, true, false, false, true);
        self::assertSame(SlideStatus::Freigegeben, $slide->getStatus(), 'only the switch changed, not the content');

        $slide->apply('Neuer Titel', 7, true, null, null, true, false, false, false);
        self::assertSame(SlideStatus::Freigegeben, $slide->getStatus(), 'no review required');

        $slide->apply('Noch ein Titel', 8, true, null, null, true, false, false, true);
        self::assertSame(SlideStatus::ZurPruefung, $slide->getStatus());
    }

    public function testRunsOnlyInsideTheValidPeriodAndWhenActive(): void
    {
        $slide = $this->memberSlide()->approve(null, new \DateTimeImmutable('2026-11-01'));
        $slide->apply('Sommerfest', 7, true, new \DateTimeImmutable('2026-12-01'), new \DateTimeImmutable('2026-12-24'), true, false, false);

        self::assertFalse($slide->isRunning(new \DateTimeImmutable('2026-11-30')));
        self::assertTrue($slide->isRunning(new \DateTimeImmutable('2026-12-10')));
        self::assertTrue($slide->isRunning(new \DateTimeImmutable('2026-12-24')));
        self::assertFalse($slide->isRunning(new \DateTimeImmutable('2026-12-25')));

        $slide->apply('Sommerfest', 7, false, null, null, true, false, false);
        self::assertFalse($slide->isRunning(new \DateTimeImmutable('2026-12-10')));
    }

    public function testExpiredAndPlannedFollowTheTimeFrame(): void
    {
        $slide = $this->memberSlide();
        $slide->apply('Sommerfest', 7, true, new \DateTimeImmutable('2026-12-01'), new \DateTimeImmutable('2026-12-24'), true, false, false);

        self::assertTrue($slide->isPlanned(new \DateTimeImmutable('2026-11-30')));
        self::assertFalse($slide->isExpired(new \DateTimeImmutable('2026-11-30')));
        self::assertFalse($slide->isPlanned(new \DateTimeImmutable('2026-12-10')));
        self::assertTrue($slide->isExpired(new \DateTimeImmutable('2026-12-25')));

        $slide->apply('Sommerfest', 7, true, null, null, true, false, false);
        self::assertFalse($slide->isExpired(new \DateTimeImmutable('2030-01-01')));
    }

    public function testANewEndDateRearmsTheExpiryNotice(): void
    {
        $slide = $this->memberSlide();
        $slide->apply('Sommerfest', 7, true, null, new \DateTimeImmutable('2026-12-24'), true, false, false);
        $slide->markExpiredNotified(new \DateTimeImmutable('2026-12-25'));

        $slide->apply('Sommerfest neu', 7, true, null, new \DateTimeImmutable('2026-12-24'), true, false, false);
        self::assertNotNull($slide->getExpiredNotifiedAt(), 'same end date: nothing to announce again');

        $slide->apply('Sommerfest neu', 7, true, null, new \DateTimeImmutable('2027-01-10'), true, false, false);
        self::assertNull($slide->getExpiredNotifiedAt());
    }

    public function testSlideMonitorKeepsOrder(): void
    {
        $monitor = (new Monitor())->apply('Rathaus', 'rathaus', 5, Ausrichtung::Quer, 1920, 1080, null, true);
        $link = new SlideMonitor($this->memberSlide(), $monitor, 2);

        self::assertSame(2, $link->getPosition());
        self::assertSame($monitor, $link->getMonitor());
        self::assertSame(4, $link->setPosition(4)->getPosition());
    }
}

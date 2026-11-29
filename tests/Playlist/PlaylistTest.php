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

namespace WSC\SuluSchaufenster\Tests\Playlist;

use PHPUnit\Framework\TestCase;
use Sulu\Bundle\ContactBundle\Entity\Account;
use WSC\SuluSchaufenster\Entity\Ausrichtung;
use WSC\SuluSchaufenster\Entity\Mitglied;
use WSC\SuluSchaufenster\Entity\MitgliedStatus;
use WSC\SuluSchaufenster\Entity\Monitor;
use WSC\SuluSchaufenster\Entity\Slide;
use WSC\SuluSchaufenster\Entity\SlideMonitor;
use WSC\SuluSchaufenster\Playlist\Playlist;

final class PlaylistTest extends TestCase
{
    private \DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->now = new \DateTimeImmutable('2026-12-01 12:00');
    }

    public function testSlidesOfOneMemberComeOneAfterTheOther(): void
    {
        $anna = new Mitglied(new Account());
        $bernd = new Mitglied(new Account());
        $monitor = $this->monitor();

        // Places are mixed on purpose: Anna holds places 0 and 2, Bernd 1 and 3
        $links = [
            $this->link($monitor, $bernd, 'B1', 1),
            $this->link($monitor, $anna, 'A1', 0),
            $this->link($monitor, $bernd, 'B2', 3),
            $this->link($monitor, $anna, 'A2', 2),
        ];

        $titles = \array_map(static fn ($item): string => $item->title, Playlist::fromLinks($links, $monitor, $this->now)->items());

        self::assertSame(['A1', 'A2', 'B1', 'B2'], $titles);
    }

    public function testOnlyRunningSlidesOfActiveMembersAreIncluded(): void
    {
        $anna = new Mitglied(new Account());
        $paused = (new Mitglied(new Account()))->setStatus(MitgliedStatus::Pausiert);
        $monitor = $this->monitor();

        $draft = new Slide($anna, 1);
        $draft->apply('Entwurf', 1, true, null, null, true, false, false);
        $expired = $this->approved($anna, 'Abgelaufen')->apply('Abgelaufen', 2, true, null, new \DateTimeImmutable('2026-11-01'), true, false, false);

        $links = [
            $this->link($monitor, $anna, 'Läuft', 0),
            new SlideMonitor($draft, $monitor, 1),
            new SlideMonitor($expired, $monitor, 2),
            $this->link($monitor, $paused, 'Pausiert', 3),
        ];

        $titles = \array_map(static fn ($item): string => $item->title, Playlist::fromLinks($links, $monitor, $this->now)->items());

        self::assertSame(['Läuft'], $titles);
    }

    public function testCommunitySlidesAreOneGroup(): void
    {
        $anna = new Mitglied(new Account());
        $monitor = $this->monitor();

        $links = [
            $this->link($monitor, null, 'Markt', 0),
            $this->link($monitor, $anna, 'A1', 1),
            $this->link($monitor, null, 'Sponsor', 2),
        ];

        $titles = \array_map(static fn ($item): string => $item->title, Playlist::fromLinks($links, $monitor, $this->now)->items());

        self::assertSame(['Markt', 'Sponsor', 'A1'], $titles);
    }

    public function testCycleIsSlidesTimesInterval(): void
    {
        $anna = new Mitglied(new Account());
        $monitor = $this->monitor(5);
        $links = [];
        for ($i = 0; $i < 30; ++$i) {
            $links[] = $this->link($monitor, $anna, 'S' . $i, $i);
        }

        $list = Playlist::fromLinks($links, $monitor, $this->now);

        self::assertSame(150, $list->cycleSeconds());
        self::assertSame(150, $list->reloadAfterSeconds());
    }

    public function testReloadTimeStaysInsideTheLimits(): void
    {
        $anna = new Mitglied(new Account());
        $monitor = $this->monitor(5);

        $empty = Playlist::fromLinks([], $monitor, $this->now);
        self::assertTrue($empty->isEmpty());
        self::assertSame(Playlist::MIN_RELOAD_SECONDS, $empty->reloadAfterSeconds());

        $few = Playlist::fromLinks([$this->link($monitor, $anna, 'A', 0)], $monitor, $this->now);
        self::assertSame(5, $few->cycleSeconds());
        self::assertSame(Playlist::MIN_RELOAD_SECONDS, $few->reloadAfterSeconds());

        $links = [];
        for ($i = 0; $i < 500; ++$i) {
            $links[] = $this->link($monitor, $anna, 'S' . $i, $i);
        }
        $many = Playlist::fromLinks($links, $monitor, $this->now);
        self::assertSame(2500, $many->cycleSeconds());
        self::assertSame(Playlist::MAX_RELOAD_SECONDS, $many->reloadAfterSeconds());
    }

    public function testWorstCaseIsMembersTimesPlacesTimesInterval(): void
    {
        self::assertSame(1000, Playlist::worstCaseCycleSeconds(40, 5, 5));
        self::assertSame(0, Playlist::worstCaseCycleSeconds(0, 5, 5));
    }

    private function monitor(int $interval = 5): Monitor
    {
        return (new Monitor())->apply('Rathaus', 'rathaus', $interval, Ausrichtung::Quer, 1920, 1080, null, true);
    }

    private function approved(?Mitglied $mitglied, string $title): Slide
    {
        return (new Slide($mitglied, 1))
            ->apply($title, 1, true, null, null, true, false, false)
            ->approve(null, $this->now->modify('-1 day'));
    }

    private function link(Monitor $monitor, ?Mitglied $mitglied, string $title, int $position): SlideMonitor
    {
        return new SlideMonitor($this->approved($mitglied, $title), $monitor, $position);
    }
}

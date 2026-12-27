<?php

declare(strict_types=1);

/*
 * This file is part of WSC Sulu ClickLocal Bundle.
 *
 * (c) Christian Säum <Christian.Saeum@Web-SEO-Consulting.eu> - Web-SEO-Consulting.eu
 *
 * This source file is subject to the GNU Affero General Public License v3
 * that is bundled with this source code in the file LICENSE.
 */

namespace WSC\SuluClickLocal\Tests\Service;

use PHPUnit\Framework\TestCase;
use Sulu\Bundle\ContactBundle\Entity\Account;
use Sulu\Bundle\MediaBundle\Media\Manager\MediaManagerInterface;
use WSC\SuluClickLocal\Entity\Ausrichtung;
use WSC\SuluClickLocal\Entity\LogoPosition;
use WSC\SuluClickLocal\Entity\Mitglied;
use WSC\SuluClickLocal\Entity\Monitor;
use WSC\SuluClickLocal\Entity\Slide;
use WSC\SuluClickLocal\Entity\SlideMonitor;
use WSC\SuluClickLocal\Playlist\Playlist;
use WSC\SuluClickLocal\Playlist\PlaylistBuilder;
use WSC\SuluClickLocal\Service\SlideshowLogo;
use WSC\SuluClickLocal\Service\SlideshowPage;

final class SlideshowPageTest extends TestCase
{
    public function testPicturesComeAsScaledJpegInPlaylistOrder(): void
    {
        $monitor = (new Monitor())->apply('Rathaus', 'rathaus', 8, Ausrichtung::Quer, 1920, 1080, null, true);
        $page = $this->page($monitor, [[1, 'Erste'], [2, 'Zweite']], [
            1 => ['wsc_monitor_quer.jpg' => '/u/1.jpg', 'wsc_monitor_hoch.jpg' => '/u/1h.jpg'],
            2 => ['wsc_monitor_quer.jpg' => '/u/2.jpg'],
        ]);

        $data = $page->build($monitor);

        self::assertSame('Rathaus', $data['name']);
        self::assertSame([['id' => 11, 'url' => '/u/1.jpg', 'title' => 'Erste'], ['id' => 12, 'url' => '/u/2.jpg', 'title' => 'Zweite']], $data['slides']);
        self::assertSame(8, $data['intervalSeconds']);
        self::assertSame(Playlist::MIN_RELOAD_SECONDS, $data['reloadAfterSeconds'], '2 × 8 s is shorter than the shortest reload time');
    }

    public function testPortraitMonitorGetsThePortraitFormat(): void
    {
        $monitor = (new Monitor())->apply('Hoch', 'hoch', 5, Ausrichtung::Hoch, 1080, 1920, null, true);
        $page = $this->page($monitor, [[1, 'A']], [1 => ['wsc_monitor_quer.jpg' => '/u/q.jpg', 'wsc_monitor_hoch.jpg' => '/u/h.jpg']]);

        self::assertSame('/u/h.jpg', $page->build($monitor)['slides'][0]['url']);
    }

    public function testPictureWithoutScaledCopyIsLeftOutAndReloadFollowsTheShownSlides(): void
    {
        $monitor = (new Monitor())->apply('Rathaus', 'rathaus', 5, Ausrichtung::Quer, 1920, 1080, null, true);
        $rows = [];
        $urls = [];
        for ($i = 1; $i <= 40; ++$i) {
            $rows[] = [$i, 'S' . $i];
            if ($i > 1) {
                $urls[$i] = ['wsc_monitor_quer.jpg' => '/u/' . $i . '.jpg'];
            }
        }

        $data = $this->page($monitor, $rows, $urls)->build($monitor);

        self::assertCount(39, $data['slides'], 'slide 1 has no copy');
        self::assertSame(195, $data['reloadAfterSeconds'], '39 × 5 s');
    }

    public function testEmptyPlaylistGivesNoSlidesAndAskesAgainSoon(): void
    {
        $monitor = (new Monitor())->apply('Rathaus', 'rathaus', 5, Ausrichtung::Quer, 1920, 1080, null, true);

        $data = $this->page($monitor, [], [])->build($monitor);

        self::assertSame([], $data['slides']);
        self::assertSame(Playlist::MIN_RELOAD_SECONDS, $data['reloadAfterSeconds']);
    }

    public function testTheLogoOfTheInstallationIsPassedOnAndEmptyWithoutOne(): void
    {
        $monitor = (new Monitor())->apply('Rathaus', 'rathaus', 5, Ausrichtung::Quer, 1920, 1080, null, true);

        self::assertSame('/u/logo.png', $this->page($monitor, [], [], '/u/logo.png')->build($monitor)['logoUrl']);
        self::assertSame('', $this->page($monitor, [], [])->build($monitor)['logoUrl']);
    }

    public function testTheLogoPositionOfTheMonitorIsPassedOn(): void
    {
        $monitor = (new Monitor())->apply('Rathaus', 'rathaus', 5, Ausrichtung::Quer, 1920, 1080, null, true);
        self::assertSame('oben_rechts', $this->page($monitor, [], [])->build($monitor)['logoPosition']);

        $monitor->applyLogoPosition(LogoPosition::UntenLinks);
        self::assertSame('unten_links', $this->page($monitor, [], [])->build($monitor)['logoPosition']);
    }

    /**
     * @param list<array{int, string}>                $slides [media id, title]
     * @param array<int, array<string, string>>       $urls
     */
    private function page(Monitor $monitor, array $slides, array $urls, string $logoUrl = ''): SlideshowPage
    {
        $links = [];
        foreach ($slides as $position => [$mediaId, $title]) {
            $slide = (new Slide(new Mitglied(new Account()), $mediaId))
                ->apply($title, $mediaId, true, null, null, true, false, false)
                ->approve(null, new \DateTimeImmutable('2020-01-01'));
            // The database gives the ids: 11, 12, ... in the order of the places
            (new \ReflectionProperty(Slide::class, 'id'))->setValue($slide, 11 + $position);
            $links[] = new SlideMonitor($slide, $monitor, $position);
        }

        $builder = $this->createStub(PlaylistBuilder::class);
        $builder->method('build')->willReturn(Playlist::fromLinks($links, $monitor, new \DateTimeImmutable('2026-12-01')));
        $media = $this->createStub(MediaManagerInterface::class);
        $media->method('getFormatUrls')->willReturn($urls);

        $logo = $this->createStub(SlideshowLogo::class);
        $logo->method('url')->willReturn($logoUrl);

        return new SlideshowPage($builder, $media, $logo, 'de');
    }
}

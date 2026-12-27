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

namespace WSC\SuluClickLocal\Service;

use Sulu\Bundle\MediaBundle\Media\Manager\MediaManagerInterface;
use WSC\SuluClickLocal\Entity\Ausrichtung;
use WSC\SuluClickLocal\Entity\Monitor;
use WSC\SuluClickLocal\Playlist\Playlist;
use WSC\SuluClickLocal\Playlist\PlaylistBuilder;

/**
 * What the slideshow page of a monitor needs: the pictures in the order of the playlist (always the scaled copy
 * made for the screen, never the original), the time per slide and when to load the page again.
 */
class SlideshowPage
{
    public function __construct(
        private readonly PlaylistBuilder $playlistBuilder,
        private readonly MediaManagerInterface $mediaManager,
        private readonly SlideshowLogo $logo,
        private readonly string $locale,
    ) {
    }

    /**
     * @return array{name: string, slides: list<array{id: int|null, url: string, title: string}>, intervalSeconds: int, reloadAfterSeconds: int, logoUrl: string, logoPosition: string}
     */
    public function build(Monitor $monitor, ?\DateTimeImmutable $now = null): array
    {
        $playlist = $this->playlistBuilder->build($monitor, $now);

        // The scaled copy in JPEG: the Raspberry Pi of a monitor decodes it fast, the original (3 to 5 MB) it would not
        $format = (Ausrichtung::Hoch === $monitor->getOrientation() ? 'wsc_monitor_hoch' : 'wsc_monitor_quer') . '.jpg';
        $ids = \array_values(\array_unique(\array_map(static fn ($item): int => $item->mediaId, $playlist->items())));
        $urls = [] === $ids ? [] : $this->mediaManager->getFormatUrls($ids, $this->locale);

        $slides = [];
        foreach ($playlist->items() as $item) {
            $url = $urls[$item->mediaId][$format] ?? null;
            if (\is_string($url) && '' !== $url) {
                $slides[] = ['id' => $item->slideId, 'url' => $url, 'title' => $item->title];
            }
        }

        $interval = $playlist->intervalSeconds();

        return [
            'name' => $monitor->getName(),
            'slides' => $slides,
            'intervalSeconds' => $interval,
            // The run is as long as the slides that can really be shown
            'reloadAfterSeconds' => \min(Playlist::MAX_RELOAD_SECONDS, \max(Playlist::MIN_RELOAD_SECONDS, \count($slides) * $interval)),
            'logoUrl' => $this->logo->url(),
            'logoPosition' => $monitor->getLogoPosition()->value,
        ];
    }
}

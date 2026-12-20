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

namespace WSC\SuluClickLocal\Playlist;

/**
 * One picture in the run of a monitor: only what the slideshow needs.
 */
final readonly class PlaylistItem
{
    public function __construct(
        public ?int $slideId,
        public int $mediaId,
        public string $title,
        public ?int $mitgliedId,
    ) {
    }
}

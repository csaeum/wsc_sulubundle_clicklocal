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

/**
 * The logo of the installation on the monitors (issue #137): the picture the admin chose in the general settings,
 * as the scaled copy made for it. The address stays relative, the monitor loads it from the same host as the page.
 * No logo (nothing chosen, not a picture, copy missing, database error) means an empty string: the show goes on
 * without it, a broken logo must never stop a monitor.
 */
class SlideshowLogo
{
    public const FORMAT = 'wsc_slideshow_logo';

    private const PICTURES = ['image/png', 'image/jpeg', 'image/gif', 'image/webp'];

    private ?string $url = null;

    public function __construct(
        private readonly GeneralSettings $settings,
        private readonly MediaManagerInterface $mediaManager,
        private readonly SlideMediaReader $media,
        private readonly string $locale,
    ) {
    }

    public function url(): string
    {
        return $this->url ??= $this->resolve($this->settings->siteLogoId());
    }

    private function resolve(?int $id): string
    {
        if (null === $id) {
            return '';
        }

        try {
            $info = $this->media->describe($id);
            if (null === $info || !\in_array($info['mime'], self::PICTURES, true)) {
                return '';
            }
            $urls = $this->mediaManager->getFormatUrls([$id], $this->locale)[$id] ?? [];
            $path = $urls[self::FORMAT . '.png'] ?? $urls[self::FORMAT . '.jpg'] ?? '';

            // Only an address on this host (one slash at the start), without characters that could leave an attribute
            return \is_string($path) && 1 === \preg_match('#^/(?!/)[^\s"\'<>\\\\]+$#', $path) ? $path : '';
        } catch (\Throwable) {
            return '';
        }
    }
}

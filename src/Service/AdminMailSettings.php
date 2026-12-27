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
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use WSC\SuluClickLocal\Mail\MailSettings;

/**
 * The mail settings from the admin (table of the general settings). The logo is a picture of the media library: it
 * is turned into a small scaled copy with a full address, because a mail program cannot load a relative path.
 */
class AdminMailSettings implements MailSettings
{
    public const LOGO_FORMAT = 'wsc_mail_logo';

    private const PICTURES = ['image/png', 'image/jpeg', 'image/gif', 'image/webp'];

    private ?string $logoUrl = null;

    public function __construct(
        private readonly GeneralSettings $settings,
        private readonly MediaManagerInterface $mediaManager,
        private readonly SlideMediaReader $media,
        private readonly UrlGeneratorInterface $router,
        private readonly string $locale,
    ) {
    }

    public function texts(): array
    {
        return $this->settings->mailTexts();
    }

    public function brandName(): string
    {
        return $this->settings->mailName() ?? '';
    }

    public function logoUrl(): string
    {
        return $this->logoUrl ??= $this->resolveLogo($this->settings->mailLogoId());
    }

    public function color(): string
    {
        return $this->settings->mailColor() ?? '';
    }

    public function websiteUrl(): string
    {
        return $this->settings->mailWebsite() ?? '';
    }

    private function resolveLogo(?int $id): string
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
            $path = $urls[self::LOGO_FORMAT . '.png'] ?? $urls[self::LOGO_FORMAT . '.jpg'] ?? '';
            if (!\is_string($path) || '' === $path) {
                return '';
            }

            return $this->absolute($path);
        } catch (\Throwable) {
            // The mail is sent without a logo rather than not at all
            return '';
        }
    }

    private function absolute(string $path): string
    {
        if (1 === \preg_match('#^https?://#i', $path)) {
            return $path;
        }
        $parts = \parse_url($this->router->generate('sulu_admin', [], UrlGeneratorInterface::ABSOLUTE_URL));
        if (!\is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
            return '';
        }

        return $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '') . '/' . \ltrim($path, '/');
    }
}

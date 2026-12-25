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

namespace WSC\SuluClickLocal\Mail;

/**
 * The look of the mails of one installation: name, logo, colour and links for header and footer.
 * It knows nothing of members or slides, so it can move into a bundle of its own once a second project needs it.
 */
final class MailBrand
{
    public const DEFAULT_NAME = 'ClickLocal';

    public const DEFAULT_COLOR = '#1a56db';

    public function __construct(
        private readonly string $name,
        private readonly string $logoUrl,
        private readonly string $color,
        private readonly string $websiteUrl,
        private readonly string $privacyUrl,
    ) {
    }

    /**
     * @return array{name: string, logo: string, color: string, website: string, privacy_url: string}
     */
    public function toArray(): array
    {
        return [
            'name' => '' !== \trim($this->name) ? \trim($this->name) : self::DEFAULT_NAME,
            'logo' => $this->httpUrl($this->logoUrl),
            'color' => 1 === \preg_match('/^#[0-9a-fA-F]{6}$/', $this->color) ? $this->color : self::DEFAULT_COLOR,
            'website' => $this->httpUrl($this->websiteUrl),
            'privacy_url' => $this->httpUrl($this->privacyUrl),
        ];
    }

    /**
     * Only full http(s) addresses end up in a link or an image, everything else is left out.
     */
    private function httpUrl(string $url): string
    {
        $url = \trim($url);

        return 1 === \preg_match('#^https?://[^\s"<>]+$#i', $url) ? $url : '';
    }
}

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
        private readonly ?MailSettings $settings = null,
    ) {
    }

    /**
     * @return array{name: string, logo: string, color: string, website: string, privacy_url: string}
     */
    public function toArray(): array
    {
        // What the admin set goes first; a value that cannot be used falls back to the parameter, then to the default
        $name = $this->first([$this->settings?->brandName() ?? '', $this->name], static fn (string $v): bool => '' !== $v);
        $color = $this->first([$this->settings?->color() ?? '', $this->color], static fn (string $v): bool => 1 === \preg_match('/^#[0-9a-fA-F]{6}$/', $v));

        return [
            'name' => '' !== $name ? $name : self::DEFAULT_NAME,
            'logo' => $this->first([$this->settings?->logoUrl() ?? '', $this->logoUrl], fn (string $v): bool => '' !== $this->httpUrl($v)),
            'color' => '' !== $color ? $color : self::DEFAULT_COLOR,
            'website' => $this->httpUrl($this->first([$this->settings?->websiteUrl() ?? '', $this->websiteUrl], fn (string $v): bool => '' !== $this->httpUrl($v))),
            'privacy_url' => $this->httpUrl($this->privacyUrl),
        ];
    }

    /**
     * @param list<string>              $candidates in order of priority
     * @param callable(string): bool    $usable
     */
    private function first(array $candidates, callable $usable): string
    {
        foreach ($candidates as $candidate) {
            $candidate = \trim($candidate);
            if ($usable($candidate)) {
                return $candidate;
            }
        }

        return '';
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

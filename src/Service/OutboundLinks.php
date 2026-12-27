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

use Symfony\Component\HttpFoundation\RequestStack;
use WSC\SuluClickLocal\Mail\MailBrand;

/**
 * Marks the outgoing links of the member pages with the usual utm parameters (issue #138), so a member sees in the own
 * analytics who comes from the ClickLocal page. Only URL parameters, nothing is tracked on this site.
 *
 * The marking is always on. The values come from the general settings, an empty value means the default:
 * source = domain of the installation, medium = "referral", campaign = name of the community as a slug.
 */
class OutboundLinks
{
    public const DEFAULT_MEDIUM = 'referral';

    private const FALLBACK_CAMPAIGN = 'clicklocal';

    public function __construct(
        private readonly GeneralSettings $settings,
        private readonly MailBrand $brand,
        private readonly RequestStack $requests,
    ) {
    }

    /**
     * The URL with the utm parameters added. Anything that is not an http(s) link to another host comes back as it
     * was, and so does every URL when something goes wrong: a link is never worth a broken page.
     */
    public function tag(string $url): string
    {
        try {
            return $this->mark($url);
        } catch (\Throwable) {
            return $url;
        }
    }

    private function mark(string $url): string
    {
        $parts = \parse_url($url);
        if (!\is_array($parts) || !\in_array(\strtolower($parts['scheme'] ?? ''), ['http', 'https'], true) || '' === ($parts['host'] ?? '')) {
            return $url;
        }

        $own = $this->ownHost();
        if (null !== $own && $this->bare((string) $parts['host']) === $own) {
            return $url;
        }

        $split = \explode('#', $url, 2);
        $base = $split[0];
        $fragment = $split[1] ?? null;

        $existing = [];
        foreach (\explode('&', (string) ($parts['query'] ?? '')) as $pair) {
            $existing[] = \urldecode(\explode('=', $pair, 2)[0]);
        }

        $values = $this->values();
        $add = [];
        foreach (['utm_source' => $values['source'], 'utm_medium' => $values['medium'], 'utm_campaign' => $values['campaign']] as $name => $value) {
            // What the link already says stays: no parameter is set twice or overwritten
            if (!\in_array($name, $existing, true) && '' !== $value) {
                $add[] = $name . '=' . \rawurlencode($value);
            }
        }
        if ([] === $add) {
            return $url;
        }

        $separator = !\str_contains($base, '?') ? '?' : (\str_ends_with($base, '?') || \str_ends_with($base, '&') ? '' : '&');

        return $base . $separator . \implode('&', $add) . (null === $fragment ? '' : '#' . $fragment);
    }

    /**
     * @return array{source: string, medium: string, campaign: string}
     */
    private function values(): array
    {
        $own = $this->settings->utmSettings();

        return [
            'source' => $own['source'] ?? $this->ownHost() ?? '',
            'medium' => $own['medium'] ?? self::DEFAULT_MEDIUM,
            'campaign' => $own['campaign'] ?? $this->slug($this->brand->toArray()['name']),
        ];
    }

    private function ownHost(): ?string
    {
        $host = $this->requests->getMainRequest()?->getHost();

        return null === $host || '' === $host ? null : $this->bare($host);
    }

    private function bare(string $host): string
    {
        $host = \strtolower($host);

        return \str_starts_with($host, 'www.') ? \substr($host, 4) : $host;
    }

    /**
     * "Werbegemeinschaft Küps" becomes "werbegemeinschaft-kueps".
     */
    private function slug(string $name): string
    {
        $name = \strtr(\mb_strtolower($name), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);
        $slug = \trim((string) \preg_replace('/[^a-z0-9]+/', '-', $name), '-');

        return '' === $slug ? self::FALLBACK_CAMPAIGN : \substr($slug, 0, 100);
    }
}

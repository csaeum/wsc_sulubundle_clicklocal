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

namespace WSC\SuluSchaufenster\Service;

use Sulu\Route\Domain\Repository\RouteRepositoryInterface;
use Symfony\Component\String\Slugger\AsciiSlugger;

/**
 * The address of a member page: prefix and name, with a counter if it exists already.
 */
class MemberPageUrl
{
    private const MAX_SLUG_TRIES = 200;

    public function __construct(
        private readonly RouteRepositoryInterface $routeRepository,
        private readonly string $webspaceKey,
        private readonly string $urlPrefix,
    ) {
    }

    /**
     * @param string|null $currentUrl the address the page has now: it counts as free, so an unchanged name keeps it
     */
    public function free(string $name, string $locale, ?string $currentUrl = null): string
    {
        $slug = (new AsciiSlugger('de'))->slug($name)->lower()->toString();
        if ('' === $slug) {
            $slug = 'mitglied';
        }

        for ($i = 1; $i <= self::MAX_SLUG_TRIES; ++$i) {
            $url = \rtrim($this->urlPrefix, '/') . '/' . $slug . (1 === $i ? '' : '-' . $i);
            if ($url === $currentUrl || !$this->routeRepository->existBy(['webspace' => $this->webspaceKey, 'locale' => $locale, 'slug' => $url])) {
                return $url;
            }
        }

        throw new \RuntimeException('No free page address found for "' . $name . '".');
    }
}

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

namespace WSC\SuluSchaufenster\Routing;

use Doctrine\DBAL\Exception as DbalException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use WSC\SuluSchaufenster\Entity\Monitor;

/**
 * Finds the monitor a host name belongs to: the first part of the host is the identifier of an active monitor
 * ("rathaus.example.org" is the monitor "rathaus"). Hosts without a sub domain ("example.org", "localhost") are never
 * a monitor.
 *
 * This runs on every request to the root of a host with a sub domain, so the list of active identifiers is kept in
 * the cache for a minute: the normal website pays for one cache read, not for a database query. A new monitor is
 * reachable within a minute. Without the monitor table (migration not run yet) there are no monitors and nothing fails.
 */
class MonitorHostResolver
{
    public const CACHE_KEY = 'wsc_schaufenster_monitor_identifiers';

    public const CACHE_SECONDS = 60;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly CacheInterface $cache,
    ) {
    }

    public function monitor(string $host): ?Monitor
    {
        $labels = \explode('.', \strtolower($host));
        if (\count($labels) < 3 || 1 !== \preg_match('/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/', $labels[0])) {
            return null;
        }
        if (!\in_array($labels[0], $this->identifiers(), true)) {
            return null;
        }

        $monitor = $this->entityManager->getRepository(Monitor::class)->findOneBy(['identifier' => $labels[0]]);

        return $monitor instanceof Monitor && $monitor->isActive() ? $monitor : null;
    }

    /**
     * @return list<string>
     */
    private function identifiers(): array
    {
        /** @var list<string> $identifiers */
        $identifiers = $this->cache->get(self::CACHE_KEY, function (ItemInterface $item): array {
            $item->expiresAfter(self::CACHE_SECONDS);

            try {
                /** @var list<array{identifier: string}> $rows */
                $rows = $this->entityManager->createQueryBuilder()
                    ->select('m.identifier')
                    ->from(Monitor::class, 'm')
                    ->where('m.active = true')
                    ->getQuery()
                    ->getArrayResult();
            } catch (DbalException) {
                return [];
            }

            return \array_map(static fn (array $row): string => $row['identifier'], $rows);
        });

        return $identifiers;
    }
}

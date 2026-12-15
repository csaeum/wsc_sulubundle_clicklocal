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

use WSC\SuluSchaufenster\Playlist\Playlist;

/**
 * Tells from the "last seen" time whether a monitor is online. A monitor loads its page again after one run,
 * at the latest after MAX_RELOAD_SECONDS, so it counts as offline only after that time plus a grace period.
 */
class MonitorStatus
{
    public const GRACE_SECONDS = 300;

    public const ONLINE = 'online';

    public const OFFLINE = 'offline';

    public const NEVER = 'never';

    public const PAUSED = 'paused';

    /**
     * @return array{state: string, offlineSeconds: int|null}
     */
    public function of(?\DateTimeInterface $lastSeen, bool $active, \DateTimeInterface $now): array
    {
        if (!$active) {
            return ['state' => self::PAUSED, 'offlineSeconds' => null];
        }
        if (null === $lastSeen) {
            return ['state' => self::NEVER, 'offlineSeconds' => null];
        }

        $silent = \max(0, $now->getTimestamp() - $lastSeen->getTimestamp());
        $limit = Playlist::MAX_RELOAD_SECONDS + self::GRACE_SECONDS;

        return $silent <= $limit
            ? ['state' => self::ONLINE, 'offlineSeconds' => null]
            : ['state' => self::OFFLINE, 'offlineSeconds' => $silent];
    }

    /**
     * Short duration for the list: minutes below an hour, hours below a day, else days.
     */
    public function duration(int $seconds): string
    {
        return match (true) {
            $seconds < 3600 => \intdiv($seconds, 60) . ' Min.',
            $seconds < 86400 => \intdiv($seconds, 3600) . ' Std.',
            default => \intdiv($seconds, 86400) . ' d',
        };
    }
}

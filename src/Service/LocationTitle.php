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

/**
 * Der Titel des Pins auf der Mitglieder-Karte (Issue #95).
 *
 * Das Sulu-Feld "Standort" speichert im Titel den Text der Adresssuche, zum Beispiel
 * "12, Marktplatz, Küps, Landkreis Kronach, Bayern, 96328, Deutschland". Der Pin soll aber den Namen des
 * Mitglieds zeigen. Ein von Hand gesetzter Titel bleibt erhalten.
 */
final class LocationTitle
{
    /**
     * @param mixed $location the value of the location field
     * @param bool  $force    true: the title is always replaced (a member cannot type a title anyway)
     *
     * @return mixed the location with the new title, or the unchanged value if there is no position
     */
    public static function apply(mixed $location, string $name, ?string $oldName, bool $force = false): mixed
    {
        $name = \trim($name);
        if ('' === $name || !\is_array($location) || !isset($location['lat'], $location['long'])) {
            return $location;
        }

        $title = \trim(\is_string($location['title'] ?? null) ? $location['title'] : '');
        if ($force || '' === $title || $title === $oldName || self::isSearchText($title, $location)) {
            $location['title'] = $name;
        }

        return $location;
    }

    /**
     * The search text is a list with commas that contains the zip code of the position.
     *
     * @param array<mixed> $location
     */
    private static function isSearchText(string $title, array $location): bool
    {
        if (!\str_contains($title, ',')) {
            return false;
        }

        foreach (['code', 'zip'] as $key) {
            $zip = \is_string($location[$key] ?? null) ? \trim($location[$key]) : '';
            if ('' !== $zip && \str_contains($title, $zip)) {
                return true;
            }
        }

        return false;
    }
}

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

namespace WSC\SuluSchaufenster\Admin;

use Sulu\Bundle\AdminBundle\Admin\Navigation\NavigationItem;
use Sulu\Bundle\AdminBundle\Admin\Navigation\NavigationItemCollection;

/**
 * Der Hauptpunkt "ClickLocal" im Admin-Menü, unter dem alle Verwaltungspunkte des Bundles stehen.
 *
 * Jede Admin-Klasse hängt ihren Punkt über {@see self::add()} an. Der Hauptpunkt wird beim ersten Aufruf
 * angelegt, also nur dann, wenn der Benutzer mindestens ein passendes Recht hat. Wer keines hat
 * (zum Beispiel ein Mitglied), sieht ihn nicht.
 */
final class ClickLocalNavigation
{
    public const NAME = 'wsc_schaufenster.clicklocal';

    /**
     * Hängt den Punkt unter "ClickLocal" und legt den Hauptpunkt bei Bedarf an.
     */
    public static function add(NavigationItemCollection $collection, NavigationItem $item): void
    {
        if (!$collection->has(self::NAME)) {
            $parent = new NavigationItem(self::NAME);
            $parent->setPosition(35);
            $parent->setIcon('su-house');
            $collection->add($parent);
        }

        $collection->get(self::NAME)->addChild($item);
    }
}

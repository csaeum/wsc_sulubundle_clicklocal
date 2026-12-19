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

namespace WSC\SuluSchaufenster\Tests\Service;

use PHPUnit\Framework\TestCase;
use WSC\SuluSchaufenster\Service\LocationTitle;

final class LocationTitleTest extends TestCase
{
    private const SEARCH = '12, Marktplatz, Küps, Landkreis Kronach, Bayern, 96328, Deutschland';

    public function testSearchTextBecomesTheName(): void
    {
        $result = LocationTitle::apply(['lat' => 50.2, 'long' => 11.3, 'title' => self::SEARCH, 'code' => '96328'], 'Lichte Kraft', null);

        self::assertSame('Lichte Kraft', $result['title']);
    }

    public function testEmptyTitleBecomesTheName(): void
    {
        $result = LocationTitle::apply(['lat' => 50.2, 'long' => 11.3], 'Lichte Kraft', null);

        self::assertSame('Lichte Kraft', $result['title']);
    }

    public function testRenameFollowsTheOldName(): void
    {
        $result = LocationTitle::apply(['lat' => 50.2, 'long' => 11.3, 'title' => 'Alt'], 'Neu', 'Alt');

        self::assertSame('Neu', $result['title']);
    }

    public function testManualTitleStays(): void
    {
        $result = LocationTitle::apply(['lat' => 50.2, 'long' => 11.3, 'title' => 'Hinterhof, Eingang B', 'code' => '96328'], 'Lichte Kraft', 'Lichte Kraft');

        self::assertSame('Hinterhof, Eingang B', $result['title']);
    }

    public function testForceReplacesAlways(): void
    {
        $result = LocationTitle::apply(['lat' => 50.2, 'long' => 11.3, 'title' => 'Beliebig'], 'Lichte Kraft', null, true);

        self::assertSame('Lichte Kraft', $result['title']);
    }

    public function testWithoutPositionNothingChanges(): void
    {
        self::assertSame(['title' => 'x'], LocationTitle::apply(['title' => 'x'], 'Name', null, true));
        self::assertNull(LocationTitle::apply(null, 'Name', null, true));
    }
}

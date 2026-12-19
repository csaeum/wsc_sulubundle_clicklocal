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

namespace WSC\SuluSchaufenster\Tests\Admin;

use PHPUnit\Framework\TestCase;
use Sulu\Bundle\AdminBundle\Admin\Navigation\NavigationItem;
use Sulu\Bundle\AdminBundle\Admin\Navigation\NavigationItemCollection;
use WSC\SuluSchaufenster\Admin\ClickLocalNavigation;

final class ClickLocalNavigationTest extends TestCase
{
    public function testParentIsCreatedOnceAndCollectsAllChildren(): void
    {
        $collection = new NavigationItemCollection();

        ClickLocalNavigation::add($collection, new NavigationItem('wsc_schaufenster.mitglieder'));
        ClickLocalNavigation::add($collection, new NavigationItem('wsc_schaufenster.monitore'));

        $parent = $collection->get(ClickLocalNavigation::NAME);
        $names = array_map(static fn (NavigationItem $child): string => $child->getName(), $parent->getChildren());

        self::assertSame(['wsc_schaufenster.mitglieder', 'wsc_schaufenster.monitore'], array_values($names));
    }

    public function testNoParentWithoutAnyItem(): void
    {
        $collection = new NavigationItemCollection();

        self::assertFalse($collection->has(ClickLocalNavigation::NAME));
    }
}

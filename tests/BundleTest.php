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

namespace WSC\SuluSchaufenster\Tests;

use PHPUnit\Framework\TestCase;
use WSC\SuluSchaufenster\WSCSuluSchaufensterBundle;

final class BundleTest extends TestCase
{
    public function testBundleHasExpectedNameAndNamespace(): void
    {
        $bundle = new WSCSuluSchaufensterBundle();

        self::assertSame('WSCSuluSchaufensterBundle', $bundle->getName());
        self::assertSame('WSC\\SuluSchaufenster', $bundle->getNamespace());
    }
}

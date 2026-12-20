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

namespace WSC\SuluClickLocal\Tests;

use PHPUnit\Framework\TestCase;
use WSC\SuluClickLocal\WSCSuluClickLocalBundle;

final class BundleTest extends TestCase
{
    public function testBundleHasExpectedNameAndNamespace(): void
    {
        $bundle = new WSCSuluClickLocalBundle();

        self::assertSame('WSCSuluClickLocalBundle', $bundle->getName());
        self::assertSame('WSC\\SuluClickLocal', $bundle->getNamespace());
    }
}

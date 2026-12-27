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

namespace WSC\SuluClickLocal\Tests\Resources;

use PHPUnit\Framework\TestCase;

/**
 * Bank accounts and billing addresses are never shown on the website (issue #134): no Twig file of the bundle may read
 * them. Sulu itself never checks the "public" flag of a bank account, so this is the only protection.
 */
final class NoPublicBillingDataTest extends TestCase
{
    public function testNoTemplateOfTheBundleReadsBankAccountsOrAddressesOfAnAccount(): void
    {
        $found = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(__DIR__ . '/../../src/Resources/views', \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if (!$file instanceof \SplFileInfo || !\str_ends_with($file->getFilename(), '.twig')) {
                continue;
            }
            if (1 === \preg_match('/bankAccounts?|\biban\b|accountAddresses|\.addresses\b/i', (string) \file_get_contents($file->getPathname()))) {
                $found[] = $file->getFilename();
            }
        }

        $this->assertSame([], $found);
    }
}

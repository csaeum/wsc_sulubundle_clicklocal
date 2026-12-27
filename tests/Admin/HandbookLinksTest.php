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

namespace WSC\SuluClickLocal\Tests\Admin;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use WSC\SuluClickLocal\Admin\HandbookLinks;

final class HandbookLinksTest extends TestCase
{
    public function testTheActionCarriesTheAddressOfTheChapter(): void
    {
        $action = (new HandbookLinks('https://doku.example.org/de'))->action(HandbookLinks::SLIDES);

        self::assertNotNull($action);
        self::assertSame('wsc_clicklocal.handbook', $action->getType());
        self::assertSame(['url' => 'https://doku.example.org/de/mitglieder/meine-slides'], $action->getOptions());
    }

    public function testSlashesAndBlanksAroundTheBaseAreIgnored(): void
    {
        $action = (new HandbookLinks(" https://doku.example.org/de/ \n"))->action(HandbookLinks::MEDIA);

        self::assertSame('https://doku.example.org/de/mitglieder/meine-seite#bilder', $action?->getOptions()['url'] ?? null);
    }

    #[DataProvider('noManual')]
    public function testWithoutAUsableBaseThereIsNoButton(string $base): void
    {
        self::assertNull((new HandbookLinks($base))->action(HandbookLinks::PAGE));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function noManual(): iterable
    {
        yield 'empty' => [''];
        yield 'blank' => ['   '];
        yield 'javascript' => ['javascript:alert(1)'];
        yield 'no scheme' => ['doku.example.org/de'];
        yield 'with a quote' => ['https://doku.example.org/"de'];
    }
}

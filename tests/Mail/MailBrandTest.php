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

namespace WSC\SuluClickLocal\Tests\Mail;

use PHPUnit\Framework\TestCase;
use WSC\SuluClickLocal\Mail\MailBrand;

final class MailBrandTest extends TestCase
{
    public function testEmptySettingsGiveTheDefaults(): void
    {
        $brand = (new MailBrand('', '', '', '', ''))->toArray();

        $this->assertSame(MailBrand::DEFAULT_NAME, $brand['name']);
        $this->assertSame(MailBrand::DEFAULT_COLOR, $brand['color']);
        $this->assertSame('', $brand['logo']);
        $this->assertSame('', $brand['website']);
        $this->assertSame('', $brand['privacy_url']);
    }

    public function testValidSettingsAreUsed(): void
    {
        $brand = (new MailBrand(' Werbegemeinschaft Küps ', 'https://example.org/logo.png', '#0a7d3b', 'https://example.org', 'https://example.org/datenschutz'))->toArray();

        $this->assertSame('Werbegemeinschaft Küps', $brand['name']);
        $this->assertSame('https://example.org/logo.png', $brand['logo']);
        $this->assertSame('#0a7d3b', $brand['color']);
        $this->assertSame('https://example.org', $brand['website']);
        $this->assertSame('https://example.org/datenschutz', $brand['privacy_url']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidColors(): iterable
    {
        yield 'name' => ['red'];
        yield 'short' => ['#fff'];
        yield 'injection' => ['#112233;background:url(x)'];
        yield 'twig' => ['{{ 7*7 }}'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('invalidColors')]
    public function testInvalidColorFallsBackToTheDefault(string $color): void
    {
        $this->assertSame(MailBrand::DEFAULT_COLOR, (new MailBrand('X', '', $color, '', ''))->toArray()['color']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidUrls(): iterable
    {
        yield 'javascript' => ['javascript:alert(1)'];
        yield 'relative' => ['/datenschutz'];
        yield 'with quote' => ['https://example.org/"onerror="x'];
        yield 'with space' => ['https://example.org/a b'];
        yield 'data' => ['data:text/html;base64,AAAA'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('invalidUrls')]
    public function testOnlyFullHttpAddressesAreKept(string $url): void
    {
        $brand = (new MailBrand('X', $url, '', $url, $url))->toArray();

        $this->assertSame('', $brand['logo']);
        $this->assertSame('', $brand['website']);
        $this->assertSame('', $brand['privacy_url']);
    }
}

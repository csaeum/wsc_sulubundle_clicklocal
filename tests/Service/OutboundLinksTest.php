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

namespace WSC\SuluClickLocal\Tests\Service;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use WSC\SuluClickLocal\Mail\MailBrand;
use WSC\SuluClickLocal\Service\GeneralSettings;
use WSC\SuluClickLocal\Service\OutboundLinks;

/**
 * The utm parameters on the outgoing links of the member pages (issue #138).
 */
final class OutboundLinksTest extends TestCase
{
    private const DEFAULTS = 'utm_source=einkaufen-kueps.de&utm_medium=referral&utm_campaign=werbegemeinschaft-kueps';

    public function testDefaultsAreTheDomainReferralAndTheNameAsSlug(): void
    {
        self::assertSame('https://mitglied.example.org/?' . self::DEFAULTS, $this->links()->tag('https://mitglied.example.org/'));
    }

    public function testValuesFromTheSettingsWin(): void
    {
        $links = $this->links(['source' => 'kueps', 'medium' => 'link', 'campaign' => 'Herbst_2027']);

        self::assertSame('https://mitglied.example.org/?utm_source=kueps&utm_medium=link&utm_campaign=Herbst_2027', $links->tag('https://mitglied.example.org/'));
    }

    public function testExistingQueryAndFragmentStay(): void
    {
        $links = $this->links();

        self::assertSame('https://mitglied.example.org/shop?a=1&b=2&' . self::DEFAULTS, $links->tag('https://mitglied.example.org/shop?a=1&b=2'));
        self::assertSame('https://mitglied.example.org/shop?' . self::DEFAULTS . '#kontakt', $links->tag('https://mitglied.example.org/shop#kontakt'));
        self::assertSame('https://mitglied.example.org/?a=1&' . self::DEFAULTS . '#x', $links->tag('https://mitglied.example.org/?a=1#x'));
        self::assertSame('https://mitglied.example.org/?' . self::DEFAULTS, $links->tag('https://mitglied.example.org/?'));
    }

    public function testNothingIsSetTwiceOrOverwritten(): void
    {
        $links = $this->links();

        self::assertSame(
            'https://mitglied.example.org/?utm_source=newsletter&utm_medium=referral&utm_campaign=werbegemeinschaft-kueps',
            $links->tag('https://mitglied.example.org/?utm_source=newsletter'),
        );
        $all = 'https://mitglied.example.org/?utm_source=a&utm_medium=b&utm_campaign=c';
        self::assertSame($all, $links->tag($all), 'a link that says it all is left alone');
    }

    #[DataProvider('leftAlone')]
    public function testOnlyLinksToOtherHostsAreMarked(string $url): void
    {
        self::assertSame($url, $this->links()->tag($url));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function leftAlone(): iterable
    {
        yield 'own domain' => ['https://einkaufen-kueps.de/mitglieder/x'];
        yield 'own domain with www' => ['https://www.einkaufen-kueps.de/'];
        yield 'javascript' => ['javascript:alert(1)'];
        yield 'mail' => ['mailto:info@example.org'];
        yield 'phone' => ['tel:+4912345'];
        yield 'relative' => ['/mitglieder/x'];
        yield 'anchor' => ['#kontakt'];
        yield 'no host' => ['https:///x'];
        yield 'empty' => [''];
    }

    public function testAnotherSubdomainOfTheOwnDomainCountsAsOutgoing(): void
    {
        self::assertStringContainsString('utm_source=', $this->links()->tag('https://shop.einkaufen-kueps.de/'));
    }

    public function testWithoutARequestTheSourceIsLeftOutButTheRestIsStillSet(): void
    {
        $links = new OutboundLinks($this->settings([]), new MailBrand('Werbegemeinschaft Küps', '', '#1a56db', '', ''), new RequestStack());

        self::assertSame('https://mitglied.example.org/?utm_medium=referral&utm_campaign=werbegemeinschaft-kueps', $links->tag('https://mitglied.example.org/'));
    }

    public function testASettingsFailureNeverBreaksTheLink(): void
    {
        $settings = $this->createStub(GeneralSettings::class);
        $settings->method('utmSettings')->willThrowException(new \RuntimeException('database down'));
        $links = new OutboundLinks($settings, new MailBrand('X', '', '#1a56db', '', ''), $this->requests());

        self::assertSame('https://mitglied.example.org/', $links->tag('https://mitglied.example.org/'));
    }

    #[DataProvider('slugs')]
    public function testTheCampaignIsTheNameAsSlug(string $name, string $expected): void
    {
        $links = new OutboundLinks($this->settings([]), new MailBrand($name, '', '#1a56db', '', ''), $this->requests());

        self::assertStringContainsString('utm_campaign=' . $expected, $links->tag('https://mitglied.example.org/'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function slugs(): iterable
    {
        yield 'umlauts' => ['Werbegemeinschaft Küps', 'werbegemeinschaft-kueps'];
        yield 'sharp s and signs' => ['Straße & Co. e.V.', 'strasse-co-e-v'];
        yield 'only signs' => ['!!!', 'clicklocal'];
    }

    /**
     * @param array{source?: string, medium?: string, campaign?: string} $values
     */
    private function links(array $values = []): OutboundLinks
    {
        return new OutboundLinks($this->settings($values), new MailBrand('Werbegemeinschaft Küps', '', '#1a56db', '', ''), $this->requests());
    }

    /**
     * @param array{source?: string, medium?: string, campaign?: string} $values
     */
    private function settings(array $values): GeneralSettings
    {
        $settings = $this->createStub(GeneralSettings::class);
        $settings->method('utmSettings')->willReturn([
            'source' => $values['source'] ?? null,
            'medium' => $values['medium'] ?? null,
            'campaign' => $values['campaign'] ?? null,
        ]);

        return $settings;
    }

    private function requests(): RequestStack
    {
        $stack = new RequestStack();
        $stack->push(Request::create('https://www.einkaufen-kueps.de/mitglieder/x'));

        return $stack;
    }
}

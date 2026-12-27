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

namespace WSC\SuluClickLocal\Tests\Dto;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use WSC\SuluClickLocal\Dto\EinstellungenPayload;

/**
 * The utm values of the general settings (issue #138) end up in a URL, so only plain characters are accepted.
 */
final class EinstellungenPayloadUtmTest extends TestCase
{
    public function testEmptyFieldsMeanTheDefault(): void
    {
        $payload = EinstellungenPayload::fromArray([]);

        self::assertNull($payload->utmSource);
        self::assertNull($payload->utmMedium);
        self::assertNull($payload->utmCampaign);
    }

    public function testPlainValuesAreTakenAndTrimmed(): void
    {
        $payload = EinstellungenPayload::fromArray(['utmSource' => ' einkaufen-kueps.de ', 'utmMedium' => 'referral', 'utmCampaign' => 'Werbung_2027~a']);

        self::assertSame('einkaufen-kueps.de', $payload->utmSource);
        self::assertSame('referral', $payload->utmMedium);
        self::assertSame('Werbung_2027~a', $payload->utmCampaign);
    }

    #[DataProvider('invalid')]
    public function testOtherCharactersAreRefused(string $field, string $value): void
    {
        $this->expectException(\InvalidArgumentException::class);
        EinstellungenPayload::fromArray([$field => $value]);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalid(): iterable
    {
        yield 'umlaut' => ['utmCampaign', 'küps'];
        yield 'space' => ['utmCampaign', 'meine kampagne'];
        yield 'ampersand' => ['utmSource', 'a&b=c'];
        yield 'hash' => ['utmMedium', 'a#b'];
        yield 'too long' => ['utmSource', \str_repeat('a', 101)];
    }
}

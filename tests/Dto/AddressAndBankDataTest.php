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
use WSC\SuluClickLocal\Dto\AddressData;
use WSC\SuluClickLocal\Dto\BankAccountData;
use WSC\SuluClickLocal\Dto\Iban;
use WSC\SuluClickLocal\Dto\OrganisationPayload;

final class AddressAndBankDataTest extends TestCase
{
    public function testIbanIsNormalized(): void
    {
        $this->assertSame('DE89370400440532013000', Iban::normalize('de89 3704 0044 0532 0130 00'));
    }

    #[DataProvider('invalidIbans')]
    public function testInvalidIbanIsRejected(string $iban): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Iban::normalize($iban);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidIbans(): iterable
    {
        yield 'wrong check digits' => ['DE89370400440532013001'];
        yield 'too short' => ['DE89'];
        yield 'letters in the number' => ['DE89 3704 0044 0532 01X0 00'];
        yield 'no country' => ['89370400440532013000'];
    }

    public function testBankAccountIsReadFromTheCard(): void
    {
        $data = BankAccountData::fromArray(['id' => 3, 'iban' => 'DE89 3704 0044 0532 0130 00', 'bic' => 'cobadeff xxx', 'bankName' => ' Commerzbank ', 'public' => true]);

        $this->assertSame(3, $data->id);
        $this->assertSame('DE89370400440532013000', $data->iban);
        $this->assertSame('COBADEFFXXX', $data->bic);
        $this->assertSame('Commerzbank', $data->bankName);
    }

    public function testBankAccountNeedsAnIbanAndAValidBic(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        BankAccountData::fromArray(['iban' => '']);
    }

    public function testInvalidBicIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        BankAccountData::fromArray(['iban' => 'DE89370400440532013000', 'bic' => '12']);
    }

    public function testAddressIsReadFromTheCard(): void
    {
        $data = AddressData::fromArray([
            'addressType' => 1, 'street' => 'Hauptstr.', 'number' => '5', 'zip' => '96328', 'city' => 'Küps',
            'countryCode' => 'DE', 'billingAddress' => true, 'primaryAddress' => true, 'latitude' => 50.2, 'longitude' => 11.3,
        ]);

        $this->assertNull($data->id);
        $this->assertSame('Küps', $data->city);
        $this->assertTrue($data->billingAddress);
        $this->assertFalse($data->deliveryAddress);
        $this->assertTrue($data->primaryAddress);
        $this->assertSame(50.2, $data->latitude);
    }

    /**
     * @param array<string, mixed> $card
     */
    #[DataProvider('invalidAddresses')]
    public function testInvalidAddressIsRejected(array $card): void
    {
        $this->expectException(\InvalidArgumentException::class);
        AddressData::fromArray($card);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalidAddresses(): iterable
    {
        yield 'no type' => [['street' => 'x']];
        yield 'unknown country' => [['addressType' => 1, 'countryCode' => 'XX']];
        yield 'too long street' => [['addressType' => 1, 'street' => \str_repeat('a', 151)]];
        yield 'control character' => [['addressType' => 1, 'city' => "Kü\x00ps"]];
        yield 'latitude out of range' => [['addressType' => 1, 'latitude' => 91]];
        yield 'text as boolean' => [['addressType' => 1, 'billingAddress' => 'false']];
        yield 'text as id' => [['addressType' => '1']];
    }

    public function testPayloadWithoutTheKeysLeavesTheCardsAlone(): void
    {
        $payload = OrganisationPayload::fromArray(['name' => 'Muster']);

        $this->assertNull($payload->addresses);
        $this->assertNull($payload->bankAccounts);
    }

    public function testPayloadWithEmptyListsRemovesAll(): void
    {
        $payload = OrganisationPayload::fromArray(['name' => 'Muster', 'addresses' => [], 'bankAccounts' => []]);

        $this->assertSame([], $payload->addresses);
        $this->assertSame([], $payload->bankAccounts);
    }

    public function testPayloadRejectsTooManyAndDoubleEntries(): void
    {
        $card = ['addressType' => 1, 'street' => 'x'];
        try {
            OrganisationPayload::fromArray(['name' => 'Muster', 'addresses' => \array_fill(0, 6, $card)]);
            $this->fail('Six addresses must be rejected');
        } catch (\InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }

        $this->expectException(\InvalidArgumentException::class);
        OrganisationPayload::fromArray(['name' => 'Muster', 'addresses' => [$card + ['id' => 4], $card + ['id' => 4]]]);
    }
}

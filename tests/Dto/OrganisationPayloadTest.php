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
use WSC\SuluClickLocal\Dto\OrganisationPayload;

final class OrganisationPayloadTest extends TestCase
{
    public function testValidPayloadIsTrimmedAndEmptyContactEntriesAreDropped(): void
    {
        $payload = OrganisationPayload::fromArray([
            'name' => '  Bäckerei Muster ',
            'logo' => ['id' => 7],
            'categories' => [3, 3, 4],
            'contactDetails' => [
                'emails' => [['email' => ' info@example.com ', 'emailType' => 1], ['email' => '', 'emailType' => 1]],
                'phones' => [['id' => 5, 'phone' => '09264 / 12-34', 'phoneType' => 2]],
                'websites' => [['website' => 'https://example.com', 'websiteType' => 1]],
            ],
        ]);

        $this->assertSame('Bäckerei Muster', $payload->name);
        $this->assertSame(7, $payload->logoId);
        $this->assertSame([3, 4], $payload->categoryIds);
        $this->assertNotNull($payload->contactDetails);
        $this->assertSame([['email' => 'info@example.com', 'emailType' => 1]], $payload->contactDetails->emails);
        $this->assertSame([['phone' => '09264 / 12-34', 'phoneType' => 2, 'id' => 5]], $payload->contactDetails->phones);
        $this->assertSame([], $payload->contactDetails->faxes);
    }

    public function testOnlyTheNameIsRequiredAndMissingKeysChangeNothing(): void
    {
        $payload = OrganisationPayload::fromArray(['name' => 'Muster']);

        $this->assertNull($payload->logoId);
        $this->assertSame([], $payload->categoryIds);
        $this->assertNull($payload->contactDetails);
        $this->assertNull($payload->addresses);
        $this->assertNull($payload->bankAccounts);
    }

    /**
     * @param array<string, mixed> $data
     */
    #[DataProvider('invalidPayloads')]
    public function testInvalidPayloadIsRejected(array $data): void
    {
        $this->expectException(\InvalidArgumentException::class);

        OrganisationPayload::fromArray($data);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalidPayloads(): iterable
    {
        yield 'no name' => [[]];
        yield 'blank name' => [['name' => '   ']];
        yield 'name too long' => [['name' => \str_repeat('a', 191)]];
        yield 'name as array' => [['name' => ['x']]];
        yield 'control character' => [['name' => "Muster\x00"]];
        yield 'bad email' => [['name' => 'M', 'contactDetails' => ['emails' => [['email' => 'nicht-gueltig', 'emailType' => 1]]]]];
        yield 'bad phone' => [['name' => 'M', 'contactDetails' => ['phones' => [['phone' => '<script>', 'phoneType' => 1]]]]];
        yield 'bad fax' => [['name' => 'M', 'contactDetails' => ['faxes' => [['fax' => 'abc', 'faxType' => 1]]]]];
        yield 'javascript link' => [['name' => 'M', 'contactDetails' => ['websites' => [['website' => 'javascript:alert(1)', 'websiteType' => 1]]]]];
        yield 'link without scheme' => [['name' => 'M', 'contactDetails' => ['websites' => [['website' => 'example.com', 'websiteType' => 1]]]]];
        yield 'entry without type' => [['name' => 'M', 'contactDetails' => ['emails' => [['email' => 'a@example.com']]]]];
        yield 'too many e-mails' => [['name' => 'M', 'contactDetails' => ['emails' => \array_fill(0, 6, ['email' => 'a@example.com', 'emailType' => 1])]]];
        yield 'same id twice' => [['name' => 'M', 'contactDetails' => ['phones' => [['id' => 1, 'phone' => '123', 'phoneType' => 1], ['id' => 1, 'phone' => '456', 'phoneType' => 1]]]]];
        yield 'contact details as text' => [['name' => 'M', 'contactDetails' => 'x']];
        yield 'logo text' => [['name' => 'M', 'logo' => 'abc']];
        yield 'logo zero' => [['name' => 'M', 'logo' => 0]];
        yield 'categories not a list' => [['name' => 'M', 'categories' => 'x']];
        yield 'category text' => [['name' => 'M', 'categories' => ['1']]];
        yield 'too many categories' => [['name' => 'M', 'categories' => \range(1, 11)]];
    }
}

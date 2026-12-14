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

namespace WSC\SuluSchaufenster\Tests\Dto;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use WSC\SuluSchaufenster\Dto\OrganisationPayload;

final class OrganisationPayloadTest extends TestCase
{
    public function testValidPayloadIsTrimmedAndEmptyFieldsBecomeNull(): void
    {
        $payload = OrganisationPayload::fromArray([
            'name' => '  Bäckerei Muster ',
            'email' => 'info@example.com',
            'phone' => '09264 / 12-34',
            'website' => 'https://example.com',
            'street' => '',
            'zip' => '96328',
            'city' => 'Küps',
            'logo' => ['id' => 7],
            'categories' => [3, 3, 4],
        ]);

        self::assertSame('Bäckerei Muster', $payload->name);
        self::assertSame('info@example.com', $payload->email);
        self::assertNull($payload->street);
        self::assertNull($payload->number);
        self::assertSame(7, $payload->logoId);
        self::assertSame([3, 4], $payload->categoryIds);
    }

    public function testOnlyTheNameIsRequired(): void
    {
        $payload = OrganisationPayload::fromArray(['name' => 'Muster']);

        self::assertNull($payload->email);
        self::assertNull($payload->logoId);
        self::assertSame([], $payload->categoryIds);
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
        yield 'bad email' => [['name' => 'M', 'email' => 'nicht-gueltig']];
        yield 'bad phone' => [['name' => 'M', 'phone' => '<script>']];
        yield 'javascript link' => [['name' => 'M', 'website' => 'javascript:alert(1)']];
        yield 'link without scheme' => [['name' => 'M', 'website' => 'example.com']];
        yield 'zip too long' => [['name' => 'M', 'zip' => '12345678901']];
        yield 'logo text' => [['name' => 'M', 'logo' => 'abc']];
        yield 'logo zero' => [['name' => 'M', 'logo' => 0]];
        yield 'categories not a list' => [['name' => 'M', 'categories' => 'x']];
        yield 'category text' => [['name' => 'M', 'categories' => ['1']]];
        yield 'too many categories' => [['name' => 'M', 'categories' => \range(1, 11)]];
    }
}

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
use WSC\SuluSchaufenster\Dto\MitgliedPayload;
use WSC\SuluSchaufenster\Entity\MitgliedStatus;

final class MitgliedPayloadTest extends TestCase
{
    public function testValidPayload(): void
    {
        $payload = MitgliedPayload::fromArray([
            'account' => 7,
            'status' => 'pausiert',
            'maxSlides' => '20',
            'maxSlidesPerMonitor' => null,
            'reviewRequired' => true,
        ], true);

        self::assertSame(7, $payload->accountId);
        self::assertSame(MitgliedStatus::Pausiert, $payload->status);
        self::assertSame(20, $payload->maxSlides);
        self::assertNull($payload->maxSlidesPerMonitor);
        self::assertTrue($payload->reviewRequired);
    }

    public function testAccountMayBeGivenAsObjectAndIsOptionalOnUpdate(): void
    {
        self::assertSame(3, MitgliedPayload::fromArray(['account' => ['id' => 3]], true)->accountId);
        self::assertNull(MitgliedPayload::fromArray([], false)->accountId);
    }

    /**
     * @param array<string, mixed> $data
     */
    #[DataProvider('invalidPayloads')]
    public function testInvalidPayloadIsRejected(array $data, bool $accountRequired): void
    {
        $this->expectException(\InvalidArgumentException::class);

        MitgliedPayload::fromArray($data, $accountRequired);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, bool}>
     */
    public static function invalidPayloads(): iterable
    {
        yield 'missing account on create' => [[], true];
        yield 'account zero' => [['account' => 0], true];
        yield 'account text' => [['account' => 'abc'], true];
        yield 'unknown status' => [['account' => 1, 'status' => 'geloescht'], true];
        yield 'negative quota' => [['account' => 1, 'maxSlides' => -1], true];
        yield 'quota too large' => [['account' => 1, 'maxSlidesPerMonitor' => 100001], true];
        yield 'quota decimal' => [['account' => 1, 'maxSlides' => 1.5], true];
        yield 'review as text' => [['account' => 1, 'reviewRequired' => 'ja'], true];
    }

    public function testContactPersonIsReadFromTheFormData(): void
    {
        $person = MitgliedPayload::person(['contactFirstName' => ' Berta ', 'contactLastName' => 'Blume', 'contactEmail' => 'berta@example.com']);

        self::assertSame('Berta', $person->firstName);
        self::assertSame('Blume', $person->lastName);
        self::assertSame('berta@example.com', $person->email);
    }

    /**
     * @param array<string, mixed> $data
     */
    #[DataProvider('invalidPersons')]
    public function testInvalidContactPersonIsRejected(array $data): void
    {
        $this->expectException(\InvalidArgumentException::class);

        MitgliedPayload::person($data);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalidPersons(): iterable
    {
        yield 'nothing' => [[]];
        yield 'no last name' => [['contactFirstName' => 'Berta', 'contactEmail' => 'berta@example.com']];
        yield 'no e-mail' => [['contactFirstName' => 'Berta', 'contactLastName' => 'Blume']];
        yield 'bad e-mail' => [['contactFirstName' => 'Berta', 'contactLastName' => 'Blume', 'contactEmail' => 'keine-mail']];
        yield 'not text' => [['contactFirstName' => ['x'], 'contactLastName' => 'Blume', 'contactEmail' => 'berta@example.com']];
    }
}

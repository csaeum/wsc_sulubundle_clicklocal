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

use PHPUnit\Framework\TestCase;
use WSC\SuluSchaufenster\Dto\SlidePayload;

final class SlidePayloadTest extends TestCase
{
    /**
     * @return array<string, mixed>
     */
    private function valid(): array
    {
        return ['title' => ' Sommerfest ', 'image' => ['id' => 7], 'monitors' => [2, '3', ['id' => 2]], 'active' => true, 'rightsConfirmed' => true];
    }

    public function testValidInputIsCleaned(): void
    {
        $payload = SlidePayload::fromArray($this->valid());

        self::assertSame('Sommerfest', $payload->title);
        self::assertSame(7, $payload->mediaId);
        self::assertSame([2, 3], $payload->monitorIds, 'ids are numbers and appear once');
        self::assertTrue($payload->rightsConfirmed);
        self::assertFalse($payload->draft);
        self::assertNull($payload->validFrom);
    }

    public function testDatesAreParsedAndEmptyMeansNone(): void
    {
        $payload = SlidePayload::fromArray(['validFrom' => '2026-12-01T10:00:00', 'validTo' => ''] + $this->valid());

        self::assertSame('2026-12-01 10:00', $payload->validFrom?->format('Y-m-d H:i'));
        self::assertNull($payload->validTo);
    }

    public function testDatesAreMovedToTheServerTimeZone(): void
    {
        $payload = SlidePayload::fromArray(['validTo' => '2026-12-24T18:00:00+09:00'] + $this->valid());

        // 18:00 in Tokyo is 10:00 in Berlin: stored and compared is the wall clock of the server
        $validTo = $payload->validTo;
        self::assertNotNull($validTo);
        self::assertSame(\date_default_timezone_get(), $validTo->getTimezone()->getName());
        self::assertSame((new \DateTimeImmutable('2026-12-24T18:00:00+09:00'))->getTimestamp(), $validTo->getTimestamp());
    }

    /**
     * @dataProvider invalid
     *
     * @param array<string, mixed> $override
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('invalid')]
    public function testNonsenseIsRefused(array $override): void
    {
        $this->expectException(\InvalidArgumentException::class);
        SlidePayload::fromArray($override + $this->valid());
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalid(): iterable
    {
        yield 'no title' => [['title' => '  ']];
        yield 'title too long' => [['title' => \str_repeat('a', 151)]];
        yield 'no image' => [['image' => null]];
        yield 'image id text' => [['image' => ['id' => 'abc']]];
        yield 'monitors not a list' => [['monitors' => 'x']];
        yield 'monitor id zero' => [['monitors' => [0]]];
        yield 'bad date' => [['validFrom' => 'gestern']];
    }
}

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

use PHPUnit\Framework\TestCase;
use WSC\SuluClickLocal\Dto\MonitorPayload;
use WSC\SuluClickLocal\Entity\Ausrichtung;
use WSC\SuluClickLocal\Entity\LogoPosition;

final class MonitorPayloadTest extends TestCase
{
    /**
     * @return array<string, mixed>
     */
    private function valid(): array
    {
        return ['name' => ' Rathaus ', 'identifier' => 'Rathaus-1', 'intervalSeconds' => '8', 'orientation' => 'quer', 'width' => 1920, 'height' => 1080, 'maxSlidesPerMember' => '', 'active' => true];
    }

    public function testAcceptsAndNormalisesValidInput(): void
    {
        $payload = MonitorPayload::fromArray($this->valid());

        self::assertSame('Rathaus', $payload->name);
        self::assertSame('rathaus-1', $payload->identifier);
        self::assertSame(8, $payload->intervalSeconds);
        self::assertSame(Ausrichtung::Quer, $payload->orientation);
        self::assertNull($payload->maxSlidesPerMember);
        self::assertTrue($payload->active);
        self::assertSame(LogoPosition::ObenRechts, $payload->logoPosition, 'top right is the default');
    }

    public function testTakesAKnownLogoPosition(): void
    {
        self::assertSame(LogoPosition::UntenMitte, MonitorPayload::fromArray(['logoPosition' => 'unten_mitte'] + $this->valid())->logoPosition);
    }

    public function testQuotaOfZeroIsAValue(): void
    {
        self::assertSame(0, MonitorPayload::fromArray(['maxSlidesPerMember' => 0] + $this->valid())->maxSlidesPerMember);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalid(): iterable
    {
        yield 'no name' => [['name' => '  ']];
        yield 'long name' => [['name' => \str_repeat('a', 101)]];
        yield 'identifier with dot' => [['identifier' => 'a.b']];
        yield 'identifier with slash' => [['identifier' => 'a/b']];
        yield 'identifier with hyphen at the start' => [['identifier' => '-a']];
        yield 'identifier with umlaut' => [['identifier' => 'bücher']];
        yield 'empty identifier' => [['identifier' => '']];
        yield 'reserved identifier' => [['identifier' => 'www']];
        yield 'interval zero' => [['intervalSeconds' => 0]];
        yield 'interval too long' => [['intervalSeconds' => 301]];
        yield 'unknown orientation' => [['orientation' => 'schief']];
        yield 'tiny width' => [['width' => 100]];
        yield 'landscape but taller' => [['orientation' => 'quer', 'width' => 1080, 'height' => 1920]];
        yield 'portrait but wider' => [['orientation' => 'hoch', 'width' => 1920, 'height' => 1080]];
        yield 'negative quota' => [['maxSlidesPerMember' => -1]];
        yield 'unknown logo position' => [['logoPosition' => 'mitte']];
        yield 'active as text' => [['active' => 'ja']];
    }

    /**
     * @param array<string, mixed> $override
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('invalid')]
    public function testRejectsInvalidInput(array $override): void
    {
        $this->expectException(\InvalidArgumentException::class);
        MonitorPayload::fromArray($override + $this->valid());
    }
}

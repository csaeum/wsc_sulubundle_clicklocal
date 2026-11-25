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
use WSC\SuluSchaufenster\Dto\NewMember;

final class NewMemberTest extends TestCase
{
    public function testValidPerson(): void
    {
        $person = new NewMember('Erika', 'Muster', 'erika@example.com');

        self::assertSame('de', $person->locale);
        self::assertSame('erika@example.com', $person->email);
    }

    #[DataProvider('invalidPeople')]
    public function testInvalidPersonIsRejected(string $first, string $last, string $email): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new NewMember($first, $last, $email);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function invalidPeople(): iterable
    {
        yield 'no first name' => ['', 'Muster', 'a@example.com'];
        yield 'blank last name' => ['Erika', '   ', 'a@example.com'];
        yield 'no e-mail' => ['Erika', 'Muster', ''];
        yield 'bad e-mail' => ['Erika', 'Muster', 'keine-mail'];
    }
}

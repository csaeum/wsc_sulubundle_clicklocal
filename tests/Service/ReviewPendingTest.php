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

namespace WSC\SuluSchaufenster\Tests\Service;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use WSC\SuluSchaufenster\Service\ReviewPending;

final class ReviewPendingTest extends TestCase
{
    public function testReturnsTheIdsAsIntegers(): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchAllKeyValue')->willReturn(['3' => '2026-11-30 10:00:00', 7 => '2026-11-29 08:30:00']);

        self::assertSame([3, 7], (new ReviewPending($connection, 'de'))->among([1, 3, 7]));
    }

    public function testChangesCarryTheTimeOfTheLastChange(): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchAllKeyValue')->willReturn(['3' => '2026-11-30 10:00:00']);

        $changes = (new ReviewPending($connection, 'de'))->changes([3]);

        self::assertSame('2026-11-30 10:00', $changes[3]->format('Y-m-d H:i'));
    }

    public function testNoQueryWithoutMembers(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::never())->method('fetchAllKeyValue');

        self::assertSame([], (new ReviewPending($connection, 'de'))->among([]));
    }
}

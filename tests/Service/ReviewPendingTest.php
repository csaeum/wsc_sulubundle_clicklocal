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
        $connection->method('fetchFirstColumn')->willReturn(['3', 7]);

        self::assertSame([3, 7], (new ReviewPending($connection, 'de'))->among([1, 3, 7]));
    }

    public function testNoQueryWithoutMembers(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::never())->method('fetchFirstColumn');

        self::assertSame([], (new ReviewPending($connection, 'de'))->among([]));
    }
}

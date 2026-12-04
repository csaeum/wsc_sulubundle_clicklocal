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
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use WSC\SuluSchaufenster\Service\OpenReviews;
use WSC\SuluSchaufenster\Service\ReviewPending;

final class OpenReviewsTest extends TestCase
{
    public function testPagesCountsTheMembersWithAnOpenDraft(): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchFirstColumn')->willReturn(['1', '2', '3']);
        $pending = $this->createMock(ReviewPending::class);
        $pending->expects(self::once())->method('among')->with([1, 2, 3])->willReturn([2, 3]);

        $reviews = new OpenReviews($this->createStub(EntityManagerInterface::class), $connection, $pending);

        self::assertSame(2, $reviews->pages());
    }

    public function testPagesIsZeroWithoutMembersWhoNeedAReview(): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchFirstColumn')->willReturn([]);
        $pending = $this->createStub(ReviewPending::class);
        $pending->method('among')->willReturn([]);

        $reviews = new OpenReviews($this->createStub(EntityManagerInterface::class), $connection, $pending);

        self::assertSame(0, $reviews->pages());
    }
}

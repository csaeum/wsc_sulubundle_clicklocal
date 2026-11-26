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
use WSC\SuluSchaufenster\Service\EntryRetention;

final class EntryRetentionTest extends TestCase
{
    public function testOnlyEntriesOfMemberFormsOlderThanTheLimitAreDeleted(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())->method('executeStatement')
            ->with(
                self::callback(static fn (string $sql): bool => \str_contains($sql, 'created < ?') && \str_contains($sql, 'formId IN (SELECT form_id FROM wsc_schaufenster_mitglieder')),
                ['2026-08-28 12:00:00'],
            )
            ->willReturn(4);

        self::assertSame(4, (new EntryRetention($connection))->purge(90, new \DateTimeImmutable('2026-11-26 12:00:00')));
    }

    public function testCountDeletesNothing(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::never())->method('executeStatement');
        $connection->expects(self::once())->method('fetchOne')->willReturn('7');

        self::assertSame(7, (new EntryRetention($connection))->count(30, new \DateTimeImmutable('2026-11-26 12:00:00')));
    }

    public function testNoPeriodDeletesNothing(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::never())->method('executeStatement');

        $this->expectException(\InvalidArgumentException::class);
        (new EntryRetention($connection))->purge(0, new \DateTimeImmutable());
    }
}

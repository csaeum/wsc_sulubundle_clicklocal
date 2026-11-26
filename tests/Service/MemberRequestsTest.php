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
use Sulu\Bundle\ContactBundle\Entity\Account;
use WSC\SuluSchaufenster\Entity\Mitglied;
use WSC\SuluSchaufenster\Service\MemberRequests;

final class MemberRequestsTest extends TestCase
{
    public function testMemberWithoutFormSeesNothingAndNoQueryRuns(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::never())->method('fetchAllAssociative');
        $connection->expects(self::never())->method('executeStatement');

        $requests = new MemberRequests($connection);
        $mitglied = new Mitglied(new Account());

        self::assertSame(['items' => [], 'total' => 0], $requests->list($mitglied, 1, 10));
        self::assertFalse($requests->delete($mitglied, 3));
    }

    public function testListMapsTheFieldsAndShortensLongMessages(): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchAllAssociative')->willReturn([
            ['id' => '4', 'created' => '2026-11-26 07:50:40', 'data' => \json_encode(['text' => 'Max', 'email' => 'max@example.org', 'textarea' => \str_repeat('a', 500), 'checkbox' => true])],
            ['id' => '3', 'created' => '2026-11-25 10:00:00', 'data' => 'kaputt'],
        ]);
        $connection->method('fetchOne')->willReturn('2');

        $result = (new MemberRequests($connection))->list((new Mitglied(new Account()))->setFormId(7), 1, 10);

        self::assertSame(2, $result['total']);
        self::assertSame(4, $result['items'][0]['id']);
        self::assertSame('Max', $result['items'][0]['name']);
        self::assertSame('max@example.org', $result['items'][0]['email']);
        self::assertSame(\str_repeat('a', 400) . ' …', $result['items'][0]['message']);
        // a broken entry shows empty fields, nothing fails
        self::assertSame(['name' => '', 'email' => '', 'message' => ''], \array_intersect_key($result['items'][1], ['name' => 1, 'email' => 1, 'message' => 1]));
    }

    public function testQueriesAreBoundToTheFormOfTheMember(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())->method('fetchAllAssociative')
            ->with(self::stringContains('WHERE formId = ?'), [7])->willReturn([]);
        $connection->method('fetchOne')->willReturn(0);
        $connection->expects(self::once())->method('executeStatement')
            ->with('DELETE FROM fo_dynamics WHERE id = ? AND formId = ?', [9, 7], self::anything())->willReturn(0);

        $requests = new MemberRequests($connection);
        $mitglied = (new Mitglied(new Account()))->setFormId(7);
        $requests->list($mitglied, 1, 10);

        // an entry of another member's form: nothing deleted, reported as not found
        self::assertFalse($requests->delete($mitglied, 9));
    }
}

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

namespace WSC\SuluSchaufenster\Service;

use Doctrine\DBAL\Connection;

/**
 * Deletes entries of the member contact forms after a retention period. Only the forms the bundle created for
 * members are touched: entries of forms an admin built by hand are the admin's to manage.
 */
class EntryRetention
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @return int how many entries are older than the given number of days
     */
    public function count(int $days, \DateTimeImmutable $now): int
    {
        return (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM fo_dynamics WHERE created < ? AND formId IN (SELECT form_id FROM wsc_schaufenster_mitglieder WHERE form_id IS NOT NULL)',
            [$this->limit($days, $now)],
        );
    }

    /**
     * @return int how many entries were deleted
     */
    public function purge(int $days, \DateTimeImmutable $now): int
    {
        return (int) $this->connection->executeStatement(
            'DELETE FROM fo_dynamics WHERE created < ? AND formId IN (SELECT form_id FROM wsc_schaufenster_mitglieder WHERE form_id IS NOT NULL)',
            [$this->limit($days, $now)],
        );
    }

    private function limit(int $days, \DateTimeImmutable $now): string
    {
        if ($days < 1) {
            throw new \InvalidArgumentException('Die Löschfrist muss mindestens 1 Tag betragen.');
        }

        return $now->modify('-' . $days . ' days')->format('Y-m-d H:i:s');
    }
}

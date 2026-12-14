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

namespace WSC\SuluSchaufenster\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Creates the monitor table (issue #16).
 */
final class Version20261127230000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'WSC Schaufenster: create the monitor table';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE wsc_schaufenster_monitore (id INT AUTO_INCREMENT NOT NULL, name VARCHAR(100) NOT NULL, identifier VARCHAR(63) NOT NULL, interval_seconds INT NOT NULL, orientation VARCHAR(8) NOT NULL, width INT NOT NULL, height INT NOT NULL, max_slides_per_member INT DEFAULT NULL, active TINYINT(1) NOT NULL, last_seen_at DATETIME DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, UNIQUE INDEX UNIQ_WSC_MONITOR_IDENTIFIER (identifier), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE wsc_schaufenster_monitore');
    }
}

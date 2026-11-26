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
 * Creates the table of the general settings (one row, created on the first save).
 */
final class Version20261126170000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'WSC Schaufenster: create the table of the general settings';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE wsc_schaufenster_einstellungen (id INT NOT NULL, max_slides INT DEFAULT NULL, max_slides_per_monitor INT DEFAULT NULL, entry_retention_days INT DEFAULT NULL, form_min_seconds INT DEFAULT NULL, updated_at DATETIME NOT NULL, PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE wsc_schaufenster_einstellungen');
    }
}

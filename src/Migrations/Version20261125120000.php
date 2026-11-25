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
 * Creates the member table (issue #9).
 */
final class Version20261125120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'WSC Schaufenster: create the member table';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE wsc_schaufenster_mitglieder (id INT AUTO_INCREMENT NOT NULL, account_id INT NOT NULL, page_uuid VARCHAR(36) DEFAULT NULL, form_id INT DEFAULT NULL, role_id INT DEFAULT NULL, status VARCHAR(16) NOT NULL, max_slides INT DEFAULT NULL, max_slides_per_monitor INT DEFAULT NULL, review_required TINYINT(1) NOT NULL, visible_before_pause TINYINT(1) DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, UNIQUE INDEX UNIQ_416DFDC79B6B5FBA (account_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE wsc_schaufenster_mitglieder ADD CONSTRAINT FK_416DFDC79B6B5FBA FOREIGN KEY (account_id) REFERENCES co_accounts (id) ON DELETE RESTRICT');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE wsc_schaufenster_mitglieder');
    }
}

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
 * Log of approvals, rejections and blocks (issue #43). Lines are removed with the member.
 */
final class Version20261130180000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'WSC Schaufenster: create the log table for approvals, rejections and blocks';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE wsc_schaufenster_protokoll (id INT AUTO_INCREMENT NOT NULL, mitglied_id INT DEFAULT NULL, object_type VARCHAR(16) NOT NULL, object_id INT NOT NULL, object_title VARCHAR(150) NOT NULL, action VARCHAR(16) NOT NULL, user_id INT DEFAULT NULL, user_name VARCHAR(180) NOT NULL, reason LONGTEXT DEFAULT NULL, created_at DATETIME NOT NULL, INDEX IDX_WSC_PROTOKOLL_MITGLIED (mitglied_id), INDEX IDX_WSC_PROTOKOLL_CREATED (created_at), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE wsc_schaufenster_protokoll ADD CONSTRAINT FK_WSC_PROTOKOLL_MITGLIED FOREIGN KEY (mitglied_id) REFERENCES wsc_schaufenster_mitglieder (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE wsc_schaufenster_protokoll');
    }
}

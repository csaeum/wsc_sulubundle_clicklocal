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
 * Creates the slide tables (issue #17).
 */
final class Version20261128220000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'WSC Schaufenster: create the slide and slide-monitor tables';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE wsc_schaufenster_slides (id INT AUTO_INCREMENT NOT NULL, mitglied_id INT DEFAULT NULL, media_id INT NOT NULL, title VARCHAR(150) NOT NULL, status VARCHAR(16) NOT NULL, rejection_reason LONGTEXT DEFAULT NULL, reviewed_by INT DEFAULT NULL, reviewed_at DATETIME DEFAULT NULL, active TINYINT(1) NOT NULL, valid_from DATETIME DEFAULT NULL, valid_to DATETIME DEFAULT NULL, rights_confirmed TINYINT(1) NOT NULL, people_shown TINYINT(1) NOT NULL, people_consent TINYINT(1) NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, INDEX IDX_9A82F361B52F825A (mitglied_id), INDEX IDX_WSC_SLIDE_STATUS (status), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE wsc_schaufenster_slide_monitor (id INT AUTO_INCREMENT NOT NULL, slide_id INT NOT NULL, monitor_id INT NOT NULL, position INT NOT NULL, INDEX IDX_E8D02048DD5AFB87 (slide_id), INDEX IDX_E8D020484CE1C902 (monitor_id), UNIQUE INDEX UNIQ_WSC_SLIDE_MONITOR (slide_id, monitor_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE wsc_schaufenster_slides ADD CONSTRAINT FK_9A82F361B52F825A FOREIGN KEY (mitglied_id) REFERENCES wsc_schaufenster_mitglieder (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE wsc_schaufenster_slide_monitor ADD CONSTRAINT FK_E8D02048DD5AFB87 FOREIGN KEY (slide_id) REFERENCES wsc_schaufenster_slides (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE wsc_schaufenster_slide_monitor ADD CONSTRAINT FK_E8D020484CE1C902 FOREIGN KEY (monitor_id) REFERENCES wsc_schaufenster_monitore (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE wsc_schaufenster_slide_monitor');
        $this->addSql('DROP TABLE wsc_schaufenster_slides');
    }
}

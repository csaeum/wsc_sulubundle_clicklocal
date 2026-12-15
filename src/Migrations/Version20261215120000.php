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

final class Version20261215120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'WSC Schaufenster: add the time of the outage notice to monitors';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE wsc_schaufenster_monitore ADD outage_notified_at DATETIME DEFAULT NULL');
        // Monitors that are already offline at this release are not announced afterwards
        $this->addSql('UPDATE wsc_schaufenster_monitore SET outage_notified_at = NOW() WHERE last_seen_at IS NOT NULL AND last_seen_at < DATE_SUB(NOW(), INTERVAL 35 MINUTE)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE wsc_schaufenster_monitore DROP outage_notified_at');
    }
}

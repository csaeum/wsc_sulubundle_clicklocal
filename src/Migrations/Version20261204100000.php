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
 * Time of the notice to the member that a slide has expired (issue #25), so that the notice is sent once.
 */
final class Version20261204100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'WSC Schaufenster: add the time of the expiry notice to slides';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE wsc_schaufenster_slides ADD expired_notified_at DATETIME DEFAULT NULL');
        // Slides that ended before this release are not announced afterwards
        $this->addSql('UPDATE wsc_schaufenster_slides SET expired_notified_at = NOW() WHERE valid_to IS NOT NULL AND valid_to < NOW()');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE wsc_schaufenster_slides DROP expired_notified_at');
    }
}

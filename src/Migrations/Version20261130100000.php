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
 * Time of the member's confirmation of rights and consent on a slide (issue #41).
 */
final class Version20261130100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'WSC Schaufenster: add the time of the rights confirmation to slides';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE wsc_schaufenster_slides ADD terms_confirmed_at DATETIME DEFAULT NULL');
        $this->addSql('UPDATE wsc_schaufenster_slides SET terms_confirmed_at = updated_at WHERE rights_confirmed = 1');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE wsc_schaufenster_slides DROP terms_confirmed_at');
    }
}

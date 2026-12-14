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
 * General switch "review all slides" in the settings (issue #18).
 */
final class Version20261129210000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'WSC Schaufenster: add the general review switch for slides to the settings';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE wsc_schaufenster_einstellungen ADD slide_review_required TINYINT(1) DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE wsc_schaufenster_einstellungen DROP slide_review_required');
    }
}

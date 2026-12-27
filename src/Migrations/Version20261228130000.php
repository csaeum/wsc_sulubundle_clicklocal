<?php

declare(strict_types=1);

/*
 * This file is part of WSC Sulu ClickLocal Bundle.
 *
 * (c) Christian Säum <Christian.Saeum@Web-SEO-Consulting.eu> - Web-SEO-Consulting.eu
 *
 * This source file is subject to the GNU Affero General Public License v3
 * that is bundled with this source code in the file LICENSE.
 */

namespace WSC\SuluClickLocal\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Position of the logo on the screen of a monitor (issue #137). Existing monitors get the top right corner.
 */
final class Version20261228130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'WSC ClickLocal: add the position of the slideshow logo to the monitors';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE wsc_clicklocal_monitore ADD logo_position VARCHAR(16) DEFAULT 'oben_rechts' NOT NULL");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE wsc_clicklocal_monitore DROP logo_position');
    }
}

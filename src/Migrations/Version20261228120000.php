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
 * Logo of the installation for the slideshow of the monitors (issue #137): one picture of the media library, the
 * column may be empty, then the monitors show no logo.
 */
final class Version20261228120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'WSC ClickLocal: add the site logo of the slideshow to the general settings';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE wsc_clicklocal_einstellungen ADD site_logo_id INT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE wsc_clicklocal_einstellungen DROP site_logo_id');
    }
}

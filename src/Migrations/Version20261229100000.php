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
 * Values of the utm parameters on the outgoing links of the member pages (issue #138). Empty values mean the
 * defaults (domain, referral, name of the community).
 */
final class Version20261229100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'WSC ClickLocal: add the utm settings for the outgoing links of the member pages';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE wsc_clicklocal_einstellungen ADD utm_source VARCHAR(100) DEFAULT NULL, ADD utm_medium VARCHAR(100) DEFAULT NULL, ADD utm_campaign VARCHAR(100) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE wsc_clicklocal_einstellungen DROP utm_source, DROP utm_medium, DROP utm_campaign');
    }
}

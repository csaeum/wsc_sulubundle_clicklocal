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
 * Mail texts and brand of the mails (issue #84): the admin can change subject and main text of the mails and set
 * name, logo, colour and website of the header and footer. All columns may be empty, then the defaults apply.
 */
final class Version20261227120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'WSC ClickLocal: add mail texts and mail brand to the general settings';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE wsc_clicklocal_einstellungen ADD mail_texts JSON DEFAULT NULL, ADD mail_name VARCHAR(190) DEFAULT NULL, ADD mail_logo_id INT DEFAULT NULL, ADD mail_color VARCHAR(7) DEFAULT NULL, ADD mail_website VARCHAR(255) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE wsc_clicklocal_einstellungen DROP mail_texts, DROP mail_name, DROP mail_logo_id, DROP mail_color, DROP mail_website');
    }
}

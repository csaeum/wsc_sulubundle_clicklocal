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
 * Benennt alles um, was von "Schaufenster" zu "ClickLocal" wechselt: die sechs Tabellen und die
 * gespeicherten Schlüssel in den Tabellen von Sulu (Rechte, Rollen, Seiten-Templates, Listen-Einstellungen).
 *
 * VOR dem Ausführen muss einmalig der Namespace in doctrine_migration_versions angepasst werden
 * (siehe docs/umbenennung-clicklocal.md), sonst hält Doctrine die alten Migrationen für neu.
 */
final class Version20261220120000 extends AbstractMigration
{
    private const TABLES = [
        'einstellungen',
        'mitglieder',
        'monitore',
        'protokoll',
        'slide_monitor',
        'slides',
    ];

    /**
     * Foreign keys and their indexes, whose names Doctrine derives from the table name:
     * [table, column, referenced table, delete rule, index is unique].
     */
    private const KEYS = [
        ['mitglieder', 'account_id', 'co_accounts', 'RESTRICT', true],
        ['slides', 'mitglied_id', 'mitglieder', 'CASCADE', false],
        ['slide_monitor', 'slide_id', 'slides', 'CASCADE', false],
        ['slide_monitor', 'monitor_id', 'monitore', 'CASCADE', false],
    ];

    public function getDescription(): string
    {
        return 'WSC ClickLocal: rename the tables and the stored keys from schaufenster to clicklocal';
    }

    public function up(Schema $schema): void
    {
        $this->rename('schaufenster', 'clicklocal');
        $this->addSql("UPDATE fo_form_translations SET subject = 'Anfrage über Ihre Seite bei ClickLocal' WHERE subject = 'Anfrage über Ihre Seite im Schaufenster'");
    }

    public function down(Schema $schema): void
    {
        $this->rename('clicklocal', 'schaufenster');
        $this->addSql("UPDATE fo_form_translations SET subject = 'Anfrage über Ihre Seite im Schaufenster' WHERE subject = 'Anfrage über Ihre Seite bei ClickLocal'");
    }

    private function rename(string $from, string $to): void
    {
        foreach (self::TABLES as $table) {
            $this->addSql(\sprintf('RENAME TABLE wsc_%s_%s TO wsc_%s_%s', $from, $table, $to, $table));
        }

        $this->renameKeys($from, $to);

        // Security contexts stored in the permissions of every role
        $this->addSql(\sprintf("UPDATE se_permissions SET context = REPLACE(context, 'wsc.%s.', 'wsc.%s.') WHERE context LIKE 'wsc.%s.%%'", $from, $to, $from));
        // Role keys of the members ("schaufenster_mitglied_<id>")
        $this->addSql(\sprintf("UPDATE se_roles SET role_key = REPLACE(role_key, '%s_mitglied_', '%s_mitglied_') WHERE role_key LIKE '%s\\_mitglied\\_%%'", $from, $to, $from));
        // Page templates stored in every member page and in the overview page
        $this->addSql(\sprintf("UPDATE pa_page_dimension_contents SET templateKey = REPLACE(templateKey, '%s_', '%s_') WHERE templateKey LIKE '%s\\_mitglied%%'", $from, $to, $from));
        // Remembered filters of the admin lists
        $this->addSql(\sprintf("UPDATE se_user_settings SET settingsKey = REPLACE(settingsKey, 'wsc_%s_', 'wsc_%s_') WHERE settingsKey LIKE 'sulu\\_admin.list\\_store.wsc\\_%s\\_%%'", $from, $to, $from));
    }

    /**
     * Doctrine builds the names of the foreign keys and indexes from the table name. They are renamed
     * so that the schema matches the mapping again (otherwise doctrine:schema:validate reports a difference).
     */
    private function renameKeys(string $from, string $to): void
    {
        foreach (self::KEYS as [$table, $column, $target, $onDelete, $unique]) {
            $oldTable = \sprintf('wsc_%s_%s', $from, $table);
            $newTable = \sprintf('wsc_%s_%s', $to, $table);
            $oldHash = self::hash($oldTable, $column);
            $newHash = self::hash($newTable, $column);
            $targetTable = str_starts_with($target, 'co_') ? $target : \sprintf('wsc_%s_%s', $to, $target);
            $indexPrefix = $unique ? 'UNIQ_' : 'IDX_';

            $this->addSql(\sprintf('ALTER TABLE %s DROP FOREIGN KEY FK_%s', $newTable, $oldHash));
            $this->addSql(\sprintf('ALTER TABLE %s RENAME INDEX %s%s TO %s%s', $newTable, $indexPrefix, $oldHash, $indexPrefix, $newHash));
            $this->addSql(\sprintf('ALTER TABLE %s ADD CONSTRAINT FK_%s FOREIGN KEY (%s) REFERENCES %s (id) ON DELETE %s', $newTable, $newHash, $column, $targetTable, $onDelete));
        }
    }

    /**
     * Same formula as Doctrine uses for generated identifiers (hex crc32 of the table, then of the column).
     */
    private static function hash(string $table, string $column): string
    {
        return strtoupper(\dechex(\crc32($table)) . \dechex(\crc32($column)));
    }
}

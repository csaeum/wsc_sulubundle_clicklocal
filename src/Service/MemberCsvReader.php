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

namespace WSC\SuluSchaufenster\Service;

use WSC\SuluSchaufenster\Dto\CsvRecord;

/**
 * Reads the import file: UTF-8 (with or without BOM), semicolon or comma, first line is the header.
 * Columns: name, email, vorname, nachname and optionally branche (several industries separated by "|").
 * Also understood: "Firmenname" (company) together with "Name" (last name), as in the list of the first installation.
 * Problems of the whole file stop here, problems of single lines are found later by the importer.
 */
class MemberCsvReader
{
    public const MAX_ROWS = 2000;

    private const REQUIRED = ['name', 'email', 'vorname', 'nachname'];

    private const ALIASES = [
        'e-mail' => 'email',
        'mail' => 'email',
        'e-mail-adresse' => 'email',
        'organisation' => 'name',
        'firma' => 'name',
        'firmenname' => 'name',
        'branchen' => 'branche',
        'first name' => 'vorname',
        'last name' => 'nachname',
    ];

    /**
     * @return list<CsvRecord>
     *
     * @throws \InvalidArgumentException with a message for the admin user
     */
    public function read(string $path, ?string $delimiter = null): array
    {
        if (!\is_file($path) || !\is_readable($path)) {
            throw new \InvalidArgumentException(\sprintf('Die Datei "%s" gibt es nicht oder sie ist nicht lesbar.', $path));
        }

        $content = (string) \file_get_contents($path);
        if (\str_starts_with($content, "\xEF\xBB\xBF")) {
            $content = \substr($content, 3);
        }
        if (!\mb_check_encoding($content, 'UTF-8')) {
            throw new \InvalidArgumentException('Die Datei ist nicht UTF-8. Bitte in Excel als „CSV UTF-8“ speichern.');
        }

        $lines = \preg_split('/\R/u', $content) ?: [];
        $first = '';
        foreach ($lines as $candidate) {
            if ('' !== \trim($candidate)) {
                $first = $candidate;
                break;
            }
        }
        if ('' === $first) {
            throw new \InvalidArgumentException('Die Datei ist leer.');
        }

        $delimiter ??= \substr_count($first, ';') >= \substr_count($first, ',') ? ';' : ',';
        if (1 !== \strlen($delimiter)) {
            throw new \InvalidArgumentException('Das Trennzeichen muss genau ein Zeichen sein.');
        }

        $header = null;
        $records = [];
        foreach ($lines as $index => $line) {
            if ('' === \trim($line)) {
                continue;
            }

            $cells = \array_map(static fn (?string $cell): string => \trim((string) $cell), \str_getcsv($line, $delimiter, '"', ''));
            if (null === $header) {
                $header = $this->header($cells);

                continue;
            }

            if (\count($records) >= self::MAX_ROWS) {
                throw new \InvalidArgumentException(\sprintf('Zu viele Zeilen: höchstens %d pro Import.', self::MAX_ROWS));
            }

            $fields = [];
            foreach ($header as $position => $column) {
                $fields[$column] = $cells[$position] ?? '';
            }
            // A line with more cells than the header is shown to the admin by the importer, not dropped silently
            if (\count($cells) > \count($header) && '' !== \implode('', \array_slice($cells, \count($header)))) {
                $fields['_extra'] = 'x';
            }
            $records[] = new CsvRecord($index + 1, $fields);
        }

        return $records;
    }

    /**
     * @param list<string> $cells
     *
     * @return list<string>
     */
    private function header(array $cells): array
    {
        $lower = \array_map(static fn (string $cell): string => \mb_strtolower($cell), $cells);

        // With a separate company column ("Firmenname", "Firma", "Organisation") a plain "Name" is the last name
        $companyColumn = [] !== \array_intersect($lower, ['firmenname', 'firma', 'organisation']);

        $header = [];
        foreach ($lower as $name) {
            $header[] = $companyColumn && 'name' === $name ? 'nachname' : (self::ALIASES[$name] ?? $name);
        }

        $missing = \array_diff(self::REQUIRED, $header);
        if ([] !== $missing) {
            throw new \InvalidArgumentException('In der ersten Zeile fehlen die Spalten: '.\implode(', ', $missing).'. Erwartet: name, email, vorname, nachname, optional branche.');
        }
        if (\count($header) !== \count(\array_unique($header))) {
            throw new \InvalidArgumentException('Eine Spalte kommt in der ersten Zeile doppelt vor.');
        }

        return $header;
    }
}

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

namespace WSC\SuluSchaufenster\Dto;

/**
 * One data line of the import file: the line number in the file and the cells by (lower-case) header name.
 */
final readonly class CsvRecord
{
    /**
     * @param array<string, string> $fields
     */
    public function __construct(
        public int $line,
        public array $fields,
    ) {
    }

    public function get(string $column): string
    {
        return $this->fields[$column] ?? '';
    }
}

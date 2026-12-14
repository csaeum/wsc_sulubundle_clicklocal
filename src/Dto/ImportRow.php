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
 * A checked line of the import file, ready to be created.
 */
final readonly class ImportRow
{
    /**
     * @param list<int> $categoryIds
     * @param list<string> $branches the industries as written in the file
     */
    public function __construct(
        public int $line,
        public string $name,
        public NewMember $person,
        public array $categoryIds,
        public array $branches,
    ) {
    }
}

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
 * Result of the dry run: what would be created and which lines are faulty (line number => messages).
 */
final readonly class ImportPlan
{
    /**
     * @param list<ImportRow> $rows
     * @param array<int, list<string>> $errors
     */
    public function __construct(
        public array $rows,
        public array $errors,
    ) {
    }

    public function isClean(): bool
    {
        return [] === $this->errors;
    }
}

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
 * What an import created. A technical error stops the run: everything before stays, everything after is untouched.
 */
final readonly class ImportResult
{
    /**
     * @param list<array{line: int, name: string, email: string, invitationSent: bool}> $created
     * @param array{line: int, message: string}|null $stoppedAt
     */
    public function __construct(
        public array $created,
        public ?array $stoppedAt,
    ) {
    }
}

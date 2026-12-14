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

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

/**
 * Which members have changes in the draft of their page that an admin has not published yet. Nothing is stored:
 * it is the difference between the draft and the live version, so it is right whatever way the page was
 * published (also by an admin in the page tree) and needs no extra column. Rows with a version number are the
 * history of Sulu, only the current ones (version 0) count.
 */
class ReviewPending
{
    public function __construct(
        private readonly Connection $connection,
        private readonly string $locale,
    ) {
    }

    /**
     * Only active members who need a review: a paused member has no live version to compare with.
     *
     * @param list<int> $memberIds
     *
     * @return list<int> the ids of the members with an open draft
     */
    public function among(array $memberIds): array
    {
        return \array_keys($this->changes($memberIds));
    }

    /**
     * Like among(), with the time of the last change of the draft.
     *
     * @param list<int> $memberIds
     *
     * @return array<int, \DateTimeImmutable> member id => last change of the draft
     */
    public function changes(array $memberIds): array
    {
        if ([] === $memberIds) {
            return [];
        }

        $rows = $this->connection->fetchAllKeyValue(
            'SELECT m.id, d.changed FROM wsc_schaufenster_mitglieder m'
            . ' JOIN pa_page_dimension_contents d ON d.pageUuid = m.page_uuid COLLATE utf8mb4_unicode_ci AND d.stage = \'draft\' AND d.locale = ? AND d.version = 0'
            . ' LEFT JOIN pa_page_dimension_contents l ON l.pageUuid = m.page_uuid COLLATE utf8mb4_unicode_ci AND l.stage = \'live\' AND l.locale = ? AND l.version = 0'
            . ' WHERE m.id IN (?) AND m.status = \'aktiv\' AND m.review_required = 1'
            . ' AND (l.id IS NULL OR NOT (d.title <=> l.title) OR NOT (d.templateData <=> l.templateData))',
            [$this->locale, $this->locale, $memberIds],
            [ParameterType::STRING, ParameterType::STRING, ArrayParameterType::INTEGER],
        );

        $changes = [];
        foreach ($rows as $id => $changed) {
            $changes[(int) $id] = new \DateTimeImmutable((string) $changed);
        }

        return $changes;
    }
}

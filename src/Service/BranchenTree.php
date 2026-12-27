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

namespace WSC\SuluClickLocal\Service;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

/**
 * The tree of industries: every category below the root key (default "branchen"). Members may only choose the lowest
 * level (a category without children), the groups above only sort the tree in the admin (issue #96, #135).
 */
class BranchenTree
{
    public function __construct(
        private readonly Connection $connection,
        private readonly string $categoryRootKey,
    ) {
    }

    /**
     * @return list<int> every category below the root, groups and lowest level
     */
    public function industryIds(): array
    {
        return \array_map('intval', $this->connection->fetchFirstColumn(
            'SELECT c.id FROM ca_categories c JOIN ca_categories r ON r.category_key = ? WHERE c.lft > r.lft AND c.rgt < r.rgt',
            [$this->categoryRootKey],
        ));
    }

    /**
     * @param list<int> $ids
     *
     * @return list<int> those of the ids that are categories of the lowest level below the root
     */
    public function leafIdsAmong(array $ids): array
    {
        if ([] === $ids) {
            return [];
        }

        return \array_map('intval', $this->connection->fetchFirstColumn(
            'SELECT c.id FROM ca_categories c JOIN ca_categories r ON r.category_key = ?'
            . ' WHERE c.lft > r.lft AND c.rgt < r.rgt AND c.rgt = c.lft + 1 AND c.id IN (?)',
            [$this->categoryRootKey, $ids],
            [ParameterType::STRING, ArrayParameterType::INTEGER],
        ));
    }
}

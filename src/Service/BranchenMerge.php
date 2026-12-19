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

/**
 * Carries the industries (categories below the root "branchen") of the organisation over to the excerpt of the
 * member page. Categories of the page that are not industries stay as they are.
 */
final class BranchenMerge
{
    /**
     * @param list<int> $pageCategoryIds the categories now on the page
     * @param list<int> $industryIds     every category below the industries root
     * @param list<int> $wantedIndustryIds the industries of the organisation
     *
     * @return list<int>
     */
    public static function merge(array $pageCategoryIds, array $industryIds, array $wantedIndustryIds): array
    {
        $kept = \array_filter($pageCategoryIds, static fn (int $id): bool => !\in_array($id, $industryIds, true));
        // Only industries may come from the organisation, anything else in the list is ignored
        $wanted = \array_filter($wantedIndustryIds, static fn (int $id): bool => \in_array($id, $industryIds, true));

        return \array_values(\array_unique([...$kept, ...$wanted]));
    }
}

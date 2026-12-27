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

    /**
     * Reads category ids from the form data of a page: a list of ids or of objects with an "id".
     *
     * @return list<int>
     */
    public static function idsFrom(mixed $value): array
    {
        $ids = [];
        foreach (\is_array($value) ? $value : [] as $item) {
            $id = \is_array($item) ? ($item['id'] ?? null) : $item;
            if (\is_int($id) || (\is_string($id) && \ctype_digit($id))) {
                $ids[] = (int) $id;
            }
        }

        return $ids;
    }
}

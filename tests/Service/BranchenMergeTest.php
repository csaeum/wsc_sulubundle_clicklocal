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

namespace WSC\SuluSchaufenster\Tests\Service;

use PHPUnit\Framework\TestCase;
use WSC\SuluSchaufenster\Service\BranchenMerge;

final class BranchenMergeTest extends TestCase
{
    public function testIndustriesOfTheOrganisationReplaceThoseOnThePage(): void
    {
        // 7 and 8 are industries, 99 is some other category of the page
        $this->assertSame([99, 9], BranchenMerge::merge([99, 7], [7, 8, 9], [9]));
    }

    public function testOtherCategoriesOfThePageStay(): void
    {
        $this->assertSame([99, 100], BranchenMerge::merge([99, 100, 7], [7, 8], []));
    }

    public function testRemovingAllIndustriesEmptiesThem(): void
    {
        $this->assertSame([], BranchenMerge::merge([7, 8], [7, 8], []));
    }

    public function testIdsOutsideTheIndustriesAreNotTakenFromTheOrganisation(): void
    {
        $this->assertSame([], BranchenMerge::merge([], [7], [55]));
    }

    public function testNoDuplicates(): void
    {
        $this->assertSame([7], BranchenMerge::merge([7], [7], [7, 7]));
    }
}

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

namespace WSC\SuluClickLocal\Tests\Command;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Sulu\Bundle\CategoryBundle\Entity\Category;
use Sulu\Bundle\ContactBundle\Entity\Account;
use Symfony\Component\Console\Tester\CommandTester;
use WSC\SuluClickLocal\Command\BranchenAbgleichenCommand;
use WSC\SuluClickLocal\Entity\Mitglied;
use WSC\SuluClickLocal\Service\BranchenTree;
use WSC\SuluClickLocal\Service\MemberPageTitleSync;

final class BranchenAbgleichenCommandTest extends TestCase
{
    public function testDryRunShowsTheDifferenceAndChangesNothing(): void
    {
        $sync = $this->createMock(MemberPageTitleSync::class);
        $sync->method('pageIndustryIds')->willReturn([3]);
        $sync->expects($this->never())->method('sync');

        $tester = $this->tester([$this->member([5])], $sync, [5]);
        $tester->execute([]);

        $this->assertStringContainsString('1 Seite(n) weichen ab', $tester->getDisplay());
        $this->assertStringContainsString('Seite 3, Organisation 5', $tester->getDisplay());
    }

    public function testApplySyncsOnlyThePagesThatDiffer(): void
    {
        $same = $this->member([5]);
        $different = $this->member([6]);
        $sync = $this->createMock(MemberPageTitleSync::class);
        $sync->method('pageIndustryIds')->willReturnOnConsecutiveCalls([5], []);
        $sync->expects($this->once())->method('sync')->with($different);

        $tester = $this->tester([$same, $different], $sync, [5, 6]);
        $tester->execute(['--apply' => true]);

        $this->assertStringContainsString('1 Seite(n) wurden angeglichen, 0 Fehler', $tester->getDisplay());
    }

    public function testGroupInTheOrganisationIsReportedAndLeftAlone(): void
    {
        $sync = $this->createMock(MemberPageTitleSync::class);
        $sync->expects($this->never())->method('sync');

        // 9 is no leaf: the lookup returns only 5
        $tester = $this->tester([$this->member([5, 9])], $sync, [5]);
        $tester->execute(['--apply' => true]);

        $this->assertStringContainsString('Gruppe als Branche', $tester->getDisplay());
        $this->assertStringContainsString('0 Seite(n) wurden angeglichen', $tester->getDisplay());
    }

    public function testMemberWithoutPageIsSkipped(): void
    {
        $sync = $this->createMock(MemberPageTitleSync::class);
        $sync->method('pageIndustryIds')->willReturn(null);
        $sync->expects($this->never())->method('sync');

        $tester = $this->tester([$this->member([5])], $sync, [5]);
        $tester->execute(['--apply' => true]);

        $this->assertStringContainsString('0 Seite(n) wurden angeglichen', $tester->getDisplay());
    }

    /**
     * @param list<Mitglied> $members
     * @param list<int>      $leafIds
     */
    private function tester(array $members, MemberPageTitleSync $sync, array $leafIds): CommandTester
    {
        $repository = $this->createStub(EntityRepository::class);
        $repository->method('findAll')->willReturn($members);
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getRepository')->willReturn($repository);
        $tree = $this->createStub(BranchenTree::class);
        $tree->method('leafIdsAmong')->willReturn($leafIds);

        return new CommandTester(new BranchenAbgleichenCommand($entityManager, $sync, $tree));
    }

    /**
     * @param list<int> $categoryIds
     */
    private function member(array $categoryIds): Mitglied
    {
        $categories = [];
        foreach ($categoryIds as $id) {
            $category = $this->createStub(Category::class);
            $category->method('getId')->willReturn($id);
            $categories[] = $category;
        }
        $account = $this->createStub(Account::class);
        $account->method('getName')->willReturn('Blumen Meier');
        $account->method('getCategories')->willReturn(new ArrayCollection($categories));

        return new Mitglied($account);
    }
}

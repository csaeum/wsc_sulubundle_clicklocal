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

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Sulu\Bundle\ContactBundle\Entity\Account;
use Symfony\Component\Console\Tester\CommandTester;
use WSC\SuluClickLocal\Command\OrganisationAbgleichenCommand;
use WSC\SuluClickLocal\Entity\Mitglied;
use WSC\SuluClickLocal\Service\MemberPageTitleSync;
use WSC\SuluClickLocal\Service\OrganisationProfile;

final class OrganisationAbgleichenCommandTest extends TestCase
{
    public function testDryRunShowsWhatWouldBeTakenOverAndChangesNothing(): void
    {
        $sync = $this->createMock(MemberPageTitleSync::class);
        $sync->method('pageValues')->willReturn(['logo' => ['id' => 4], 'phone' => '09264 1']);
        $sync->method('pageFields')->willReturn(['logo' => null, 'phone' => null]);
        $sync->expects($this->never())->method('sync');
        $profile = $this->createMock(OrganisationProfile::class);
        $profile->expects($this->once())->method('adoptMissing')->with($this->anything(), $this->anything(), false)->willReturn(['Logo', 'Telefon']);

        $tester = $this->tester([new Mitglied($this->account())], $sync, $profile, 0);
        $tester->execute([]);

        $this->assertStringContainsString('aus der Seite in die Organisation: Logo, Telefon', $tester->getDisplay());
        $this->assertStringContainsString('1 Mitglied(er) weichen ab', $tester->getDisplay());
    }

    public function testApplyTakesOverFlushesAndSyncsThePage(): void
    {
        $member = new Mitglied($this->account());
        $sync = $this->createMock(MemberPageTitleSync::class);
        $sync->method('pageValues')->willReturn(['logo' => ['id' => 4]]);
        $sync->method('pageFields')->willReturn(['logo' => ['id' => 4]]);
        $sync->expects($this->once())->method('sync')->with($member);
        $profile = $this->createMock(OrganisationProfile::class);
        $profile->method('adoptMissing')->with($this->anything(), $this->anything(), true)->willReturn(['Logo']);

        $tester = $this->tester([$member], $sync, $profile, 1);
        $tester->execute(['--apply' => true]);

        $this->assertStringContainsString('1 Mitglied(er) wurden angeglichen, 0 Fehler', $tester->getDisplay());
    }

    public function testMemberWhoseValuesAreAlreadyEqualIsLeftAlone(): void
    {
        $sync = $this->createMock(MemberPageTitleSync::class);
        $sync->method('pageValues')->willReturn(['phone' => ' 123 ', 'street' => '']);
        $sync->method('pageFields')->willReturn(['phone' => '123', 'street' => null]);
        $sync->expects($this->never())->method('sync');
        $profile = $this->createStub(OrganisationProfile::class);
        $profile->method('adoptMissing')->willReturn([]);

        $tester = $this->tester([new Mitglied($this->account())], $sync, $profile, 0);
        $tester->execute(['--apply' => true]);

        $this->assertStringContainsString('0 Mitglied(er) wurden angeglichen', $tester->getDisplay());
    }

    public function testMemberWithoutPageIsSkipped(): void
    {
        $sync = $this->createMock(MemberPageTitleSync::class);
        $sync->method('pageValues')->willReturn(null);
        $sync->expects($this->never())->method('sync');
        $profile = $this->createMock(OrganisationProfile::class);
        $profile->expects($this->never())->method('adoptMissing');

        $tester = $this->tester([new Mitglied($this->account())], $sync, $profile, 0);
        $tester->execute(['--apply' => true]);

        $this->assertStringContainsString('0 Mitglied(er) wurden angeglichen', $tester->getDisplay());
    }

    private function account(): Account
    {
        $account = $this->createStub(Account::class);
        $account->method('getName')->willReturn('Blumen Meier');

        return $account;
    }

    /**
     * @param list<Mitglied> $members
     */
    private function tester(array $members, MemberPageTitleSync $sync, OrganisationProfile $profile, int $flushes): CommandTester
    {
        $repository = $this->createStub(EntityRepository::class);
        $repository->method('findAll')->willReturn($members);
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('getRepository')->willReturn($repository);
        $entityManager->expects($this->exactly($flushes))->method('flush');

        return new CommandTester(new OrganisationAbgleichenCommand($entityManager, $sync, $profile));
    }
}

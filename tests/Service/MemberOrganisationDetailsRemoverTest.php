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

namespace WSC\SuluClickLocal\Tests\Service;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Sulu\Bundle\ContactBundle\Entity\Account;
use Sulu\Bundle\ContactBundle\Entity\AccountAddress;
use Sulu\Bundle\ContactBundle\Entity\Address;
use Sulu\Bundle\ContactBundle\Entity\BankAccount;
use WSC\SuluClickLocal\Entity\Mitglied;
use WSC\SuluClickLocal\Service\MemberOrganisationDetailsRemover;

final class MemberOrganisationDetailsRemoverTest extends TestCase
{
    public function testNothingToDescribeWithoutAddressesAndAccounts(): void
    {
        $remover = new MemberOrganisationDetailsRemover($this->createStub(EntityManagerInterface::class));

        $this->assertSame([], $remover->describe(new Mitglied(new Account())));
    }

    public function testDescribesAndRemovesAddressesAndBankAccounts(): void
    {
        $account = new Account();
        $address = new Address();
        $accountAddress = new AccountAddress();
        $accountAddress->setAddress($address);
        $accountAddress->setAccount($account);
        $accountAddress->setMain(true);
        $account->addAccountAddress($accountAddress);
        $bank = new BankAccount();
        $account->addBankAccount($bank);
        $mitglied = new Mitglied($account);

        $removed = [];
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('remove')->willReturnCallback(static function (object $entity) use (&$removed): void {
            $removed[] = $entity;
        });
        $entityManager->expects($this->once())->method('flush');
        $remover = new MemberOrganisationDetailsRemover($entityManager);

        $this->assertSame(['1 Adresse der Organisation', '1 Bankverbindung'], $remover->describe($mitglied));

        $remover->remove($mitglied);

        $this->assertContains($address, $removed);
        $this->assertContains($accountAddress, $removed);
        $this->assertContains($bank, $removed);
        $this->assertCount(0, $account->getAccountAddresses());
        $this->assertCount(0, $account->getBankAccounts());
    }
}

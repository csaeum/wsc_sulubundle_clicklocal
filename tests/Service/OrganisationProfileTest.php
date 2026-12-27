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
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Sulu\Bundle\ContactBundle\Contact\AccountManager;
use Sulu\Bundle\ContactBundle\Entity\Account;
use Sulu\Bundle\ContactBundle\Entity\AccountAddress;
use Sulu\Bundle\ContactBundle\Entity\Address;
use Sulu\Bundle\ContactBundle\Entity\AddressType;
use Sulu\Bundle\ContactBundle\Entity\BankAccount;
use Sulu\Component\Rest\Exception\EntityIdAlreadySetException;
use WSC\SuluClickLocal\Dto\AddressData;
use WSC\SuluClickLocal\Dto\BankAccountData;
use WSC\SuluClickLocal\Dto\ContactDetailsData;
use WSC\SuluClickLocal\Dto\OrganisationPayload;
use WSC\SuluClickLocal\Service\BranchenTree;
use WSC\SuluClickLocal\Service\MemberCollectionResolver;
use WSC\SuluClickLocal\Service\OrganisationProfile;

final class OrganisationProfileTest extends TestCase
{
    /** @var list<object> */
    private array $removed = [];

    protected function setUp(): void
    {
        $this->removed = [];
    }

    public function testExactlyOneAddressIsMainTheMarkedOne(): void
    {
        $account = new Account();

        $this->profile()->apply($account, $this->payload([$this->card(['street' => 'A']), $this->card(['street' => 'B', 'primaryAddress' => true]), $this->card(['street' => 'C', 'primaryAddress' => true])]), null);

        $entries = \iterator_to_array($account->getAccountAddresses(), false);
        $this->assertCount(3, $entries);
        $this->assertSame([false, true, false], \array_map(static fn (AccountAddress $a): bool => $a->getMain(), $entries));
        $this->assertSame('B', $this->profile()->mainAddress($account)?->getStreet());
    }

    public function testWithoutMarkTheFirstAddressIsMain(): void
    {
        $account = new Account();

        $this->profile()->apply($account, $this->payload([$this->card(['street' => 'A']), $this->card(['street' => 'B'])]), null);

        $this->assertSame('A', $this->profile()->mainAddress($account)?->getStreet());
    }

    public function testCardWithAnIdOfAnotherOrganisationIsRejected(): void
    {
        $account = new Account();
        $this->addAddress($account, 11, false, 'Rechnungsweg');

        $this->expectException(\InvalidArgumentException::class);
        $this->profile()->apply($account, $this->payload([$this->card(['id' => 99])]), null);
    }

    public function testMissingCardsAreRemovedWithTheirAddress(): void
    {
        $account = new Account();
        $address = $this->addAddress($account, 11, true, 'Marktplatz');

        $this->profile()->apply($account, $this->payload([]), null);

        $this->assertCount(0, $account->getAccountAddresses());
        $this->assertContains($address, $this->removed);
    }

    public function testKeptCardIsUpdated(): void
    {
        $account = new Account();
        $address = $this->addAddress($account, 11, true, 'Marktplatz');

        $this->profile()->apply($account, $this->payload([$this->card(['id' => 11, 'street' => 'Neu', 'primaryAddress' => true])]), null);

        $this->assertSame('Neu', $address->getStreet());
        $this->assertNotContains($address, $this->removed);
    }

    public function testNullLeavesEverythingAlone(): void
    {
        $account = new Account();
        $this->addAddress($account, 11, true, 'Marktplatz');
        $bank = new BankAccount();
        $bank->setIban('DE89370400440532013000');
        $this->setId($bank, 5);
        $account->addBankAccount($bank);

        $this->profile()->apply($account, new OrganisationPayload('Muster', null, []), null);

        $this->assertCount(1, $account->getAccountAddresses());
        $this->assertCount(1, $account->getBankAccounts());
        $this->assertSame([], $this->removed);
    }

    public function testBankAccountIsCreatedNotPublicAndRemovedForGood(): void
    {
        $account = new Account();
        $old = new BankAccount();
        $old->setIban('DE02120300000000202051');
        $this->setId($old, 5);
        $account->addBankAccount($old);

        $payload = new OrganisationPayload('Muster', null, [], null, null, [BankAccountData::fromArray(['iban' => 'DE89370400440532013000', 'public' => true])]);
        $this->profile()->apply($account, $payload, null);

        $accounts = \iterator_to_array($account->getBankAccounts(), false);
        $this->assertCount(1, $accounts);
        $this->assertSame('DE89370400440532013000', $accounts[0]->getIban());
        $this->assertFalse($accounts[0]->getPublic());
        $this->assertContains($old, $this->removed);
    }

    public function testBankAccountWithAForeignIdIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $payload = new OrganisationPayload('Muster', null, [], null, null, [BankAccountData::fromArray(['id' => 77, 'iban' => 'DE89370400440532013000'])]);
        $this->profile()->apply(new Account(), $payload, null);
    }

    public function testContactDetailsGoThroughSulusAccountManager(): void
    {
        $manager = $this->createMock(AccountManager::class);
        $manager->expects($this->once())->method('processEmails')->with($this->isInstanceOf(Account::class), [['email' => 'a@example.com', 'emailType' => 1]]);
        $manager->expects($this->once())->method('processPhones');
        $manager->expects($this->once())->method('processFaxes');
        $manager->expects($this->once())->method('processUrls');
        $manager->expects($this->once())->method('processSocialMediaProfiles');

        $details = ContactDetailsData::fromArray(['emails' => [['email' => 'a@example.com', 'emailType' => 1]]]);
        $this->profile($manager)->apply(new Account(), new OrganisationPayload('Muster', null, [], $details), null);
    }

    public function testForeignContactIdBecomesAMessageForTheMember(): void
    {
        $manager = $this->createStub(AccountManager::class);
        $manager->method('processEmails')->willThrowException(new EntityIdAlreadySetException('Email', 9));

        $this->expectException(\InvalidArgumentException::class);
        $details = ContactDetailsData::fromArray(['emails' => [['id' => 9, 'email' => 'a@example.com', 'emailType' => 1]]]);
        $this->profile($manager)->apply(new Account(), new OrganisationPayload('Muster', null, [], $details), null);
    }

    public function testReadShowsAllAddressesWithTheMainFlag(): void
    {
        $account = new Account();
        $account->setName('Muster');
        $this->addAddress($account, 10, true, 'Marktplatz');
        $this->addAddress($account, 11, false, 'Rechnungsweg');

        $data = $this->profile()->read($account);

        $this->assertCount(2, $data['addresses']);
        $this->assertTrue($data['addresses'][0]['primaryAddress']);
        $this->assertFalse($data['addresses'][1]['primaryAddress']);
        $this->assertSame(1, $data['addresses'][0]['addressType']);
        $this->assertSame([], $data['bankAccounts']);
        $this->assertSame(['emails' => [], 'phones' => [], 'faxes' => [], 'websites' => [], 'socialMedia' => []], $data['contactDetails']);
    }

    private function profile(?AccountManager $manager = null): OrganisationProfile
    {
        $type = new AddressType();
        $this->setId($type, 1);
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('find')->willReturn($type);
        $repository = $this->createStub(EntityRepository::class);
        $repository->method('findOneBy')->willReturn($type);
        $entityManager->method('getRepository')->willReturn($repository);
        $entityManager->method('remove')->willReturnCallback(function (object $entity): void {
            $this->removed[] = $entity;
        });

        return new OrganisationProfile($entityManager, $this->createStub(BranchenTree::class), $this->createStub(MemberCollectionResolver::class), $manager ?? $this->createStub(AccountManager::class));
    }

    /**
     * @param list<AddressData> $cards
     */
    private function payload(array $cards): OrganisationPayload
    {
        return new OrganisationPayload('Muster', null, [], null, $cards);
    }

    /**
     * @param array<string, mixed> $values
     */
    private function card(array $values): AddressData
    {
        return AddressData::fromArray($values + ['addressType' => 1]);
    }

    private function addAddress(Account $account, int $id, bool $main, string $street): Address
    {
        $type = new AddressType();
        $this->setId($type, 1);
        $address = new Address();
        $address->setAddressType($type);
        $address->setStreet($street);
        $this->setId($address, $id);
        $accountAddress = new AccountAddress();
        $accountAddress->setAddress($address);
        $accountAddress->setAccount($account);
        $accountAddress->setMain($main);
        $account->addAccountAddress($accountAddress);

        return $address;
    }

    private function setId(object $entity, int $id): void
    {
        $property = new \ReflectionProperty($entity, 'id');
        $property->setValue($entity, $id);
    }
}

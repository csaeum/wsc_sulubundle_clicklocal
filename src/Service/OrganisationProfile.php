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

use Doctrine\ORM\EntityManagerInterface;
use Sulu\Bundle\ContactBundle\Contact\AccountManager;
use Sulu\Bundle\ContactBundle\Entity\Account;
use Sulu\Bundle\ContactBundle\Entity\AccountAddress;
use Sulu\Bundle\ContactBundle\Entity\AccountInterface;
use Sulu\Bundle\ContactBundle\Entity\Address;
use Sulu\Bundle\ContactBundle\Entity\AddressType;
use Sulu\Bundle\ContactBundle\Entity\BankAccount;
use Sulu\Bundle\ContactBundle\Entity\Email;
use Sulu\Bundle\ContactBundle\Entity\EmailType;
use Sulu\Bundle\ContactBundle\Entity\Phone;
use Sulu\Bundle\ContactBundle\Entity\PhoneType;
use Sulu\Bundle\ContactBundle\Entity\Url;
use Sulu\Bundle\ContactBundle\Entity\UrlType;
use Sulu\Bundle\MediaBundle\Entity\MediaInterface;
use Sulu\Component\Rest\Exception\RestException;
use WSC\SuluClickLocal\Dto\AddressData;
use WSC\SuluClickLocal\Dto\BankAccountData;
use WSC\SuluClickLocal\Dto\ContactDetailsData;
use WSC\SuluClickLocal\Dto\OrganisationPayload;

/**
 * Reads and writes the master data of a member's organisation (the fields of "Meine Organisation", the standard
 * form of Sulu for an organisation without parent, corporation, UID, note and main contact).
 * The account is the single source of truth, the member page takes its data from here (see MemberPageTitleSync).
 */
class OrganisationProfile
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly BranchenTree $branchen,
        private readonly MemberCollectionResolver $collections,
        private readonly AccountManager $accountManager,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function read(Account $account, string $id = 'mein'): array
    {
        $logo = $account->getLogo();

        return [
            'id' => $id,
            'name' => $account->getName(),
            'logo' => null === $logo ? null : ['id' => $logo->getId()],
            'contactDetails' => $this->readContactDetails($account),
            'addresses' => $this->readAddresses($account),
            'bankAccounts' => $this->readBankAccounts($account),
            'categories' => \array_values($account->getCategories()->map(static fn ($category): int => $category->getId())->toArray()),
        ];
    }

    /**
     * @param int|null $ownCollectionId the media folder of the member, the logo must live there
     *
     * @throws \InvalidArgumentException with a message for the member
     */
    public function apply(Account $account, OrganisationPayload $payload, ?int $ownCollectionId): void
    {
        $logo = $this->logo($payload->logoId, $ownCollectionId);
        $categoryIds = $this->allowedCategoryIds($payload->categoryIds);

        $account->setName($payload->name);
        if (null !== $payload->contactDetails) {
            $this->applyContactDetails($account, $payload->contactDetails);
        }
        if (null !== $payload->addresses) {
            $this->applyAddresses($account, $payload->addresses);
        }
        if (null !== $payload->bankAccounts) {
            $this->applyBankAccounts($account, $payload->bankAccounts);
        }

        if (null !== $logo) {
            $account->setLogo($logo);
        }
        $this->applyCategories($account, $categoryIds);
    }

    /**
     * Puts the first e-mail address of a new organisation (CSV import), the first type of Sulu is used.
     */
    public function setFirstEmail(Account $account, string $value): void
    {
        $type = $this->entityManager->getRepository(EmailType::class)->findOneBy([], ['id' => 'ASC']);
        if (!$type instanceof EmailType) {
            throw new \LogicException('No email type configured in Sulu.');
        }
        $email = new Email();
        $email->setEmail($value);
        $email->setEmailType($type);
        $this->entityManager->persist($email);
        $account->addEmail($email);
        $account->setMainEmail($value);
    }

    /**
     * Takes over what only the member page has (before issue #134 the page was edited on its own) into the
     * organisation, but only where the organisation is empty: logo, first phone number, first website, address.
     * Nothing is overwritten. Used once by the command "clicklocal:organisation:abgleichen".
     *
     * @param array<string, mixed> $page the fields of the page (logo, street, postal_code, city, phone, website)
     * @param bool                 $apply false: only report what would be taken over
     *
     * @return list<string> what was (or would be) taken over
     */
    public function adoptMissing(AccountInterface $account, array $page, bool $apply): array
    {
        $changes = [];

        $logoId = $page['logo'] ?? null;
        $logoId = \is_array($logoId) ? ($logoId['id'] ?? null) : $logoId;
        $media = null === $account->getLogo() && \is_int($logoId) ? $this->entityManager->find(MediaInterface::class, $logoId) : null;
        if ($media instanceof MediaInterface) {
            $changes[] = 'Logo';
            if ($apply) {
                $account->setLogo($media);
            }
        }

        $phone = $this->filled($page['phone'] ?? null);
        if (null !== $phone && 0 === $account->getPhones()->count()) {
            $changes[] = 'Telefon';
            if ($apply) {
                $type = $this->firstType(PhoneType::class);
                $entity = new Phone();
                $entity->setPhone($phone);
                $entity->setPhoneType($type);
                $this->entityManager->persist($entity);
                $account->addPhone($entity);
                $account->setMainPhone($phone);
            }
        }

        $website = $this->filled($page['website'] ?? null);
        if (null !== $website && 0 === $account->getUrls()->count()) {
            $changes[] = 'Webseite';
            if ($apply) {
                $entity = new Url();
                $entity->setUrl($website);
                $entity->setUrlType($this->firstType(UrlType::class));
                $this->entityManager->persist($entity);
                $account->addUrl($entity);
            }
        }

        $street = $this->filled($page['street'] ?? null);
        $zip = $this->filled($page['postal_code'] ?? null);
        $city = $this->filled($page['city'] ?? null);
        if ((null !== $street || null !== $zip || null !== $city) && 0 === $account->getAccountAddresses()->count()) {
            $changes[] = 'Adresse';
            if ($apply) {
                $address = new Address();
                $address->setAddressType($this->firstType(AddressType::class));
                $address->setStreet($street);
                $address->setZip($zip);
                $address->setCity($city);
                $address->setCountryCode('DE');
                $address->setPrimaryAddress(true);
                $this->entityManager->persist($address);
                $accountAddress = new AccountAddress();
                $accountAddress->setAddress($address);
                $accountAddress->setAccount($account);
                $accountAddress->setMain(true);
                $account->addAccountAddress($accountAddress);
                $this->entityManager->persist($accountAddress);
            }
        }

        return $changes;
    }

    private function filled(mixed $value): ?string
    {
        return \is_string($value) && '' !== \trim($value) ? \trim($value) : null;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function firstType(string $class): object
    {
        $type = $this->entityManager->getRepository($class)->findOneBy([], ['id' => 'ASC']);
        if (!$type instanceof $class) {
            throw new \LogicException(\sprintf('No %s configured in Sulu.', $class));
        }

        return $type;
    }

    /**
     * The main address of the account (the one the member page shows), null without address.
     */
    public function mainAddress(AccountInterface $account): ?Address
    {
        foreach ($account->getAccountAddresses() as $accountAddress) {
            if ($accountAddress->getMain()) {
                return $accountAddress->getAddress();
            }
        }

        return null;
    }

    private function logo(?int $logoId, ?int $ownCollectionId): ?MediaInterface
    {
        if (null === $logoId) {
            return null;
        }

        $media = $this->entityManager->find(MediaInterface::class, $logoId);
        // Only an image from the member's own folder or its subfolders may become the logo, never one of another member
        if (
            !$media instanceof MediaInterface
            || null === $ownCollectionId
            || !$this->collections->isInOwnTree($media->getCollection()->getId(), $ownCollectionId)
        ) {
            throw new \InvalidArgumentException('Logo: bitte ein Bild aus dem eigenen Ordner wählen.');
        }

        return $media;
    }

    /**
     * @param list<int> $ids
     *
     * @return list<int>
     */
    private function allowedCategoryIds(array $ids): array
    {
        if ([] === $ids) {
            return [];
        }

        // Only the lowest level may be chosen (a category without children). The groups above only sort the tree in the admin (issue #96)
        $allowed = $this->branchen->leafIdsAmong($ids);

        foreach ($ids as $id) {
            if (!\in_array($id, $allowed, true)) {
                throw new \InvalidArgumentException('Branche: bitte nur eine Branche wählen, keine Gruppe (zum Beispiel „Gemeinde“ statt „Dienstleistungen & Öffentliches“).');
            }
        }

        return $ids;
    }

    /**
     * @param list<int> $ids
     */
    private function applyCategories(Account $account, array $ids): void
    {
        foreach ($account->getCategories()->toArray() as $category) {
            if (!\in_array($category->getId(), $ids, true)) {
                $account->removeCategory($category);
            }
        }
        $present = $account->getCategories()->map(static fn ($category): int => $category->getId())->toArray();
        foreach ($ids as $id) {
            if (!\in_array($id, $present, true)) {
                $category = $this->entityManager->find(\Sulu\Bundle\CategoryBundle\Entity\CategoryInterface::class, $id);
                if (null !== $category) {
                    $account->addCategory($category);
                }
            }
        }
    }

    /**
     * @return array<string, list<array<string, mixed>>>
     */
    private function readContactDetails(Account $account): array
    {
        $list = static function (iterable $items, callable $map): array {
            $result = [];
            foreach ($items as $item) {
                $result[] = $map($item);
            }

            return $result;
        };

        return [
            'emails' => $list($account->getEmails(), static fn ($e): array => ['id' => $e->getId(), 'email' => $e->getEmail(), 'emailType' => $e->getEmailType()->getId()]),
            'phones' => $list($account->getPhones(), static fn ($e): array => ['id' => $e->getId(), 'phone' => $e->getPhone(), 'phoneType' => $e->getPhoneType()->getId()]),
            'faxes' => $list($account->getFaxes(), static fn ($e): array => ['id' => $e->getId(), 'fax' => $e->getFax(), 'faxType' => $e->getFaxType()->getId()]),
            'websites' => $list($account->getUrls(), static fn ($e): array => ['id' => $e->getId(), 'website' => $e->getUrl(), 'websiteType' => $e->getUrlType()->getId()]),
            'socialMedia' => $list($account->getSocialMediaProfiles(), static fn ($e): array => ['id' => $e->getId(), 'username' => $e->getUsername(), 'socialMediaType' => $e->getSocialMediaProfileType()->getId()]),
        ];
    }

    /**
     * Sulu's account manager does the matching (by id, own entries only), adding, updating and unlinking. A foreign
     * id ends up as "id already set" or "not found" and is turned into a message for the member.
     *
     * @throws \InvalidArgumentException
     */
    private function applyContactDetails(Account $account, ContactDetailsData $details): void
    {
        try {
            $this->accountManager->processEmails($account, $details->emails);
            $this->accountManager->processPhones($account, $details->phones);
            $this->accountManager->processFaxes($account, $details->faxes);
            $this->accountManager->processUrls($account, $details->websites);
            $this->accountManager->processSocialMediaProfiles($account, $details->socialMedia);
        } catch (RestException) {
            throw new \InvalidArgumentException('Kontaktdaten: ungültige Auswahl.');
        }
    }

    /**
     * @return list<array<string, mixed>> in the shape of the card form of Sulu
     */
    private function readAddresses(Account $account): array
    {
        $cards = [];
        foreach ($account->getAccountAddresses() as $accountAddress) {
            $address = $accountAddress->getAddress();
            $cards[] = [
                'id' => $address->getId(),
                'addressType' => $address->getAddressType()->getId(),
                'title' => $address->getTitle(),
                'street' => $address->getStreet(),
                'number' => $address->getNumber(),
                'addition' => $address->getAddition(),
                'zip' => $address->getZip(),
                'city' => $address->getCity(),
                'state' => $address->getState(),
                'countryCode' => $address->getCountryCode(),
                'postboxNumber' => $address->getPostboxNumber(),
                'postboxPostcode' => $address->getPostboxPostcode(),
                'postboxCity' => $address->getPostboxCity(),
                'latitude' => $address->getLatitude(),
                'longitude' => $address->getLongitude(),
                'note' => $address->getNote(),
                'primaryAddress' => $accountAddress->getMain(),
                'billingAddress' => (bool) $address->getBillingAddress(),
                'deliveryAddress' => (bool) $address->getDeliveryAddress(),
            ];
        }

        return $cards;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function readBankAccounts(Account $account): array
    {
        $cards = [];
        foreach ($account->getBankAccounts() as $bankAccount) {
            $cards[] = [
                'id' => $bankAccount->getId(),
                'iban' => $bankAccount->getIban(),
                'bic' => $bankAccount->getBic(),
                'bankName' => $bankAccount->getBankName(),
                'public' => false,
            ];
        }

        return $cards;
    }

    /**
     * Matches the cards with the addresses of this account by the id of the address: a card with an id that does not
     * belong to this account is rejected, a missing one is removed, one without id is new. Exactly one address is the
     * main address (the first one marked, else the first one).
     *
     * @param list<AddressData> $cards
     *
     * @throws \InvalidArgumentException
     */
    private function applyAddresses(Account $account, array $cards): void
    {
        /** @var array<int, AccountAddress> $own */
        $own = [];
        foreach ($account->getAccountAddresses() as $accountAddress) {
            $own[$accountAddress->getAddress()->getId()] = $accountAddress;
        }

        foreach ($cards as $card) {
            if (null !== $card->id && !isset($own[$card->id])) {
                throw new \InvalidArgumentException('Adresse: ungültige Auswahl.');
            }
        }

        $types = [];
        foreach ($cards as $card) {
            $types[$card->addressType] ??= $this->entityManager->find(AddressType::class, $card->addressType)
                ?? throw new \InvalidArgumentException('Adresse: unbekannte Art.');
        }

        $mainIndex = 0;
        foreach ($cards as $index => $card) {
            if ($card->primaryAddress) {
                $mainIndex = $index;
                break;
            }
        }

        $kept = [];
        foreach ($cards as $index => $card) {
            if (null === $card->id) {
                $address = new Address();
                $this->entityManager->persist($address);
                $accountAddress = new AccountAddress();
                $accountAddress->setAddress($address);
                $accountAddress->setAccount($account);
                $account->addAccountAddress($accountAddress);
                $this->entityManager->persist($accountAddress);
            } else {
                $accountAddress = $own[$card->id];
                $address = $accountAddress->getAddress();
                $kept[] = $card->id;
            }
            $accountAddress->setMain($index === $mainIndex);
            $this->fillAddress($address, $card, $types[$card->addressType], $index === $mainIndex);
        }

        foreach ($own as $id => $accountAddress) {
            if (!\in_array($id, $kept, true)) {
                $account->removeAccountAddress($accountAddress);
                $this->entityManager->remove($accountAddress);
                $this->entityManager->remove($accountAddress->getAddress());
            }
        }
    }

    private function fillAddress(Address $address, AddressData $card, AddressType $type, bool $main): void
    {
        $address->setAddressType($type);
        $address->setTitle($card->title);
        $address->setStreet($card->street);
        $address->setNumber($card->number);
        $address->setAddition($card->addition);
        $address->setZip($card->zip);
        $address->setCity($card->city);
        $address->setState($card->state);
        $address->setCountryCode($card->countryCode);
        $address->setPostboxNumber($card->postboxNumber);
        $address->setPostboxPostcode($card->postboxPostcode);
        $address->setPostboxCity($card->postboxCity);
        $address->setLatitude($card->latitude);
        $address->setLongitude($card->longitude);
        $address->setNote($card->note);
        $address->setBillingAddress($card->billingAddress);
        $address->setDeliveryAddress($card->deliveryAddress);
        $address->setPrimaryAddress($main);
    }

    /**
     * @param list<BankAccountData> $cards
     *
     * @throws \InvalidArgumentException
     */
    private function applyBankAccounts(Account $account, array $cards): void
    {
        /** @var array<int, BankAccount> $own */
        $own = [];
        foreach ($account->getBankAccounts() as $bankAccount) {
            if (null !== $bankAccount->getId()) {
                $own[$bankAccount->getId()] = $bankAccount;
            }
        }

        foreach ($cards as $card) {
            if (null !== $card->id && !isset($own[$card->id])) {
                throw new \InvalidArgumentException('Bankkonto: ungültige Auswahl.');
            }
        }

        $kept = [];
        foreach ($cards as $card) {
            if (null === $card->id) {
                $bankAccount = new BankAccount();
                // Sulu never checks this flag, so every account is stored as not public
                $bankAccount->setPublic(false);
                $account->addBankAccount($bankAccount);
                $this->entityManager->persist($bankAccount);
            } else {
                $bankAccount = $own[$card->id];
                $kept[] = $card->id;
            }
            $bankAccount->setIban($card->iban);
            $bankAccount->setBic($card->bic);
            $bankAccount->setBankName($card->bankName);
        }

        foreach ($own as $id => $bankAccount) {
            if (!\in_array($id, $kept, true)) {
                $account->removeBankAccount($bankAccount);
                // Removed for good: Sulu would only drop the link and leave the IBAN in the table
                $this->entityManager->remove($bankAccount);
            }
        }
    }
}

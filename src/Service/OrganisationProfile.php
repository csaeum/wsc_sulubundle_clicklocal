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
use Doctrine\ORM\EntityManagerInterface;
use Sulu\Bundle\ContactBundle\Entity\Account;
use Sulu\Bundle\ContactBundle\Entity\AccountAddress;
use Sulu\Bundle\ContactBundle\Entity\Address;
use Sulu\Bundle\ContactBundle\Entity\AddressType;
use Sulu\Bundle\ContactBundle\Entity\Email;
use Sulu\Bundle\ContactBundle\Entity\EmailType;
use Sulu\Bundle\ContactBundle\Entity\Phone;
use Sulu\Bundle\ContactBundle\Entity\PhoneType;
use Sulu\Bundle\ContactBundle\Entity\Url;
use Sulu\Bundle\ContactBundle\Entity\UrlType;
use Sulu\Bundle\MediaBundle\Entity\MediaInterface;
use WSC\SuluClickLocal\Dto\OrganisationPayload;

/**
 * Reads and writes the master data of a member's organisation (the fields of "Meine Organisation").
 * The account is the single source of truth, the member page takes its data from here.
 */
class OrganisationProfile
{
    private const DEFAULT_COUNTRY = 'DE';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly Connection $connection,
        private readonly MemberCollectionResolver $collections,
        private readonly string $categoryRootKey,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function read(Account $account, string $id = 'mein'): array
    {
        $address = $this->firstAddress($account);
        $logo = $account->getLogo();
        $email = $account->getEmails()->first();
        $phone = $account->getPhones()->first();
        $url = $account->getUrls()->first();

        return [
            'id' => $id,
            'name' => $account->getName(),
            'email' => $email instanceof Email ? $email->getEmail() : null,
            'phone' => $phone instanceof Phone ? $phone->getPhone() : null,
            'website' => $url instanceof Url ? $url->getUrl() : null,
            'street' => $address?->getStreet(),
            'number' => $address?->getNumber(),
            'zip' => $address?->getZip(),
            'city' => $address?->getCity(),
            'logo' => null === $logo ? null : ['id' => $logo->getId()],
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
        $this->applyEmail($account, $payload->email);
        $this->applyPhone($account, $payload->phone);
        $this->applyUrl($account, $payload->website);
        $this->applyAddress($account, $payload);

        if (null !== $logo) {
            $account->setLogo($logo);
        }
        $this->applyCategories($account, $categoryIds);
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
        $allowed = $this->connection->fetchFirstColumn(
            'SELECT c.id FROM ca_categories c JOIN ca_categories r ON r.category_key = ?'
            . ' WHERE c.lft > r.lft AND c.rgt < r.rgt AND c.rgt = c.lft + 1 AND c.id IN (?)',
            [$this->categoryRootKey, $ids],
            [\Doctrine\DBAL\ParameterType::STRING, ArrayParameterType::INTEGER],
        );
        $allowed = \array_map('intval', $allowed);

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

    private function applyEmail(Account $account, ?string $value): void
    {
        $existing = $account->getEmails()->first() ?: null;
        if (null === $value) {
            if ($existing instanceof Email) {
                $account->removeEmail($existing);
                $this->entityManager->remove($existing);
            }
            $account->setMainEmail(null);

            return;
        }

        if (!$existing instanceof Email) {
            $existing = new Email();
            $type = $this->entityManager->getRepository(EmailType::class)->findOneBy([], ['id' => 'ASC']);
            if (!$type instanceof EmailType) {
                throw new \LogicException('No email type configured in Sulu.');
            }
            $existing->setEmailType($type);
            $account->addEmail($existing);
            $this->entityManager->persist($existing);
        }
        $existing->setEmail($value);
        $account->setMainEmail($value);
    }

    private function applyPhone(Account $account, ?string $value): void
    {
        $existing = $account->getPhones()->first() ?: null;
        if (null === $value) {
            if ($existing instanceof Phone) {
                $account->removePhone($existing);
                $this->entityManager->remove($existing);
            }
            $account->setMainPhone(null);

            return;
        }

        if (!$existing instanceof Phone) {
            $existing = new Phone();
            $type = $this->entityManager->getRepository(PhoneType::class)->findOneBy([], ['id' => 'ASC']);
            if (!$type instanceof PhoneType) {
                throw new \LogicException('No phone type configured in Sulu.');
            }
            $existing->setPhoneType($type);
            $account->addPhone($existing);
            $this->entityManager->persist($existing);
        }
        $existing->setPhone($value);
        $account->setMainPhone($value);
    }

    private function applyUrl(Account $account, ?string $value): void
    {
        $existing = $account->getUrls()->first() ?: null;
        if (null === $value) {
            if ($existing instanceof Url) {
                $account->removeUrl($existing);
                $this->entityManager->remove($existing);
            }

            return;
        }

        if (!$existing instanceof Url) {
            $existing = new Url();
            $type = $this->entityManager->getRepository(UrlType::class)->findOneBy([], ['id' => 'ASC']);
            if (!$type instanceof UrlType) {
                throw new \LogicException('No url type configured in Sulu.');
            }
            $existing->setUrlType($type);
            $account->addUrl($existing);
            $this->entityManager->persist($existing);
        }
        $existing->setUrl($value);
    }

    private function applyAddress(Account $account, OrganisationPayload $payload): void
    {
        $fields = [$payload->street, $payload->number, $payload->zip, $payload->city];
        $address = $this->firstAddress($account);

        if ([null, null, null, null] === $fields) {
            if (null !== $address) {
                foreach ($account->getAccountAddresses() as $accountAddress) {
                    $account->removeAccountAddress($accountAddress);
                    $this->entityManager->remove($accountAddress);
                }
                $this->entityManager->remove($address);
            }

            return;
        }

        if (null === $address) {
            $type = $this->entityManager->getRepository(AddressType::class)->findOneBy([], ['id' => 'ASC']);
            if (!$type instanceof AddressType) {
                throw new \LogicException('No address type configured in Sulu.');
            }
            $address = new Address();
            $address->setAddressType($type);
            $address->setCountryCode(self::DEFAULT_COUNTRY);
            $this->entityManager->persist($address);

            $accountAddress = new AccountAddress();
            $accountAddress->setAddress($address);
            $accountAddress->setAccount($account);
            $accountAddress->setMain(true);
            $account->addAccountAddress($accountAddress);
            $this->entityManager->persist($accountAddress);
        }

        $address->setStreet($payload->street);
        $address->setNumber($payload->number);
        $address->setZip($payload->zip);
        $address->setCity($payload->city);
    }

    private function firstAddress(Account $account): ?Address
    {
        $accountAddress = $account->getAccountAddresses()->first();

        return $accountAddress instanceof AccountAddress ? $accountAddress->getAddress() : null;
    }
}

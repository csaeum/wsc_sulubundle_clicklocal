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
use WSC\SuluClickLocal\Entity\Mitglied;

/**
 * Removes the addresses and bank accounts of the organisation for good. Sulu's database only drops the links when the
 * account goes, the rows with the address and the IBAN would stay behind (issue #134).
 */
class MemberOrganisationDetailsRemover implements MemberDataRemoverInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function describe(Mitglied $mitglied): array
    {
        $account = $mitglied->getAccount();
        $addresses = $account->getAccountAddresses()->count();
        $bankAccounts = $account->getBankAccounts()->count();

        $lines = [];
        if ($addresses > 0) {
            $lines[] = \sprintf('%d %s der Organisation', $addresses, 1 === $addresses ? 'Adresse' : 'Adressen');
        }
        if ($bankAccounts > 0) {
            $lines[] = \sprintf('%d %s', $bankAccounts, 1 === $bankAccounts ? 'Bankverbindung' : 'Bankverbindungen');
        }

        return $lines;
    }

    public function remove(Mitglied $mitglied): void
    {
        $account = $mitglied->getAccount();

        foreach ($account->getAccountAddresses()->toArray() as $accountAddress) {
            $address = $accountAddress->getAddress();
            $account->removeAccountAddress($accountAddress);
            $this->entityManager->remove($accountAddress);
            $this->entityManager->remove($address);
        }
        foreach ($account->getBankAccounts()->toArray() as $bankAccount) {
            $account->removeBankAccount($bankAccount);
            $this->entityManager->remove($bankAccount);
        }
        // Contact details are only unlinked: the rows may be shared with other contacts, so they stay if something else uses them
        foreach ($account->getEmails()->toArray() as $email) {
            $account->removeEmail($email);
            if ($email->getAccounts()->count() <= 1 && 0 === $email->getContacts()->count()) {
                $this->entityManager->remove($email);
            }
        }
        foreach ($account->getPhones()->toArray() as $phone) {
            $account->removePhone($phone);
            if ($phone->getAccounts()->count() <= 1 && 0 === $phone->getContacts()->count()) {
                $this->entityManager->remove($phone);
            }
        }
        foreach ($account->getFaxes()->toArray() as $fax) {
            $account->removeFax($fax);
            if ($fax->getAccounts()->count() <= 1 && 0 === $fax->getContacts()->count()) {
                $this->entityManager->remove($fax);
            }
        }
        foreach ($account->getUrls()->toArray() as $url) {
            $account->removeUrl($url);
            if ($url->getAccounts()->count() <= 1 && 0 === $url->getContacts()->count()) {
                $this->entityManager->remove($url);
            }
        }
        foreach ($account->getSocialMediaProfiles()->toArray() as $profile) {
            $account->removeSocialMediaProfile($profile);
            if ($profile->getAccounts()->count() <= 1 && 0 === $profile->getContacts()->count()) {
                $this->entityManager->remove($profile);
            }
        }
        $this->entityManager->flush();
    }
}

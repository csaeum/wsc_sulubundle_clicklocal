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

use Doctrine\ORM\EntityManagerInterface;
use Sulu\Bundle\SecurityBundle\Entity\User;
use Sulu\Component\Security\Authentication\UserInterface;
use WSC\SuluSchaufenster\Entity\Mitglied;

/**
 * Finds the member of a logged-in user: user, contact, account, member. Never from request data,
 * so a member cannot name another account.
 */
class MemberAccountResolver
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    public function findMitglied(?UserInterface $user): ?Mitglied
    {
        if (!$user instanceof User) {
            return null;
        }

        $contact = $user->getContact();
        if (null === $contact) {
            return null;
        }

        foreach ($contact->getAccountContacts() as $accountContact) {
            $mitglied = $this->entityManager->getRepository(Mitglied::class)->findOneBy(['account' => $accountContact->getAccount()]);
            if ($mitglied instanceof Mitglied) {
                return $mitglied;
            }
        }

        return null;
    }
}

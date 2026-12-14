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
use WSC\SuluSchaufenster\Entity\Mitglied;

/**
 * The logins of a member: the users who have the role of the member.
 */
class MemberUsers
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    /**
     * @return list<User>
     */
    public function of(Mitglied $mitglied): array
    {
        if (null === $mitglied->getRoleId()) {
            return [];
        }

        /** @var list<User> $users */
        $users = $this->entityManager->createQuery(
            'SELECT u FROM ' . User::class . ' u JOIN u.userRoles ur WHERE IDENTITY(ur.role) = :role'
        )->setParameter('role', $mitglied->getRoleId())->getResult();

        return $users;
    }
}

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
 * Sends the invitation of a member again, with a new link (the old one is replaced, a token works once).
 * Only users who never logged in get one: whoever has a password already uses "forgot password".
 */
class InvitationResender
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly MemberInvitation $invitation,
    ) {
    }

    /**
     * @return int number of invitations sent
     *
     * @throws \InvalidArgumentException with a message for the admin user
     */
    public function resend(Mitglied $mitglied): int
    {
        if (null === $mitglied->getRoleId()) {
            throw new \InvalidArgumentException('Für dieses Mitglied wurden noch keine Benutzer angelegt.');
        }
        if ('' === $this->invitation->senderAddress()) {
            throw new \InvalidArgumentException('Es ist keine Absenderadresse für die Einladung eingestellt: Parameter wsc_sulu_schaufenster.mail_sender (oder sulu_security.reset_password.mail.sender) setzen.');
        }

        $pending = $this->pendingUsers($mitglied);
        if ([] === $pending) {
            throw new \InvalidArgumentException('Alle Benutzer dieses Mitglieds haben sich schon angemeldet. Wer das Passwort vergessen hat, nutzt „Passwort vergessen“ auf der Anmeldeseite.');
        }

        $name = $mitglied->getAccount()->getName();
        $links = [];
        foreach ($pending as $user) {
            $links[] = $this->invitation->prepare($user);
        }
        $this->entityManager->flush();

        // After the flush: the new links are stored before any mail leaves
        foreach ($pending as $i => $user) {
            $this->invitation->send($user, $name, $links[$i], (string) $user->getEmail());
        }

        return \count($pending);
    }

    /**
     * The users of the member who never logged in, so they still wait for an invitation.
     *
     * @return list<User>
     */
    public function pendingUsers(Mitglied $mitglied): array
    {
        if (null === $mitglied->getRoleId()) {
            return [];
        }

        $pending = [];
        foreach ($this->usersOf($mitglied) as $user) {
            if ($user->getEnabled() && null === $user->getLastLogin() && '' !== (string) $user->getEmail()) {
                $pending[] = $user;
            }
        }

        return $pending;
    }

    /**
     * @return list<User>
     */
    private function usersOf(Mitglied $mitglied): array
    {
        /** @var list<User> $users */
        $users = $this->entityManager->createQuery(
            'SELECT u FROM '.User::class.' u JOIN u.userRoles ur WHERE IDENTITY(ur.role) = :role'
        )->setParameter('role', $mitglied->getRoleId())->getResult();

        return $users;
    }
}

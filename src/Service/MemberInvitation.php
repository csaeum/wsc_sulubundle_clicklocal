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
use Sulu\Bundle\SecurityBundle\Util\TokenGeneratorInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;

/**
 * Invitation mail with a link to set the own password. It uses Sulu's own reset mechanism (same token hash,
 * same link to the admin), only with a longer validity than the 24 hours of the "forgot password" mail.
 */
class MemberInvitation
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly TokenGeneratorInterface $tokenGenerator,
        private readonly MailerInterface $mailer,
        private readonly UrlGeneratorInterface $router,
        private readonly Environment $twig,
        private readonly string $secret,
        private readonly string $sender,
        private readonly string $validity,
        private readonly string $fallbackSender = '',
    ) {
    }

    /**
     * The address the invitation comes from: the own setting, else the one Sulu uses for "forgot password".
     * No guess: without a valid address nothing is sent (set it per installation, SPF/DKIM must fit the domain).
     */
    public function senderAddress(): string
    {
        foreach ([$this->fallbackSender, $this->sender] as $address) {
            if (false !== \filter_var($address, \FILTER_VALIDATE_EMAIL)) {
                return $address;
            }
        }

        return '';
    }

    /**
     * Stores the token on the user (hashed, like Sulu does) and returns the link. Nothing is sent yet.
     */
    public function prepare(User $user): string
    {
        $token = $this->tokenGenerator->generateToken();
        $user->setPasswordResetToken(\hash('sha256', $this->secret . '%' . $token));
        $user->setPasswordResetTokenExpiresAt((new \DateTime())->add(new \DateInterval($this->validity)));
        $this->entityManager->persist($user);

        return $this->router->generate('sulu_admin', [], UrlGeneratorInterface::ABSOLUTE_URL) . '#/?forgotPasswordToken=' . $token;
    }

    public function send(User $user, string $organisation, string $link, string $to): void
    {
        $this->mailer->send(
            (new Email())
                ->from($this->senderAddress())
                ->to($to)
                ->subject('Ihr Zugang zu ' . $organisation)
                ->text($this->twig->render('@WSCSuluSchaufenster/mail/invitation.txt.twig', [
                    'user' => $user,
                    'organisation' => $organisation,
                    'link' => $link,
                    'validity' => $this->validity,
                ])),
        );
    }
}

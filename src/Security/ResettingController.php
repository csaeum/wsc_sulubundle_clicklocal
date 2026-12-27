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

namespace WSC\SuluClickLocal\Security;

use Sulu\Bundle\SecurityBundle\Controller\ResettingController as SuluResettingController;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use WSC\SuluClickLocal\Mail\MailFactory;
use WSC\SuluClickLocal\Mail\MailTexts;

/**
 * Sulu's controller for "forgot password", with subject and body from our mail layout and the editable texts.
 *
 * Sulu builds the mail in two protected methods, called one after the other for the same mail, and sends only the
 * HTML part: only these two are replaced, the rest (token, limit, user lookup) stays Sulu's. Without the helpers
 * (setMailServices() not called) or when rendering fails, Sulu's own mail is sent, so the reset never breaks.
 */
class ResettingController extends SuluResettingController
{
    private ?MailFactory $mails = null;

    private ?MailTexts $texts = null;

    private ?UrlGeneratorInterface $urls = null;

    public function setMailServices(MailFactory $mails, MailTexts $texts, UrlGeneratorInterface $urls): void
    {
        $this->mails = $mails;
        $this->texts = $texts;
        $this->urls = $urls;
    }

    protected function getSubject(): string
    {
        if (null === $this->texts) {
            return parent::getSubject();
        }

        try {
            return $this->texts->render('password_reset', [])['subject'];
        } catch (\Throwable) {
            return parent::getSubject();
        }
    }

    protected function getMessage($user, string $token): string
    {
        if (null === $this->mails || null === $this->urls) {
            return parent::getMessage($user, $token);
        }

        try {
            // Same link as Sulu builds: the admin page with the token in the fragment
            $link = $this->urls->generate(static::$resetRouteId, [], UrlGeneratorInterface::ABSOLUTE_URL) . '#/?forgotPasswordToken=' . $token;
            $email = $this->mails->fill(new Email(), 'password_reset', ['user' => $user, 'link' => $link]);

            return \trim((string) $email->getHtmlBody());
        } catch (\Throwable) {
            return parent::getMessage($user, $token);
        }
    }
}

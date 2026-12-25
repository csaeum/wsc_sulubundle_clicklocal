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

namespace WSC\SuluClickLocal\Mail;

use Symfony\Component\Mime\Email;
use Twig\Environment;

/**
 * Fills a mail with its two bodies: HTML (compiled from the MJML source in mail-src/) and the plain text.
 * The template name is the same for both, for example "invitation" for invitation.html.twig and invitation.txt.twig.
 * Header and footer are part of every template (the text templates include _footer.txt.twig), the brand comes from
 * the Twig function wsc_clicklocal_mail_brand().
 */
final class MailFactory
{
    public const NAMESPACE = '@WSCSuluClickLocal/mail/';

    public function __construct(private readonly Environment $twig)
    {
    }

    /**
     * @param array<string, mixed> $vars
     */
    public function fill(Email $email, string $name, array $vars): Email
    {
        return $email
            ->text($this->twig->render(self::NAMESPACE . $name . '.txt.twig', $vars))
            ->html($this->twig->render(self::NAMESPACE . $name . '.html.twig', $vars));
    }
}

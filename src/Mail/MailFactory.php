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
 * Fills a mail with subject and its two bodies: HTML (compiled from the MJML source in mail-src/) and the plain text.
 * The key names the mail, with a variant after the dot where one template has several cases: "slide_result.freigegeben"
 * is rendered by slide_result.html.twig and slide_result.txt.twig. Subject and main text come from MailTexts (admin
 * text or default) and reach the templates as the list "texts" of paragraphs. Header and footer are part of every
 * template (the text templates include _footer.txt.twig), the brand comes from the Twig function
 * wsc_clicklocal_mail_brand().
 */
final class MailFactory
{
    public const NAMESPACE = '@WSCSuluClickLocal/mail/';

    private readonly MailTexts $texts;

    public function __construct(private readonly Environment $twig, ?MailTexts $texts = null)
    {
        $this->texts = $texts ?? new MailTexts();
    }

    /**
     * @param array<string, mixed>       $vars         what the template prints besides the main text
     * @param array<string, scalar|null> $placeholders the plain values for the placeholders of the key
     */
    public function fill(Email $email, string $key, array $vars, array $placeholders = []): Email
    {
        // A mail outside the catalog (the form confirmation) brings its own subject and text
        if (isset(MailTexts::CATALOG[$key])) {
            $rendered = $this->texts->render($key, $placeholders);
            $email->subject($rendered['subject']);
            $vars['texts'] = $rendered['paragraphs'];
        }
        $name = MailTexts::template($key);

        return $email
            ->text($this->twig->render(self::NAMESPACE . $name . '.txt.twig', $vars))
            ->html($this->twig->render(self::NAMESPACE . $name . '.html.twig', $vars));
    }
}

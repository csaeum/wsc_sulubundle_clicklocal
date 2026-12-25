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

namespace WSC\SuluClickLocal\Tests\Mail;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mime\Email;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use WSC\SuluClickLocal\Mail\MailBrand;
use WSC\SuluClickLocal\Mail\MailBrandExtension;
use WSC\SuluClickLocal\Mail\MailFactory;

/**
 * Renders the real templates (HTML compiled from MJML, and plain text) with sample values.
 */
final class MailTemplatesTest extends TestCase
{
    private const ALL = ['invitation', 'slide_result', 'slide_expired', 'page_result', 'review', 'slide_review', 'review_summary', 'monitor_outage', 'form_confirmation'];

    /**
     * @return iterable<string, array{string}>
     */
    public static function mails(): iterable
    {
        foreach (self::ALL as $name) {
            yield $name => [$name];
        }
    }

    #[DataProvider('mails')]
    public function testEveryMailHasHeaderFooterAndBothBodies(string $name): void
    {
        $email = $this->factory($this->brand('https://example.org', 'https://example.org/datenschutz'))->fill(new Email(), $name, $this->vars());

        $html = (string) $email->getHtmlBody();
        $text = (string) $email->getTextBody();

        $this->assertStringContainsString('<html lang="de"', $html);
        $this->assertStringContainsString('Werbegemeinschaft Küps', $html);
        $this->assertStringContainsString('Datenschutzerklärung', $html);
        $this->assertStringContainsString('https://example.org/datenschutz', $html);
        $this->assertStringContainsString('Bitte antworten Sie nicht', $html);
        $this->assertStringNotContainsString('{{', $html);
        $this->assertStringNotContainsString('{%', $html);

        $this->assertNotSame('', \trim($text));
        $this->assertStringContainsString('Werbegemeinschaft Küps', $text);
        $this->assertStringContainsString('Datenschutzerklärung: https://example.org/datenschutz', $text);
        $this->assertStringNotContainsString('{{', $text);
    }

    #[DataProvider('mails')]
    public function testWithoutLinksAndLogoNothingEmptyIsShown(string $name): void
    {
        $email = $this->factory($this->brand('', ''))->fill(new Email(), $name, $this->vars());

        $html = (string) $email->getHtmlBody();
        $text = (string) $email->getTextBody();

        $this->assertStringNotContainsString('Datenschutzerklärung', $html);
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringNotContainsString('href=""', $html);
        $this->assertStringNotContainsString('Datenschutzerklärung', $text);
        $this->assertStringNotContainsString('Website:', $text);
    }

    public function testLogoAndColourOfTheBrandAreUsed(): void
    {
        $brand = new MailBrand('Verein', 'https://example.org/logo.png', '#0a7d3b', '', '');
        $html = (string) $this->factory($brand)->fill(new Email(), 'invitation', $this->vars())->getHtmlBody();

        $this->assertStringContainsString('src="https://example.org/logo.png"', $html);
        $this->assertStringContainsString('#0a7d3b', $html);
        $this->assertStringNotContainsString('#1a56db', $html);
        $this->assertStringNotContainsString('brand.invalid', $html);
    }

    #[DataProvider('mails')]
    public function testValuesAreEscapedInBothBodies(string $name): void
    {
        $evil = '<script>alert(1)</script>';
        $vars = $this->vars($evil);
        $email = $this->factory(new MailBrand($evil, '', '', '', ''))->fill(new Email(), $name, $vars);

        $html = (string) $email->getHtmlBody();

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }

    public function testInvitationHtmlHasTheLinkAsButtonAndAsText(): void
    {
        $html = (string) $this->factory($this->brand('', ''))->fill(new Email(), 'invitation', $this->vars())->getHtmlBody();

        $this->assertGreaterThanOrEqual(2, \substr_count($html, 'https://example.org/admin/#/?forgotPasswordToken=abc'));
        $this->assertStringContainsString('Passwort festlegen', $html);
    }

    public function testSlideResultShowsTheReasonOnlyWhenThereIsOne(): void
    {
        $factory = $this->factory($this->brand('', ''));
        $with = (string) $factory->fill(new Email(), 'slide_result', ['action' => 'abgelehnt', 'reason' => "zu dunkel\nbitte neu", 'title' => 'T', 'organisation' => 'O', 'link' => 'https://example.org/l'])->getHtmlBody();
        $without = (string) $factory->fill(new Email(), 'slide_result', ['action' => 'freigegeben', 'reason' => null, 'title' => 'T', 'organisation' => 'O', 'link' => 'https://example.org/l'])->getHtmlBody();

        $this->assertStringContainsString('Begründung', $with);
        $this->assertStringContainsString('zu dunkel<br />', $with);
        $this->assertStringNotContainsString('Begründung', $without);
        $this->assertStringContainsString('freigegeben', $without);
    }

    public function testFormConfirmationLeavesOutCheckboxAndCaptcha(): void
    {
        $vars = ['formEntity' => [
            'toName' => 'Blumen Rosa',
            'title' => 'Kontakt',
            'fields' => [
                ['type' => 'text', 'title' => 'Name', 'shortTitle' => 'Name', 'value' => 'Erika'],
                ['type' => 'textarea', 'title' => 'Nachricht', 'shortTitle' => 'Nachricht', 'value' => "Zeile 1\nZeile 2"],
                ['type' => 'checkbox', 'title' => 'Datenschutz', 'shortTitle' => 'Datenschutz', 'value' => '1'],
                ['type' => 'altcha', 'title' => 'Altcha', 'shortTitle' => 'Altcha', 'value' => 'geheim'],
            ],
        ]];
        $email = $this->factory($this->brand('', ''))->fill(new Email(), 'form_confirmation', $vars);
        $html = (string) $email->getHtmlBody();
        $text = (string) $email->getTextBody();

        foreach ([$html, $text] as $body) {
            $this->assertStringContainsString('Erika', $body);
            $this->assertStringContainsString('Blumen Rosa', $body);
            $this->assertStringNotContainsString('geheim', $body);
            $this->assertStringNotContainsString('Datenschutz:', $body);
        }
        $this->assertStringContainsString('Zeile 1<br />', $html);
    }

    private function brand(string $website, string $privacy): MailBrand
    {
        return new MailBrand('Werbegemeinschaft Küps', '', '', $website, $privacy);
    }

    private function factory(MailBrand $brand): MailFactory
    {
        $loader = new FilesystemLoader();
        $loader->addPath(\dirname(__DIR__, 2) . '/src/Resources/views', 'WSCSuluClickLocal');
        $twig = new Environment($loader, ['strict_variables' => false, 'autoescape' => 'name']);
        $twig->addExtension(new MailBrandExtension($brand));

        return new MailFactory($twig);
    }

    /**
     * @return array<string, mixed>
     */
    private function vars(string $name = 'Blumen Rosa'): array
    {
        return [
            'user' => ['contact' => ['firstName' => 'Erika', 'lastName' => 'Muster']],
            'organisation' => $name,
            'title' => $name,
            'validTo' => '31.12.2026 12:00',
            'action' => 'freigegeben',
            'reason' => $name,
            'what' => 'Slides',
            'names' => [$name, 'Café Kaffee'],
            'monitors' => [['name' => $name, 'duration' => '2 Stunden', 'since' => '25.12.2026 10:00']],
            'link' => 'https://example.org/admin/#/?forgotPasswordToken=abc',
            'validity' => 'P14D',
            'formEntity' => ['toName' => $name, 'title' => $name, 'fields' => [['type' => 'text', 'title' => 'Name', 'shortTitle' => 'Name', 'value' => $name]]],
        ];
    }
}

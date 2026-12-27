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
use WSC\SuluClickLocal\Mail\MailSettings;
use WSC\SuluClickLocal\Mail\MailTexts;

/**
 * Renders the real templates (HTML compiled from MJML, and plain text) with sample values.
 */
final class MailTemplatesTest extends TestCase
{
    private const ALL = ['invitation', 'password_reset', 'slide_result.freigegeben', 'slide_result.abgelehnt', 'slide_result.gesperrt', 'slide_expired', 'page_result.freigegeben', 'page_result.abgelehnt', 'review', 'slide_review', 'review_summary', 'monitor_outage.einzeln', 'monitor_outage.mehrere', 'form_confirmation'];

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
        $email = $this->factory($this->brand('https://example.org', 'https://example.org/datenschutz'))->fill(new Email(), $name, $this->vars(), $this->placeholders());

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
        $email = $this->factory($this->brand('', ''))->fill(new Email(), $name, $this->vars(), $this->placeholders());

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
        $html = (string) $this->factory($brand)->fill(new Email(), 'invitation', $this->vars(), $this->placeholders())->getHtmlBody();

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
        $email = $this->factory(new MailBrand($evil, '', '', '', ''))->fill(new Email(), $name, $vars, $this->placeholders($evil));

        $html = (string) $email->getHtmlBody();

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }

    public function testInvitationHtmlHasTheLinkAsButtonAndAsText(): void
    {
        $html = (string) $this->factory($this->brand('', ''))->fill(new Email(), 'invitation', $this->vars(), $this->placeholders())->getHtmlBody();

        $this->assertGreaterThanOrEqual(2, \substr_count($html, 'https://example.org/admin/#/?forgotPasswordToken=abc'));
        $this->assertStringContainsString('Passwort festlegen', $html);
    }

    public function testSlideResultShowsTheReasonOnlyWhenThereIsOne(): void
    {
        $factory = $this->factory($this->brand('', ''));
        $with = (string) $factory->fill(new Email(), 'slide_result.abgelehnt', ['action' => 'abgelehnt', 'reason' => "zu dunkel\nbitte neu", 'title' => 'T', 'organisation' => 'O', 'link' => 'https://example.org/l'], ['organisation' => 'O', 'titel' => 'T'])->getHtmlBody();
        $without = (string) $factory->fill(new Email(), 'slide_result.freigegeben', ['action' => 'freigegeben', 'reason' => null, 'title' => 'T', 'organisation' => 'O', 'link' => 'https://example.org/l'], ['organisation' => 'O', 'titel' => 'T'])->getHtmlBody();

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

    public function testSubjectAndMainTextComeFromTheCatalog(): void
    {
        $email = $this->factory($this->brand('', ''))->fill(new Email(), 'slide_expired', $this->vars(), ['organisation' => 'Blumen Rosa', 'titel' => 'Sommer', 'ablauf' => '31.12.2026 12:00']);

        $this->assertSame('Ihre Slide ist abgelaufen: Sommer', $email->getSubject());
        $this->assertStringContainsString('Ihre Slide „Sommer“ (Blumen Rosa) ist am 31.12.2026 12:00 Uhr abgelaufen', (string) $email->getHtmlBody());
        $this->assertStringContainsString('Ihre Slide „Sommer“ (Blumen Rosa) ist am 31.12.2026 12:00 Uhr abgelaufen', (string) $email->getTextBody());
    }

    public function testAdminTextReachesBothBodiesAndIsEscaped(): void
    {
        $texts = new MailTexts(new class () implements MailSettings {
            public function texts(): array
            {
                return ['review' => ['subject' => 'Neu: {organisation}', 'text' => "<b>Hallo</b> {organisation}\n\nZweiter Absatz"]];
            }

            public function brandName(): string
            {
                return '';
            }

            public function logoUrl(): string
            {
                return '';
            }

            public function color(): string
            {
                return '';
            }

            public function websiteUrl(): string
            {
                return '';
            }
        });
        $email = $this->factory($this->brand('', ''), $texts)->fill(new Email(), 'review', $this->vars(), ['organisation' => '<i>X</i>']);

        $html = (string) $email->getHtmlBody();
        $this->assertSame('Neu: <i>X</i>', $email->getSubject());
        $this->assertStringContainsString('&lt;b&gt;Hallo&lt;/b&gt; &lt;i&gt;X&lt;/i&gt;', $html);
        $this->assertStringContainsString('Zweiter Absatz', $html);
        $this->assertStringNotContainsString('<b>Hallo', $html);
        $this->assertStringContainsString("<b>Hallo</b> <i>X</i>\n\nZweiter Absatz", (string) $email->getTextBody());
        // The button and the link stay, whatever the admin wrote
        $this->assertStringContainsString('https://example.org/admin/#/?forgotPasswordToken=abc', $html);
        $this->assertStringContainsString('https://example.org/admin/#/?forgotPasswordToken=abc', (string) $email->getTextBody());
    }

    private function brand(string $website, string $privacy): MailBrand
    {
        return new MailBrand('Werbegemeinschaft Küps', '', '', $website, $privacy);
    }

    private function factory(MailBrand $brand, ?MailTexts $texts = null): MailFactory
    {
        $loader = new FilesystemLoader();
        $loader->addPath(\dirname(__DIR__, 2) . '/src/Resources/views', 'WSCSuluClickLocal');
        $twig = new Environment($loader, ['strict_variables' => true, 'autoescape' => 'name']);
        $twig->addExtension(new MailBrandExtension($brand));

        return new MailFactory($twig, $texts);
    }

    /**
     * @return array<string, string>
     */
    private function placeholders(string $name = 'Blumen Rosa'): array
    {
        return ['organisation' => $name, 'titel' => $name, 'ablauf' => '31.12.2026 12:00', 'was' => 'Slides', 'anzahl' => '2', 'name' => $name];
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

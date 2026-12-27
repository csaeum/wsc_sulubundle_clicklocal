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

namespace WSC\SuluClickLocal\Tests\Security;

use PHPUnit\Framework\TestCase;
use Sulu\Bundle\SecurityBundle\Controller\ResettingController as SuluResettingController;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use WSC\SuluClickLocal\Mail\MailBrand;
use WSC\SuluClickLocal\Mail\MailBrandExtension;
use WSC\SuluClickLocal\Mail\MailFactory;
use WSC\SuluClickLocal\Mail\MailSettings;
use WSC\SuluClickLocal\Mail\MailTexts;
use WSC\SuluClickLocal\Security\ResettingController;

final class ResettingControllerTest extends TestCase
{
    public function testItIsSulusControllerWithOnlyTwoMethodsReplaced(): void
    {
        $this->assertTrue((new \ReflectionClass(ResettingController::class))->isSubclassOf(SuluResettingController::class));

        // Everything else (token, limit, user lookup, the send itself) must stay Sulu's
        $own = [];
        foreach ((new \ReflectionClass(ResettingController::class))->getMethods() as $method) {
            if (ResettingController::class === $method->getDeclaringClass()->getName()) {
                $own[] = $method->getName();
            }
        }
        \sort($own);
        $this->assertSame(['getMessage', 'getSubject', 'setMailServices'], $own);
    }

    public function testSubjectIsTheDefaultOfTheCatalogOrWhatTheAdminSet(): void
    {
        $this->assertSame('Passwort zurücksetzen', $this->call($this->controller(new MailTexts()), 'getSubject'));

        $settings = $this->settings(['password_reset' => ['subject' => 'Neues Passwort für Sie']]);
        $this->assertSame('Neues Passwort für Sie', $this->call($this->controller(new MailTexts($settings)), 'getSubject'));
    }

    public function testBodyHasTheLayoutTheLinkAndTheTextOfTheAdmin(): void
    {
        $settings = $this->settings(['password_reset' => ['text' => "Eigener <b>Text</b>\n\nZweiter Absatz"]]);
        $html = $this->call($this->controller(new MailTexts($settings)), 'getMessage', $this->user(), 'abc123');

        $this->assertIsString($html);
        // The link is Sulu's: the admin page with the token in the fragment
        $this->assertStringContainsString('https://example.org/admin/#/?forgotPasswordToken=abc123', $html);
        $this->assertStringContainsString('Werbegemeinschaft Küps', $html);
        $this->assertStringContainsString('Guten Tag Erika Muster', $html);
        $this->assertStringContainsString('Zweiter Absatz', $html);
        // What the admin wrote is shown as text, never run as markup
        $this->assertStringContainsString('&lt;b&gt;Text&lt;/b&gt;', $html);
        $this->assertStringNotContainsString('<b>Text', $html);
        $this->assertSame($html, \trim($html));
    }

    public function testBodyWithoutAdminTextUsesTheDefaultText(): void
    {
        $html = $this->call($this->controller(new MailTexts()), 'getMessage', $this->user(), 'abc123');

        $this->assertIsString($html);
        $this->assertStringContainsString('Sie haben das Zurücksetzen Ihres Passworts angefordert', $html);
        $this->assertStringContainsString('24 Stunden', $html);
    }

    private function controller(MailTexts $texts): ResettingController
    {
        $loader = new FilesystemLoader();
        $loader->addPath(\dirname(__DIR__, 2) . '/src/Resources/views', 'WSCSuluClickLocal');
        $twig = new Environment($loader, ['strict_variables' => true, 'autoescape' => 'name']);
        $twig->addExtension(new MailBrandExtension(new MailBrand('Werbegemeinschaft Küps', '', '', '', '')));

        $urls = $this->createStub(UrlGeneratorInterface::class);
        $urls->method('generate')->willReturn('https://example.org/admin/');

        // Sulu's constructor needs 20 services, none is used by the two replaced methods
        $controller = (new \ReflectionClass(ResettingController::class))->newInstanceWithoutConstructor();
        $controller->setMailServices(new MailFactory($twig, $texts), $texts, $urls);

        return $controller;
    }

    /**
     * @return object{contact: array<string, string>}
     */
    private function user(): object
    {
        return (object) ['contact' => ['firstName' => 'Erika', 'lastName' => 'Muster']];
    }

    private function call(ResettingController $controller, string $method, mixed ...$args): mixed
    {
        return (new \ReflectionMethod($controller, $method))->invoke($controller, ...$args);
    }

    /**
     * @param array<string, array{subject?: string, text?: string}> $texts
     */
    private function settings(array $texts): MailSettings
    {
        return new class ($texts) implements MailSettings {
            /**
             * @param array<string, array{subject?: string, text?: string}> $texts
             */
            public function __construct(private readonly array $texts)
            {
            }

            public function texts(): array
            {
                return $this->texts;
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
        };
    }
}

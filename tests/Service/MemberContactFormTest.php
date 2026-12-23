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

namespace WSC\SuluClickLocal\Tests\Service;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Sulu\Bundle\ContactBundle\Entity\Account;
use Sulu\Bundle\FormBundle\Entity\Form;
use Sulu\Bundle\FormBundle\Entity\FormField;
use Sulu\Bundle\FormBundle\Entity\FormTranslation;
use Sulu\Bundle\FormBundle\Manager\FormManager;
use Sulu\Bundle\SecurityBundle\Entity\User;
use WSC\SuluClickLocal\Entity\Mitglied;
use WSC\SuluClickLocal\Service\MemberContactForm;
use WSC\SuluClickLocal\Service\MemberInvitation;
use WSC\SuluClickLocal\Service\MemberUsers;

final class MemberContactFormTest extends TestCase
{
    public function testDefinitionHasTheFixedFieldsAndOnlyTheMemberAsRecipient(): void
    {
        $definition = $this->service()->definition('Bäckerei Muster', 'info@baeckerei.example', 'clicklocal@verein.example');

        self::assertSame('info@baeckerei.example', $definition['toEmail']);
        self::assertSame('clicklocal@verein.example', $definition['fromEmail']);
        self::assertSame(['text', 'email', 'textarea', 'checkbox'], \array_column($definition['fields'], 'type'));
        self::assertSame([true, true, true, true], \array_column($definition['fields'], 'required'));
        self::assertTrue($definition['replyTo']);
        // the sender gets a confirmation with a copy of his input
        self::assertFalse($definition['deactivateCustomerMails']);
        self::assertSame('Anfrage über das Kontaktformular von Bäckerei Muster', $definition['subject']);
        self::assertArrayNotHasKey('receivers', $definition);
    }

    public function testRecipientPrefersTheOrganisationAddress(): void
    {
        $account = new Account();
        $account->setMainEmail('info@baeckerei.example');

        self::assertSame('info@baeckerei.example', $this->service()->recipient(new Mitglied($account), 'login@example.org'));
    }

    public function testRecipientFallsBackToTheLoginAndThenToTheGivenAddress(): void
    {
        $user = (new User())->setEmail('login@baeckerei.example');
        $users = $this->createStub(MemberUsers::class);
        $users->method('of')->willReturn([$user]);

        self::assertSame('login@baeckerei.example', $this->service($users)->recipient(new Mitglied(new Account())));
        self::assertSame('given@example.org', $this->service()->recipient(new Mitglied(new Account()), 'given@example.org'));
    }

    public function testCreateRefusesWithoutRecipient(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->service()->create(new Mitglied(new Account()), 'de');
    }

    public function testCreateKeepsTheFormIdOnTheMember(): void
    {
        $form = $this->createStub(Form::class);
        $form->method('getId')->willReturn(12);
        $manager = $this->createMock(FormManager::class);
        $manager->expects(self::once())->method('save')->willReturn($form);
        $invitation = $this->createStub(MemberInvitation::class);
        $invitation->method('senderAddress')->willReturn('clicklocal@verein.example');
        $mitglied = new Mitglied(new Account());

        $id = (new MemberContactForm($this->createStub(EntityManagerInterface::class), $manager, $this->createStub(MemberUsers::class), $invitation))
            ->create($mitglied, 'de', 'login@example.org');

        self::assertSame(12, $id);
        self::assertSame(12, $mitglied->getFormId());
    }

    public function testSyncDoesNothingWithoutForm(): void
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::never())->method('flush');

        (new MemberContactForm($entityManager, $this->createStub(FormManager::class), $this->createStub(MemberUsers::class), $this->createStub(MemberInvitation::class)))
            ->sync(new Mitglied(new Account()));
    }

    public function testCaptchaFieldIsOnlyInTheDefinitionWhenSwitchedOn(): void
    {
        $withCaptcha = $this->serviceWithCaptcha()->definition('Bäckerei Muster', 'info@baeckerei.example', 'clicklocal@verein.example');

        self::assertSame(['text', 'email', 'textarea', 'checkbox', 'altcha'], \array_column($withCaptcha['fields'], 'type'));
    }

    public function testEnsureCaptchaAddsTheFieldOnceForEveryLanguage(): void
    {
        $form = new Form();
        $form->setDefaultLocale('de');
        foreach (['de', 'en'] as $locale) {
            $translation = new FormTranslation();
            $translation->setLocale($locale);
            $translation->setForm($form);
            $form->addTranslation($translation);
        }
        $service = $this->serviceWithCaptcha();

        self::assertTrue($service->needsCaptcha($form));
        self::assertTrue($service->ensureCaptcha($form));
        self::assertFalse($service->needsCaptcha($form));
        self::assertFalse($service->ensureCaptcha($form));
        $fields = $form->getFieldsByType('altcha');
        self::assertCount(1, $fields);
        self::assertNotNull($fields[0]->getTranslation('de'));
        self::assertNotNull($fields[0]->getTranslation('en'));
    }

    public function testEnsureCaptchaDoesNothingWhenSwitchedOff(): void
    {
        $form = new Form();

        self::assertFalse($this->service()->ensureCaptcha($form));
        self::assertCount(0, $form->getFields());
    }

    public function testConfirmationCanBeSwitchedOff(): void
    {
        $definition = $this->serviceWith(confirmation: false)->definition('Bäckerei Muster', 'info@baeckerei.example', 'clicklocal@verein.example');

        self::assertTrue($definition['deactivateCustomerMails']);
    }

    public function testConsentTextLinksThePrivacyPolicyOnlyWithAValidUrl(): void
    {
        $plain = $this->serviceWith()->consentTitle();
        $linked = $this->serviceWith(privacyUrl: 'https://verein.example/datenschutz?a=1&b=2')->consentTitle();

        self::assertStringNotContainsString('<a ', $plain);
        self::assertStringContainsString('<a href="https://verein.example/datenschutz?a=1&amp;b=2" target="_blank" rel="noopener">Datenschutzerklärung</a>', $linked);
        self::assertStringStartsWith('Ich bin damit einverstanden', $linked);
        self::assertStringContainsString($plain, $linked);
        foreach (['javascript:alert(1)', '/datenschutz', 'https://x"onmouseover="y', 'ftp://verein.example/x'] as $bad) {
            self::assertSame($plain, $this->serviceWith(privacyUrl: $bad)->consentTitle(), $bad);
        }
    }

    public function testEnsureConfirmationBringsAnExistingFormUpToDateOnce(): void
    {
        $form = new Form();
        $form->setDefaultLocale('de');
        $translation = new FormTranslation();
        $translation->setLocale('de');
        $translation->setForm($form);
        $translation->setSubject('Anfrage über Ihre Seite bei ClickLocal');
        $translation->setDeactivateCustomerMails(true);
        $form->addTranslation($translation);
        $field = new FormField();
        $field->setKey('consent');
        $field->setType('checkbox');
        $field->setDefaultLocale('de');
        $field->setForm($form);
        $fieldTranslation = $field->getTranslation('de', true);
        $fieldTranslation->setTitle('alter Text');
        $fieldTranslation->setField($field);
        $field->addTranslation($fieldTranslation);
        $form->addField($field);
        $service = $this->serviceWith(privacyUrl: 'https://verein.example/datenschutz');

        self::assertTrue($service->needsConfirmation($form, 'Bäckerei Muster'));
        self::assertTrue($service->ensureConfirmation($form, 'Bäckerei Muster'));
        self::assertFalse($translation->getDeactivateCustomerMails());
        self::assertSame('Anfrage über das Kontaktformular von Bäckerei Muster', $translation->getSubject());
        self::assertSame($service->consentTitle(), $fieldTranslation->getTitle());
        self::assertFalse($service->needsConfirmation($form, 'Bäckerei Muster'));
        self::assertFalse($service->ensureConfirmation($form, 'Bäckerei Muster'));
    }

    private function serviceWith(bool $confirmation = true, string $privacyUrl = ''): MemberContactForm
    {
        return new MemberContactForm(
            $this->createStub(EntityManagerInterface::class),
            $this->createStub(FormManager::class),
            $this->createStub(MemberUsers::class),
            $this->createStub(MemberInvitation::class),
            false,
            $confirmation,
            $privacyUrl,
        );
    }

    private function serviceWithCaptcha(): MemberContactForm
    {
        return new MemberContactForm(
            $this->createStub(EntityManagerInterface::class),
            $this->createStub(FormManager::class),
            $this->createStub(MemberUsers::class),
            $this->createStub(MemberInvitation::class),
            true,
        );
    }

    private function service(?MemberUsers $users = null): MemberContactForm
    {
        return new MemberContactForm(
            $this->createStub(EntityManagerInterface::class),
            $this->createStub(FormManager::class),
            $users ?? $this->createStub(MemberUsers::class),
            $this->createStub(MemberInvitation::class),
        );
    }
}

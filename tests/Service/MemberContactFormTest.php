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

namespace WSC\SuluSchaufenster\Tests\Service;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Sulu\Bundle\ContactBundle\Entity\Account;
use Sulu\Bundle\FormBundle\Entity\Form;
use Sulu\Bundle\FormBundle\Entity\FormTranslation;
use Sulu\Bundle\FormBundle\Manager\FormManager;
use Sulu\Bundle\SecurityBundle\Entity\User;
use WSC\SuluSchaufenster\Entity\Mitglied;
use WSC\SuluSchaufenster\Service\MemberContactForm;
use WSC\SuluSchaufenster\Service\MemberInvitation;
use WSC\SuluSchaufenster\Service\MemberUsers;

final class MemberContactFormTest extends TestCase
{
    public function testDefinitionHasTheFixedFieldsAndOnlyTheMemberAsRecipient(): void
    {
        $definition = $this->service()->definition('Bäckerei Muster', 'info@baeckerei.example', 'schaufenster@verein.example');

        self::assertSame('info@baeckerei.example', $definition['toEmail']);
        self::assertSame('schaufenster@verein.example', $definition['fromEmail']);
        self::assertSame(['text', 'email', 'textarea', 'checkbox'], \array_column($definition['fields'], 'type'));
        self::assertSame([true, true, true, true], \array_column($definition['fields'], 'required'));
        self::assertTrue($definition['replyTo']);
        // no copy to the sender: nobody can make the server mail a stranger
        self::assertTrue($definition['deactivateCustomerMails']);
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
        $invitation->method('senderAddress')->willReturn('schaufenster@verein.example');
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
        $withCaptcha = $this->serviceWithCaptcha()->definition('Bäckerei Muster', 'info@baeckerei.example', 'schaufenster@verein.example');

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

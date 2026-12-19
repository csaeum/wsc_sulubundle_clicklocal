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
use Sulu\Bundle\FormBundle\Entity\Form;
use Sulu\Bundle\FormBundle\Entity\FormField;
use Sulu\Bundle\FormBundle\Manager\FormManager;
use WSC\SuluSchaufenster\Entity\Mitglied;

/**
 * The contact form of a member: one form of the Sulu form bundle per member, with fixed fields and the
 * address of the member as the only recipient. The form is created with the member, so nobody has to build it,
 * and its id is kept on the member ({@see Mitglied::getFormId()}).
 *
 * Mails go to the member only: the sender gets no copy (that would let a stranger make the server mail anyone),
 * the sender's address is the reply-to.
 */
class MemberContactForm
{
    /**
     * Field type of the bundle wsc/sulu-form-altcha-bundle.
     */
    public const CAPTCHA_TYPE = 'altcha';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly FormManager $formManager,
        private readonly MemberUsers $users,
        private readonly MemberInvitation $invitation,
        private readonly bool $captcha = false,
    ) {
    }

    /**
     * The form definition in the format of {@see FormManager::save()}. Public for the tests.
     *
     * @return array<string, mixed>
     */
    public function definition(string $organisation, string $recipient, string $sender): array
    {
        return [
            'title' => 'Kontakt: ' . $organisation,
            'subject' => 'Anfrage über Ihre Seite im Schaufenster',
            'fromEmail' => $sender,
            'fromName' => $organisation,
            'toEmail' => $recipient,
            'toName' => $organisation,
            'mailText' => 'Über das Kontaktformular Ihrer Seite hat jemand geschrieben. Sie können dem Absender direkt antworten.',
            'submitLabel' => 'Nachricht senden',
            'successText' => 'Vielen Dank, Ihre Nachricht wurde gesendet.',
            'replyTo' => true,
            'deactivateCustomerMails' => true,
            'deactivateNotifyMails' => false,
            'sendAttachments' => false,
            'fields' => [
                ['type' => 'text', 'title' => 'Ihr Name', 'required' => true, 'width' => 'full'],
                ['type' => 'email', 'title' => 'Ihre E-Mail-Adresse', 'required' => true, 'width' => 'full'],
                ['type' => 'textarea', 'title' => 'Ihre Nachricht', 'required' => true, 'width' => 'full'],
                ['type' => 'checkbox', 'title' => 'Ich bin damit einverstanden, dass meine Angaben zur Bearbeitung meiner Anfrage gespeichert und an das Unternehmen weitergegeben werden.', 'required' => true, 'width' => 'full'],
                ...($this->captcha ? [['type' => self::CAPTCHA_TYPE, 'title' => 'Spam-Schutz', 'required' => true, 'width' => 'full']] : []),
            ],
        ];
    }

    /**
     * True when the captcha is switched on and the form has no Altcha field yet.
     */
    public function needsCaptcha(Form $form): bool
    {
        return $this->captcha && [] === $form->getFieldsByType(self::CAPTCHA_TYPE);
    }

    /**
     * Adds the Altcha field to a form that has none, for every language of the form (the form bundle only shows
     * fields that have a translation for the current language). Does nothing when the captcha is switched off.
     *
     * @return bool true when the form was changed (the caller flushes)
     */
    public function ensureCaptcha(Form $form): bool
    {
        if (!$this->needsCaptcha($form)) {
            return false;
        }

        $field = new FormField();
        $field->setKey(self::CAPTCHA_TYPE);
        $field->setType(self::CAPTCHA_TYPE);
        $field->setOrder($form->getFields()->count() + 1);
        $field->setWidth('full');
        $field->setRequired(true);
        $field->setDefaultLocale($form->getDefaultLocale());
        $field->setForm($form);
        foreach ($form->getTranslations() as $translation) {
            $fieldTranslation = $field->getTranslation($translation->getLocale(), true);
            $fieldTranslation->setTitle('Spam-Schutz');
            $fieldTranslation->setField($field);
            $field->addTranslation($fieldTranslation);
        }
        $form->addField($field);

        return true;
    }

    /**
     * Where the mails of a member's form go: the e-mail address of the organisation, else the login's.
     */
    public function recipient(Mitglied $mitglied, string $fallback = ''): string
    {
        $own = (string) $mitglied->getAccount()->getMainEmail();
        if (false !== \filter_var($own, \FILTER_VALIDATE_EMAIL)) {
            return $own;
        }

        foreach ($this->users->of($mitglied) as $user) {
            $address = (string) $user->getEmail();
            if (false !== \filter_var($address, \FILTER_VALIDATE_EMAIL)) {
                return $address;
            }
        }

        return $fallback;
    }

    /**
     * Creates the form and keeps its id on the member (the caller flushes).
     *
     * @throws \InvalidArgumentException when there is no valid recipient or no sender address
     */
    public function create(Mitglied $mitglied, string $locale, string $fallbackRecipient = ''): int
    {
        $recipient = $this->recipient($mitglied, $fallbackRecipient);
        if ('' === $recipient) {
            throw new \InvalidArgumentException('Für das Kontaktformular fehlt eine E-Mail-Adresse des Mitglieds.');
        }
        $sender = $this->invitation->senderAddress();
        if ('' === $sender) {
            throw new \InvalidArgumentException('Für das Kontaktformular fehlt die Absenderadresse (Parameter wsc_sulu_schaufenster.mail_sender).');
        }

        $form = $this->formManager->save($this->definition($mitglied->getAccount()->getName(), $recipient, $sender), $locale);
        if (!$form instanceof Form || null === $form->getId()) {
            throw new \RuntimeException('Das Kontaktformular konnte nicht angelegt werden.');
        }
        $mitglied->setFormId($form->getId());

        return $form->getId();
    }

    /**
     * Brings the recipient (and the shown name) of the form in line with the member's data. Does nothing when
     * the member has no form or no valid address.
     */
    public function sync(Mitglied $mitglied): void
    {
        $formId = $mitglied->getFormId();
        if (null === $formId) {
            return;
        }
        $form = $this->entityManager->find(Form::class, $formId);
        $recipient = $this->recipient($mitglied);
        if (!$form instanceof Form || '' === $recipient) {
            return;
        }

        $name = $mitglied->getAccount()->getName();
        foreach ($form->getTranslations() as $translation) {
            $translation->setTitle('Kontakt: ' . $name);
            $translation->setToEmail($recipient);
            $translation->setToName($name);
            $translation->setFromName($name);
        }
        $this->entityManager->flush();
    }
}

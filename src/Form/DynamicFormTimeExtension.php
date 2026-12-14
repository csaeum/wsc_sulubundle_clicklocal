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

namespace WSC\SuluSchaufenster\Form;

use Sulu\Bundle\FormBundle\Form\Type\DynamicFormType;
use Symfony\Component\Form\AbstractTypeExtension;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Adds the signed time stamp to every form of the form bundle and refuses a submission that is too fast.
 * The field is rendered with the other hidden fields by the theme ("form_rest").
 */
final class DynamicFormTimeExtension extends AbstractTypeExtension
{
    public const FIELD = 'wsc_rendered';

    public function __construct(
        private readonly FormTimeCheck $timeCheck,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public static function getExtendedTypes(): iterable
    {
        return [DynamicFormType::class];
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if (!$this->timeCheck->isEnabled()) {
            return;
        }

        $builder->add(self::FIELD, HiddenType::class, [
            'data' => $this->timeCheck->token(\time()),
            'mapped' => false,
        ]);

        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event): void {
            $form = $event->getForm();
            if (!$form->isRoot() || $this->timeCheck->isAcceptable($form->get(self::FIELD)->getData(), \time())) {
                return;
            }

            $form->addError(new FormError($this->translator->trans('form_too_fast', [], 'wsc_schaufenster_form')));
        });
    }
}

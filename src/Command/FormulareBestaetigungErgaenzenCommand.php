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

namespace WSC\SuluClickLocal\Command;

use Doctrine\ORM\EntityManagerInterface;
use Sulu\Bundle\FormBundle\Entity\Form;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use WSC\SuluClickLocal\Entity\Mitglied;
use WSC\SuluClickLocal\Service\MemberContactForm;

#[AsCommand(name: 'clicklocal:formulare:bestaetigung-ergaenzen', description: 'Brings the confirmation mail, subject and privacy link of the member contact forms up to date (shows the number unless --apply is given)')]
final class FormulareBestaetigungErgaenzenCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly MemberContactForm $contactForm,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('apply', null, InputOption::VALUE_NONE, 'Really change the forms. Without it only the number is shown');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $apply = (bool) $input->getOption('apply');
        $changed = 0;

        foreach ($this->entityManager->getRepository(Mitglied::class)->findAll() as $mitglied) {
            $formId = $mitglied->getFormId();
            $form = null === $formId ? null : $this->entityManager->find(Form::class, $formId);
            if (!$form instanceof Form) {
                continue;
            }
            $name = $mitglied->getAccount()->getName();
            if ($apply ? $this->contactForm->ensureConfirmation($form, $name) : $this->contactForm->needsConfirmation($form, $name)) {
                ++$changed;
            }
        }

        if ($apply) {
            $this->entityManager->flush();
            $io->success(\sprintf('%d Formular(e) wurden angepasst (Bestätigungsmail, Betreff, Datenschutz-Link).', $changed));
        } else {
            $io->note(\sprintf('%d Formular(e) würden angepasst. Es wurde nichts geändert, zum Ändern --apply angeben.', $changed));
        }

        return Command::SUCCESS;
    }
}

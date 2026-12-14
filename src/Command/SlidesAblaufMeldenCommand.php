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

namespace WSC\SuluSchaufenster\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use WSC\SuluSchaufenster\Service\SlideExpiry;

#[AsCommand(name: 'schaufenster:slides:ablauf-melden', description: 'Tells members by mail that an approved slide has run out (for the cron job at the host, --trockenlauf only lists them)')]
final class SlidesAblaufMeldenCommand extends Command
{
    public function __construct(private readonly SlideExpiry $expiry)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('trockenlauf', null, InputOption::VALUE_NONE, 'Only list the slides, send nothing');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $now = new \DateTimeImmutable();

        if ($input->getOption('trockenlauf')) {
            $rows = [];
            foreach ($this->expiry->due($now) as $slide) {
                $rows[] = [$slide->getId(), $slide->getMitglied()?->getAccount()->getName(), $slide->getTitle(), $slide->getValidTo()?->format('d.m.Y H:i')];
            }
            [] === $rows ? $io->note('Keine abgelaufenen Slides zu melden.') : $io->table(['ID', 'Mitglied', 'Slide', 'Abgelaufen'], $rows);

            return Command::SUCCESS;
        }

        $result = $this->expiry->notify($now);
        $io->success(\sprintf('%d gemeldet, %d fehlgeschlagen (wird beim nächsten Lauf erneut versucht).', $result['sent'], $result['failed']));

        return $result['failed'] > 0 ? Command::FAILURE : Command::SUCCESS;
    }
}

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
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use WSC\SuluSchaufenster\Service\ReviewNotifier;

#[AsCommand(name: 'schaufenster:pruefungen:melden', description: 'Sends the admins one summary mail of the pages and slides that came in while a notice was held back (for the cron job at the host)')]
final class PruefungenMeldenCommand extends Command
{
    public function __construct(private readonly ReviewNotifier $notifier)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $sent = $this->notifier->sendSummaries();

        $io->success(\sprintf('Sammel-Mail: %d Mitglieder bei Seiten, %d bei Slides (0 = nichts zu melden oder noch in der Wartezeit).', $sent['pages'], $sent['slides']));

        return Command::SUCCESS;
    }
}

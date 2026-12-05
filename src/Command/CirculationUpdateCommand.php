<?php

namespace App\Command;

use App\Service\LoanManager;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Tâche planifiée de circulation, lancée toutes les heures par le service
 * « scheduler » de compose.yaml (ou par cron en production) :
 *  - les emprunts dont la date limite est dépassée passent « en retard » ;
 *  - les mises de côté de 48 h expirées sont libérées et le réservant
 *    suivant est prévenu par email.
 */
#[AsCommand(
    name: 'app:circulation:update',
    description: 'Met à jour les retards et libère les réservations expirées.',
)]
class CirculationUpdateCommand extends Command
{
    public function __construct(private LoanManager $loanManager)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $now = new \DateTimeImmutable();

        $overdue = $this->loanManager->markOverdueLoans($now);
        $expired = $this->loanManager->expireHolds($now);

        $io->success(sprintf(
            '%s : %d emprunt(s) passé(s) en retard, %d réservation(s) expirée(s).',
            $now->format('d/m/Y H:i'),
            $overdue,
            $expired
        ));

        return Command::SUCCESS;
    }
}

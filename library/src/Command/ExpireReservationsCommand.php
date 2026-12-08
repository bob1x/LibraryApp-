<?php
namespace App\Command;

use App\Service\LibraryService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:reservations:expire', description: 'Cancel reservations not borrowed within 24h (run via cron every few minutes)')]
class ExpireReservationsCommand extends Command
{
    public function __construct(private LibraryService $library) { parent::__construct(); }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->writeln(sprintf('%d reservation(s) expired.', $this->library->expireReservations()));
        return Command::SUCCESS;
    }
}

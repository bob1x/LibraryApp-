<?php
namespace App\Command;

use App\Service\Agent\ReminderAgent;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\{InputInterface, InputOption};
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:agent:run', description: 'Run the reminder agent (simulation by default, --real to send the e-mails)')]
class AgentRunCommand extends Command
{
    public function __construct(private ReminderAgent $agent) { parent::__construct(); }

    protected function configure(): void
    {
        $this->addOption('real', null, InputOption::VALUE_NONE, 'Really send the reminder e-mails')
            ->addOption('loan', null, InputOption::VALUE_REQUIRED, 'Only handle this loan (id)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $real = (bool) $input->getOption('real');
        $io->title('Reminder agent — ' . ($real ? 'REAL MODE' : 'simulation'));
        $run = $this->agent->run(!$real, 'cli', $input->getOption('loan') ? (int) $input->getOption('loan') : null);
        foreach ($run->steps as $s) { $io->writeln(sprintf('<comment>%s</comment> <info>%s</info> %s', $s['at'], $s['step'], $s['detail'])); }
        if ($run->status !== 'done') { $io->error('Run #' . $run->id . ': ' . $run->status . ' — ' . $run->error); return Command::FAILURE; }
        $io->success('Run #' . $run->id . ' finished.');
        return Command::SUCCESS;
    }
}

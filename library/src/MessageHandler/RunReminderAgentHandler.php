<?php
namespace App\MessageHandler;

use App\Message\RunReminderAgent;
use App\Service\Agent\ReminderAgent;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class RunReminderAgentHandler
{
    public function __construct(private ReminderAgent $agent, private bool $simulationAuto) {}

    public function __invoke(RunReminderAgent $message): void
    {
        $this->agent->run($this->simulationAuto, 'auto');
    }
}

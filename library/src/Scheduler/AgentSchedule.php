<?php
namespace App\Scheduler;

use App\Message\RunReminderAgent;
use Cron\CronExpression;
use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\{RecurringMessage, Schedule, ScheduleProviderInterface};

/** Worker: php bin/console messenger:consume scheduler_default */
#[AsSchedule('default')]
class AgentSchedule implements ScheduleProviderInterface
{
    public function __construct(private string $cron) {}

    public function getSchedule(): Schedule
    {
        return (new Schedule())->add(RecurringMessage::cron($this->cron, new RunReminderAgent()));
    }

    public function cron(): string { return $this->cron; }

    public function next(): \DateTimeImmutable
    {
        return \DateTimeImmutable::createFromMutable((new CronExpression($this->cron))->getNextRunDate());
    }
}

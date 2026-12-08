<?php
namespace App\Entity;

use App\Repository\AgentRunRepository;
use Doctrine\ORM\Mapping as ORM;

/** One run of the reminder agent. */
#[ORM\Entity(repositoryClass: AgentRunRepository::class)]
#[ORM\Index(columns: ['status'])]
class AgentRun
{
    public const PENDING = 'pending';
    public const RUNNING = 'running';
    public const DONE = 'done';
    public const FAILED = 'failed';
    public const ABANDONED = 'abandoned';

    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public ?int $id = null;

    /** auto | platform | cli */
    #[ORM\Column(name: 'run_trigger', length: 20)]
    public string $trigger = 'cli';

    #[ORM\Column]
    public bool $simulation = true;

    #[ORM\Column(length: 20)]
    public string $status = self::PENDING;

    #[ORM\Column]
    public \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    public ?\DateTimeImmutable $startedAt = null;

    #[ORM\Column(nullable: true)]
    public ?\DateTimeImmutable $finishedAt = null;

    /** @var list<array{at:string,step:string,detail:string}> */
    #[ORM\Column(type: 'json')]
    public array $steps = [];

    #[ORM\Column(type: 'json')]
    public array $summary = [];

    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $error = null;

    public function __construct() { $this->createdAt = new \DateTimeImmutable(); }

    public function log(string $step, string $detail = ''): void
    {
        $this->steps[] = ['at' => (new \DateTimeImmutable())->format('H:i:s'), 'step' => $step, 'detail' => mb_substr($detail, 0, 500)];
    }
}

<?php
namespace App\Entity;

use App\Repository\AgentDecisionRepository;
use Doctrine\ORM\Mapping as ORM;

/** What the agent decided for one loan during one run (also the agent's memory). */
#[ORM\Entity(repositoryClass: AgentDecisionRepository::class)]
#[ORM\Index(columns: ['level'])]
class AgentDecision
{
    public const RAPPEL = 'reminder';
    public const LEGER = 'slight';
    public const IMPORTANT = 'serious';
    public const GRAVE = 'severe';

    public const RELANCER = 'remind';
    public const ATTENDRE = 'wait';
    public const SIGNALER = 'flag';

    public const SENT = 'sent';
    public const SIMULATED = 'simulated';
    public const FAILED = 'failed';
    public const NO_SERVER = 'no_server';
    public const NONE = 'none';

    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public ?AgentRun $run = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public ?Loan $loan = null;

    #[ORM\Column(length: 20)]
    public string $level = self::RAPPEL;

    /** Positive = days late, negative = days before due date. */
    #[ORM\Column]
    public int $daysLate = 0;

    #[ORM\Column(length: 20)]
    public string $action = self::ATTENDRE;

    /** ai | rules */
    #[ORM\Column(length: 10)]
    public string $source = 'rules';

    #[ORM\Column(type: 'text')]
    public string $reason = '';

    #[ORM\Column(length: 255, nullable: true)]
    public ?string $subject = null;

    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $message = null;

    /** True when the validator replaced the AI's message by the PHP template. */
    #[ORM\Column]
    public bool $messageReplaced = false;

    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $staffNote = null;

    /** Fact the agent wants to remember about this member/loan. */
    #[ORM\Column(length: 500, nullable: true)]
    public ?string $memory = null;

    #[ORM\Column(length: 20)]
    public string $delivery = self::NONE;

    #[ORM\Column(length: 500, nullable: true)]
    public ?string $deliveryError = null;

    /** Follow-up planned by the agent ("Review later"). */
    #[ORM\Column(nullable: true)]
    public ?\DateTimeImmutable $followUpAt = null;

    #[ORM\Column]
    public \DateTimeImmutable $createdAt;

    public function __construct() { $this->createdAt = new \DateTimeImmutable(); }

    public function isReal(): bool { return $this->run !== null && !$this->run->simulation; }

    public static function levelLabel(string $level): string
    {
        return ['reminder' => 'Reminder', 'slight' => 'Slightly late', 'serious' => 'Seriously late', 'severe' => 'Severely late'][$level] ?? $level;
    }

    public static function deliveryLabel(string $d): string
    {
        return ['sent' => 'E-mail sent', 'simulated' => 'Simulated', 'failed' => 'Sending failed', 'no_server' => 'Not sent: no mail server', 'none' => '—'][$d] ?? $d;
    }
}

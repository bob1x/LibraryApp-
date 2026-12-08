<?php
namespace App\Entity;

use App\Repository\AgentNotificationRepository;
use Doctrine\ORM\Mapping as ORM;

/** Bell notification for librarians, raised by the reminder agent ("signaler"). */
#[ORM\Entity(repositoryClass: AgentNotificationRepository::class)]
class AgentNotification
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    public ?Loan $loan = null;

    #[ORM\Column(type: 'text')]
    public string $message = '';

    #[ORM\Column]
    public \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    public ?\DateTimeImmutable $readAt = null;

    public function __construct() { $this->createdAt = new \DateTimeImmutable(); }
}

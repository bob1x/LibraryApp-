<?php
namespace App\Entity;

use App\Repository\LoanRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: LoanRepository::class)]
class Loan
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public ?Book $book = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public ?User $student = null;

    #[ORM\ManyToOne]
    public ?User $registeredBy = null;

    #[ORM\Column]
    public \DateTimeImmutable $borrowedAt;

    #[ORM\Column]
    public \DateTimeImmutable $dueAt;

    #[ORM\Column(nullable: true)]
    public ?\DateTimeImmutable $returnedAt = null;

    public function __construct()
    {
        $this->borrowedAt = new \DateTimeImmutable();
        $this->dueAt = $this->borrowedAt->modify('+14 days');
    }

    public function isReturned(): bool { return $this->returnedAt !== null; }
    public function isOverdue(): bool { return !$this->isReturned() && $this->dueAt < new \DateTimeImmutable(); }
    public function daysLate(): int
    {
        if (!$this->isOverdue()) { return 0; }
        return (int) $this->dueAt->diff(new \DateTimeImmutable())->days;
    }
}

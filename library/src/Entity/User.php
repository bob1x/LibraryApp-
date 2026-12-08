<?php
namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Table(name: 'app_user')]
#[UniqueEntity('email', message: 'This email is already registered.')]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public ?int $id = null;

    #[ORM\Column(length: 180, unique: true)]
    #[Assert\NotBlank, Assert\Email]
    public ?string $email = null;

    #[ORM\Column(length: 120)]
    #[Assert\NotBlank]
    public ?string $fullName = null;

    #[ORM\Column(length: 30, nullable: true)]
    public ?string $studentNumber = null;

    #[ORM\Column(type: 'json')]
    public array $roles = [];

    #[ORM\Column]
    public ?string $password = null;

    /** Member agreed to receive reminder e-mails (relances). */
    #[ORM\Column(options: ['default' => true])]
    public bool $remindersConsent = true;

    #[ORM\Column]
    public \DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getUserIdentifier(): string { return (string) $this->email; }
    public function getRoles(): array { return array_unique([...$this->roles, 'ROLE_USER']); }
    public function getPassword(): ?string { return $this->password; }
    public function eraseCredentials(): void {}
    public function isAgent(): bool { return in_array('ROLE_AGENT', $this->roles, true); }
    public function getInitials(): string
    {
        $parts = preg_split('/\s+/', trim((string) $this->fullName));
        return strtoupper(mb_substr($parts[0] ?? '?', 0, 1) . mb_substr($parts[1] ?? '', 0, 1));
    }
    public function __toString(): string { return (string) $this->fullName; }
}

<?php
namespace App\Entity;

use App\Repository\BookRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: BookRepository::class)]
class Book
{
    public const AVAILABLE = 'available';
    public const RESERVED = 'reserved';
    public const BORROWED = 'borrowed';

    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public ?int $id = null;

    #[ORM\Column(length: 220)]
    #[Assert\NotBlank]
    public ?string $title = null;

    #[ORM\Column(length: 20, nullable: true)]
    public ?string $isbn = null;

    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $summary = null;

    #[ORM\Column(nullable: true)]
    #[Assert\Range(min: 1000, max: 2100)]
    public ?int $publicationYear = null;

    #[ORM\Column(length: 20)]
    public string $status = self::AVAILABLE;

    #[ORM\ManyToOne(inversedBy: 'books')]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    public ?Category $category = null;

    #[ORM\ManyToOne(inversedBy: 'books')]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    public ?Publisher $publisher = null;

    #[ORM\ManyToMany(targetEntity: Author::class, inversedBy: 'books')]
    public Collection $authors;

    public function __construct() { $this->authors = new ArrayCollection(); }

    public function authorNames(): string
    {
        return implode(', ', $this->authors->map(fn (Author $a) => $a->fullName)->toArray());
    }
    public function isAvailable(): bool { return $this->status === self::AVAILABLE; }
    public function __toString(): string { return (string) $this->title; }
}

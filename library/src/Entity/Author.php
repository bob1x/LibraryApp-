<?php
namespace App\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
class Author
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public ?int $id = null;

    #[ORM\Column(length: 150)]
    #[Assert\NotBlank]
    public ?string $fullName = null;

    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $biography = null;

    #[ORM\ManyToMany(targetEntity: Book::class, mappedBy: 'authors')]
    public Collection $books;

    public function __construct() { $this->books = new ArrayCollection(); }
    public function __toString(): string { return (string) $this->fullName; }
}

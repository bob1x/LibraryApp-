<?php
namespace App\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
class Publisher
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public ?int $id = null;

    #[ORM\Column(length: 150, unique: true)]
    #[Assert\NotBlank]
    public ?string $name = null;

    #[ORM\Column(length: 80, nullable: true)]
    public ?string $country = null;

    #[ORM\OneToMany(mappedBy: 'publisher', targetEntity: Book::class)]
    public Collection $books;

    public function __construct() { $this->books = new ArrayCollection(); }
    public function __toString(): string { return (string) $this->name; }
}

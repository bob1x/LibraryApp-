<?php
namespace App\Repository;

use App\Entity\Book;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Book> */
class BookRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry) { parent::__construct($registry, Book::class); }

    /** @return Book[] */
    public function search(?string $q = null, ?int $category = null, ?int $author = null, ?int $publisher = null, ?string $status = null): array
    {
        $qb = $this->createQueryBuilder('b')
            ->join('b.category', 'c')->join('b.publisher', 'p')->leftJoin('b.authors', 'a')
            ->addSelect('c', 'p', 'a')->orderBy('b.title', 'ASC');
        if ($q) {
            $qb->andWhere('b.title LIKE :q OR b.isbn LIKE :q OR b.summary LIKE :q')->setParameter('q', '%' . $q . '%');
        }
        if ($category) { $qb->andWhere('c.id = :cat')->setParameter('cat', $category); }
        if ($publisher) { $qb->andWhere('p.id = :pub')->setParameter('pub', $publisher); }
        if ($author) { $qb->andWhere(':author MEMBER OF b.authors')->setParameter('author', $author); }
        if ($status) { $qb->andWhere('b.status = :st')->setParameter('st', $status); }
        return $qb->getQuery()->getResult();
    }
}

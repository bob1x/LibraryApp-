<?php
namespace App\Repository;

use App\Entity\Loan;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Loan> */
class LoanRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry) { parent::__construct($registry, Loan::class); }

    /** @return Loan[] */
    public function unreturned(): array
    {
        return $this->createQueryBuilder('l')->join('l.book', 'b')->join('l.student', 's')->addSelect('b', 's')
            ->where('l.returnedAt IS NULL')->orderBy('l.dueAt', 'ASC')->getQuery()->getResult();
    }

    /** @return Loan[] */
    public function overdue(): array
    {
        return $this->createQueryBuilder('l')->join('l.book', 'b')->join('l.student', 's')->addSelect('b', 's')
            ->where('l.returnedAt IS NULL AND l.dueAt < :now')->setParameter('now', new \DateTimeImmutable())
            ->orderBy('l.dueAt', 'ASC')->getQuery()->getResult();
    }
}

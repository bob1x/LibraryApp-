<?php
namespace App\Repository;

use App\Entity\Reservation;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Reservation> */
class ReservationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry) { parent::__construct($registry, Reservation::class); }

    /** @return Reservation[] */
    public function expiredActive(): array
    {
        return $this->createQueryBuilder('r')
            ->where('r.status = :s AND r.expiresAt < :now')
            ->setParameter('s', Reservation::ACTIVE)->setParameter('now', new \DateTimeImmutable())
            ->getQuery()->getResult();
    }
}

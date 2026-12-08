<?php
namespace App\Service;

use App\Entity\Book;
use App\Entity\Loan;
use App\Entity\Reservation;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

class LibraryService
{
    public const LOAN_DAYS = 14;
    public const MAX_RESERVATIONS = 3;

    public function __construct(private EntityManagerInterface $em) {}

    /** Releases books whose reservation was not turned into a loan within 24h. */
    public function expireReservations(): int
    {
        $expired = $this->em->getRepository(Reservation::class)->expiredActive();
        foreach ($expired as $r) {
            $r->status = Reservation::EXPIRED;
            if ($r->book->status === Book::RESERVED) { $r->book->status = Book::AVAILABLE; }
        }
        if ($expired) { $this->em->flush(); }
        return count($expired);
    }

    public function reserve(Book $book, User $student): Reservation
    {
        $this->expireReservations();
        if (!$book->isAvailable()) { throw new \DomainException('This book is not available right now.'); }
        $active = $this->em->getRepository(Reservation::class)->count(['student' => $student, 'status' => Reservation::ACTIVE]);
        if ($active >= self::MAX_RESERVATIONS) {
            throw new \DomainException(sprintf('You can hold at most %d reservations at a time.', self::MAX_RESERVATIONS));
        }
        $r = new Reservation();
        $r->book = $book;
        $r->student = $student;
        $book->status = Book::RESERVED;
        $this->em->persist($r);
        $this->em->flush();
        return $r;
    }

    public function cancel(Reservation $r): void
    {
        if ($r->status !== Reservation::ACTIVE) { throw new \DomainException('This reservation is no longer active.'); }
        $r->status = Reservation::CANCELLED;
        $r->book->status = Book::AVAILABLE;
        $this->em->flush();
    }

    /** A book can only be lent against an active (non-expired) reservation. */
    public function lend(Reservation $r, User $agent): Loan
    {
        $this->expireReservations();
        if ($r->status !== Reservation::ACTIVE) { throw new \DomainException('Only a reserved book can be lent. This reservation has expired or was cancelled.'); }
        $loan = new Loan();
        $loan->book = $r->book;
        $loan->student = $r->student;
        $loan->registeredBy = $agent;
        $r->status = Reservation::FULFILLED;
        $r->book->status = Book::BORROWED;
        $this->em->persist($loan);
        $this->em->flush();
        return $loan;
    }

    public function giveBack(Loan $loan): void
    {
        if ($loan->isReturned()) { throw new \DomainException('This loan is already closed.'); }
        $loan->returnedAt = new \DateTimeImmutable();
        $loan->book->status = Book::AVAILABLE;
        $this->em->flush();
    }
}

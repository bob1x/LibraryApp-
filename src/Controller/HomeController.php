<?php
namespace App\Controller;

use App\Entity\{Book, Loan, Reservation, User};
use App\Repository\LoanRepository;
use App\Service\LibraryService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class HomeController extends AbstractController
{
    #[Route('/', name: 'app_home')]
    public function index(EntityManagerInterface $em, LibraryService $library, LoanRepository $loans): Response
    {
        $library->expireReservations();
        /** @var User $user */
        $user = $this->getUser();

        if ($user->isAgent()) {
            $books = $em->getRepository(Book::class);
            $topCats = $em->createQuery('SELECT c.name AS name, COUNT(l.id) AS n FROM App\Entity\Loan l JOIN l.book b JOIN b.category c GROUP BY c.id ORDER BY n DESC')->setMaxResults(5)->getResult();
            return $this->render('dashboard/agent.html.twig', [
                'total' => $books->count([]),
                'available' => $books->count(['status' => Book::AVAILABLE]),
                'reserved' => $books->count(['status' => Book::RESERVED]),
                'borrowed' => $books->count(['status' => Book::BORROWED]),
                'students' => $em->getRepository(User::class)->count([]) - 1,
                'overdue' => $loans->overdue(),
                'recent' => $em->getRepository(Loan::class)->findBy([], ['borrowedAt' => 'DESC'], 6),
                'topCats' => $topCats,
            ]);
        }

        return $this->render('dashboard/student.html.twig', [
            'reservations' => $em->getRepository(Reservation::class)->findBy(['student' => $user, 'status' => Reservation::ACTIVE]),
            'loans' => $em->getRepository(Loan::class)->findBy(['student' => $user, 'returnedAt' => null], ['dueAt' => 'ASC']),
            'availableCount' => $em->getRepository(Book::class)->count(['status' => Book::AVAILABLE]),
        ]);
    }
}

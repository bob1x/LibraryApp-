<?php
namespace App\Controller;

use App\Entity\{Author, Book, Category, Loan, Publisher, Reservation, User};
use App\Repository\BookRepository;
use App\Service\LibraryService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\Routing\Attribute\Route;

class CatalogController extends AbstractController
{
    #[Route('/books', name: 'app_books')]
    public function index(Request $request, BookRepository $repo, EntityManagerInterface $em, LibraryService $library): Response
    {
        $library->expireReservations();
        $f = [
            'q' => trim((string) $request->query->get('q', '')),
            'category' => $request->query->getInt('category') ?: null,
            'author' => $request->query->getInt('author') ?: null,
            'publisher' => $request->query->getInt('publisher') ?: null,
            'status' => $request->query->get('status') ?: null,
        ];
        return $this->render('book/catalog.html.twig', [
            'books' => $repo->search($f['q'], $f['category'], $f['author'], $f['publisher'], $f['status']),
            'f' => $f,
            'categories' => $em->getRepository(Category::class)->findBy([], ['name' => 'ASC']),
            'authors' => $em->getRepository(Author::class)->findBy([], ['fullName' => 'ASC']),
            'publishers' => $em->getRepository(Publisher::class)->findBy([], ['name' => 'ASC']),
        ]);
    }

    #[Route('/books/{id}', name: 'app_book_show', requirements: ['id' => '\d+'])]
    public function show(Book $book): Response
    {
        return $this->render('book/show.html.twig', ['book' => $book]);
    }

    #[Route('/books/{id}/reserve', name: 'app_book_reserve', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function reserve(Request $request, Book $book, LibraryService $library): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');
        if ($this->isCsrfTokenValid('reserve' . $book->id, (string) $request->request->get('_token'))) {
            /** @var User $user */
            $user = $this->getUser();
            if ($user->isAgent()) {
                $this->addFlash('warning', 'Reservations are made by students. Use a student account.');
            } else {
                try {
                    $library->reserve($book, $user);
                    $this->addFlash('success', sprintf('“%s” is held for you for 24 hours. Pick it up at the desk.', $book->title));
                } catch (\DomainException $e) {
                    $this->addFlash('danger', $e->getMessage());
                }
            }
        }
        return $this->redirectToRoute('app_book_show', ['id' => $book->id]);
    }

    #[Route('/my/activity', name: 'app_my_activity')]
    public function activity(EntityManagerInterface $em, LibraryService $library): Response
    {
        $library->expireReservations();
        $user = $this->getUser();
        return $this->render('student/activity.html.twig', [
            'reservations' => $em->getRepository(Reservation::class)->findBy(['student' => $user], ['createdAt' => 'DESC']),
            'loans' => $em->getRepository(Loan::class)->findBy(['student' => $user], ['borrowedAt' => 'DESC']),
        ]);
    }

    #[Route('/my/reservations/{id}/cancel', name: 'app_reservation_cancel', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function cancel(Request $request, Reservation $reservation, LibraryService $library): Response
    {
        if ($reservation->student !== $this->getUser()) { throw $this->createAccessDeniedException(); }
        if ($this->isCsrfTokenValid('cancel' . $reservation->id, (string) $request->request->get('_token'))) {
            try { $library->cancel($reservation); $this->addFlash('success', 'Reservation cancelled.'); }
            catch (\DomainException $e) { $this->addFlash('danger', $e->getMessage()); }
        }
        return $this->redirectToRoute('app_my_activity');
    }
}

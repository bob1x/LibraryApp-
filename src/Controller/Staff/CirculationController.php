<?php
namespace App\Controller\Staff;

use App\Entity\{Loan, Reservation, User};
use App\Repository\LoanRepository;
use App\Service\LibraryService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\Routing\Attribute\Route;

#[Route('/staff')]
class CirculationController extends AbstractController
{
    #[Route('/loans', name: 'staff_loans')]
    public function loans(Request $request, EntityManagerInterface $em, LibraryService $library): Response
    {
        $library->expireReservations();
        $filter = $request->query->get('show', 'all');
        $repo = $em->getRepository(Loan::class);
        $items = match ($filter) {
            'open' => $repo->unreturned(),
            'overdue' => $repo->overdue(),
            'returned' => $repo->createQueryBuilder('l')->where('l.returnedAt IS NOT NULL')->orderBy('l.returnedAt', 'DESC')->getQuery()->getResult(),
            default => $repo->findBy([], ['borrowedAt' => 'DESC']),
        };
        return $this->render('loan/loans.html.twig', ['loans' => $items, 'filter' => $filter]);
    }

    #[Route('/unreturned', name: 'staff_unreturned')]
    public function unreturned(LoanRepository $loans): Response
    {
        return $this->render('loan/unreturned.html.twig', ['loans' => $loans->unreturned()]);
    }

    #[Route('/reservations', name: 'staff_reservations')]
    public function reservations(EntityManagerInterface $em, LibraryService $library): Response
    {
        $library->expireReservations();
        return $this->render('loan/reservations.html.twig', [
            'active' => $em->getRepository(Reservation::class)->findBy(['status' => Reservation::ACTIVE], ['expiresAt' => 'ASC']),
            'history' => $em->getRepository(Reservation::class)->createQueryBuilder('r')->where('r.status <> :a')->setParameter('a', Reservation::ACTIVE)->orderBy('r.createdAt', 'DESC')->setMaxResults(25)->getQuery()->getResult(),
        ]);
    }

    #[Route('/reservations/{id}/lend', name: 'staff_lend', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function lend(Request $request, Reservation $reservation, LibraryService $library): Response
    {
        if ($this->isCsrfTokenValid('lend' . $reservation->id, (string) $request->request->get('_token'))) {
            try {
                $loan = $library->lend($reservation, $this->getUser());
                $this->addFlash('success', sprintf('Loan registered: “%s” → %s, due %s.', $loan->book->title, $loan->student->fullName, $loan->dueAt->format('d M Y')));
            } catch (\DomainException $e) { $this->addFlash('danger', $e->getMessage()); }
        }
        return $this->redirectToRoute('staff_reservations');
    }

    #[Route('/loans/{id}/return', name: 'staff_return', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function giveBack(Request $request, Loan $loan, LibraryService $library): Response
    {
        if ($this->isCsrfTokenValid('return' . $loan->id, (string) $request->request->get('_token'))) {
            try { $library->giveBack($loan); $this->addFlash('success', sprintf('“%s” marked as returned.', $loan->book->title)); }
            catch (\DomainException $e) { $this->addFlash('danger', $e->getMessage()); }
        }
        return $this->redirect($request->headers->get('referer') ?: $this->generateUrl('staff_loans'));
    }

    #[Route('/users', name: 'staff_users')]
    public function users(EntityManagerInterface $em): Response
    {
        $users = $em->getRepository(User::class)->findBy([], ['fullName' => 'ASC']);
        $open = $em->createQuery('SELECT IDENTITY(l.student) AS sid, COUNT(l.id) AS n FROM App\Entity\Loan l WHERE l.returnedAt IS NULL GROUP BY l.student')->getResult();
        return $this->render('loan/users.html.twig', ['users' => $users, 'open' => array_column($open, 'n', 'sid')]);
    }
}

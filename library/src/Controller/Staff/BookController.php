<?php
namespace App\Controller\Staff;

use App\Entity\Book;
use App\Form\BookType;
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\Routing\Attribute\Route;

#[Route('/staff/books', name: 'staff_book_')]
class BookController extends AbstractCrudController
{
    protected function entityClass(): string { return Book::class; }
    protected function formType(): string { return BookType::class; }
    protected function meta(): array
    {
        return ['title' => 'Books', 'singular' => 'Book', 'prefix' => 'staff_book_', 'icon' => 'bi-book', 'columns' => ['Title', 'Authors', 'Category', 'Publisher', 'Status']];
    }
    protected function cells(object $e): array { return [$e->title, $e->authorNames(), (string) $e->category, (string) $e->publisher, $e->status]; }

    #[Route('', name: 'index')]
    public function index(): Response { return $this->doIndex(); }

    #[Route('/new', name: 'new')]
    public function new(Request $request): Response { return $this->doEdit($request, null); }

    #[Route('/{id}/edit', name: 'edit', requirements: ['id' => '\d+'])]
    public function edit(Request $request, Book $entity): Response { return $this->doEdit($request, $entity); }

    #[Route('/{id}/delete', name: 'delete', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function delete(Request $request, Book $entity): Response { return $this->doDelete($request, $entity); }
}

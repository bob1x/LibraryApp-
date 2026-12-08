<?php
namespace App\Controller\Staff;

use App\Entity\Author;
use App\Form\AuthorType;
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\Routing\Attribute\Route;

#[Route('/staff/authors', name: 'staff_author_')]
class AuthorController extends AbstractCrudController
{
    protected function entityClass(): string { return Author::class; }
    protected function formType(): string { return AuthorType::class; }
    protected function meta(): array
    {
        return ['title' => 'Authors', 'singular' => 'Author', 'prefix' => 'staff_author_', 'icon' => 'bi-person-lines-fill', 'columns' => ['Name', 'Books']];
    }
    protected function cells(object $e): array { return [$e->fullName, (string) $e->books->count()]; }

    #[Route('', name: 'index')]
    public function index(): Response { return $this->doIndex(); }

    #[Route('/new', name: 'new')]
    public function new(Request $request): Response { return $this->doEdit($request, null); }

    #[Route('/{id}/edit', name: 'edit', requirements: ['id' => '\d+'])]
    public function edit(Request $request, Author $entity): Response { return $this->doEdit($request, $entity); }

    #[Route('/{id}/delete', name: 'delete', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function delete(Request $request, Author $entity): Response { return $this->doDelete($request, $entity); }
}

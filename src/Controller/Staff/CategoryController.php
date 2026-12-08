<?php
namespace App\Controller\Staff;

use App\Entity\Category;
use App\Form\CategoryType;
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\Routing\Attribute\Route;

#[Route('/staff/categories', name: 'staff_category_')]
class CategoryController extends AbstractCrudController
{
    protected function entityClass(): string { return Category::class; }
    protected function formType(): string { return CategoryType::class; }
    protected function meta(): array
    {
        return ['title' => 'Categories', 'singular' => 'Category', 'prefix' => 'staff_category_', 'icon' => 'bi-tags', 'columns' => ['Name', 'Description', 'Books']];
    }
    protected function cells(object $e): array { return [$e->name, (string) $e->description, (string) $e->books->count()]; }

    #[Route('', name: 'index')]
    public function index(): Response { return $this->doIndex(); }

    #[Route('/new', name: 'new')]
    public function new(Request $request): Response { return $this->doEdit($request, null); }

    #[Route('/{id}/edit', name: 'edit', requirements: ['id' => '\d+'])]
    public function edit(Request $request, Category $entity): Response { return $this->doEdit($request, $entity); }

    #[Route('/{id}/delete', name: 'delete', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function delete(Request $request, Category $entity): Response { return $this->doDelete($request, $entity); }
}

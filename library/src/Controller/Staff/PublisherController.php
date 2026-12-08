<?php
namespace App\Controller\Staff;

use App\Entity\Publisher;
use App\Form\PublisherType;
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\Routing\Attribute\Route;

#[Route('/staff/publishers', name: 'staff_publisher_')]
class PublisherController extends AbstractCrudController
{
    protected function entityClass(): string { return Publisher::class; }
    protected function formType(): string { return PublisherType::class; }
    protected function meta(): array
    {
        return ['title' => 'Publishers', 'singular' => 'Publisher', 'prefix' => 'staff_publisher_', 'icon' => 'bi-building', 'columns' => ['Name', 'Country', 'Books']];
    }
    protected function cells(object $e): array { return [$e->name, (string) $e->country, (string) $e->books->count()]; }

    #[Route('', name: 'index')]
    public function index(): Response { return $this->doIndex(); }

    #[Route('/new', name: 'new')]
    public function new(Request $request): Response { return $this->doEdit($request, null); }

    #[Route('/{id}/edit', name: 'edit', requirements: ['id' => '\d+'])]
    public function edit(Request $request, Publisher $entity): Response { return $this->doEdit($request, $entity); }

    #[Route('/{id}/delete', name: 'delete', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function delete(Request $request, Publisher $entity): Response { return $this->doDelete($request, $entity); }
}

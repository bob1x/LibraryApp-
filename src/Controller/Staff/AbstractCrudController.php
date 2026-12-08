<?php
namespace App\Controller\Staff;

use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request, Response};

/** Shared list / create / edit / delete behaviour for catalogue reference data. */
abstract class AbstractCrudController extends AbstractController
{
    public function __construct(protected EntityManagerInterface $em) {}

    abstract protected function entityClass(): string;
    abstract protected function formType(): string;
    /** title, singular, prefix (route prefix), icon, columns[] */
    abstract protected function meta(): array;
    /** @return array<int,string> one cell per column */
    abstract protected function cells(object $entity): array;

    protected function doIndex(): Response
    {
        $rows = array_map(fn ($e) => ['id' => $e->id, 'cells' => $this->cells($e)], $this->em->getRepository($this->entityClass())->findBy([], ['id' => 'DESC']));
        return $this->render('crud/index.html.twig', ['meta' => $this->meta(), 'rows' => $rows]);
    }

    protected function doEdit(Request $request, ?object $entity): Response
    {
        $isNew = $entity === null;
        $class = $this->entityClass();
        $entity ??= new $class();
        $form = $this->createForm($this->formType(), $entity);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->em->persist($entity);
            $this->em->flush();
            $this->addFlash('success', sprintf('%s %s.', $this->meta()['singular'], $isNew ? 'created' : 'updated'));
            return $this->redirectToRoute($this->meta()['prefix'] . 'index');
        }
        return $this->render('crud/form.html.twig', ['meta' => $this->meta(), 'form' => $form, 'isNew' => $isNew, 'entity' => $entity]);
    }

    protected function doDelete(Request $request, object $entity): Response
    {
        if ($this->isCsrfTokenValid('delete' . $entity->id, (string) $request->request->get('_token'))) {
            try {
                $this->em->remove($entity);
                $this->em->flush();
                $this->addFlash('success', $this->meta()['singular'] . ' deleted.');
            } catch (ForeignKeyConstraintViolationException) {
                $this->addFlash('danger', 'This record is still in use (books or loans reference it), so it cannot be deleted.');
            }
        }
        return $this->redirectToRoute($this->meta()['prefix'] . 'index');
    }
}

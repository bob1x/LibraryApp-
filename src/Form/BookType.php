<?php
namespace App\Form;

use App\Entity\{Author, Book, Category, Publisher};
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\{IntegerType, TextType, TextareaType};
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class BookType extends AbstractType
{
    public function buildForm(FormBuilderInterface $b, array $o): void
    {
        $b->add('title', TextType::class)
          ->add('isbn', TextType::class, ['required' => false, 'label' => 'ISBN'])
          ->add('publicationYear', IntegerType::class, ['required' => false, 'label' => 'Year'])
          ->add('category', EntityType::class, ['class' => Category::class, 'choice_label' => 'name', 'placeholder' => 'Choose a category'])
          ->add('publisher', EntityType::class, ['class' => Publisher::class, 'choice_label' => 'name', 'placeholder' => 'Choose a publisher'])
          ->add('authors', EntityType::class, [
              'class' => Author::class, 'choice_label' => 'fullName', 'multiple' => true, 'required' => false,
              'attr' => ['size' => 6], 'help' => 'Hold Ctrl / Cmd to select several authors.',
          ])
          ->add('summary', TextareaType::class, ['required' => false, 'attr' => ['rows' => 5]]);
    }
    public function configureOptions(OptionsResolver $r): void { $r->setDefaults(['data_class' => Book::class]); }
}

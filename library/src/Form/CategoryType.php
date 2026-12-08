<?php
namespace App\Form;

use App\Entity\Category;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\{TextType, TextareaType};
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class CategoryType extends AbstractType
{
    public function buildForm(FormBuilderInterface $b, array $o): void
    {
        $b->add('name', TextType::class, ['label' => 'Name'])
          ->add('description', TextareaType::class, ['required' => false, 'attr' => ['rows' => 3]]);
    }
    public function configureOptions(OptionsResolver $r): void { $r->setDefaults(['data_class' => Category::class]); }
}

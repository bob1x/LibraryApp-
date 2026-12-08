<?php
namespace App\Form;

use App\Entity\Author;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\{TextType, TextareaType};
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class AuthorType extends AbstractType
{
    public function buildForm(FormBuilderInterface $b, array $o): void
    {
        $b->add('fullName', TextType::class, ['label' => 'Full name'])
          ->add('biography', TextareaType::class, ['required' => false, 'attr' => ['rows' => 4]]);
    }
    public function configureOptions(OptionsResolver $r): void { $r->setDefaults(['data_class' => Author::class]); }
}

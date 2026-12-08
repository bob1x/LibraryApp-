<?php
namespace App\Form;

use App\Entity\Publisher;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class PublisherType extends AbstractType
{
    public function buildForm(FormBuilderInterface $b, array $o): void
    {
        $b->add('name', TextType::class)->add('country', TextType::class, ['required' => false]);
    }
    public function configureOptions(OptionsResolver $r): void { $r->setDefaults(['data_class' => Publisher::class]); }
}

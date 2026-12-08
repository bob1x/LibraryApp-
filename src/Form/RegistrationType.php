<?php
namespace App\Form;

use App\Entity\User;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\{EmailType, PasswordType, RepeatedType, TextType};
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\{Length, NotBlank};

class RegistrationType extends AbstractType
{
    public function buildForm(FormBuilderInterface $b, array $o): void
    {
        $b->add('fullName', TextType::class, ['label' => 'Full name'])
          ->add('studentNumber', TextType::class, ['required' => false, 'label' => 'Student number'])
          ->add('email', EmailType::class)
          ->add('plainPassword', RepeatedType::class, [
              'type' => PasswordType::class, 'mapped' => false,
              'first_options' => ['label' => 'Password'], 'second_options' => ['label' => 'Repeat password'],
              'invalid_message' => 'The two passwords must match.',
              'constraints' => [new NotBlank(), new Length(min: 6, minMessage: 'Use at least 6 characters.')],
          ]);
    }
    public function configureOptions(OptionsResolver $r): void { $r->setDefaults(['data_class' => User::class]); }
}

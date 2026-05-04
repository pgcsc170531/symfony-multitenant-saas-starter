<?php

namespace App\Form;

use App\Entity\Landlord\Tenant;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

class TenantType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            // --- SECTION 1: STORE DETAILS ---
            ->add('name', TextType::class, [
                'label' => 'Store Name',
                'attr' => ['placeholder' => 'e.g. Genesis Supermarket']
            ])
            ->add('subdomain', TextType::class, [
                'label' => 'Subdomain',
                'attr' => ['placeholder' => 'genesis']
            ])
            ->add('isActive', CheckboxType::class, [
                'label' => 'Store is Active',
                'required' => false,
                'data' => true,
            ])

            // --- SECTION 2: OWNER ACCOUNT ---
            ->add('ownerName', TextType::class, [
                // 🟢 FIXED: Removed 'mapped => false'. Symfony will now auto-link this to the DB!
                'label' => 'Owner Full Name',
                'constraints' => [new NotBlank()],
            ])
            ->add('ownerEmail', EmailType::class, [
                // 🟢 FIXED: Removed 'mapped => false'.
                'label' => 'Owner Email',
                'constraints' => [new NotBlank()],
            ])
            ->add('ownerPassword', PasswordType::class, [
                'mapped' => false, // 🟢 KEPT AS FALSE: We must manually hash this in the controller
                'label' => 'Initial Password',
                'constraints' => [new NotBlank(), new Length(['min' => 6])],
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Tenant::class,
        ]);
    }
}
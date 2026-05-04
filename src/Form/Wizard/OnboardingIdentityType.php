<?php

namespace App\Form\Wizard;

// 🟢 Make sure this points to your new StoreSetting entity!
use App\Entity\Tenant\StoreSetting; 
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ColorType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\File;
use Symfony\Component\Validator\Constraints\NotBlank;

class OnboardingIdentityType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            // 1. Core Identity
            ->add('name', TextType::class, [
                'label' => 'Store / Business Name',
                'attr' => ['placeholder' => 'e.g. Genesis Supermarket'],
                'constraints' => [new NotBlank()]
            ])

            // 2. Branding
            ->add('primaryColor', ColorType::class, [
                'label' => 'Brand Color (For POS & Receipts)',
                'html5' => true,
                'attr' => ['class' => 'h-10 w-full cursor-pointer']
            ])
            ->add('logoFile', FileType::class, [
                'label' => 'Store Logo',
                'mapped' => false,
                'required' => false,
                'constraints' => [
                    new File([
                        'maxSize' => '2M',
                        'mimeTypes' => ['image/jpeg', 'image/png'],
                        'mimeTypesMessage' => 'Please upload a valid image (JPEG/PNG)',
                    ])
                ],
            ])

            // 3. Contact Info (For Receipts)
            ->add('email', EmailType::class, ['required' => false])
            ->add('phoneNumber', TelType::class, ['required' => false])
            ->add('address', TextareaType::class, ['required' => false, 'attr' => ['rows' => 2]]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => StoreSetting::class, // 🟢 Updated to match your new entity
        ]);
    }
}
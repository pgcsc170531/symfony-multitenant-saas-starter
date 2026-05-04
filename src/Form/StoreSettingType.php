<?php

namespace App\Form;

// 🟢 Make sure this points to your newly renamed StoreSetting entity!
use App\Entity\Tenant\StoreSetting; 
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ColorType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\File;

class StoreSettingType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            // === 1. GENERAL INFO ===
            ->add('name', TextType::class, ['label' => 'Store/Company Name'])
            ->add('email', EmailType::class, ['label' => 'Official Support Email'])
            ->add('phoneNumber', TextType::class, ['label' => 'Customer Service Number'])
            ->add('address', TextareaType::class, [
                'label' => 'Physical Address (Appears on Receipts)', 
                'attr' => ['rows' => 3]
            ])
            ->add('website', UrlType::class, ['required' => false])
            
            // === 2. BRANDING ===
            ->add('primaryColor', ColorType::class, [
                'label' => 'Brand Color (For POS Header & Receipts)',
                'required' => false,
            ])
            ->add('logoFile', FileType::class, [
                'label' => 'Store Logo (PNG/JPG)',
                'mapped' => false,
                'required' => false,
                'constraints' => [
                    new File([
                        'maxSize' => '2M',
                        'mimeTypes' => ['image/jpeg', 'image/png'],
                    ])
                ],
            ])

            // === 3. BANKING DETAILS (For B2B Invoices & Transfers) ===
            ->add('bankName', TextType::class, [
                'label' => 'Bank Name',
                'required' => false,
                'attr' => ['placeholder' => 'e.g. Zenith Bank']
            ])
            ->add('accountNumber', TextType::class, [
                'label' => 'Account Number',
                'required' => false,
                'attr' => ['placeholder' => 'e.g. 1012345678']
            ])
            ->add('accountName', TextType::class, [
                'label' => 'Account Name',
                'required' => false,
                'attr' => ['placeholder' => 'e.g. Genesis Supermarket']
            ])

            // === 4. NOTIFICATIONS ===
            // Note: Ensure you rename 'smsOnEnrollment' to 'smsOnSale' in your StoreSetting entity!
            ->add('smsOnSale', CheckboxType::class, [
                'label' => 'Send SMS Digital Receipts',
                'required' => false,
                'help' => 'Automatically send an SMS receipt to customers upon checkout (Standard rates apply).'
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => StoreSetting::class]);
    }
}
<?php

namespace App\Form\Landlord;

use App\Entity\Landlord\Plan;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;

class PlanType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'Plan Name',
                'attr' => ['placeholder' => 'e.g. Starter, Pro'],
                'help' => 'The public name of the package.'
            ])
            ->add('price', MoneyType::class, [
                'currency' => '',
                'label' => 'Subscription Price (₦)',
                'attr' => ['placeholder' => '15000'],
                'divisor' => 1,
            ])
            ->add('durationMonths', IntegerType::class, [
                'label' => 'Duration (Months)',
                'data' => 1,
                'help' => 'Standard billing cycle is 1 month.'
            ])
            
            // 🟢 CHANGED: Replaced Student Limits with Retail Limits
            ->add('maxUsers', IntegerType::class, [
                'label' => 'Max Cashiers/Users',
                'required' => false,
                'help' => 'Leave empty for Unlimited users.'
            ])
            ->add('maxProducts', IntegerType::class, [
                'label' => 'Max Inventory Products',
                'required' => false,
                'help' => 'Leave empty for Unlimited inventory.'
            ])
            
            ->add('freeCreditAmount', MoneyType::class, [
                'currency' => '',
                'label' => 'Free SMS/WhatsApp Credit (₦)',
                'data' => 0,
                'help' => 'Bonus wallet balance given upon payment.'
            ])
            ->add('isTrial', CheckboxType::class, [
                'label' => 'Is this the Free Trial Plan?',
                'required' => false,
                'help' => 'If checked, new stores will be automatically assigned to this plan upon signup.',
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Plan::class,
        ]);
    }
}
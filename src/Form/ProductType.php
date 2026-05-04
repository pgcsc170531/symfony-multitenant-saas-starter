<?php

namespace App\Form;

use App\Entity\Tenant\Product;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class ProductType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, ['label' => 'Item Name'])
            ->add('category', ChoiceType::class, [
                'choices' => [
                    'General Items' => 'GENERAL',
                    'Groceries & Food' => 'GROCERIES',
                    'Electronics' => 'ELECTRONICS',
                    'Clothing & Accessories' => 'CLOTHING',
                    'Other' => 'OTHER'
                ]
            ])
            ->add('stockQuantity', IntegerType::class, [
                'label' => 'Quantity in Stock',
                'attr' => ['min' => 0]
            ])
            ->add('unitPrice', MoneyType::class, [
                'currency' => '',
                'label' => 'Selling Price (₦)'
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Product::class]);
    }
}
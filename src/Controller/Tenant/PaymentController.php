<?php

namespace App\Controller\Tenant;

use App\Entity\Tenant\Payment;
use App\Entity\Tenant\StoreSetting;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/finance/payment')]
class PaymentController extends AbstractController
{
    #[Route('/', name: 'app_tenant_payment_index', methods: ['GET'])]
    public function index(EntityManagerInterface $em): Response
    {
        // List all received payments/transactions
        $payments = $em->getRepository(Payment::class)->findBy([], ['createdAt' => 'DESC']);

        return $this->render('tenant/payment/index.html.twig', [
            'payments' => $payments,
        ]);
    }

    #[Route('/receipt/{id}', name: 'app_tenant_payment_receipt_walkin')]
    public function walkInReceipt(Payment $payment, EntityManagerInterface $em): Response
    {
        $invoice = $payment->getInvoice();

        // 🟢 Fully closed render array and function!
        return $this->render('tenant/payment/walkin_receipt.html.twig', [
            'payment' => $payment,
            'invoice' => $invoice,
            'buyerName' => $invoice->getBuyerName(), 
            'liveSchool' => $em->getRepository(StoreSetting::class)->findOneBy([]),
        ]);
    }
}
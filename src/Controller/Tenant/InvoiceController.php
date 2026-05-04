<?php

namespace App\Controller\Tenant;

use App\Entity\Tenant\Invoice;
use App\Entity\Tenant\StoreSetting; 
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/finance/invoice')]
class InvoiceController extends AbstractController
{
    #[Route('/', name: 'app_tenant_invoice_index', methods: ['GET'])]
    public function index(EntityManagerInterface $em): Response
    {
        // Fetch all retail sales/invoices
        $invoices = $em->getRepository(Invoice::class)->findBy([], ['createdAt' => 'DESC']);

        return $this->render('tenant/invoice/index.html.twig', [
            'invoices' => $invoices,
        ]);
    }

    #[Route('/{id}', name: 'app_tenant_invoice_show', methods: ['GET'])]
    public function show(Invoice $invoice, EntityManagerInterface $em): Response
    {
        // Fetch store settings for the receipt header
        $liveStore = $em->getRepository(StoreSetting::class)->findOneBy([]);

        return $this->render('tenant/invoice/show.html.twig', [
            'invoice' => $invoice,
            'liveSchool' => $liveStore, // Kept this variable name to avoid breaking your Twig template
        ]);
    }
}
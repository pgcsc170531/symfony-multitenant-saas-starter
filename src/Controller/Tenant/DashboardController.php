<?php

namespace App\Controller\Tenant;

use App\Entity\Tenant\Invoice;
use App\Entity\Tenant\Payment;
use App\Entity\Tenant\Product;
use App\Entity\Tenant\StoreSetting;
use App\Entity\Landlord\Tenant as LandlordTenant; 
use Doctrine\Persistence\ManagerRegistry;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

class DashboardController extends AbstractController
{
    #[Route('/', name: 'app_tenant_dashboard', methods: ['GET'])]
    #[IsGranted('IS_AUTHENTICATED_FULLY')]
    public function index(EntityManagerInterface $em, ManagerRegistry $doctrine): Response 
    {
        /** @var \App\Entity\Tenant\User $user */
        $user = $this->getUser();
        $subdomain = null;

        // 1. Get the Subdomain to identify the store
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $parts = explode('.', $host);
        $subdomain = $parts[0]; 

        // 2. Fetch the Landlord Entity (for Subscription status & Wallet)
        $landlordTenant = $doctrine->getManager('landlord')
            ->getRepository(LandlordTenant::class)
            ->findOneBy(['subdomain' => $subdomain]);

        // 3. Get Store Name & User Name
        $storeName = 'My Store'; 
        $userName = $user ? $user->getFullName() : 'User';

        $settings = $em->getRepository(StoreSetting::class)->findAll();
        if (count($settings) > 0) {
            // 🚀 FIXED: Changed from getStoreName() to getName()
            $storeName = $settings[0]->getName() ?? 'My Store';
        }

        // ========================================================
        // 📊 POS METRICS (For Dashboard View)
        // ========================================================

        // A. Total Products in Inventory
        $productCount = $em->getRepository(Product::class)->count([]);

        // B. Total Outstanding Debt (Unpaid Invoices)
        $qbTotal = $em->createQueryBuilder();
        $totalInvoiced = $qbTotal->select('SUM(i.totalAmount)')
            ->from(Invoice::class, 'i')
            ->getQuery()->getSingleScalarResult() ?? 0;

        $qbPaid = $em->createQueryBuilder();
        $totalPaid = $qbPaid->select('SUM(i.paidAmount)')
            ->from(Invoice::class, 'i')
            ->getQuery()->getSingleScalarResult() ?? 0;

        $totalDebt = $totalInvoiced - $totalPaid;

        // C. Today's Revenue (Cash In Today)
        $today = new \DateTime('today 00:00:00');
        $qbToday = $em->createQueryBuilder();
        $cashInToday = $qbToday->select('SUM(p.amount)')
            ->from(Payment::class, 'p')
            ->where('p.createdAt >= :today')
            ->setParameter('today', $today)
            ->getQuery()->getSingleScalarResult() ?? 0;

        // D. Low Stock Alerts
        $lowStock = $em->getRepository(Product::class)->createQueryBuilder('p')
            ->where('p.stockQuantity < 5')
            ->orderBy('p.stockQuantity', 'ASC')
            ->getQuery()->getResult();
            
        // E. Recent Unpaid Invoices
        $debtors = $em->getRepository(Invoice::class)->findBy(
            ['status' => 'UNPAID'],
            ['createdAt' => 'DESC'],
            5 
        );

        return $this->render('tenant/dashboard/index.html.twig', [
            'landlordTenant' => $landlordTenant, 
            'productCount'   => $productCount,
            'totalDebt'      => $totalDebt,
            'cashInToday'    => $cashInToday,
            'lowStock'       => $lowStock,
            'debtors'        => $debtors,
            'store_name'     => $storeName,
            'user_name'      => $userName,
            'show_onboarding_modal' => ($productCount === 0), // Show onboarding if inventory is empty
        ]);
    }
}
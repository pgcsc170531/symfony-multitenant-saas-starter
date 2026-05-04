<?php

namespace App\Controller\Landlord;

use App\Entity\Landlord\Tenant;
use App\Entity\Landlord\Subscription;
use App\Entity\Landlord\SubscriptionPayment;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin')]
#[IsGranted('ROLE_SUPER_ADMIN')]
class DashboardController extends AbstractController
{
    #[Route('/', name: 'app_landlord_dashboard')]
    public function index(ManagerRegistry $registry): Response
    {
        $em = $registry->getManager('landlord');

        $tenantCount = $em->getRepository(Tenant::class)->count([]);

        $activeSubsCount = $em->createQueryBuilder()
            ->select('count(s.id)')->from(Subscription::class, 's')
            ->where('s.status = :status')->andWhere('s.endDate > :now')
            ->setParameter('status', 'ACTIVE')->setParameter('now', new \DateTime())
            ->getQuery()->getSingleScalarResult();

        $expiringCount = $em->createQueryBuilder()
            ->select('count(s.id)')->from(Subscription::class, 's')
            ->where('s.status = :status')->andWhere('s.endDate BETWEEN :now AND :soon')
            ->setParameter('status', 'ACTIVE')
            ->setParameter('now', new \DateTime())
            ->setParameter('soon', (new \DateTime())->modify('+14 days'))
            ->getQuery()->getSingleScalarResult();

        $totalWalletBalance = $em->createQueryBuilder()
            ->select('SUM(t.walletBalance)')->from(Tenant::class, 't')
            ->getQuery()->getSingleScalarResult() ?? 0;

        // 🟢 RESTORED: Calculate Pending Revenue from Verifying Payments
        $pendingRevenue = $em->createQueryBuilder()
            ->select('SUM(p.amount)')->from(SubscriptionPayment::class, 'p')
            ->where('p.status = :status')
            ->setParameter('status', 'VERIFYING')
            ->getQuery()->getSingleScalarResult() ?? 0;

        $verificationQueue = $em->getRepository(SubscriptionPayment::class)->findBy(
            ['status' => 'VERIFYING'], ['createdAt' => 'ASC'], 5
        );

        $recentActivity = $em->getRepository(SubscriptionPayment::class)->findBy(
            ['status' => 'APPROVED'], ['verifiedAt' => 'DESC'], 5
        );

        return $this->render('landlord/dashboard/index.html.twig', [
            'tenant_count' => $tenantCount,
            'active_subs_count' => $activeSubsCount,
            'expiring_count' => $expiringCount,
            'total_wallet_balance' => $totalWalletBalance,
            'pending_revenue' => $pendingRevenue, // 🟢 RESTORED: Passed to the Twig Template
            'verification_queue' => $verificationQueue,
            'recent_activity' => $recentActivity,
        ]);
    }
}
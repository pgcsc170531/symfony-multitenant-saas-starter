<?php

namespace App\Controller\Landlord;

use App\Entity\Landlord\Agent;
use App\Entity\Landlord\SubscriptionPayment;
use App\Entity\Landlord\SupportTicket; 
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/agent')]
#[IsGranted('ROLE_AGENT')]
class AgentDashboardController extends AbstractController
{
    #[Route('/dashboard', name: 'app_agent_dashboard')]
    public function index(
        #[Autowire(service: 'doctrine.orm.landlord_entity_manager')]
        EntityManagerInterface $em
    ): Response {
        /** @var Agent $agent */
        $agent = $this->getUser();
        $tenants = $agent->getTenants();

        $pendingPayments = $em->getRepository(SubscriptionPayment::class)->createQueryBuilder('p')
            ->join('p.tenant', 't')
            ->where('t.agent = :agent')
            ->andWhere('p.status = :status')
            ->setParameter('agent', $agent)
            ->setParameter('status', 'VERIFYING')
            ->orderBy('p.createdAt', 'DESC')
            ->getQuery()->getResult();

        $openTickets = $em->getRepository(SupportTicket::class)->createQueryBuilder('tkt')
            ->join('tkt.tenant', 't')
            ->where('t.agent = :agent')
            ->andWhere('tkt.status = :status')
            ->setParameter('agent', $agent)
            ->setParameter('status', 'OPEN')
            ->orderBy('tkt.createdAt', 'DESC')
            ->getQuery()->getResult();

        return $this->render('landlord/agent/dashboard/index.html.twig', [
            'tenants' => $tenants,
            'pending_payments' => $pendingPayments,
            'open_tickets' => $openTickets,
        ]);
    }
}
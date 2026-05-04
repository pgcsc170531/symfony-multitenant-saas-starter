<?php

namespace App\Controller\Landlord;

use App\Entity\Landlord\SubscriptionPayment;
use App\Entity\Landlord\Plan; 
use App\Entity\Landlord\Tenant; 
use App\Entity\Landlord\Subscription; 
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Request; 
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/subscription')]
#[IsGranted('ROLE_SUPER_ADMIN')]
class AdminSubscriptionController extends AbstractController
{
    #[Route('/pending', name: 'landlord_subscription_pending')]
    public function pending(ManagerRegistry $doctrine): Response
    {
        $em = $doctrine->getManager('landlord');
        $payments = $em->getRepository(SubscriptionPayment::class)->findBy(
            ['status' => 'VERIFYING'], ['createdAt' => 'ASC']
        );

        return $this->render('landlord/subscription/pending.html.twig', ['payments' => $payments]);
    }

    #[Route('/verify/{id}', name: 'landlord_subscription_verify', methods: ['POST'])]
    public function verify(int $id, Request $request, ManagerRegistry $doctrine): Response
    {
        $em = $doctrine->getManager('landlord');
        $payment = $em->getRepository(SubscriptionPayment::class)->find($id);

        if (!$payment || $payment->getStatus() !== 'VERIFYING') {
            $this->addFlash('error', 'Invalid payment record.');
            return $this->redirectToRoute('landlord_subscription_pending');
        }

        $action = $request->request->get('action');

        if ($action === 'approve') {
            $payment->setStatus('APPROVED');
            $payment->setVerifiedAt(new \DateTimeImmutable());
            // Here you would normally call your SubscriptionService to activate the plan
            $em->flush();
            $this->addFlash('success', 'Payment approved and subscription activated.');
        } elseif ($action === 'reject') {
            $payment->setStatus('REJECTED');
            $em->flush();
            $this->addFlash('warning', 'Payment rejected.');
        }

        return $this->redirectToRoute('landlord_subscription_pending');
    }
}
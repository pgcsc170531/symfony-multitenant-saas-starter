<?php

namespace App\Controller\Tenant;

use App\Entity\Landlord\Plan;
use App\Entity\Landlord\SubscriptionPayment;
use App\Entity\Landlord\Tenant as LandlordTenant; 
use App\Form\TenantSubscriptionPaymentType;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\String\Slugger\SluggerInterface;
use Symfony\Component\HttpFoundation\File\Exception\FileException;

#[Route('/subscription')]
class SubscriptionController extends AbstractController
{
   #[Route('/', name: 'tenant_subscription_index', methods: ['GET'])]
    public function index(ManagerRegistry $doctrine): Response
    {
        $landlordEm = $doctrine->getManager('landlord');
        
        $currentTenant = $this->getLandlordTenant($doctrine);
        $currentSubscription = $currentTenant->getSubscription();

        $plans = $landlordEm->createQueryBuilder()
            ->select('p')
            ->from(Plan::class, 'p')
            ->where('p.price > 0') 
            ->orderBy('p.price', 'ASC')
            ->getQuery()
            ->getResult();

        return $this->render('tenant/subscription/index.html.twig', [
            'currentSubscription' => $currentSubscription,
            'tenant' => $currentTenant, 
            'plans' => $plans
        ]);
    }

    #[Route('/pay/{planId}', name: 'tenant_subscription_pay', methods: ['GET', 'POST'])]
    public function pay(int $planId, Request $request, ManagerRegistry $doctrine, SluggerInterface $slugger): Response
    {
        $landlordEm = $doctrine->getManager('landlord');
        $plan = $landlordEm->getRepository(Plan::class)->find($planId);

        if (!$plan) {
            throw $this->createNotFoundException('Plan not found.');
        }

        $tenant = $this->getLandlordTenant($doctrine);

        $payment = new SubscriptionPayment();
        $payment->setTenant($tenant); 
        $payment->setPlan($plan);
        $payment->setAmount($plan->getPrice());

        $form = $this->createForm(TenantSubscriptionPaymentType::class, $payment);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $proofFile = $form->get('proofOfPayment')->getData();

            if ($proofFile) {
                $originalFilename = pathinfo($proofFile->getClientOriginalName(), PATHINFO_FILENAME);
                $newFilename = $slugger->slug($originalFilename).'-'.uniqid().'.'.$proofFile->guessExtension();

                try {
                    $proofFile->move(
                        $this->getParameter('subscription_receipts_directory'),
                        $newFilename
                    );
                    $payment->setProofOfPayment($newFilename);
                    $landlordEm->persist($payment);
                    $landlordEm->flush();

                    $this->addFlash('success', 'Payment proof submitted successfully! Awaiting verification.');
                    return $this->redirectToRoute('tenant_subscription_index');
                } catch (FileException $e) {
                    $this->addFlash('error', 'Failed to upload receipt.');
                }
            }
        }

        return $this->render('tenant/subscription/pay.html.twig', [
            'plan' => $plan,
            'form' => $form->createView(),
        ]);
    }

    private function getLandlordTenant(ManagerRegistry $doctrine): LandlordTenant
    {
        $landlordEm = $doctrine->getManager('landlord');
        $user = $this->getUser();
        
        $tenantSetting = method_exists($user, 'getTenant') ? $user->getTenant() : clone $user->getSchool(); 
        $subdomain = method_exists($tenantSetting, 'getSubdomain') ? $tenantSetting->getSubdomain() : null;

        if (!$subdomain) {
             $host = $_SERVER['HTTP_HOST'];
             $parts = explode('.', $host);
             $subdomain = $parts[0];
        }

        if (empty($subdomain)) {
            throw $this->createNotFoundException('CRITICAL: Could not find Tenant Subdomain.');
        }

        $landlordTenant = $landlordEm->getRepository(LandlordTenant::class)->findOneBy([
            'subdomain' => $subdomain
        ]);

        if (!$landlordTenant) {
            throw $this->createNotFoundException("Configuration Error: No Landlord Account matches subdomain '{$subdomain}'.");
        }

        return $landlordTenant;
    }
}
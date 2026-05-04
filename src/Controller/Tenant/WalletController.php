<?php

namespace App\Controller\Tenant;

use App\Entity\Landlord\Tenant as LandlordTenant; 
use App\Entity\Landlord\CreditRequest; 
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\String\Slugger\SluggerInterface;
use Symfony\Component\HttpFoundation\File\Exception\FileException;

#[Route('/wallet')]
class WalletController extends AbstractController
{
    #[Route('/', name: 'tenant_wallet_index', methods: ['GET'])]
    public function index(ManagerRegistry $doctrine): Response
    {
        $tenant = $this->getLandlordTenant($doctrine);

        $transactions = $tenant->getWalletTransactions();

        $pendingRequests = $doctrine->getManager('landlord')
            ->getRepository(CreditRequest::class)
            ->findBy(['tenant' => $tenant, 'status' => 'PENDING']); 

        return $this->render('tenant/wallet/index.html.twig', [
            'tenant' => $tenant, 
            'transactions' => $transactions,
            'pendingRequests' => $pendingRequests
        ]);
    }

    #[Route('/top-up', name: 'tenant_wallet_topup', methods: ['POST'])]
    public function initiateTopUp(Request $request, ManagerRegistry $doctrine): Response
    {
        $amount = (float) $request->request->get('amount');

        if ($amount < 1000) {
            $this->addFlash('error', 'Minimum top-up is ₦1,000');
            return $this->redirectToRoute('tenant_wallet_index');
        }

        $tenant = $this->getLandlordTenant($doctrine);

        $creditRequest = new CreditRequest();
        $creditRequest->setTenant($tenant); 
        $creditRequest->setAmount((string) $amount);

        $em = $doctrine->getManager('landlord');
        $em->persist($creditRequest);
        $em->flush();

        return $this->redirectToRoute('tenant_wallet_pay', ['id' => $creditRequest->getId()]);
    }

    #[Route('/pay/{id}', name: 'tenant_wallet_pay', methods: ['GET', 'POST'])]
    public function payTopUp(int $id, Request $request, ManagerRegistry $doctrine, SluggerInterface $slugger): Response
    {
        $em = $doctrine->getManager('landlord');
        $creditRequest = $em->getRepository(CreditRequest::class)->find($id);

        if (!$creditRequest || $creditRequest->getStatus() !== 'PENDING') {
            $this->addFlash('error', 'Invalid or expired top-up request.');
            return $this->redirectToRoute('tenant_wallet_index');
        }

        if ($request->isMethod('POST')) {
            $proofFile = $request->files->get('proofOfPayment');

            if ($proofFile) {
                $originalFilename = pathinfo($proofFile->getClientOriginalName(), PATHINFO_FILENAME);
                $newFilename = $slugger->slug($originalFilename).'-'.uniqid().'.'.$proofFile->guessExtension();

                try {
                    $proofFile->move(
                        $this->getParameter('wallet_receipts_directory'),
                        $newFilename
                    );
                    
                    $creditRequest->setProofFilename($newFilename);
                    $em->flush();

                    $this->addFlash('success', 'Payment proof uploaded! Admin will review shortly.');
                    return $this->redirectToRoute('tenant_wallet_index');
                } catch (FileException $e) {
                    $this->addFlash('error', 'Upload failed: ' . $e->getMessage());
                }
            } else {
                $this->addFlash('error', 'Please select a file.');
            }
        }

        return $this->render('tenant/wallet/payment.html.twig', [
            'creditRequest' => $creditRequest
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

        $tenant = $landlordEm->getRepository(LandlordTenant::class)->findOneBy(['subdomain' => $subdomain]);

        if (!$tenant) {
            throw $this->createNotFoundException('Wallet account not found.');
        }

        return $tenant;
    }
}
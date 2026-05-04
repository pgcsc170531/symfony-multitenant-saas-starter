<?php

namespace App\Controller;

use App\Entity\Tenant\StoreSetting; 
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

class SecurityController extends AbstractController
{
    #[Route(path: '/login', name: 'app_login')]
    public function login(AuthenticationUtils $authenticationUtils, EntityManagerInterface $em): Response
    {
        // 1. If already logged in, redirect to the POS dashboard
        if ($this->getUser()) {
            return $this->redirectToRoute('app_tenant_dashboard');
        }

        $error = $authenticationUtils->getLastAuthenticationError();
        $lastUsername = $authenticationUtils->getLastUsername();

        // 2. Fetch Store Branding for the Login Screen
        $store = null;
        try {
            $settings = $em->getRepository(StoreSetting::class)->findAll();
            if (count($settings) > 0) {
                $store = $settings[0]; 
            }
        } catch (\Exception $e) {
            $store = null;
        }

        return $this->render('security/login.html.twig', [
            'last_username' => $lastUsername,
            'error' => $error,
            'store' => $store, // 🟢 Passed to Twig to show the store logo
        ]);
    }

    #[Route(path: '/logout', name: 'app_logout')]
    public function logout(): void
    {
        throw new \LogicException('This method can be blank - it will be intercepted by the logout key on your firewall.');
    }
}
<?php

namespace App\Controller\Tenant;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

// This ensures subdomains hit the tenant app
#[Route('/', name: 'app_tenant_home', host: '{subdomain}.localhost')]
class HomeController extends AbstractController
{
    #[Route('/', name: 'app_tenant_home_index')]
    public function index(): Response
    {
        // Immediately route the user to their store dashboard
        return $this->redirectToRoute('app_tenant_dashboard');
    }
}
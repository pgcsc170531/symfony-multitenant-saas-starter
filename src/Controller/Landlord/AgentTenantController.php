<?php

namespace App\Controller\Landlord;

use App\Entity\Landlord\Tenant;
use App\Entity\Landlord\Agent;
use App\Entity\Landlord\Plan;
use App\Entity\Tenant\User;
use App\Entity\Tenant\StoreSetting;
use App\Form\TenantType;
use App\Service\SubscriptionService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Doctrine\DBAL\DriverManager;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/agent/stores')]
#[IsGranted('ROLE_AGENT')] 
class AgentTenantController extends AbstractController
{
    #[Route('/', name: 'app_agent_tenant_index', methods: ['GET'])]
    public function index(ManagerRegistry $doctrine): Response
    {
        /** @var Agent $agent */
        $agent = $this->getUser();
        $tenants = $doctrine->getManager('landlord')
            ->getRepository(Tenant::class)
            ->findBy(['agent' => $agent], ['createdAt' => 'DESC']);

        return $this->render('landlord/agent/tenant/index.html.twig', [
            'tenants' => $tenants,
        ]);
    }

    #[Route('/{id}', name: 'app_agent_tenant_show', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function show(int $id, ManagerRegistry $doctrine): Response 
    {
        $tenant = $doctrine->getManager('landlord')->getRepository(Tenant::class)->find($id);

        if (!$tenant) {
            throw $this->createNotFoundException('Store not found');
        }

        if ($tenant->getAgent() !== $this->getUser()) {
            throw $this->createAccessDeniedException('You do not have permission to view this store.');
        }

        return $this->render('landlord/agent/tenant/show.html.twig', [
            'tenant' => $tenant,
        ]);
    }

    #[Route('/new', name: 'app_agent_tenant_new', methods: ['GET', 'POST'])]
    public function new(
        Request $request,
        #[Autowire(service: 'doctrine.orm.landlord_entity_manager')]
        EntityManagerInterface $entityManager,
        UserPasswordHasherInterface $passwordHasher,
        SubscriptionService $subscriptionService
    ): Response
    {
        $tenant = new Tenant();
        
        /** @var Agent $agent */
        $agent = $this->getUser();
        $tenant->setAgent($agent);

        $form = $this->createForm(TenantType::class, $tenant);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            
            // 1. Capture Form Data
            $ownerName = $form->get('ownerName')->getData();
            $ownerEmail = $form->get('ownerEmail')->getData();
            $ownerPass = $form->get('ownerPassword')->getData(); 

            // 2. Set DB Configuration
            $safeSubdomain = preg_replace('/[^a-z0-9]/', '', strtolower($tenant->getSubdomain()));
            $dbName = 'store_' . $safeSubdomain;
            
            $tenant->setDatabaseName($dbName);
            $tenant->setDbUser('root');
            $tenant->setDbPassword('root'); 
            $tenant->setDbHost('database'); 
            $tenant->setDbDriver('pdo_mysql');
            $tenant->setIsActive(true);

            // 3. Save Owner Details
            $tenant->setOwnerName($ownerName);
            $tenant->setOwnerEmail($ownerEmail);
            $tenant->setOwnerPassword(password_hash($ownerPass, PASSWORD_BCRYPT));

            // 4. AUTO-ASSIGN FREE TRIAL
            $trialPlan = $entityManager->getRepository(Plan::class)->findOneBy(['isTrial' => true]);
            if ($trialPlan) {
                $subscriptionService->createSubscription($tenant, $trialPlan, true);
            }

            // 5. Persist to Landlord DB
            $entityManager->persist($tenant);
            $entityManager->flush();

            // 6. Provision Tenant Database
            $this->createTenantDatabaseAndSchema(
                $dbName, 
                $tenant->getName(), 
                $tenant->getSubdomain(),
                $ownerName, 
                $ownerEmail, 
                $ownerPass, 
                $passwordHasher,
                $tenant->getId()
            );

            $this->addFlash('success', "Success! Store '$dbName' has been provisioned with a Free Trial.");
            return $this->redirectToRoute('app_agent_tenant_index');
        }

        return $this->render('landlord/agent/tenant/new.html.twig', [
            'tenant' => $tenant,
            'form' => $form,
        ]);
    }

    private function createTenantDatabaseAndSchema(
        string $dbName, 
        string $storeName,
        string $subdomain, 
        string $ownerName, 
        string $ownerEmail,
        string $ownerPassword,
        UserPasswordHasherInterface $hasher,
        int $landlordTenantId
    ): void
    {
        $connectionParams = [
            'user' => 'root', 'password' => 'root', 'host' => 'database', 'driver' => 'pdo_mysql',
        ];

        $tmpConnection = DriverManager::getConnection($connectionParams);
        $schemaManager = $tmpConnection->createSchemaManager();

        if (!in_array($dbName, $schemaManager->listDatabases())) {
            $schemaManager->createDatabase($dbName);
        }
        $tmpConnection->close();

        $tenantParams = array_merge($connectionParams, ['dbname' => $dbName]);
        $config = ORMSetup::createAttributeMetadataConfiguration(paths: [__DIR__ . '/../../Entity/Tenant'], isDevMode: true);
        
        $tenantConnection = DriverManager::getConnection($tenantParams, $config);
        $tenantEntityManager = new \Doctrine\ORM\EntityManager($tenantConnection, $config);

        $metadata = $tenantEntityManager->getMetadataFactory()->getAllMetadata();
        $schemaTool = new SchemaTool($tenantEntityManager);
        $schemaTool->updateSchema($metadata, true);

        try {
            $storeSetting = new StoreSetting();
            $storeSetting->setName($storeName);
            $storeSetting->setEmail($ownerEmail);
            $storeSetting->setSubdomain($subdomain); 
            $storeSetting->setLandlordSchoolId($landlordTenantId); 
            $storeSetting->setPrimaryColor('#000000'); 
            $tenantEntityManager->persist($storeSetting);

            $user = new User();
            $user->setEmail($ownerEmail);
            $user->setFullName($ownerName);
            $user->setRoles(['ROLE_ADMIN', 'ROLE_MANAGER']);
            
            $hashedPassword = $hasher->hashPassword($user, $ownerPassword);
            $user->setPassword($hashedPassword);
            
            $tenantEntityManager->persist($user);
            $tenantEntityManager->flush();
            
        } catch (\Exception $e) {
            // Log silent error
        }

        $tenantConnection->close();
    }
}
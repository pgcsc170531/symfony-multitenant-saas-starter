<?php

namespace App\Controller\Landlord;

use App\Entity\Landlord\Tenant;
use App\Entity\Tenant\User;
use App\Entity\Tenant\StoreSetting; 
use App\Form\TenantType; 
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

#[Route('/admin/tenant')]
#[IsGranted('ROLE_SUPER_ADMIN')]
class TenantController extends AbstractController
{
    #[Route('/', name: 'landlord_tenant_index', methods: ['GET'])]
    public function index(ManagerRegistry $doctrine): Response
    {
        $tenants = $doctrine->getManager('landlord')
            ->getRepository(Tenant::class)
            ->findBy([], ['createdAt' => 'DESC']);
            
        return $this->render('landlord/tenant/index.html.twig', ['tenants' => $tenants]);
    }

   #[Route('/new', name: 'app_landlord_tenant_new', methods: ['GET', 'POST'])]
    public function new(
        Request $request,
        #[Autowire(service: 'doctrine.orm.landlord_entity_manager')]
        EntityManagerInterface $entityManager,
        UserPasswordHasherInterface $passwordHasher,
        #[Autowire(env: 'LANDLORD_DATABASE_URL')]
        string $databaseUrl
    ): Response {
        $tenant = new Tenant();
        $form = $this->createForm(TenantType::class, $tenant);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            
            // 🟢 1. Capture the unmapped password manually
            $rawPassword = $form->get('ownerPassword')->getData();
            
            // 🟢 2. Hash it and explicitly set it on the Landlord Tenant entity
            $tenant->setOwnerPassword(password_hash($rawPassword, PASSWORD_BCRYPT));

            // 3. Prepare Tenant Database config
            $subdomain = strtolower(trim($form->get('subdomain')->getData()));
            $dbName = 'store_' . $subdomain;
            
            $tenant->setSubdomain($subdomain);
            $tenant->setDatabaseName($dbName);
            $tenant->setIsActive(true);

            // Inherit default database credentials
            $parts = parse_url($databaseUrl);
            $tenant->setDbUser($parts['user']);
            $tenant->setDbPassword($parts['pass'] ?? '');
            $tenant->setDbHost($parts['host']);
            $tenant->setDbDriver('pdo_mysql');

            // 4. Save to Landlord DB (This will no longer throw the 1048 error!)
            $entityManager->persist($tenant);
            $entityManager->flush();

            // 5. Provision the New Retail Database
            $this->provisionTenantDatabase(
                $tenant, 
                $databaseUrl, 
                $passwordHasher, 
                $tenant->getOwnerName(),
                $tenant->getOwnerEmail(),
                $rawPassword // Pass the raw password down so the new DB can hash its own copy
            );

            $this->addFlash('success', 'New Store Provisioned Successfully!');
            return $this->redirectToRoute('landlord_tenant_index');
        }

        return $this->render('landlord/tenant/new.html.twig', [
            'tenant' => $tenant,
            'form' => $form->createView(),
        ]);
    }

    #[Route('/{id}', name: 'landlord_tenant_show', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function show(Tenant $tenant): Response
    {
        return $this->render('landlord/tenant/show.html.twig', ['tenant' => $tenant]);
    }

    private function provisionTenantDatabase(
        Tenant $tenant, 
        string $databaseUrl, 
        UserPasswordHasherInterface $hasher,
        string $ownerName,
        string $ownerEmail,
        string $ownerPassword
    ): void {
        $config = ORMSetup::createAttributeMetadataConfiguration(
            [
                __DIR__ . '/../../Entity/Tenant',
                __DIR__ . '/../../Entity/Landlord'

            
            ],

            true
        );

        $parts = parse_url($databaseUrl);
        
        // Step A: Create the empty database
        $rootParams = [
            'user'     => $parts['user'],
            'password' => $parts['pass'] ?? '',
            'host'     => $parts['host'],
            'port'     => $parts['port'] ?? 3306,
            'driver'   => 'pdo_mysql',
        ];
        
        $tmpConnection = DriverManager::getConnection($rootParams);
        $schemaManager = $tmpConnection->createSchemaManager();
        if (!in_array($tenant->getDatabaseName(), $schemaManager->listDatabases())) {
            $schemaManager->createDatabase($tenant->getDatabaseName());
        }
        $tmpConnection->close();

        // Step B: Connect to the new database and build tables
        $tenantParams = array_merge($rootParams, ['dbname' => $tenant->getDatabaseName()]);
        $tenantConnection = DriverManager::getConnection($tenantParams, $config);
        $tenantEntityManager = new \Doctrine\ORM\EntityManager($tenantConnection, $config);

        $metadata = $tenantEntityManager->getMetadataFactory()->getAllMetadata();
        $schemaTool = new SchemaTool($tenantEntityManager);
        $schemaTool->updateSchema($metadata, true);

        // Step C: Inject the Default POS Data (Store Settings & Owner)
        try {
            $storeSetting = new StoreSetting();
            $storeSetting->setName($tenant->getName());
            $storeSetting->setEmail($ownerEmail);
            $storeSetting->setSubdomain($tenant->getSubdomain()); 
            $storeSetting->setPrimaryColor('#000000'); 
            $tenantEntityManager->persist($storeSetting);

            $user = new User();
            $user->setEmail($ownerEmail);
            $user->setFullName($ownerName);
            $user->setRoles(['ROLE_ADMIN', 'ROLE_MANAGER']);
            $user->setPassword($hasher->hashPassword($user, $ownerPassword));
            $tenantEntityManager->persist($user);
            
            $tenantEntityManager->flush();
            
        } catch (\Exception $e) {
            // Log silent error if injection fails, but DB is built
        }

        $tenantConnection->close();
    }
}
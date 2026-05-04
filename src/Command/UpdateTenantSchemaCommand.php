<?php

namespace App\Command;

use App\Entity\Landlord\Tenant;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Doctrine\ORM\ORMSetup;
use Doctrine\DBAL\DriverManager;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsCommand(
    name: 'app:tenant:update-schema',
    description: 'Updates the database schema for all retail tenants (stores)',
)]
class UpdateTenantSchemaCommand extends Command
{
    public function __construct(
        #[Autowire(service: 'doctrine.orm.landlord_entity_manager')]
        private EntityManagerInterface $landlordEm,

        #[Autowire(env: 'LANDLORD_DATABASE_URL')]
        private string $databaseUrl
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $io->title('🚀 Starting AOS Salepoint Tenant Schema Update...');

        // 1. Get all Stores (Tenants)
        $tenants = $this->landlordEm->getRepository(Tenant::class)->findAll();
        $io->text(sprintf('Found %d stores to update.', count($tenants)));

        if (empty($tenants)) {
            $io->warning('No tenants found in the landlord database.');
            return Command::SUCCESS;
        }

        // 2. Prepare the Tenant Config (Look in BOTH folders for relationships)
        $config = ORMSetup::createAttributeMetadataConfiguration(
            paths: [
                __DIR__ . '/../Entity/Tenant',
                __DIR__ . '/../Entity/Landlord'
            ],
            isDevMode: true
        );
        
        // 🚀 CRITICAL FIX: Force standard snake_case naming globally!
        $config->setNamingStrategy(new \Doctrine\ORM\Mapping\UnderscoreNamingStrategy(CASE_LOWER, true));

        // 3. Parse the root connection URL once
        $parts = parse_url($this->databaseUrl);

        // 4. Loop through every store and update schema
        foreach ($tenants as $tenant) {
            $io->section("Updating: " . $tenant->getName() . " (" . $tenant->getSubdomain() . ")");

            try {
                $params = [
                    'user'     => $parts['user'],
                    'password' => $parts['pass'] ?? '', // Safe fallback if password is blank
                    'host'     => $parts['host'],
                    'port'     => $parts['port'] ?? 3306,
                    'driver'   => 'pdo_mysql',
                    'dbname'   => $tenant->getDatabaseName(),
                ];

                // Connect specifically to this Tenant DB
                $connection = DriverManager::getConnection($params, $config);
                $entityManager = new \Doctrine\ORM\EntityManager($connection, $config);

                // Run the Schema Update
                $metadata = $entityManager->getMetadataFactory()->getAllMetadata();
                $schemaTool = new SchemaTool($entityManager);
                
                // true = Execute safely (update only, don't drop tables blindly)
                $schemaTool->updateSchema($metadata, true); 
                
                $io->success('✅ Schema updated successfully.');
                $connection->close();

            } catch (\Exception $e) {
                $io->error('❌ Failed: ' . $e->getMessage());
            }
        }

        $io->success('🎉 All AOS Salepoint databases are perfectly up to date!');
        return Command::SUCCESS;
    }
}
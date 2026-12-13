<?php

declare(strict_types=1);

namespace App\Command;

use App\Security\LinkToken;
use App\Tenancy\Registry;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Operator tool behind Settings → Branches (B2 will call the same repository):
 * create or rotate the API link between a parent tenant and a branch tenant.
 *
 *   bin/console app:branch:link demo acme --url=http://acme.localhost:8091 --show-token
 *
 * The token is stored hashed (branch lookup) and encrypted (parent sends it). It
 * is shown only when `--show-token` is passed at creation/rotation; running the
 * command again without `--rotate` keeps the current token.
 */
#[AsCommand(name: 'app:branch:link', description: 'Create or rotate a branch API link (registry tenant_links)')]
final class BranchLinkCommand extends Command
{
    private const SCOPES = [
        'group' => 'report:read,documents:read,status:read',
        'network' => 'documents:read,status:read',
    ];

    public function __construct(
        private readonly Registry $registry,
        private readonly LinkToken $tokens,
        #[Autowire('%env(SP_BASE_DOMAIN)%')] private readonly string $baseDomain,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('parent', InputArgument::REQUIRED, 'Parent tenant key (the report caller)')
            ->addArgument('branch', InputArgument::REQUIRED, 'Branch tenant key (the report owner)')
            ->addOption('url', null, InputOption::VALUE_REQUIRED, 'Branch base URL (default https://<branch>.<base domain>)')
            ->addOption('grade', null, InputOption::VALUE_REQUIRED, 'group (branch report) or network (free supply link)', 'group')
            ->addOption('status', null, InputOption::VALUE_REQUIRED, 'invited|active|paused|revoked', 'active')
            ->addOption('rotate', null, InputOption::VALUE_NONE, 'Generate a new token even if the link already has one')
            ->addOption('show-token', null, InputOption::VALUE_NONE, 'Print the token once (creation/rotation only)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $parentKey = trim((string) $input->getArgument('parent'));
        $branchKey = trim((string) $input->getArgument('branch'));
        $grade = strtolower(trim((string) $input->getOption('grade')));
        $status = strtolower(trim((string) $input->getOption('status')));
        $url = trim((string) $input->getOption('url'));

        if ($parentKey === '' || $branchKey === '' || $parentKey === $branchKey) {
            $io->error('Give two different tenant keys.');

            return Command::FAILURE;
        }

        if (!isset(self::SCOPES[$grade])) {
            $io->error('Grade must be group or network.');

            return Command::FAILURE;
        }

        if (!\in_array($status, ['invited', 'active', 'paused', 'revoked'], true)) {
            $io->error('Status must be invited, active, paused or revoked.');

            return Command::FAILURE;
        }

        if ($url === '') {
            $url = 'https://' . $branchKey . '.' . $this->baseDomain;
        }

        try {
            $db = $this->registry->landlordConnection();

            $parentId = $this->tenantId($db, $parentKey);
            $branchId = $this->tenantId($db, $branchKey);

            if ($parentId === null || $branchId === null) {
                $io->error('One of the tenants does not exist in the registry.');

                return Command::FAILURE;
            }

            $existing = $db->fetchAssociative(
                'SELECT id, api_token_hash FROM tenant_links WHERE supplier_tenant_id = ? AND buyer_tenant_id = ? LIMIT 1',
                [$parentId, $branchId]
            );

            $rotate = (bool) $input->getOption('rotate') || $existing === false || empty($existing['api_token_hash']);
            $token = null;

            if ($existing === false) {
                $token = $this->tokens->generate();

                $db->executeStatement(
                    'INSERT INTO tenant_links
                        (supplier_tenant_id, buyer_tenant_id, status, grade, api_base_url,
                         api_token_cipher, api_token_hash, api_token_rotated_at, api_scopes,
                         approved_datetime, created_datetime)
                     VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), ?, ?, NOW())',
                    [
                        $parentId,
                        $branchId,
                        $status,
                        $grade,
                        $url,
                        $this->tokens->encrypt($token),
                        $this->tokens->hash($token),
                        self::SCOPES[$grade],
                        $status === 'active' ? date('Y-m-d H:i:s') : null,
                    ]
                );

                $linkId = (int) $db->lastInsertId();
            } else {
                $linkId = (int) $existing['id'];

                if ($rotate) {
                    $token = $this->tokens->generate();

                    $db->executeStatement(
                        'UPDATE tenant_links
                            SET status = ?, grade = ?, api_base_url = ?, api_scopes = ?,
                                api_token_cipher = ?, api_token_hash = ?, api_token_rotated_at = NOW(),
                                approved_datetime = COALESCE(approved_datetime, ?), updated_datetime = NOW()
                          WHERE id = ?',
                        [
                            $status,
                            $grade,
                            $url,
                            self::SCOPES[$grade],
                            $this->tokens->encrypt($token),
                            $this->tokens->hash($token),
                            $status === 'active' ? date('Y-m-d H:i:s') : null,
                            $linkId,
                        ]
                    );
                } else {
                    $db->executeStatement(
                        'UPDATE tenant_links
                            SET status = ?, grade = ?, api_base_url = ?, api_scopes = ?,
                                approved_datetime = COALESCE(approved_datetime, ?), updated_datetime = NOW()
                          WHERE id = ?',
                        [
                            $status,
                            $grade,
                            $url,
                            self::SCOPES[$grade],
                            $status === 'active' ? date('Y-m-d H:i:s') : null,
                            $linkId,
                        ]
                    );
                }
            }
        } catch (\Throwable $e) {
            $io->error('Could not write the link: ' . $e->getMessage());

            return Command::FAILURE;
        }

        $io->table(['Field', 'Value'], [
            ['Link', (string) $linkId],
            ['Parent', $parentKey],
            ['Branch', $branchKey],
            ['Grade', $grade],
            ['Status', $status],
            ['URL', $url],
            ['Scopes', self::SCOPES[$grade]],
            ['Token', $token === null ? 'kept (use --rotate to replace)' : 'rotated'],
        ]);

        if ($token !== null && (bool) $input->getOption('show-token')) {
            $io->writeln('<comment>Token (shown once):</comment> ' . $token);
        }

        return Command::SUCCESS;
    }

    private function tenantId(\Doctrine\DBAL\Connection $db, string $key): ?int
    {
        $row = $db->fetchAssociative('SELECT id FROM tenants WHERE tenant_key = ? LIMIT 1', [$key]);

        return $row === false ? null : (int) $row['id'];
    }
}

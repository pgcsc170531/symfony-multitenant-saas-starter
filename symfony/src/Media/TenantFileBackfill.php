<?php

declare(strict_types=1);

namespace App\Media;

use App\Tenancy\Registry;
use App\Ui\LogoStore;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * M0 — copy a business's files out of the shared legacy folders into its own.
 *
 * Before M0 every business on one disk read the same
 * `assets/upload/products/**` and the same `assets/img/logo/logo.jpg`. That is
 * how the single-install CI3 product worked, and it cannot survive the hosted
 * edition: two shops would show each other's photos.
 *
 * This back-fill reads what a business's own database points at and copies
 * just those files into its scoped place:
 *
 *   `assets/img/logo/logo.jpg`              → `assets/img/logo/logo_<key>.jpg`
 *   `assets/upload/products/<file>`         → `.../products/<key>/<file>`
 *   `assets/upload/products/xsmall/<c>/<f>` → `.../products/<key>/xsmall/<c>/<f>`
 *   `assets/upload/products/small/<c>/<f>`  → `.../products/<key>/small/<c>/<f>`
 *
 * It COPIES, never moves: two tenants may legitimately point at the same legacy
 * file (they both started from the demo data), and the old installs keep
 * working while both applications are live.
 */
final class TenantFileBackfill
{
    public function __construct(
        private readonly Registry $registry,
        private readonly LogoStore $logo,
        #[Autowire('%kernel.project_dir%')] private readonly string $projectDir,
    ) {
    }

    /** `public/assets` — the tree nginx serves and the stores write into. */
    private function assetDir(): string
    {
        return rtrim($this->projectDir, '/') . '/public/assets';
    }

    /**
     * @return array{logo:string,products:array{copied:int,present:int,missing:int},notes:list<string>}
     */
    public function backfill(string $tenantKey, string $dbName, bool $dryRun = false): array
    {
        $key = (string) preg_replace('/[^a-z0-9_-]/', '', strtolower($tenantKey));
        $assets = $this->assetDir();
        $notes = [];
        $logo = 'none';

        $db = $this->registry->connectionFor($dbName);

        // --- the client's logo -------------------------------------------------
        // Same folder the store writes to (SP_LOGO_DIR → legacy mount → public).
        $stored = (string) ($db->fetchOne('SELECT site_logo FROM site_setting LIMIT 1') ?: '');
        $fileName = basename($stored !== '' ? $stored : LogoStore::DEFAULT_FILE);
        $logoDir = $this->logo->directory();
        $target = $logoDir . '/logo_' . $key . '.jpg';
        // The legacy tree may be read-only (it is another application's), so the
        // source is the first candidate folder that actually holds the file.
        $source = '';

        foreach ($this->logo->candidates() as $candidate) {
            if (is_file($candidate . '/' . $fileName)) {
                $source = $candidate . '/' . $fileName;
                break;
            }
        }

        if ($source === '') {
            $logo = 'missing';
        } elseif (is_file($target)) {
            $logo = 'present';
        } elseif ($dryRun) {
            $logo = 'would copy';
        } else {
            @mkdir(\dirname($target), 0o775, true);
            $logo = @copy($source, $target) ? 'copied' : 'failed';

            if ($logo === 'failed') {
                $notes[] = 'logo: could not write ' . $target;
            }
        }

        // Point the business at its own copy. Every print view builds the logo
        // path from `site_setting.site_logo`, so the row has to name the scoped
        // file — otherwise it would keep asking for the shared `logo.jpg`.
        if (($logo === 'copied' || $logo === 'present') && !$dryRun) {
            $own = 'logo_' . $key . '.jpg';

            if ($stored !== $own) {
                $db->executeStatement('UPDATE site_setting SET site_logo = ?', [$own]);
                $notes[] = 'logo: site_setting.site_logo → ' . $own;
            }
        }

        // --- product photos ----------------------------------------------------
        $copied = 0;
        $present = 0;
        $missing = 0;

        $rows = $db->fetchAllAssociative(
            "SELECT code, thumbnail FROM products WHERE thumbnail IS NOT NULL AND thumbnail <> '' AND thumbnail <> 'no_image.jpg'"
        );

        foreach ($rows as $row) {
            $thumbnail = basename((string) $row['thumbnail']);
            $code = (string) preg_replace('/[^A-Za-z0-9._-]/', '_', (string) $row['code']) ?: 'product';

            $pairs = [
                $assets . '/upload/products/' . $thumbnail => $assets . '/upload/products/' . $key . '/' . $thumbnail,
            ];

            foreach (['xsmall', 'small'] as $size) {
                $pairs[$assets . '/upload/products/' . $size . '/' . $code . '/' . $thumbnail]
                    = $assets . '/upload/products/' . $key . '/' . $size . '/' . $code . '/' . $thumbnail;
            }

            foreach ($pairs as $from => $to) {
                if (is_file($to)) {
                    $present++;
                    continue;
                }

                if (!is_file($from)) {
                    $missing++;
                    continue;
                }

                if ($dryRun) {
                    $copied++;
                    continue;
                }

                @mkdir(\dirname($to), 0o775, true);

                if (@copy($from, $to)) {
                    $copied++;
                } else {
                    $missing++;
                    $notes[] = 'product ' . $code . ': could not copy ' . basename($to);
                }
            }
        }

        return [
            'logo' => $logo,
            'products' => ['copied' => $copied, 'present' => $present, 'missing' => $missing],
            'notes' => $notes,
        ];
    }
}

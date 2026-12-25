<?php

declare(strict_types=1);

namespace App\Agency;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * 10 §4.2 — an agency's legal documents.
 *
 * They are KYC: a CAC certificate, an ID, a proof of address. They are stored
 * OUTSIDE the public tree (`var/agency-documents/<key>/`) so no URL can serve
 * them, and the console reads a file by its id — never by a path the browser
 * chose.
 */
final class AgencyDocuments
{
    /** What an agency may upload, and the label the screens print. */
    public const KINDS = ['cac', 'id', 'address_proof', 'vehicle_list'];

    private const MAX_BYTES = 5_000_000;
    private const EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png'];

    public function __construct(#[Autowire('%kernel.project_dir%')] private readonly string $projectDir)
    {
    }

    private function root(): string
    {
        return rtrim($this->projectDir, '/') . '/var/agency-documents';
    }

    /** Where a tenant's documents live on disk. */
    public function directory(string $tenantKey): string
    {
        $dir = $this->root() . '/' . preg_replace('/[^a-z0-9_-]/', '', strtolower($tenantKey));

        if (!is_dir($dir)) {
            @mkdir($dir, 0o775, true);
        }

        return $dir;
    }

    /**
     * Store one uploaded document and return the path to record.
     *
     * @throws \RuntimeException with a sentence fit for the owner
     */
    public function store(UploadedFile $file, string $tenantKey, string $kind): string
    {
        if (!\in_array($kind, self::KINDS, true)) {
            throw new \RuntimeException('Choose the kind of document you are uploading.');
        }

        $extension = strtolower((string) $file->getClientOriginalExtension());

        if (!\in_array($extension, self::EXTENSIONS, true)) {
            throw new \RuntimeException('Upload a PDF, a JPG or a PNG.');
        }

        if ((int) $file->getSize() > self::MAX_BYTES) {
            throw new \RuntimeException('That file is larger than 5 MB.');
        }

        $dir = $this->directory($tenantKey);
        $name = $kind . '-' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.' . $extension;

        try {
            $file->move($dir, $name);
        } catch (\Throwable) {
            throw new \RuntimeException('The document could not be saved.');
        }

        return preg_replace('/[^a-z0-9_-]/', '', strtolower($tenantKey)) . '/' . $name;
    }

    /** An absolute path for a stored document, or null when it is gone. */
    public function absolutePath(string $stored): ?string
    {
        $relative = ltrim($stored, '/');

        if (str_contains($relative, '..')) {
            return null;
        }

        $path = $this->root() . '/' . $relative;

        return is_file($path) ? $path : null;
    }
}

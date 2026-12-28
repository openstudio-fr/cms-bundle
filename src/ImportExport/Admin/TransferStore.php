<?php

declare(strict_types=1);

/*
 * This file is part of the Thelia package.
 * http://www.thelia.net
 *
 * (c) OpenStudio <info@thelia.net>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace OpenStudio\CmsBundle\ImportExport\Admin;

use OpenStudio\CmsBundle\ImportExport\ImportOptions;
use OpenStudio\CmsBundle\ImportExport\ImportReport;
use OpenStudio\CmsBundle\Maintenance\MaintenancePurge;
use OpenStudio\CmsBundle\Maintenance\PurgeReport;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\File;

/**
 * The files of the import screen between their check and their import, and the exports while they are sent.
 *
 * Such a file holds the drafts of a site and the addresses its forms write to: it waits outside the public directory,
 * under a random name, and only the administrator who sent it finds it again. Sending another one drops the one before.
 *
 * Behind several servers this directory has to be shared: the check and the import are two requests.
 */
final readonly class TransferStore implements MaintenancePurge
{
    public const int LIFETIME_IN_SECONDS = 3600;

    private const string TOKEN_PATTERN = '/^[a-f0-9]{32}\z/';

    private const string RECEIVED = '.received';
    private const string TAKEN = '.taken';
    private const string DETAILS = '.json';
    private const string EXPORT = '.export';

    private string $directory;

    public function __construct(
        #[Autowire('%kernel.project_dir%/var/theliacms/transfers')]
        string $directory,
        private Filesystem $filesystem = new Filesystem(),
    ) {
        $this->directory = rtrim($directory, \DIRECTORY_SEPARATOR);
    }

    /**
     * Moves the file in and keeps what goes with it.
     *
     * @return string the token to find it again
     */
    public function receive(File $file, string $name, ImportOptions $options, ?int $administratorId): string
    {
        $this->prepareDirectory();
        $this->dropTheFilesOf($administratorId);

        $token = bin2hex(random_bytes(16));
        $file->move($this->directory, $token.self::RECEIVED);
        $path = $this->path($token, self::RECEIVED);
        $this->filesystem->chmod($path, 0o600);

        $this->write($token, [
            'administrator' => $administratorId,
            'name' => $name,
            'sha256' => (string) hash_file('sha256', $path),
            'replace' => $options->replace,
            'with_settings' => $options->withSettings,
            'allow_custom_code' => $options->allowCustomCode,
            'imported' => false,
            'report' => null,
        ]);

        return $token;
    }

    /** What the check of the file found. */
    public function checked(string $token, ImportReport $report): void
    {
        $this->write($token, [...$this->read($token) ?? [], 'report' => $report->toArray()]);
    }

    /**
     * Null for a token that names nothing, a file too old, or the file of someone else.
     */
    public function find(string $token, ?int $administratorId): ?WaitingTransfer
    {
        $details = $this->read($token);

        if (null === $details || $details['administrator'] !== $administratorId) {
            return null;
        }

        if ($this->hasExpired($this->path($token, self::DETAILS))) {
            $this->forget($token);

            return null;
        }

        $received = $this->path($token, self::RECEIVED);
        $stage = match (true) {
            $details['imported'] => TransferStage::Imported,
            is_file($received) => TransferStage::Checked,
            default => TransferStage::Running,
        };

        return new WaitingTransfer(
            $token,
            $details['name'],
            $details['sha256'],
            new ImportOptions($details['replace'], $details['with_settings'], $details['allow_custom_code']),
            $stage,
            null === $details['report'] ? null : ImportReport::fromArray($details['report']),
            TransferStage::Checked === $stage ? $received : $this->path($token, self::TAKEN),
        );
    }

    /**
     * Takes a checked file for its import: the first caller gets it, a second one, a double click for instance, gets
     * null. So does a file whose check did not end, or that is no longer the one checked.
     */
    public function take(string $token, ?int $administratorId): ?WaitingTransfer
    {
        $transfer = $this->find($token, $administratorId);

        if (TransferStage::Checked !== $transfer?->stage || null === $transfer->report || !@rename($transfer->path, $this->path($token, self::TAKEN))) {
            return null;
        }

        // The hour starts again: the purge leaves a long import its file.
        $this->filesystem->touch([$this->path($token, self::TAKEN), $this->path($token, self::DETAILS)]);
        $taken = $this->find($token, $administratorId);

        if (null === $taken || !hash_equals($taken->sha256, (string) hash_file('sha256', $taken->path))) {
            $this->forget($token);

            return null;
        }

        return $taken;
    }

    /** The import has ended: its file goes, its report stays to be read. */
    public function imported(string $token, ImportReport $report): void
    {
        $this->write($token, [...$this->read($token) ?? [], 'imported' => true, 'report' => $report->toArray()]);
        $this->filesystem->remove($this->path($token, self::TAKEN));
    }

    public function forget(string $token): void
    {
        if (1 === preg_match(self::TOKEN_PATTERN, $token)) {
            $this->filesystem->remove(glob($this->directory.\DIRECTORY_SEPARATOR.$token.'.*') ?: []);
        }
    }

    /** Where an export is written before it is sent; whoever sends it deletes it. */
    public function pathOfAnExport(): string
    {
        $this->prepareDirectory();

        return $this->path(bin2hex(random_bytes(16)), self::EXPORT);
    }

    public function purgeDue(bool $dryRun): PurgeReport
    {
        $due = array_filter(
            glob($this->directory.\DIRECTORY_SEPARATOR.'*') ?: [],
            fn (string $path): bool => is_file($path) && $this->hasExpired($path),
        );

        if (!$dryRun) {
            $this->filesystem->remove($due);
        }

        return new PurgeReport('CMS files of an import or an export', \count($due), $dryRun);
    }

    private function prepareDirectory(): void
    {
        $this->filesystem->mkdir($this->directory, 0o700);
        $this->purgeDue(false);
    }

    private function dropTheFilesOf(?int $administratorId): void
    {
        foreach (glob($this->directory.\DIRECTORY_SEPARATOR.'*'.self::DETAILS) ?: [] as $path) {
            $token = basename($path, self::DETAILS);

            $transfer = $this->find($token, $administratorId);

            // An import under way keeps its file.
            if (null !== $transfer && TransferStage::Running !== $transfer->stage) {
                $this->forget($token);
            }
        }
    }

    /**
     * @return array{administrator: int|null, name: string, sha256: string, replace: bool, with_settings: bool, allow_custom_code: bool, imported: bool, report: array{created: array<string, int>, replaced: array<string, int>, skipped: array<string, int>, warnings: list<array{template: string, values: list<mixed>}>}|null}|null
     */
    private function read(string $token): ?array
    {
        if (1 !== preg_match(self::TOKEN_PATTERN, $token)) {
            return null;
        }

        $details = @file_get_contents($this->path($token, self::DETAILS));

        return false === $details ? null : json_decode($details, true);
    }

    /**
     * @param array<string, mixed> $details
     */
    private function write(string $token, array $details): void
    {
        $path = $this->path($token, self::DETAILS);
        $this->filesystem->dumpFile($path, json_encode($details, \JSON_THROW_ON_ERROR | \JSON_INVALID_UTF8_SUBSTITUTE));
        $this->filesystem->chmod($path, 0o600);
    }

    private function hasExpired(string $path): bool
    {
        clearstatcache(true, $path);
        $modified = @filemtime($path);

        return false === $modified || time() - $modified > self::LIFETIME_IN_SECONDS;
    }

    private function path(string $token, string $suffix): string
    {
        return $this->directory.\DIRECTORY_SEPARATOR.$token.$suffix;
    }
}

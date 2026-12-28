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

use OpenStudio\CmsBundle\Http\Admin\ActivityLog;
use OpenStudio\CmsBundle\Http\Admin\AdminControllerSupport;
use OpenStudio\CmsBundle\ImportExport\Archive\ArchiveRefusedException;
use OpenStudio\CmsBundle\ImportExport\Archive\SiteArchive;
use OpenStudio\CmsBundle\ImportExport\Archive\SiteArchives;
use OpenStudio\CmsBundle\ImportExport\ImportOptions;
use OpenStudio\CmsBundle\ImportExport\ImportReport;
use OpenStudio\CmsBundle\ImportExport\SiteDocument;
use OpenStudio\CmsBundle\ImportExport\SiteExporter;
use OpenStudio\CmsBundle\ImportExport\SiteImporter;
use OpenStudio\CmsBundle\Security\AccessLevel;
use OpenStudio\CmsBundle\Security\AdministratorAccess;
use OpenStudio\CmsBundle\Security\CmsResources;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;

/**
 * The content of the site, exported to a file and imported from one.
 *
 * A file is imported in two steps: its check, which runs the import and takes it back, then the import itself, on the
 * same file and with the same options.
 */
#[Route('/admin/cms/transfer', name: 'admin.cms.transfer.')]
final readonly class SiteTransferController
{
    public const string SCREEN_ROUTE = 'admin.cms.transfer.show';
    public const string CHECK_ROUTE = 'admin.cms.transfer.check';

    private const string REPORT_ROUTE = 'admin.cms.transfer.report';
    private const string SCREEN_TEMPLATE = '@OpenStudioCms/backOffice/default-twig/transfer/show.html.twig';
    private const string REPORT_TEMPLATE = '@OpenStudioCms/backOffice/default-twig/transfer/report.html.twig';
    private const string TOKEN_REQUIREMENT = '[a-f0-9]{32}';

    public function __construct(
        private Environment $twig,
        private AdministratorAccess $access,
        private AdminControllerSupport $support,
        private ActivityLog $activityLog,
        private SiteExporter $exporter,
        private SiteImporter $importer,
        private SiteArchives $archives,
        private TransferStore $store,
        private TransferLimits $limits,
        private LoggerInterface $logger,
    ) {
    }

    #[Route('', name: 'show', methods: ['GET'])]
    public function show(): Response
    {
        return new Response($this->twig->render(self::SCREEN_TEMPLATE, [
            'reads_archives' => SiteArchives::isAvailable(),
            'largest_file' => $this->limits->largestFile(),
            'may_import' => $this->support->isGranted(CmsResources::TRANSFER, AccessLevel::Update),
            'may_allow_custom_code' => $this->mayAllowCustomCode(),
        ]));
    }

    #[Route('/export', name: 'export', methods: ['GET'])]
    public function export(Request $request): Response
    {
        $withFiles = $request->query->getBoolean('files');
        $name = 'site-'.date('Y-m-d').($withFiles ? '.zip' : '.json');

        if (!$withFiles) {
            $this->recordTheExport($name);

            return new Response(json_encode($this->exporter->export(), \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR), Response::HTTP_OK, [
                'Content-Type' => 'application/json',
                'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $name),
                'Cache-Control' => 'no-store, private',
            ]);
        }

        $path = $this->store->pathOfAnExport();

        try {
            $this->archives->write($path, $this->exporter->exportWithFiles());
        } catch (\RuntimeException|\InvalidArgumentException $exception) {
            $this->logger->error('The export of the site failed.', ['exception' => $exception]);
            $this->flash($request, 'danger', 'The export could not be written. The log of the server says why.');

            return $this->support->redirect(self::SCREEN_ROUTE);
        }

        $this->recordTheExport($name);

        $response = new BinaryFileResponse($path, Response::HTTP_OK, ['Content-Type' => 'application/zip', 'Cache-Control' => 'no-store, private'], false);
        $response->setContentDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $name);
        $response->deleteFileAfterSend();

        return $response;
    }

    #[Route('/check', name: 'check', methods: ['POST'])]
    public function check(Request $request): Response
    {
        $this->denyUnlessMayImport();
        $options = new ImportOptions(
            replace: $request->request->getBoolean('replace'),
            withSettings: $request->request->getBoolean('with_settings'),
            allowCustomCode: $request->request->getBoolean('allow_custom_code'),
        );
        $this->denyCustomCodeUnlessAllowed($options);

        $file = $request->files->get('file');

        if (!$file instanceof UploadedFile || !$file->isValid()) {
            $tooLarge = $file instanceof UploadedFile && \in_array($file->getError(), [\UPLOAD_ERR_INI_SIZE, \UPLOAD_ERR_FORM_SIZE], true);
            $this->support->flash($request, 'danger', $tooLarge ? $this->limits->tooLargeMessage() : $this->support->translate('Choose the file to import.'));

            return $this->support->redirect(self::SCREEN_ROUTE);
        }

        $administrator = $this->access->administratorId();
        $token = $this->store->receive($file, $file->getClientOriginalName(), $options, $administrator);
        $transfer = $this->store->find($token, $administrator) ?? throw new \LogicException('The file just received is found again.');
        $report = $this->run($request, $transfer, $this->importer->simulate(...));

        if (null === $report) {
            return $this->support->redirect(self::SCREEN_ROUTE);
        }

        $this->store->checked($token, $report);

        return $this->support->redirect(self::REPORT_ROUTE, ['token' => $token]);
    }

    #[Route('/{token}', name: 'report', requirements: ['token' => self::TOKEN_REQUIREMENT], methods: ['GET'])]
    public function report(Request $request, string $token): Response
    {
        $transfer = $this->store->find($token, $this->access->administratorId());

        if (!$transfer?->report instanceof ImportReport) {
            return $this->afterExpired($request);
        }

        return new Response($this->twig->render(self::REPORT_TEMPLATE, [
            'transfer' => $transfer,
            'report' => $transfer->report,
            'overwritten' => array_sum($transfer->report->replacedCounts()),
            'may_import' => $this->support->isGranted(CmsResources::TRANSFER, AccessLevel::Update),
        ]));
    }

    #[Route('/{token}/import', name: 'import', requirements: ['token' => self::TOKEN_REQUIREMENT], methods: ['POST'])]
    public function import(Request $request, string $token): Response
    {
        $this->denyUnlessMayImport();
        $administrator = $this->access->administratorId();
        $waiting = $this->store->find($token, $administrator);

        if (null === $waiting) {
            return $this->afterExpired($request);
        }

        // The right may have been taken back since the check.
        $this->denyCustomCodeUnlessAllowed($waiting->options);
        $transfer = $this->store->take($token, $administrator);

        if (null === $transfer) {
            // A second click: the report of the first one is there, or will be.
            return $this->support->redirect(self::REPORT_ROUTE, ['token' => $token]);
        }

        $report = $this->run($request, $transfer, $this->importer->import(...));

        if (null === $report) {
            return $this->support->redirect(self::SCREEN_ROUTE);
        }

        $this->store->imported($token, $report);
        $this->activityLog->record('IMPORT', 0, $this->logLine($transfer), CmsResources::TRANSFER);
        $this->flash($request, 'success', 'The file has been imported.');

        return $this->support->redirect(self::REPORT_ROUTE, ['token' => $token]);
    }

    /**
     * Reads the file and hands it to the importer. Null when it is refused or fails: the administrator is told, the file
     * is dropped, and the site is as it was.
     *
     * @param \Closure(SiteDocument, ImportOptions, ?SiteArchive): ImportReport $run
     */
    private function run(Request $request, WaitingTransfer $transfer, \Closure $run): ?ImportReport
    {
        $archive = null;

        try {
            try {
                $archive = SiteArchives::isArchive($transfer->path) ? $this->archives->open($transfer->path) : null;
                $document = $archive?->document() ?? SiteDocument::fromJson((string) file_get_contents($transfer->path));
            } catch (\InvalidArgumentException $exception) {
                throw new ArchiveRefusedException($exception->getMessage(), 0, $exception);
            }

            return $run($document, $transfer->options, $archive);
        } catch (ArchiveRefusedException $exception) {
            $this->flash($request, 'danger', $exception->getMessage());
        } catch (\Throwable $throwable) {
            $this->logger->error('The import of a site failed: nothing was changed.', ['file' => $transfer->name, 'exception' => $throwable]);
            $this->flash($request, 'danger', 'Something in this file stops the import: nothing was changed on this site. The log of the server says what.');
        } finally {
            $archive?->close();
        }

        $this->store->forget($transfer->token);

        return null;
    }

    private function recordTheExport(string $name): void
    {
        $this->activityLog->record('EXPORT', 0, \sprintf('CMS site exported as %s', $name), CmsResources::TRANSFER);
    }

    private function logLine(WaitingTransfer $transfer): string
    {
        $options = array_keys(array_filter([
            'replace' => $transfer->options->replace,
            'with settings' => $transfer->options->withSettings,
            'custom code allowed' => $transfer->options->allowCustomCode,
        ]));

        return \sprintf('CMS site imported from "%s" (%s)', $transfer->name, [] === $options ? 'no option' : implode(', ', $options));
    }

    private function afterExpired(Request $request): Response
    {
        $this->flash($request, 'warning', 'This file is no longer waiting: it is kept for one hour. Send it again.');

        return $this->support->redirect(self::SCREEN_ROUTE);
    }

    private function mayAllowCustomCode(): bool
    {
        return $this->support->isGranted(CmsResources::CUSTOM_CODE, AccessLevel::Update);
    }

    private function denyUnlessMayImport(): void
    {
        $this->support->denyUnless(CmsResources::TRANSFER, AccessLevel::Update, 'You are not allowed to import a site.');
    }

    private function denyCustomCodeUnlessAllowed(ImportOptions $options): void
    {
        if ($options->allowCustomCode) {
            $this->support->denyUnless(CmsResources::CUSTOM_CODE, AccessLevel::Update, 'You are not allowed to import custom code.');
        }
    }

    private function flash(Request $request, string $type, string $message): void
    {
        $this->support->flash($request, $type, $this->support->translate($message));
    }
}

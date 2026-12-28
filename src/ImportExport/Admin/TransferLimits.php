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

use OpenStudio\CmsBundle\Http\Admin\AdminControllerSupport;
use OpenStudio\CmsBundle\ImportExport\Archive\ArchiveLimits;
use OpenStudio\CmsBundle\Page\Admin\PageDocumentSize;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * The largest file the import screen takes: the lower of what PHP receives and of the ceiling of an archive.
 */
final readonly class TransferLimits
{
    public function __construct(
        private AdminControllerSupport $support,
        private ArchiveLimits $archives,
    ) {
    }

    public function largestFile(): string
    {
        return PageDocumentSize::human(min((int) UploadedFile::getMaxFilesize(), $this->archives->maximumBytes), $this->support->screenLocale());
    }

    public function tooLargeMessage(): string
    {
        return $this->support->translate('This file is too large for this screen, which takes up to %size%. Import it with the command openstudio_cms:import.', ['%size%' => $this->largestFile()]);
    }
}

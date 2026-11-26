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

namespace OpenStudio\CmsBundle\Symfony\Settings;

use OpenStudio\CmsBundle\Page\Document\PageDocumentStorage;
use OpenStudio\CmsBundle\Settings\SiteFonts;
use OpenStudio\CmsBundle\Symfony\SymfonyServices;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;

/**
 * Where a Symfony application keeps the files of the site that are not media:
 * the files of the pages and the fonts. Each directory comes from its own
 * parameter, and defaults to a folder of the media directory, which the
 * application sets anyway and which outlives the deployments.
 */
final readonly class SiteFiles
{
    public function __construct(
        private ParameterBagInterface $parameters,
    ) {
    }

    public function pageDocuments(): PageDocumentStorage
    {
        return new PageDocumentStorage($this->directory(SymfonyServices::PAGE_DOCUMENT_DIRECTORY, 'page-documents/'));
    }

    public function fonts(): SiteFonts
    {
        return new SiteFonts($this->fontDirectory());
    }

    public function fontDirectory(): string
    {
        return $this->directory(SymfonyServices::FONT_DIRECTORY, 'fonts');
    }

    private function directory(string $parameter, string $underMedia): string
    {
        if ($this->parameters->has($parameter)) {
            return (string) $this->parameters->get($parameter);
        }

        return $this->parameters->get(SymfonyServices::MEDIA_DIRECTORY).'/'.$underMedia;
    }
}

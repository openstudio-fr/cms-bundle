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

namespace OpenStudio\CmsBundle\Symfony\Front;

use OpenStudio\CmsBundle\Front\EditButtonLinks;
use OpenStudio\CmsBundle\Locale\EditedLocale;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * A Symfony host names the edited language by its locale and has no catalogue: the button leads to
 * CMS pages only.
 */
final readonly class SymfonyEditButtonLinks implements EditButtonLinks
{
    public function __construct(
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function ofPage(int $pageId, string $locale): string
    {
        return $this->urls->generate('admin.cms.pages.content.edit', [
            'id' => $pageId,
            EditedLocale::PARAMETER => $locale,
        ]);
    }

    public function ofCatalogueItem(Request $request, string $locale): ?string
    {
        return null;
    }
}

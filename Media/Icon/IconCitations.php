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

namespace TheliaCMS\Media\Icon;

use OpenStudio\CmsBundle\Catalogue\Storage\ItemContentRows;
use OpenStudio\CmsBundle\Content\Site\Storage\ComponentRows;
use OpenStudio\CmsBundle\Media\Icon\IconCitation;
use OpenStudio\CmsBundle\Page\Storage\PageReportRows;

/**
 * Where an icon is cited.
 *
 * A page or an item of the catalogue names an icon in its document, draft or
 * published, as the string "cms:<name>". The HTML rendered from the document
 * holds the drawing, not the name, and the revisions are history: only the two
 * documents of `cms_page_content` and `cms_item_content` count. The search
 * is for the string between its quotes, so "cms:arrow" is not found in a
 * document that cites "cms:arrow-2".
 *
 * The template of a component of the site (`cms_component.template`) may
 * write `cms_icon('cms:<name>')` itself, between single or double quotes: a
 * component that does is counted too, draft or ready. Its template is raw
 * Twig, so only the string between its quotes counts there as well.
 *
 * A page in the bin is not counted, as MediaUsageFinder does not count it.
 *
 * Each kind of citation is one read of its port, which narrows by the text as the columns compare it, without regard
 * to the case; the name is then looked for byte for byte in what came back.
 */
final readonly class IconCitations
{
    public function __construct(
        private PageReportRows $pages,
        private ItemContentRows $items,
        private ComponentRows $components,
    ) {
    }

    public function of(string $name): IconCitation
    {
        if (!IconName::isValid($name)) {
            return new IconCitation(0, 0, 0);
        }

        $quoted = '"'.IconName::prefixed($name).'"';

        $pages = [];

        foreach ($this->pages->documentsHolding($quoted) as $documents) {
            if (str_contains((string) $documents->draftDocument, $quoted) || str_contains((string) $documents->publishedDocument, $quoted)) {
                $pages[$documents->pageId] = true;
            }
        }

        $items = [];

        foreach ($this->items->documentsHolding($quoted) as $documents) {
            if (str_contains((string) $documents->draftDocument, $quoted) || str_contains((string) $documents->publishedDocument, $quoted)) {
                $items[$documents->itemType.'-'.$documents->itemId] = true;
            }
        }

        $components = 0;

        foreach ($this->components->all() as $component) {
            if (null !== $component->template && IconName::isQuotedIn($component->template, $name)) {
                ++$components;
            }
        }

        return new IconCitation(\count($pages), \count($items), $components);
    }
}

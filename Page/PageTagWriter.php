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

namespace TheliaCMS\Page;

use OpenStudio\CmsBundle\Page\PageTagColor;
use OpenStudio\CmsBundle\Page\PageTagExistsException;
use OpenStudio\CmsBundle\Page\PageTagName;
use OpenStudio\CmsBundle\Page\Storage\PageTagRows;
use OpenStudio\CmsBundle\Page\Storage\StoredTag;
use Propel\Runtime\Connection\ConnectionInterface;
use TheliaCMS\Model\CmsPage;
use TheliaCMS\Page\Admin\CmsActivityLog;

/**
 * Every change to the tags goes through here.
 *
 * A tag shows on the pages that carry it and on the lists of pages, so
 * renaming, recoloring or deleting one drops them from the caches: the page itself did not
 * change, the caches have no other way to know.
 */
final readonly class PageTagWriter
{
    public function __construct(
        private PageTagRepository $tags,
        private CmsActivityLog $activityLog,
        private PageInvalidator $invalidator,
        private PageTagRows $rows,
    ) {
    }

    /**
     * The tag of this name, created unless the site has it already under any
     * spelling of its case. The color goes to a tag this call creates; a tag
     * the site has already keeps its own.
     *
     * @throws \InvalidArgumentException when the name is empty or too long
     */
    public function add(string $name, ?PageTagColor $color = null, ?ConnectionInterface $connection = null): StoredTag
    {
        $name = PageTagName::normalize($name);

        if (!PageTagName::isValid($name)) {
            throw new \InvalidArgumentException(\sprintf('"%s" is not a valid tag name.', $name));
        }

        $existing = $this->tags->findByName($name, $connection);

        if ($existing instanceof StoredTag) {
            return $existing;
        }

        $tag = $this->rows->add($name, $color?->background, $color?->text);
        $this->activityLog->record('CREATE', $tag->id, \sprintf('Tag "%s" added', $name));

        return $tag;
    }

    /**
     * @throws \InvalidArgumentException when the name is empty or too long
     * @throws PageTagExistsException    when another tag has this name already
     */
    public function rename(StoredTag $tag, string $name): void
    {
        $name = PageTagName::normalize($name);

        if (!PageTagName::isValid($name)) {
            throw new \InvalidArgumentException(\sprintf('"%s" is not a valid tag name.', $name));
        }

        $former = $tag->name;
        $this->rows->rename($tag->id, $name);

        $this->purgePagesOf($tag);
        $this->activityLog->record('UPDATE', $tag->id, \sprintf('Tag "%s" renamed to "%s"', $former, $name));
    }

    public function recolor(StoredTag $tag, ?PageTagColor $color): void
    {
        // Read again: the tag handed over may have been renamed since it was read.
        $tag = $this->tags->find($tag->id);

        if (!$tag instanceof StoredTag) {
            return;
        }

        $former = PageTagColor::fromStored($tag->color, $tag->textColor);

        if (null === $color ? null === $former : $color->equals($former)) {
            return;
        }

        $this->rows->recolor($tag->id, $color?->background, $color?->text);

        $this->purgePagesOf($tag);
        $this->activityLog->record('UPDATE', $tag->id, \sprintf('Tag "%s" recolored from %s to %s', $tag->name, $former?->describe() ?? 'none', $color?->describe() ?? 'none'));
    }

    /**
     * Deletes the tag; the pages that carried it, binned or not, carry none.
     *
     * @return int how many pages were detached
     */
    public function delete(StoredTag $tag): int
    {
        $pages = $this->tags->pagesOf($tag);
        $name = $tag->name;
        $id = $tag->id;

        // The constraint of the column detaches the pages; done here as well
        // so an instance of a page this process still holds agrees with it.
        $this->rows->delete($id);

        foreach ($pages as $page) {
            $page->setTagId(null);
        }

        $this->purge($pages);
        $this->activityLog->record('DELETE', $id, \sprintf('Tag "%s" deleted, %d page(s) detached', $name, \count($pages)));

        return \count($pages);
    }

    private function purgePagesOf(StoredTag $tag): void
    {
        $this->purge($this->tags->pagesOf($tag));
    }

    /**
     * @param list<CmsPage> $pages
     */
    private function purge(array $pages): void
    {
        if ([] === $pages) {
            return;
        }

        $this->invalidator->contentChanged(...array_map(static fn (CmsPage $page): int => (int) $page->getId(), $pages));
    }
}

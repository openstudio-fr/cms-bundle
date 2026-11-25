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

namespace OpenStudio\CmsBundle\Page\Storage;

use OpenStudio\CmsBundle\Page\Admin\PageDate;
use OpenStudio\CmsBundle\Page\Admin\PageSort;
use OpenStudio\CmsBundle\Page\Admin\PageStatus;

/**
 * What the back-office list asks of the pages: the filters of the screen as the port reads them, with the instant
 * the states are decided at. The live pages only (out of the bin, no model) are ever listed; nothing here can widen
 * that.
 *
 * An empty search, an empty list of states and a null everything else keep every page. `$untagged` keeps the pages
 * with no tag and wins over `$tagId`. `$inside` keeps the pages directly under a page; with no sort asked, they come
 * in the order of the site (position, then id), otherwise by the sort asked. A page with nothing to sort on comes
 * last in both directions, and the id settles a tie in the direction of the sort.
 */
final readonly class PageListCriteria
{
    /**
     * @param list<PageStatus> $statuses a page is kept when it is in any of them, in the language listed
     */
    public function __construct(
        public \DateTimeInterface $now,
        public string $search = '',
        public ?bool $visible = null,
        public ?int $tagId = null,
        public bool $untagged = false,
        public ?string $pageType = null,
        public ?int $author = null,
        public ?int $inside = null,
        public array $statuses = [],
        public ?PageSort $sort = null,
        public bool $descending = false,
        public ?PageDate $date = null,
        public ?\DateTimeImmutable $from = null,
        public ?\DateTimeImmutable $to = null,
    ) {
    }

    /**
     * Whether the content row of the language listed is read: by a state, by the sort on the last change or by a
     * date of the content.
     */
    public function readsTheContent(): bool
    {
        return [] !== $this->statuses || PageSort::Modified === $this->sort || true === $this->date?->readsTheContent();
    }

    /**
     * The same criteria with another search text: an adapter that stores text in another form looks for that form.
     */
    public function withSearch(string $search): self
    {
        return new self($this->now, $search, $this->visible, $this->tagId, $this->untagged, $this->pageType, $this->author, $this->inside, $this->statuses, $this->sort, $this->descending, $this->date, $this->from, $this->to);
    }
}

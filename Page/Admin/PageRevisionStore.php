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

namespace TheliaCMS\Page\Admin;

use OpenStudio\CmsBundle\Content\Editing\ContentKey;
use OpenStudio\CmsBundle\Content\Editing\ContentSnapshot;
use OpenStudio\CmsBundle\Content\Editing\Revision;
use OpenStudio\CmsBundle\Page\Storage\PageRevisionRows;
use Propel\Runtime\Connection\ConnectionInterface;
use TheliaCMS\Content\Editing\RevisionStore;
use TheliaCMS\Model\CmsPageContentQuery;

/**
 * The versions of the pages: the draft a page holds now, and the revisions kept in `cms_page_revision` through
 * `PageRevisionRows`. The connection a caller hands over is the one of the unit of work the rows write on.
 */
final readonly class PageRevisionStore implements RevisionStore
{
    public function __construct(
        private PageRevisionRows $rows,
    ) {
    }

    public function draftOf(ContentKey $key): ?ContentSnapshot
    {
        $content = CmsPageContentQuery::create()->filterByPageId($key->id)->filterByLocale($key->locale)->findOne();

        return null === $content ? null : new ContentSnapshot($content->getDraftDocument(), $content->getDraftHtml(), $content->getDraftProvenance());
    }

    public function add(ContentKey $key, ContentSnapshot $snapshot, ?string $label, ?int $createdBy, ?ConnectionInterface $connection = null): void
    {
        $this->rows->add($key->id, $key->locale, $snapshot, $label, $createdBy);
    }

    public function revisions(ContentKey $key, ?string $label, int $offset = 0, ?int $limit = null, ?ConnectionInterface $connection = null): array
    {
        return $this->rows->revisions($key->id, $key->locale, $label, $offset, $limit);
    }

    public function find(ContentKey $key, ?string $label, int $revisionId): ?Revision
    {
        return $this->rows->find($key->id, $key->locale, $label, $revisionId);
    }

    public function delete(ContentKey $key, int $revisionId, ?ConnectionInterface $connection = null): void
    {
        $this->rows->remove($key->id, $key->locale, $revisionId);
    }
}

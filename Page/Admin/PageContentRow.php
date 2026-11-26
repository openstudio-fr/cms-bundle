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

use OpenStudio\CmsBundle\Content\Editing\ContentSnapshot;
use OpenStudio\CmsBundle\Generation\PageHeader;
use OpenStudio\CmsBundle\Page\Storage\PageContentRows;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Page\Storage\StoredPageContent;
use Propel\Runtime\Connection\ConnectionInterface;
use TheliaCMS\Content\Editing\ContentRow;

/**
 * The content of a page in a language as the shared writer sees it: what the row held when it was read, and the
 * gestures of the storage port for what it writes. The unit of work is the writer's (`Storage/Transactions`), so the
 * connection the writer hands in is not used: the port writes on the connection of the unit in progress.
 */
final readonly class PageContentRow implements ContentRow
{
    public function __construct(
        private int $pageId,
        private string $locale,
        private ?StoredPageContent $content,
        private PageContentRows $rows,
        private PageRows $pages,
    ) {
    }

    public function isNew(): bool
    {
        return null === $this->content;
    }

    public function draftDocument(): ?string
    {
        return $this->content?->draftDocument;
    }

    public function draftProvenance(): ?string
    {
        return $this->content?->draftProvenance;
    }

    public function publishedDocument(): ?string
    {
        return $this->content?->publishedDocument;
    }

    public function publishedHtml(): ?string
    {
        return $this->content?->publishedHtml;
    }

    public function isOnline(): bool
    {
        return null !== $this->content?->publishedAt;
    }

    public function updatedAt(): ?\DateTimeInterface
    {
        return $this->content?->updatedAt;
    }

    public function draftVersion(): int
    {
        return $this->content->draftVersion ?? 0;
    }

    public function draftAuthor(): ?int
    {
        return $this->content?->draftUpdatedBy;
    }

    public function claimDraft(ConnectionInterface $connection, ?int $readVersion): int
    {
        return $this->rows->claimDraft($this->pageId, $this->locale, $readVersion);
    }

    public function saveDraft(string $document, string $html, ?int $updatedBy, ?string $provenance, int $version, ConnectionInterface $connection): void
    {
        $this->rows->saveDraft($this->pageId, $this->locale, $document, $html, $updatedBy, $provenance, $version);
    }

    public function replaceDraftProvenance(?string $provenance): void
    {
        $this->rows->replaceDraftProvenance($this->pageId, $this->locale, $provenance);
    }

    public function publish(string $html, ConnectionInterface $connection): ContentSnapshot
    {
        $snapshot = new ContentSnapshot($this->draftDocument(), $html, $this->draftProvenance());
        $this->rows->publish($this->pageId, $this->locale, $snapshot);

        return $snapshot;
    }

    public function rewritePublishedHtml(string $html): void
    {
        $this->rows->rewritePublishedHtml($this->pageId, $this->locale, $html);
    }

    public function followedSource(): ?array
    {
        $locale = (string) $this->content?->translatedFrom;
        $fingerprint = (string) $this->content?->sourceFingerprint;

        return '' === $locale || '' === $fingerprint ? null : ['locale' => $locale, 'fingerprint' => $fingerprint];
    }

    public function headerWords(): array
    {
        $held = $this->pages->textsIn($this->pageId, $this->locale);

        return (new PageHeader($held->title, $held->chapo, $held->description, $held->ogTitle, $held->ogDescription))->byColumn();
    }

    public function followSource(string $locale, string $fingerprint): void
    {
        $this->rows->followSource($this->pageId, $this->locale, $locale, $fingerprint);
    }

    public function takeOffline(): void
    {
        $this->rows->takeOffline($this->pageId, $this->locale);
    }
}

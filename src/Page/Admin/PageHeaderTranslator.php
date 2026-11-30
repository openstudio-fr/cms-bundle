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

namespace OpenStudio\CmsBundle\Page\Admin;

use OpenStudio\CmsBundle\Content\Editing\ContentWriter;
use OpenStudio\CmsBundle\Content\Pipeline\PublishedContentSanitizer;
use OpenStudio\CmsBundle\Generation\HeaderOutcome;
use OpenStudio\CmsBundle\Generation\PageHeader;
use OpenStudio\CmsBundle\Http\Admin\ActivityLog;
use OpenStudio\CmsBundle\Page\CmsUrlService;
use OpenStudio\CmsBundle\Page\PageAuthorship;
use OpenStudio\CmsBundle\Page\PageInvalidator;
use OpenStudio\CmsBundle\Page\ReservedSlugException;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Page\Storage\StoredPageTexts;
use OpenStudio\CmsBundle\Storage\Transactions;

/**
 * Writes the header a translation proposed for a page, in the language it was
 * written in.
 *
 * It only ever fills: a column the page holds something in, in that language,
 * is left as the editor wrote it, for the header is live as soon as it is
 * saved and keeps no revision to put back. The address follows the same rule:
 * derived from the title, under the address of the parent in that language,
 * only where the language has none (no address, no slug an editor chose, no
 * fixed address), so a page that is online at an address never moves.
 */
final readonly class PageHeaderTranslator
{
    public function __construct(
        private CmsUrlService $urls,
        private PageAuthorship $authorship,
        private ActivityLog $activityLog,
        private PublishedContentSanitizer $sanitizer,
        private PageInvalidator $invalidator,
        private ContentWriter $content,
        private PageRows $pages,
        private Transactions $transactions,
    ) {
    }

    public function write(int $pageId, string $locale, PageHeader $proposed): HeaderOutcome
    {
        $proposals = $this->filtered($proposed);

        if ([] === $proposals) {
            return new HeaderOutcome([], [], null);
        }

        [$written, $kept, $address, $parentNotAddressed] = $this->transactions->run(function () use ($pageId, $locale, $proposals): array {
            $held = $this->pages->textsIn($pageId, $locale);
            $header = new PageHeader($held->title, $held->chapo, $held->description, $held->ogTitle, $held->ogDescription);
            $written = [];
            $kept = [];
            $values = [];

            foreach ($proposals as $column => $text) {
                if ('' !== trim((string) $header->value($column))) {
                    $kept[] = $column;

                    continue;
                }

                $values[$column] = $text;
                $written[] = $column;
            }

            if ([] !== $written) {
                $this->pages->writeTexts($pageId, new StoredPageTexts(
                    $locale,
                    $values['title'] ?? $held->title,
                    $held->slug,
                    $held->fixedUrl,
                    $values['chapo'] ?? $held->chapo,
                    $values['description'] ?? $held->description,
                    $held->metaTitle,
                    $held->metaDescription,
                    $values['og_title'] ?? $held->ogTitle,
                    $values['og_description'] ?? $held->ogDescription,
                    $held->ogImageId,
                    $held->twitterCard,
                    $held->canonical,
                    $held->noindex,
                    $held->nofollow,
                    $held->translatedFields,
                ), $this->authorship->author());
            }

            [$address, $parentNotAddressed] = $this->address($pageId, $locale);

            // The effects wait for the outermost commit: nothing is told of a header that was rolled back.
            $this->transactions->afterCommit(function () use ($pageId, $locale, $written, $address): void {
                $this->invalidate($pageId, $written, HeaderOutcome::ADDRESS_WRITTEN === $address);

                if ([] !== $written || HeaderOutcome::ADDRESS_WRITTEN === $address) {
                    $this->activityLog->record('UPDATE', $pageId, \sprintf('CMS page #%d header (%s) written in %s', $pageId, implode(', ', [...$written, ...(HeaderOutcome::ADDRESS_WRITTEN === $address ? ['address'] : [])]), $locale));
                }
            });

            return [$written, $kept, $address, $parentNotAddressed];
        });

        return new HeaderOutcome($written, $kept, $address, $parentNotAddressed);
    }

    /**
     * What is proposed, column by column, as it would be written: the summary
     * and the description through the filter an edited page goes through, and
     * what comes out empty left out.
     *
     * @return array<string, string>
     */
    private function filtered(PageHeader $proposed): array
    {
        $mayPublishCustomCode = $this->content->mayPublishCustomCode();
        $texts = [];

        foreach ($proposed->words() as $column => $text) {
            $text = \in_array($column, ['chapo', 'description'], true) ? trim((string) $this->sanitizer->html($text, $mayPublishCustomCode)) : $text;

            if ('' !== $text) {
                $texts[$column] = $text;
            }
        }

        return $texts;
    }

    /**
     * Gives the language its first address, from the title it holds now.
     *
     * @return array{0: string|null, 1: bool} the state of the address, and whether it was derived under a parent that has none in this language
     */
    private function address(int $pageId, string $locale): array
    {
        $page = $this->pages->find($pageId);
        $texts = $this->pages->textsIn($pageId, $locale);

        // A model and the header zone are not pages of the site, and without a
        // title there is nothing to derive an address from.
        if (null === $page || 0 !== $page->model || '' === trim((string) $texts->title)) {
            return [null, false];
        }

        if ('' !== (string) $this->urls->currentAddress($pageId, $locale) || '' !== trim((string) $texts->slug) || null !== $this->urls->fixedAddressOf($pageId, $locale)) {
            return [HeaderOutcome::ADDRESS_KEPT, false];
        }

        try {
            $this->urls->refresh($pageId, $locale);
        } catch (ReservedSlugException) {
            return [HeaderOutcome::ADDRESS_RESERVED, false];
        }

        // The pages under it written in this language before it had an address
        // answer at the root of that language until this runs.
        $this->urls->rebuildDescendants($pageId, $locale);

        return [HeaderOutcome::ADDRESS_WRITTEN, $page->parent > 0 && '' === (string) $this->urls->currentAddress($page->parent, $locale)];
    }

    /**
     * @param list<string> $written
     */
    private function invalidate(int $pageId, array $written, bool $addressWritten): void
    {
        if ([] === $written && !$addressWritten) {
            return;
        }

        // A title or an address that appeared is what the links to the page and
        // the breadcrumbs under it show; the rest is on the page and in lists.
        if ($addressWritten || \in_array('title', $written, true)) {
            $this->invalidator->presenceChanged($pageId);

            return;
        }

        $this->invalidator->contentChanged($pageId);
    }
}

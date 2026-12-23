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

namespace OpenStudio\CmsBundle\Tests\Unit\Catalogue;

use OpenStudio\CmsBundle\Catalogue\CatalogueItemType;
use OpenStudio\CmsBundle\Catalogue\ItemContentRepository;
use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Content\Editing\ContentKey;
use OpenStudio\CmsBundle\Content\Editing\ContentSnapshot;
use OpenStudio\CmsBundle\Content\Editing\Storage\StepValues;
use OpenStudio\CmsBundle\Tests\Support\InMemoryContentStepRows;
use OpenStudio\CmsBundle\Tests\Support\InMemoryItemContentRows;
use OpenStudio\CmsBundle\Tests\Support\InMemoryItemRevisionRows;
use OpenStudio\CmsBundle\Tests\Support\InMemoryItemTemplateRows;
use PHPUnit\Framework\TestCase;

/**
 * What the front and the screens read of the documents of the items, and what is forgotten with an item, over the
 * doubles of the ports.
 */
final class ItemContentRepositoryTest extends TestCase
{
    private InMemoryItemContentRows $contents;

    private InMemoryItemRevisionRows $revisions;

    private InMemoryContentStepRows $steps;

    private InMemoryItemTemplateRows $templates;

    private ItemContentRepository $repository;

    protected function setUp(): void
    {
        $this->contents = new InMemoryItemContentRows();
        $this->revisions = new InMemoryItemRevisionRows();
        $this->steps = new InMemoryContentStepRows();
        $this->repository = new ItemContentRepository($this->steps, $this->contents, $this->revisions, $this->templates = new InMemoryItemTemplateRows());
    }

    public function testADocumentIsFoundByItsFamilyIdAndLanguage(): void
    {
        $this->contents->saveDraft(new ContentKey('product', 3, 'fr_FR'), 'x', '<p>x</p>', null, null, 1);

        self::assertSame('x', $this->repository->find(CatalogueItemType::Product, 3, 'fr_FR')?->draftDocument);
        self::assertNull($this->repository->find(CatalogueItemType::Category, 3, 'fr_FR'));
        self::assertNull($this->repository->find(CatalogueItemType::Product, 3, 'en_US'));
        self::assertNull($this->repository->find(CatalogueItemType::Product, 4, 'fr_FR'));
    }

    public function testTheDraftIsReadAsADocument(): void
    {
        $json = Document::richText('<h2>Titre</h2>')->toJson();
        $this->contents->saveDraft(new ContentKey('product', 3, 'fr_FR'), $json, '<p>x</p>', null, null, 1);
        $this->contents->publish(new ContentKey('product', 3, 'en_US'), new ContentSnapshot($json, '<p>x</p>', null));

        self::assertSame($json, $this->repository->draftDocument(CatalogueItemType::Product, 3, 'fr_FR')?->toJson());
        self::assertNull($this->repository->draftDocument(CatalogueItemType::Product, 3, 'en_US'), 'What is online is not the draft.');
    }

    public function testWhatTheFrontShowsIsThePublishedHtmlAndNothingBlank(): void
    {
        $key = static fn (int $id): ContentKey => new ContentKey('product', $id, 'fr_FR');
        $this->contents->saveDraft($key(1), 'd', '<p>draft only</p>', null, null, 1);
        $this->contents->publish($key(2), new ContentSnapshot('d', '<p>online</p>', null));
        $this->contents->publish($key(3), new ContentSnapshot('d', '', null));
        $this->contents->publish($key(4), new ContentSnapshot('d', " \n\t ", null));
        $this->contents->publish($key(5), new ContentSnapshot('d', '  <p>padded</p>  ', null));

        self::assertNull($this->repository->publishedHtml(CatalogueItemType::Product, 1, 'fr_FR'), 'A draft is not shown.');
        self::assertSame('<p>online</p>', $this->repository->publishedHtml(CatalogueItemType::Product, 2, 'fr_FR'));
        self::assertNull($this->repository->publishedHtml(CatalogueItemType::Product, 3, 'fr_FR'));
        self::assertNull($this->repository->publishedHtml(CatalogueItemType::Product, 4, 'fr_FR'), 'A blank rendering shows nothing.');
        self::assertSame('  <p>padded</p>  ', $this->repository->publishedHtml(CatalogueItemType::Product, 5, 'fr_FR'), 'What is shown is not trimmed.');
        self::assertNull($this->repository->publishedHtml(CatalogueItemType::Product, 6, 'fr_FR'));
    }

    public function testTheDraftsOfAnItemComeByLanguage(): void
    {
        $this->contents->saveDraft(new ContentKey('product', 3, 'fr_FR'), 'fr', 'h', null, null, 1);
        $this->contents->saveDraft(new ContentKey('product', 3, 'en_US'), 'en', 'h', null, null, 1);
        $this->contents->saveDraft(new ContentKey('category', 3, 'de_DE'), 'de', 'h', null, null, 1);

        self::assertSame(['fr_FR' => 'fr', 'en_US' => 'en'], $this->repository->draftsByLocale(CatalogueItemType::Product, 3));
        self::assertSame(['de_DE' => 'de'], $this->repository->draftsByLocale(CatalogueItemType::Category, 3));
    }

    public function testForgettingAnItemForgetsItsDocumentsItsRevisionsItsStepsAndItsTemplateOnly(): void
    {
        foreach (['product', 'category'] as $type) {
            $key = new ContentKey($type, 3, 'fr_FR');
            $this->contents->saveDraft($key, 'd', 'h', null, null, 1);
            $this->revisions->add($key, new ContentSnapshot('r', null, null), null, null);
            $this->steps->add($key, new StepValues('edit', null, null, null, 'after', null, null));
            $this->templates->assign($type, 3, 'recipe');
        }

        $this->repository->forget(CatalogueItemType::Product, 3);

        $product = new ContentKey('product', 3, 'fr_FR');
        $category = new ContentKey('category', 3, 'fr_FR');

        self::assertNull($this->contents->find($product));
        self::assertSame([], $this->revisions->revisions($product, null));
        self::assertSame(0, $this->steps->count($product));
        self::assertNull($this->templates->pageTypeOf('product', 3));
        self::assertSame('recipe', $this->templates->pageTypeOf('category', 3));
        self::assertNotNull($this->contents->find($category));
        self::assertCount(1, $this->revisions->revisions($category, null));
        self::assertSame(1, $this->steps->count($category));
    }
}

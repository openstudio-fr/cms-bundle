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

namespace App\Tests\Catalogue;

use OpenStudio\CmsBundle\Catalogue\Storage\ImportedItemContent;
use OpenStudio\CmsBundle\Catalogue\Storage\ItemContentRows;
use OpenStudio\CmsBundle\Content\Admin\SectionUsageFinder;
use OpenStudio\CmsBundle\Content\Editing\ContentKey;
use OpenStudio\CmsBundle\Content\Editing\ContentSnapshot;
use OpenStudio\CmsBundle\Content\Site\SiteComponentUsage;
use OpenStudio\CmsBundle\Media\Icon\IconCitations;
use OpenStudio\CmsBundle\Symfony\Catalogue\NoItemContentRows;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * A Symfony application has no catalogue items: every read of their documents answers empty and a write is refused,
 * and the services that read those documents (icons cited, components used, sections used) resolve and answer.
 */
final class NoItemContentRowsTest extends KernelTestCase
{
    public function testEveryReadAnswersEmpty(): void
    {
        $rows = $this->rows();
        $key = new ContentKey('product', 1, 'fr_FR');

        self::assertNull($rows->find($key));
        self::assertSame([], $rows->draftsByLocale('product', 1));
        self::assertFalse($rows->held('product', 1));
        self::assertSame([], $rows->all());
        self::assertSame([], $rows->documents());
        self::assertSame([], $rows->documentsHolding('text'));
        self::assertSame([], $rows->withPublishedDocument([]));
    }

    #[DataProvider('writes')]
    public function testEveryWriteIsAMistakeOfTheCaller(\Closure $write): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('no catalogue items');

        $write($this->rows(), new ContentKey('product', 1, 'fr_FR'));
    }

    /**
     * @return iterable<string, array{\Closure(ItemContentRows, ContentKey): mixed}>
     */
    public static function writes(): iterable
    {
        yield 'claimDraft' => [static fn (ItemContentRows $rows, ContentKey $key) => $rows->claimDraft(null, null)];
        yield 'saveDraft' => [static fn (ItemContentRows $rows, ContentKey $key) => $rows->saveDraft($key, 'd', 'h', null, null, 1)];
        yield 'replaceDraftProvenance' => [static fn (ItemContentRows $rows, ContentKey $key) => $rows->replaceDraftProvenance($key, null)];
        yield 'publish' => [static fn (ItemContentRows $rows, ContentKey $key) => $rows->publish($key, new ContentSnapshot('d', 'h', null))];
        yield 'rewritePublishedHtml' => [static fn (ItemContentRows $rows, ContentKey $key) => $rows->rewritePublishedHtml($key, 'h')];
        yield 'followSource' => [static fn (ItemContentRows $rows, ContentKey $key) => $rows->followSource($key, 'en_US', 'f')];
        yield 'takeOffline' => [static fn (ItemContentRows $rows, ContentKey $key) => $rows->takeOffline($key)];
        yield 'overwrite' => [static fn (ItemContentRows $rows, ContentKey $key) => $rows->overwrite($key, new ImportedItemContent('d', 'h', null, null, null, null, null, new \DateTimeImmutable('2026-01-01 00:00:00')))];
        yield 'removeOfItem' => [static fn (ItemContentRows $rows, ContentKey $key) => $rows->removeOfItem('product', 1)];
    }

    public function testTheServicesThatReadTheDocumentsOfItemsResolveAndAnswer(): void
    {
        $container = self::getContainer();

        $icons = $container->get('test.'.IconCitations::class);
        $components = $container->get('test.'.SiteComponentUsage::class);
        $sections = $container->get('test.'.SectionUsageFinder::class);

        self::assertInstanceOf(IconCitations::class, $icons);
        self::assertInstanceOf(SiteComponentUsage::class, $components);
        self::assertInstanceOf(SectionUsageFinder::class, $sections);

        self::assertFalse($icons->of('arrow')->isCited());
        self::assertSame([], $components->drafts('callout'));
        self::assertSame([], $sections->usersOf('cms:richtext'));
    }

    private function rows(): ItemContentRows
    {
        self::bootKernel();
        $rows = self::getContainer()->get('test.'.ItemContentRows::class);
        self::assertInstanceOf(NoItemContentRows::class, $rows);

        return $rows;
    }
}

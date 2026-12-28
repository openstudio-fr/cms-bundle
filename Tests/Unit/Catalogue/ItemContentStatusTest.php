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

use OpenStudio\CmsBundle\Catalogue\Admin\ItemContentStatus;
use OpenStudio\CmsBundle\Catalogue\ItemFieldValues;
use OpenStudio\CmsBundle\Catalogue\Storage\StoredItemContent;
use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Page\Field\FieldDefinitions;
use PHPUnit\Framework\TestCase;

final class ItemContentStatusTest extends TestCase
{
    public function testNothingStoredIsEmpty(): void
    {
        self::assertSame(ItemContentStatus::Empty, ItemContentStatus::resolve(null));
        self::assertSame(ItemContentStatus::Empty, ItemContentStatus::resolve($this->content()));
    }

    public function testADraftWithNoSectionIsEmptyAndOneWithSectionsIsADraft(): void
    {
        self::assertSame(ItemContentStatus::Empty, ItemContentStatus::resolve($this->content(draft: (new Document([]))->toJson())));
        self::assertSame(ItemContentStatus::Draft, ItemContentStatus::resolve($this->content(draft: Document::richText('<h2>Titre</h2>')->toJson())));
    }

    public function testWhatIsOnlineIsPublishedUntilTheDraftIsEditedAfterIt(): void
    {
        $published = new \DateTimeImmutable('2026-06-01 10:00:00');
        $draft = Document::richText('<h2>Titre</h2>')->toJson();

        self::assertSame(ItemContentStatus::Published, ItemContentStatus::resolve($this->content(draft: $draft, publishedAt: $published, updatedAt: $published)));
        self::assertSame(ItemContentStatus::ModifiedSincePublish, ItemContentStatus::resolve($this->content(draft: $draft, publishedAt: $published, updatedAt: $published->modify('+1 second'))));
        self::assertSame(ItemContentStatus::Published, ItemContentStatus::resolve($this->content(draft: $draft, publishedAt: $published, updatedAt: $published->modify('-1 second'))));
        self::assertSame(ItemContentStatus::Published, ItemContentStatus::resolve($this->content(draft: $draft, publishedAt: $published, updatedAt: null)));
    }

    public function testADraftNeverPublishedIsADraftWhateverItsUpdateDate(): void
    {
        self::assertSame(ItemContentStatus::Draft, ItemContentStatus::resolve($this->content(draft: Document::richText('<h2>Titre</h2>')->toJson(), updatedAt: new \DateTimeImmutable('2026-06-01'))));
    }

    public function testTheValuesOfTheFieldsCountAsMuchAsTheSections(): void
    {
        $fields = FieldDefinitions::fromArray([['code' => 'weight', 'kind' => 'integer', 'labels' => ['fr_FR' => 'Poids']]]);
        $empty = new ItemFieldValues($fields, ['weight' => null], ['weight' => null]);
        $typed = new ItemFieldValues($fields, ['weight' => 3], ['weight' => null]);
        $online = new ItemFieldValues($fields, ['weight' => 3], ['weight' => 3]);
        $published = new \DateTimeImmutable('2026-06-01 10:00:00');

        self::assertSame(ItemContentStatus::Empty, ItemContentStatus::resolve(null, $empty));
        self::assertSame(ItemContentStatus::Draft, ItemContentStatus::resolve(null, $typed), 'A value alone is a draft.');
        self::assertSame(ItemContentStatus::Published, ItemContentStatus::resolve($this->content(publishedAt: $published, updatedAt: $published), $online));
        self::assertSame(ItemContentStatus::ModifiedSincePublish, ItemContentStatus::resolve($this->content(publishedAt: $published, updatedAt: $published), $typed));
    }

    private function content(?string $draft = null, ?\DateTimeImmutable $publishedAt = null, ?\DateTimeImmutable $updatedAt = null): StoredItemContent
    {
        return new StoredItemContent(1, 'product', 42, 'fr_FR', $draft, null, null, null, 0, null, null, null, $publishedAt, null, null, null, $updatedAt);
    }
}

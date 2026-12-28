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

namespace OpenStudio\CmsBundle\Tests\Unit\ImportExport;

use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Content\Prop;
use OpenStudio\CmsBundle\Content\PropSchema;
use OpenStudio\CmsBundle\Content\Section;
use OpenStudio\CmsBundle\Content\SectionCatalog;
use OpenStudio\CmsBundle\Content\SectionDefinitionInterface;
use OpenStudio\CmsBundle\ImportExport\DocumentMedia;
use PHPUnit\Framework\TestCase;

final class DocumentMediaTest extends TestCase
{
    private const array PROPS = [
        'title' => '12',
        'level' => 12,
        'image' => 12,
        'video' => 5,
        'elsewhere' => 'https://example.test/12.jpg',
        'product' => 12,
        'cards' => [['label' => 'One', 'image' => 40], ['label' => 'Two', 'image' => null]],
        'gallery' => [12, 7],
    ];

    public function testFindsTheImagesAndTheVideosOfTheSectionsListsIncluded(): void
    {
        $ids = $this->media()->idsIn($this->document()->toJson());
        sort($ids);

        self::assertSame([5, 7, 12, 40], $ids);
    }

    public function testReadsNothingInADocumentItCannotReadOrAComponentItDoesNotKnow(): void
    {
        self::assertSame([], $this->media()->idsIn(null));
        self::assertSame([], $this->media()->idsIn('{not json'));
        self::assertSame([], $this->media()->idsIn((new Document([new Section('x', 'Test:Gone', ['image' => 12])]))->toJson()));
    }

    public function testPointsTheSectionsAtTheImagesOfThisSiteAndTouchesNoOtherNumber(): void
    {
        [$document, $missing] = $this->media()->remap($this->document(), [12 => 88, 5 => 6, 40 => 12, 7 => 9]);

        self::assertSame([], $missing);
        self::assertSame([
            ...self::PROPS,
            'image' => 88,
            'video' => 6,
            'cards' => [['label' => 'One', 'image' => 12], ['label' => 'Two', 'image' => null]],
            'gallery' => [88, 9],
        ], $document->sections[0]->props);
    }

    public function testEmptiesAnImageThisSiteDoesNotHaveAndSaysWhich(): void
    {
        [$document, $missing] = $this->media()->remap($this->document(), [7 => 9]);

        self::assertSame([12, 5, 40], $missing);
        self::assertNull($document->sections[0]->props['image']);
        self::assertNull($document->sections[0]->props['video']);
        self::assertSame([['label' => 'One', 'image' => null], ['label' => 'Two', 'image' => null]], $document->sections[0]->props['cards'], 'A row keeps its other values.');
        self::assertSame([9], $document->sections[0]->props['gallery'], 'A row that was the image alone goes.');
    }

    public function testLeavesASectionOfAnUnknownComponentAsItIs(): void
    {
        $document = new Document([new Section('x', 'Test:Gone', ['image' => 12])]);

        self::assertEquals([$document, []], $this->media()->remap($document, [12 => 88]));
    }

    private function document(): Document
    {
        return new Document([new Section('media', 'Test:Media', self::PROPS)]);
    }

    private function media(): DocumentMedia
    {
        return new DocumentMedia(new SectionCatalog([new class implements SectionDefinitionInterface {
            public function name(): string
            {
                return 'Test:Media';
            }

            public function label(): string
            {
                return 'Media';
            }

            public function description(): string
            {
                return 'Every way a section holds an image.';
            }

            public function schema(): PropSchema
            {
                return new PropSchema([
                    Prop::text('title', 'Title'),
                    Prop::integer('level', 'Level', 1, 1, 99),
                    Prop::image('image', 'Image', required: true),
                    Prop::video('video', 'Video'),
                    Prop::image('elsewhere', 'Image kept elsewhere'),
                    Prop::reference('product', 'Product', 'product'),
                    Prop::items('cards', 'Cards', [Prop::text('label', 'Label'), Prop::image('image', 'Image')]),
                    Prop::items('gallery', 'Gallery', [Prop::image('value', 'Image')], scalarItems: true),
                ]);
            }

            public function sample(): array
            {
                return [];
            }

            public function normalizeProps(array $props): array
            {
                return $this->schema()->normalize($props);
            }

            public function render(array $props, string $locale): string
            {
                return '';
            }
        }]));
    }
}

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

namespace OpenStudio\CmsBundle\Tests\Contract\Media;

use OpenStudio\CmsBundle\Media\Library\MediaTag;
use OpenStudio\CmsBundle\Media\Library\MediaTags;

/**
 * The contract of the tags of the media library, written once and run with
 * each adapter and with the double: a test case of the adapter gives its tags
 * and a record of its host to tag.
 */
trait MediaTagsContract
{
    /** The tags of the host, holding none of the tags of the test. Always the same object in a test. */
    abstract protected function tags(): MediaTags;

    /** A new record of the media library of the host, by its id. */
    abstract protected function aRecordToTag(): int;

    public function testATagHasATitlePerLanguageAndAColour(): void
    {
        $tags = $this->tags();
        $id = $tags->create(['fr_FR' => 'Logo', 'en_US' => 'Logotype'], '#1d4ed8');

        self::assertEquals([$id => new MediaTag($id, ['fr_FR' => 'Logo', 'en_US' => 'Logotype'], '#1d4ed8')], $tags->findMany([$id]));
    }

    public function testATagMayHaveNoColourAndATitleInOneLanguage(): void
    {
        $tags = $this->tags();
        $id = $tags->create(['en_US' => 'Hero']);

        self::assertEquals([$id => new MediaTag($id, ['en_US' => 'Hero'], null)], $tags->findMany([$id]));
    }

    public function testFindManyOfTagsAnswersByIdInTheOrderAskedWithoutTheUnknown(): void
    {
        $tags = $this->tags();
        $a = $tags->create(['fr_FR' => 'A']);
        $b = $tags->create(['fr_FR' => 'B']);

        self::assertSame([$b, $a], array_keys($tags->findMany([$b, $b + 1000, $a])));
        self::assertSame([], $tags->findMany([$b + 1000]));
        self::assertSame([], $tags->findMany([]));
    }

    public function testTwoTagsMayBearTheSameTitleAndTitledGivesTheOldestFirst(): void
    {
        $tags = $this->tags();
        $first = $tags->create(['fr_FR' => 'Logo']);
        $tags->create(['fr_FR' => 'Banner']);
        $second = $tags->create(['en_US' => 'Logo']);
        $third = $tags->create(['fr_FR' => 'Logo']);

        self::assertSame([$first, $second, $third], $tags->titled('Logo'));
        self::assertSame([], $tags->titled('Nothing of the kind'));
    }

    public function testTitledReadsTheWholeTitleWhateverTheCase(): void
    {
        $tags = $this->tags();
        $logo = $tags->create(['fr_FR' => 'Logo']);
        $lower = $tags->create(['fr_FR' => 'logo']);
        $tags->create(['fr_FR' => 'Logos']);
        $tags->create(['fr_FR' => 'Big Logo']);

        self::assertSame([$logo, $lower], $tags->titled('LOGO'));
    }

    public function testTitledLikeFindsTheTextInAnyTitleWhateverTheCase(): void
    {
        $tags = $this->tags();
        $logo = $tags->create(['fr_FR' => 'Logo']);
        $catalogue = $tags->create(['fr_FR' => 'Catalogue', 'en_US' => 'Catalog of products']);
        $tags->create(['fr_FR' => 'Banner']);
        $english = $tags->create(['fr_FR' => 'Banniere', 'en_US' => 'BIG LOGO']);

        self::assertSame([$logo, $english], $this->sortedTagIds($tags->titledLike('logo')));
        self::assertSame([$catalogue], $this->sortedTagIds($tags->titledLike('CATALOG')));
        self::assertSame([], $tags->titledLike('absent'));
    }

    public function testTitledLikeReadsAWildcardAsTheCharacterItIs(): void
    {
        $tags = $this->tags();
        $discount = $tags->create(['fr_FR' => '100% cotton']);
        $tags->create(['fr_FR' => 'Logo']);
        $snake = $tags->create(['fr_FR' => 'snake_case']);

        self::assertSame([$discount], $tags->titledLike('%'));
        self::assertSame([$snake], $tags->titledLike('_'));
        self::assertSame([], $tags->titledLike('l_go'));
    }

    public function testLinkingAPairTwiceIsNotAnErrorAndTheRecordIsTagged(): void
    {
        $tags = $this->tags();
        $record = $this->aRecordToTag();
        $tag = $tags->create(['fr_FR' => 'Logo']);

        $tags->link($record, $tag);
        $tags->link($record, $tag);

        self::assertSame([$record => [$tag]], $tags->tagsOf([$record]));
        self::assertSame([$record], $tags->recordsTagged($tag));
    }

    public function testUnlinkSaysHowManyLinksWent(): void
    {
        $tags = $this->tags();
        $record = $this->aRecordToTag();
        $other = $this->aRecordToTag();
        $tag = $tags->create(['fr_FR' => 'Logo']);
        $tags->link($record, $tag);
        $tags->link($other, $tag);

        self::assertSame(1, $tags->unlink($record, $tag));
        self::assertSame(0, $tags->unlink($record, $tag));
        self::assertSame([], $tags->tagsOf([$record]));
        self::assertSame([$other], $tags->recordsTagged($tag));
        self::assertSame(0, $tags->unlink($record, $tag + 1000));
    }

    public function testUnlinkLeavesTheOtherTagsOfTheRecord(): void
    {
        $tags = $this->tags();
        $record = $this->aRecordToTag();
        $logo = $tags->create(['fr_FR' => 'Logo']);
        $banner = $tags->create(['fr_FR' => 'Banner']);
        $tags->link($record, $logo);
        $tags->link($record, $banner);

        $tags->unlink($record, $logo);

        self::assertSame([$record => [$banner]], $tags->tagsOf([$record]));
    }

    public function testTagsOfGivesTheTagsOfEachRecordAndNothingForARecordWithNone(): void
    {
        $tags = $this->tags();
        $tagged = $this->aRecordToTag();
        $alone = $this->aRecordToTag();
        $both = $this->aRecordToTag();
        $logo = $tags->create(['fr_FR' => 'Logo']);
        $banner = $tags->create(['fr_FR' => 'Banner']);
        $tags->link($both, $banner);
        $tags->link($both, $logo);
        $tags->link($tagged, $banner);

        $found = $tags->tagsOf([$tagged, $alone, $both]);

        self::assertSame([$tagged, $both], $this->sortedTagIds(array_keys($found)));
        self::assertSame([$banner], $found[$tagged]);
        self::assertSame([$logo, $banner], $this->sortedTagIds($found[$both]));
        self::assertSame([], $tags->tagsOf([]));
    }

    public function testRecordsTaggedGivesTheRecordsThatCarryTheTag(): void
    {
        $tags = $this->tags();
        $one = $this->aRecordToTag();
        $two = $this->aRecordToTag();
        $three = $this->aRecordToTag();
        $logo = $tags->create(['fr_FR' => 'Logo']);
        $banner = $tags->create(['fr_FR' => 'Banner']);
        $tags->link($two, $logo);
        $tags->link($one, $logo);
        $tags->link($three, $banner);

        self::assertSame([$one, $two], $this->sortedTagIds($tags->recordsTagged($logo)));
        self::assertSame([$three], $tags->recordsTagged($banner));
        self::assertSame([], $tags->recordsTagged($banner + 1000));
    }

    /**
     * @param list<int> $ids
     *
     * @return list<int>
     */
    private function sortedTagIds(array $ids): array
    {
        sort($ids);

        return $ids;
    }
}

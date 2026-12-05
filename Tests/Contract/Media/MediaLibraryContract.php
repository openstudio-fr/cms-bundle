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

use OpenStudio\CmsBundle\Media\Library\MediaCriteria;
use OpenStudio\CmsBundle\Media\Library\MediaLibrary;
use OpenStudio\CmsBundle\Media\Library\MediaNotFoundException;
use OpenStudio\CmsBundle\Media\Library\MediaRecord;
use OpenStudio\CmsBundle\Media\Library\MediaTags;
use OpenStudio\CmsBundle\Media\Library\MediaTexts;
use OpenStudio\CmsBundle\Media\MediaOrder;
use OpenStudio\CmsBundle\Tests\Support\MediaFiles;

/**
 * The contract of the records and files of the media library, written once and
 * run with each adapter and with the double: a test case of the adapter gives
 * a library and the tags that share its links, and says how its host marks a
 * record as in use.
 */
trait MediaLibraryContract
{
    /** The library of the host, holding no record. Always the same object in a test. */
    abstract protected function library(): MediaLibrary;

    /** The tags of the host, the ones whose links the library drops with a record. */
    abstract protected function tags(): MediaTags;

    /** The host makes something use this record, as a page or a product does. */
    abstract protected function inUse(int $record): void;

    public function testAStoredFileGivesARecordReadFromTheFile(): void
    {
        $bytes = MediaFiles::rasterBytes('png', 37, 23);
        $record = $this->library()->store(MediaFiles::upload($bytes, 'holiday.png'), 'Holiday', 'fr_FR');

        self::assertGreaterThan(0, $record->id);
        self::assertMatchesRegularExpression('/^[0-9a-f]{20}\.png$/', (string) $record->fileName);
        self::assertSame('image/png', $record->mimeType);
        self::assertSame([37, 23], [$record->width, $record->height]);
        self::assertSame(\strlen($bytes), $record->weight);
        self::assertFalse($record->decorative);
        self::assertFalse($record->isVideo());
        self::assertSame('Holiday', $record->textsIn('fr_FR')->title);
        self::assertEquals($record, $this->library()->find($record->id));
    }

    public function testAVideoIsAVideoWithNoDimensions(): void
    {
        $record = $this->library()->store(MediaFiles::mp4('trip.mp4'), 'Trip', 'fr_FR');

        self::assertTrue($record->isVideo());
        self::assertSame('video/mp4', $record->mimeType);
        self::assertSame([null, null], [$record->width, $record->height]);
    }

    public function testTheTitleIsTheNameTheFileWasSubmittedUnderWhenNoneIsGiven(): void
    {
        $record = $this->library()->store(MediaFiles::raster('png', name: 'Holiday photo.png'), null, 'fr_FR');

        self::assertSame('Holiday photo.png', $record->textsIn('fr_FR')->title);
        self::assertSame(['fr_FR'], array_keys($record->texts));
        self::assertNull($record->textsIn('en_US')->title);
    }

    public function testATitleGivenIsTheOneKept(): void
    {
        $record = $this->library()->store(MediaFiles::raster('png', name: 'IMG_0001.png'), 'Beach', 'en_US');

        self::assertSame('Beach', $record->textsIn('en_US')->title);
        self::assertSame(['en_US'], array_keys($record->texts));
    }

    public function testDescribeWritesTheThreeTextsOfALocaleAndLeavesTheOthers(): void
    {
        $library = $this->library();
        $id = $library->store(MediaFiles::raster('png'), 'Beach', 'fr_FR')->id;

        $library->describe($id, 'en_US', new MediaTexts('Sea', 'Blue sea', 'Taken in July'));
        $library->describe($id, 'fr_FR', new MediaTexts('Plage', 'Mer bleue', 'Prise en juillet'));
        $record = $library->find($id);

        self::assertInstanceOf(MediaRecord::class, $record);
        self::assertEquals(new MediaTexts('Sea', 'Blue sea', 'Taken in July'), $record->textsIn('en_US'));
        self::assertEquals(new MediaTexts('Plage', 'Mer bleue', 'Prise en juillet'), $record->textsIn('fr_FR'));

        $library->describe($id, 'fr_FR', new MediaTexts('Plage 2', null, null));
        $record = $library->find($id);

        self::assertInstanceOf(MediaRecord::class, $record);
        self::assertEquals(new MediaTexts('Plage 2', null, null), $record->textsIn('fr_FR'));
        self::assertEquals(new MediaTexts('Sea', 'Blue sea', 'Taken in July'), $record->textsIn('en_US'));
    }

    public function testALanguageWithNothingWrittenIsAbsentFromTheRecord(): void
    {
        $library = $this->library();
        $id = $library->store(MediaFiles::raster('png'), 'Titre', 'fr_FR')->id;
        $library->describe($id, 'en_US', new MediaTexts('Title', null, null));

        $library->describe($id, 'fr_FR', new MediaTexts());

        $record = $library->find($id);
        self::assertInstanceOf(MediaRecord::class, $record);
        self::assertSame(['en_US'], array_keys($record->texts));
        self::assertEquals(new MediaTexts(), $record->textsIn('fr_FR'));
    }

    public function testDescribeLeavesTheFileAndTheOtherRecordsAlone(): void
    {
        $library = $this->library();
        $described = $library->store(MediaFiles::raster('png'), 'One', 'fr_FR');
        $other = $library->store(MediaFiles::raster('jpeg'), 'Two', 'fr_FR');

        $library->describe($described->id, 'fr_FR', new MediaTexts('Un', 'Alt', 'Legende'));
        $after = $library->find($described->id);

        self::assertInstanceOf(MediaRecord::class, $after);
        self::assertSame([$described->fileName, $described->width, $described->height, $described->weight, $described->mimeType, false], [$after->fileName, $after->width, $after->height, $after->weight, $after->mimeType, $after->decorative]);
        self::assertFileExists((string) $library->pathOf($after));
        self::assertEquals($other, $library->find($other->id));
    }

    public function testMarkDecorativeSetsAndClearsTheFlagAndKeepsTheTexts(): void
    {
        $library = $this->library();
        $id = $library->store(MediaFiles::raster('png'), 'Pattern', 'fr_FR')->id;
        $other = $library->store(MediaFiles::raster('jpeg'), 'Photo', 'fr_FR')->id;
        $library->describe($id, 'fr_FR', new MediaTexts('Pattern', 'Dots', 'A caption'));

        $library->markDecorative($id, true);
        $decorative = $library->find($id);
        $untouched = $library->find($other);

        self::assertInstanceOf(MediaRecord::class, $decorative);
        self::assertInstanceOf(MediaRecord::class, $untouched);
        self::assertTrue($decorative->decorative);
        self::assertFalse($untouched->decorative);
        self::assertEquals(new MediaTexts('Pattern', 'Dots', 'A caption'), $decorative->textsIn('fr_FR'));

        $library->markDecorative($id, false);

        self::assertFalse($library->find($id)?->decorative);
    }

    public function testARecordIsFoundByItsIdAndByItsStoredName(): void
    {
        $library = $this->library();
        $record = $library->store(MediaFiles::raster('png'), 'One', 'fr_FR');
        $other = $library->store(MediaFiles::raster('jpeg'), 'Two', 'fr_FR');

        self::assertEquals($record, $library->find($record->id));
        self::assertEquals($other, $library->findByFileName((string) $other->fileName));
        self::assertNull($library->find($other->id + 1000));
        self::assertNull($library->findByFileName('0123456789abcdef0123.png'));
    }

    public function testFindManyAnswersByIdInTheOrderAskedWithoutTheUnknown(): void
    {
        $library = $this->library();
        $a = $library->store(MediaFiles::raster('png'), 'A', 'fr_FR');
        $b = $library->store(MediaFiles::raster('png'), 'B', 'fr_FR');
        $c = $library->store(MediaFiles::raster('png'), 'C', 'fr_FR');
        $unknown = $c->id + 1000;

        $found = $library->findMany([$c->id, $unknown, $a->id, $b->id]);

        self::assertSame([$c->id, $a->id, $b->id], array_keys($found));
        self::assertEquals($c, $found[$c->id]);
        self::assertEquals($a, $found[$a->id]);
        self::assertSame([], $library->findMany([$unknown]));
        self::assertSame([], $library->findMany([]));
    }

    public function testTheStoredFileIsWherePathOfSaysAndHoldsTheBytes(): void
    {
        $bytes = MediaFiles::rasterBytes('png', 9, 7);
        $record = $this->library()->store(MediaFiles::upload($bytes, 'a.png'), 'A', 'fr_FR');
        $path = $this->library()->pathOf($record);

        self::assertNotNull($path);
        self::assertFileExists($path);
        self::assertSame($record->fileName, basename($path));
        self::assertSame($bytes, file_get_contents($path));
    }

    public function testReplacingKeepsTheIdTheTagsAndTheTitleAndReadsTheNewFile(): void
    {
        $library = $this->library();
        $tags = $this->tags();
        $before = $library->store(MediaFiles::raster('png', 10, 10, 'first.png'), 'Keep me', 'fr_FR');
        $tag = $tags->create(['fr_FR' => 'Logo']);
        $tags->link($before->id, $tag);
        $library->describe($before->id, 'fr_FR', new MediaTexts('Keep me', 'Alt kept', 'Caption kept'));
        $oldPath = $library->pathOf($before);
        $bytes = MediaFiles::rasterBytes('jpeg', 20, 5);

        $after = $library->replace($before->id, MediaFiles::upload($bytes, 'second.jpg'), 'fr_FR');

        self::assertSame($before->id, $after->id);
        self::assertNotSame($before->fileName, $after->fileName);
        self::assertMatchesRegularExpression('/^[0-9a-f]{20}\.jpg$/', (string) $after->fileName);
        self::assertSame(['image/jpeg', 20, 5, \strlen($bytes)], [$after->mimeType, $after->width, $after->height, $after->weight]);
        self::assertEquals(new MediaTexts('Keep me', 'Alt kept', 'Caption kept'), $after->textsIn('fr_FR'));
        self::assertEquals($after, $library->find($before->id));
        self::assertSame([$before->id => [$tag]], $tags->tagsOf([$before->id]));
        self::assertNotNull($oldPath);
        self::assertFileDoesNotExist($oldPath);
        self::assertFileExists((string) $library->pathOf($after));
        self::assertNull($library->findByFileName((string) $before->fileName));
    }

    public function testReplacingByAVideoAndBackReadsTheDimensionsAgain(): void
    {
        $library = $this->library();
        $id = $library->store(MediaFiles::raster('png', 12, 8), 'Clip', 'fr_FR')->id;

        $video = $library->replace($id, MediaFiles::mp4(), 'fr_FR');

        self::assertTrue($video->isVideo());
        self::assertSame([null, null], [$video->width, $video->height]);

        $image = $library->replace($id, MediaFiles::raster('png', 6, 4), 'fr_FR');

        self::assertFalse($image->isVideo());
        self::assertSame([6, 4], [$image->width, $image->height]);
    }

    public function testReplacingSetsTheTitleInTheLocaleOnlyWhenItHasNone(): void
    {
        $library = $this->library();
        $id = $library->store(MediaFiles::raster('png'), 'Titre', 'fr_FR')->id;

        $replaced = $library->replace($id, MediaFiles::raster('jpeg', name: 'Second name.jpg'), 'en_US');

        self::assertSame('Titre', $replaced->textsIn('fr_FR')->title);
        self::assertSame('Second name.jpg', $replaced->textsIn('en_US')->title);

        $again = $library->replace($id, MediaFiles::raster('png', name: 'Third name.png'), 'en_US');

        self::assertSame('Second name.jpg', $again->textsIn('en_US')->title);
        self::assertSame('Titre', $again->textsIn('fr_FR')->title);
    }

    public function testAChangeAskedOfAnUnknownRecordIsAnError(): void
    {
        $library = $this->library();
        $unknown = $library->store(MediaFiles::raster('png'), 'Gone', 'fr_FR')->id + 1000;
        $upload = MediaFiles::raster('png');

        foreach ([
            'replace' => static fn () => $library->replace($unknown, $upload, 'fr_FR'),
            'describe' => static fn () => $library->describe($unknown, 'fr_FR', new MediaTexts('T', 'A', 'C')),
            'markDecorative' => static fn () => $library->markDecorative($unknown, true),
        ] as $change => $attempt) {
            try {
                $attempt();
                self::fail($change.' of an unknown record did not fail.');
            } catch (MediaNotFoundException $exception) {
                self::assertSame($unknown, $exception->id, $change);
            }
        }

        self::assertFileExists($upload->getPathname(), 'The file of a refused replacement stays where it was.');
    }

    public function testDeletingRemovesTheFileTheRecordAndTheTagLinks(): void
    {
        $library = $this->library();
        $tags = $this->tags();
        $record = $library->store(MediaFiles::raster('png'), 'Doomed', 'fr_FR');
        $kept = $library->store(MediaFiles::raster('png'), 'Kept', 'fr_FR');
        $tag = $tags->create(['fr_FR' => 'Both']);
        $tags->link($record->id, $tag);
        $tags->link($kept->id, $tag);
        $path = (string) $library->pathOf($record);

        self::assertTrue($library->delete($record->id));

        self::assertFileDoesNotExist($path);
        self::assertNull($library->find($record->id));
        self::assertNull($library->findByFileName((string) $record->fileName));
        self::assertSame([], $tags->tagsOf([$record->id]));
        self::assertSame([$kept->id], $tags->recordsTagged($tag));
        self::assertEquals($kept, $library->find($kept->id));
        self::assertFileExists((string) $library->pathOf($kept));
    }

    public function testDeletingAnUnknownRecordAnswersFalse(): void
    {
        $library = $this->library();
        $record = $library->store(MediaFiles::raster('png'), 'Once', 'fr_FR');

        self::assertFalse($library->delete($record->id + 1000));
        self::assertTrue($library->delete($record->id));
        self::assertFalse($library->delete($record->id));
    }

    public function testDeletingDoesNotCareWhetherTheRecordIsInUse(): void
    {
        $library = $this->library();
        $record = $library->store(MediaFiles::raster('png'), 'Shown', 'fr_FR');
        $this->inUse($record->id);

        self::assertTrue($library->delete($record->id));
        self::assertNull($library->find($record->id));
        self::assertFileDoesNotExist((string) $library->pathOf($record));
    }

    public function testMatchingNarrowsByKindAndByDecorativeFlag(): void
    {
        [$photo, $pattern, $clip] = $this->mediaToNarrow();
        $all = [$photo, $pattern, $clip];
        $library = $this->library();

        self::assertSame($all, $library->matching($all, new MediaCriteria()));
        self::assertSame([$clip], $library->matching($all, new MediaCriteria(video: true)));
        self::assertSame([$photo, $pattern], $library->matching($all, new MediaCriteria(video: false)));
        self::assertSame([$pattern], $library->matching($all, new MediaCriteria(decorative: true)));
        self::assertSame([$photo, $clip], $library->matching($all, new MediaCriteria(decorative: false)));
    }

    public function testMatchingFindsATextInATitleAnAlternativeTextOrACaptionWhateverTheCase(): void
    {
        [$photo, $pattern, $clip] = $this->mediaToNarrow();
        $all = [$photo, $pattern, $clip];
        $library = $this->library();

        self::assertSame([$photo, $clip], $library->matching($all, new MediaCriteria(text: 'beach')), 'a title');
        self::assertSame([$photo, $clip], $library->matching($all, new MediaCriteria(text: 'BEACH')), 'the case is not looked at');
        self::assertSame([$photo], $library->matching($all, new MediaCriteria(text: 'orange sky')), 'an alternative text');
        self::assertSame([$photo], $library->matching($all, new MediaCriteria(text: 'JULY')), 'a caption');
        self::assertSame([$pattern], $library->matching($all, new MediaCriteria(text: 'blue sea')), 'a text in another language');
        self::assertSame([], $library->matching($all, new MediaCriteria(text: 'nothing like it')));
    }

    public function testMatchingReadsAWildcardAsTheCharacterItIs(): void
    {
        [$photo, $pattern, $clip] = $this->mediaToNarrow();
        $library = $this->library();
        $sale = $library->store(MediaFiles::raster('png'), 'Sale 100% off', 'fr_FR')->id;
        $all = [$photo, $pattern, $clip, $sale];

        self::assertSame([$sale], $library->matching($all, new MediaCriteria(text: '%')));
        self::assertSame([$sale], $library->matching($all, new MediaCriteria(text: '100%')));
        self::assertSame([], $library->matching($all, new MediaCriteria(text: '_')));
        self::assertSame([], $library->matching($all, new MediaCriteria(text: 'b_ach')));
    }

    public function testMatchingDoesNotLookIntoTheTitlesOfTags(): void
    {
        [$photo, $pattern, $clip] = $this->mediaToNarrow();
        $tags = $this->tags();
        $tags->link($pattern, $tags->create(['fr_FR' => 'Summerwear']));

        self::assertSame([], $this->library()->matching([$photo, $pattern, $clip], new MediaCriteria(text: 'summerwear')));
    }

    public function testMatchingFindsTheImagesThatSayNothingInALocale(): void
    {
        [$photo, $pattern, $clip] = $this->mediaToNarrow();
        $library = $this->library();
        $blank = $library->store(MediaFiles::raster('png'), 'Blank alt', 'fr_FR')->id;
        $library->describe($blank, 'fr_FR', new MediaTexts('Blank alt', '   ', null));
        $english = $library->store(MediaFiles::raster('png'), 'English alt only', 'fr_FR')->id;
        $library->describe($english, 'en_US', new MediaTexts(null, 'Only in English', null));
        $all = [$photo, $pattern, $clip, $blank, $english];

        // The photo is described in French, the pattern is decorative, the clip is a video.
        self::assertSame([$blank, $english], $library->matching($all, new MediaCriteria(undescribedIn: 'fr_FR')));
        self::assertSame([$photo, $blank], $library->matching($all, new MediaCriteria(undescribedIn: 'en_US')));
        self::assertSame([$english], $library->matching($all, new MediaCriteria(undescribedIn: 'fr_FR', text: 'English')));
    }

    public function testMatchingHoldsTheCriteriaTogether(): void
    {
        [$photo, $pattern, $clip] = $this->mediaToNarrow();
        $all = [$photo, $pattern, $clip];
        $library = $this->library();

        self::assertSame([$photo], $library->matching($all, new MediaCriteria(video: false, text: 'beach')));
        self::assertSame([$clip], $library->matching($all, new MediaCriteria(video: true, text: 'beach')));
        self::assertSame([$clip], $library->matching($all, new MediaCriteria(decorative: false, text: 'clip')));
        self::assertSame([], $library->matching($all, new MediaCriteria(decorative: true, text: 'beach')));
        self::assertSame([$photo], $library->matching($all, new MediaCriteria(video: false, decorative: false, text: 'sunset')));
    }

    public function testMatchingKeepsTheOrderGivenAndLeavesOutWhatIsNotInTheLibraryOrNotAsked(): void
    {
        [$photo, $pattern, $clip] = $this->mediaToNarrow();
        $library = $this->library();

        self::assertSame([$clip, $photo], $library->matching([$clip, $clip + 1000, $photo], new MediaCriteria(text: 'beach')));
        self::assertSame([$photo], $library->matching([$photo, $pattern], new MediaCriteria(text: 'beach')));
        self::assertSame([], $library->matching([], new MediaCriteria()));
        self::assertSame([], $library->matching([$clip + 1000], new MediaCriteria()));
    }

    public function testOrderedByNewestAndByOldest(): void
    {
        $ids = $this->aShelf();
        $library = $this->library();

        self::assertSame(array_reverse($ids), $library->ordered($ids, MediaOrder::Newest, 'fr_FR', 'en_US', 0, 100));
        self::assertSame($ids, $library->ordered(array_reverse($ids), MediaOrder::Oldest, 'fr_FR', 'en_US', 0, 100));
    }

    public function testOrderedByWeightTheHeaviestFirstThenTheNewest(): void
    {
        $library = $this->library();
        $small = $library->store(MediaFiles::raster('png', 8, 8, noise: true), 'Small', 'fr_FR');
        $large = $library->store(MediaFiles::raster('png', 60, 60, noise: true), 'Large', 'fr_FR');
        $medium = $library->store(MediaFiles::raster('png', 30, 30, noise: true), 'Medium', 'fr_FR');
        $bytes = MediaFiles::rasterBytes('png', 20, 20, true);
        $twinOne = $library->store(MediaFiles::upload($bytes, 'one.png'), 'Twin one', 'fr_FR');
        $twinTwo = $library->store(MediaFiles::upload($bytes, 'two.png'), 'Twin two', 'fr_FR');

        self::assertGreaterThan($small->weight, $twinOne->weight);
        self::assertGreaterThan($twinOne->weight, $medium->weight);
        self::assertGreaterThan($medium->weight, $large->weight);
        self::assertSame($twinOne->weight, $twinTwo->weight);

        $ids = [$small->id, $large->id, $medium->id, $twinOne->id, $twinTwo->id];

        self::assertSame(
            [$large->id, $medium->id, $twinTwo->id, $twinOne->id, $small->id],
            $library->ordered($ids, MediaOrder::Weight, 'fr_FR', 'en_US', 0, 100),
        );
    }

    public function testOrderedByTitleInTheLocaleThenInTheFallbackThenByFileNameThenById(): void
    {
        $library = $this->library();
        $store = static fn (string $title, string $locale) => $library->store(MediaFiles::raster('png'), $title, $locale)->id;

        $two = $store('k-two', 'fr_FR');
        $one = $store('h-one', 'fr_FR');
        $three = $store('m-three', 'en_US');
        $blankInFrench = $store('l-blank', 'fr_FR');
        $library->describe($blankInFrench, 'fr_FR', new MediaTexts('   ', null, null));
        $library->describe($blankInFrench, 'en_US', new MediaTexts('j-four', null, null));
        $untitled = $store('x', 'fr_FR');
        $library->describe($untitled, 'fr_FR', new MediaTexts());
        $twinOfOne = $store('h-one', 'fr_FR');
        $localeBeatsFallback = $store('p-last', 'fr_FR');
        $library->describe($localeBeatsFallback, 'en_US', new MediaTexts('a-first', null, null));
        $beforeAnyName = $store('!first', 'fr_FR');

        // The title of the untitled one is its stored name: it opens with a digit or a letter up to f,
        // after a title that opens with a mark and before the titles of the others.
        $ids = [$two, $one, $three, $blankInFrench, $untitled, $twinOfOne, $localeBeatsFallback, $beforeAnyName];

        self::assertSame(
            [$beforeAnyName, $untitled, $one, $twinOfOne, $blankInFrench, $two, $three, $localeBeatsFallback],
            $library->ordered($ids, MediaOrder::Title, 'fr_FR', 'en_US', 0, 100),
        );
    }

    public function testOrderedKeepsOnlyTheIdsAskedAndCutsAPage(): void
    {
        $ids = $this->aShelf();
        $library = $this->library();

        self::assertSame([$ids[2], $ids[3], $ids[4]], $library->ordered($ids, MediaOrder::Oldest, 'fr_FR', 'en_US', 2, 3));
        self::assertSame([$ids[4], $ids[5]], $library->ordered($ids, MediaOrder::Oldest, 'fr_FR', 'en_US', 4, 10));
        self::assertSame([], $library->ordered($ids, MediaOrder::Oldest, 'fr_FR', 'en_US', 6, 10));
        self::assertSame([], $library->ordered($ids, MediaOrder::Oldest, 'fr_FR', 'en_US', 0, 0));
        self::assertSame([$ids[1], $ids[3]], $library->ordered([$ids[3], $ids[1], $ids[5] + 1000], MediaOrder::Oldest, 'fr_FR', 'en_US', 0, 10));
        self::assertSame([], $library->ordered([], MediaOrder::Newest, 'fr_FR', 'en_US', 0, 10));
    }

    /**
     * A photo (titled in French, with an alternative text and a caption), a
     * decorative pattern (in English, apart from its title) and a video.
     *
     * @return array{int, int, int}
     */
    private function mediaToNarrow(): array
    {
        $library = $this->library();

        $photo = $library->store(MediaFiles::raster('png'), 'Sunset beach', 'fr_FR')->id;
        $library->describe($photo, 'fr_FR', new MediaTexts('Sunset beach', 'An orange sky over the sea', 'Taken in July'));

        $pattern = $library->store(MediaFiles::raster('jpeg'), 'Pattern', 'fr_FR')->id;
        $library->describe($pattern, 'en_US', new MediaTexts(null, 'Blue sea waves', null));
        $library->markDecorative($pattern, true);

        $clip = $library->store(MediaFiles::mp4(), 'Clip on the beach', 'fr_FR')->id;

        return [$photo, $pattern, $clip];
    }

    /**
     * @return list<int> six images, oldest first
     */
    private function aShelf(): array
    {
        $ids = [];

        foreach (range(1, 6) as $number) {
            $ids[] = $this->library()->store(MediaFiles::raster('png'), 'Image '.$number, 'fr_FR')->id;
        }

        return $ids;
    }
}

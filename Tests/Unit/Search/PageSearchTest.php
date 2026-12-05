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

namespace OpenStudio\CmsBundle\Tests\Unit\Search;

use OpenStudio\CmsBundle\Page\Storage\PageSearchHit;
use OpenStudio\CmsBundle\Page\Storage\PageSearchHits;
use OpenStudio\CmsBundle\Search\PageSearch;
use OpenStudio\CmsBundle\Search\SearchTerms;
use PHPUnit\Framework\TestCase;
use OpenStudio\CmsBundle\Tests\Support\ReadOnlyPageSearchRows;

/**
 * What the service asks of the storage and what it makes of the answer: the expression of the words, the language, the
 * slice of the page asked for, the instant, and a result per answer with an excerpt around the words.
 */
final class PageSearchTest extends TestCase
{
    public function testItAsksTheExpressionTheLanguageTheSliceAndTheInstant(): void
    {
        $rows = new class extends ReadOnlyPageSearchRows {
            /** @var list<array{string, string, \DateTimeInterface, int, int}> */
            public array $asked = [];

            public function search(string $expression, string $locale, \DateTimeInterface $now, int $limit, int $offset): PageSearchHits
            {
                $this->asked[] = [$expression, $locale, $now, $limit, $offset];

                return new PageSearchHits(0, []);
            }
        };
        $before = new \DateTimeImmutable();

        (new PageSearch($rows))->find(SearchTerms::fromInput('reliure ancienne'), 'fr_FR', 3, 7);
        (new PageSearch($rows))->find(SearchTerms::fromInput('reliure'), 'en_US');

        self::assertCount(2, $rows->asked);
        self::assertSame(['+reliure +ancienne*', 'fr_FR', 7, 14], [$rows->asked[0][0], $rows->asked[0][1], $rows->asked[0][3], $rows->asked[0][4]]);
        self::assertSame(['+reliure*', 'en_US', 10, 0], [$rows->asked[1][0], $rows->asked[1][1], $rows->asked[1][3], $rows->asked[1][4]]);
        self::assertGreaterThanOrEqual($before, $rows->asked[0][2]);
        self::assertLessThanOrEqual(new \DateTimeImmutable(), $rows->asked[0][2]);
    }

    public function testItAsksNothingForWordsTooShortToBeSearched(): void
    {
        $rows = new class extends ReadOnlyPageSearchRows {
            public int $calls = 0;

            public function search(string $expression, string $locale, \DateTimeInterface $now, int $limit, int $offset): PageSearchHits
            {
                ++$this->calls;

                return new PageSearchHits(0, []);
            }
        };

        $answer = (new PageSearch($rows))->find(SearchTerms::fromInput('a b'), 'fr_FR');

        self::assertSame(['results' => [], 'total' => 0], $answer);
        self::assertSame(0, $rows->calls);
    }

    public function testEachAnswerBecomesAResultWithItsExcerptAndTheTotalIsTheOneOfTheStorage(): void
    {
        $rows = new class extends ReadOnlyPageSearchRows {
            public function search(string $expression, string $locale, \DateTimeInterface $now, int $limit, int $offset): PageSearchHits
            {
                return new PageSearchHits(12, [
                    new PageSearchHit(4, 'Atelier', 'Nous restaurons les ouvrages anciens.'),
                    new PageSearchHit(9, '', 'Autre texte restaurons encore.'),
                ]);
            }
        };

        $answer = (new PageSearch($rows))->find(SearchTerms::fromInput('restaurons'), 'fr_FR');

        self::assertSame(12, $answer['total']);
        self::assertCount(2, $answer['results']);
        self::assertSame([4, 'Atelier'], [$answer['results'][0]->pageId, $answer['results'][0]->title]);
        self::assertStringContainsString('restaurons', $answer['results'][0]->excerpt);
        self::assertSame([9, ''], [$answer['results'][1]->pageId, $answer['results'][1]->title]);
    }
}

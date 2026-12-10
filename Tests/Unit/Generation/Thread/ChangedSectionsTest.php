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

namespace OpenStudio\CmsBundle\Tests\Unit\Generation\Thread;

use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Content\Section;
use OpenStudio\CmsBundle\Content\SectionAppearance;
use OpenStudio\CmsBundle\Generation\Thread\ChangedSections;
use PHPUnit\Framework\TestCase;

/**
 * The sections a turn changed, worked out from the draft it was given and the one it wrote (ADR 23).
 */
final class ChangedSectionsTest extends TestCase
{
    public function testABriefChangedEverySectionItWrote(): void
    {
        self::assertSame(['hero', 'faq'], ChangedSections::between(null, new Document([self::text('hero', 'Bonjour'), self::text('faq', 'Questions')])));
    }

    public function testASectionNewOrRewrittenIsChangedInTheOrderOfTheDraftWrittenAndOneGoneComesLast(): void
    {
        $before = new Document([self::text('gone', 'Ancien'), self::text('hero', 'Bonjour'), self::text('faq', 'Questions')]);
        $after = new Document([self::text('hero', 'Bonjour'), self::text('offer', 'Nouveau'), self::text('faq', 'Réponses')]);

        self::assertSame(['offer', 'faq', 'gone'], ChangedSections::between($before, $after));
    }

    public function testASectionMovedOrWrittenWithItsKeysInAnotherOrderIsNotChanged(): void
    {
        $before = new Document([self::text('hero', 'Bonjour'), new Section('card', 'cms:card', ['title' => 'Un', 'items' => [['a' => 1, 'b' => 2]]])]);
        $after = new Document([new Section('card', 'cms:card', ['items' => [['b' => 2, 'a' => 1]], 'title' => 'Un']), self::text('hero', 'Bonjour')]);

        self::assertSame([], ChangedSections::between($before, $after));
    }

    public function testTheOrderOfAListIsWhatItSays(): void
    {
        $before = new Document([new Section('card', 'cms:card', ['items' => ['un', 'deux']])]);
        $after = new Document([new Section('card', 'cms:card', ['items' => ['deux', 'un']])]);

        self::assertSame(['card'], ChangedSections::between($before, $after));
    }

    public function testASectionThatOnlyLooksAnotherWayOrTakesAnotherComponentIsChanged(): void
    {
        $before = new Document([self::text('hero', 'Bonjour'), self::text('faq', 'Questions')]);
        $after = new Document([self::text('hero', 'Bonjour')->withAppearance(new SectionAppearance('#112233')), new Section('faq', 'cms:heading', ['html' => '<p>Questions</p>'])]);

        self::assertSame(['hero', 'faq'], ChangedSections::between($before, $after));
    }

    public function testTheLedgerKeepsAListOrNothing(): void
    {
        self::assertNull(ChangedSections::json([]));
        self::assertSame('["hero","café"]', ChangedSections::json(['hero', 'café']));
    }

    private static function text(string $id, string $text): Section
    {
        return new Section($id, 'cms:richtext', ['html' => '<p>'.$text.'</p>']);
    }
}

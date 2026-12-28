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

namespace OpenStudio\CmsBundle\Tests\Unit\Generation;

use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Content\Section;
use OpenStudio\CmsBundle\Generation\EmptyRichText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class EmptyRichTextTest extends TestCase
{
    /** @param array<string, mixed> $props */
    #[DataProvider('propsWithoutText')]
    public function testASectionWithoutTextIsAProblem(array $props): void
    {
        self::assertSame(
            ['Section 2 ("content"): "html" holds no text. Write the text of the section in its `html` prop, or leave the section out.'],
            EmptyRichText::problems(new Document([self::text('intro', '<p>Bonjour.</p>'), new Section('content', 'cms:richtext', $props)]), null, true),
        );
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function propsWithoutText(): iterable
    {
        yield 'the prop is missing' => [[]];
        yield 'the prop is empty' => [['html' => '']];
        yield 'empty paragraphs' => [['html' => "<p>&nbsp;</p>\n<p><br></p>"]];
    }

    #[DataProvider('sectionsThatShowSomething')]
    public function testASectionThatShowsSomethingIsNot(Section $section): void
    {
        self::assertSame([], EmptyRichText::problems(new Document([$section]), null, true));
    }

    /** @return iterable<string, array{Section}> */
    public static function sectionsThatShowSomething(): iterable
    {
        yield 'a text' => [self::text('content', '<p>0</p>')];
        yield 'a picture alone' => [self::text('content', '<p><img src="/a.webp" alt=""></p>')];
        yield 'another component' => [new Section('content', 'Layouts:MediaText:Base', ['html' => ''])];
    }

    public function testASectionAlreadyEmptyBeforeTheRequestIsLeftAsItIs(): void
    {
        $empty = new Document([self::text('content', '')]);

        self::assertSame([], EmptyRichText::problems($empty, $empty, true));
    }

    public function testATextTheAnswerLosesIsAProblemThatDoesNotOfferToLeaveTheSectionOut(): void
    {
        self::assertSame(
            ['Section 1 ("content"): "html" holds no text. Write the text of the section in its `html` prop.'],
            EmptyRichText::problems(new Document([self::text('content', '')]), new Document([self::text('content', '<p>Bonjour.</p>')]), false),
        );
    }

    private static function text(string $id, string $html): Section
    {
        return new Section($id, 'cms:richtext', ['html' => $html]);
    }
}

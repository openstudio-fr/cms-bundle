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

use OpenStudio\CmsBundle\Media\Library\CleanedSvg;
use OpenStudio\CmsBundle\Media\Library\SvgChange;
use OpenStudio\CmsBundle\Media\Library\SvgChangeKind;
use OpenStudio\CmsBundle\Media\Library\SvgCleaner;
use OpenStudio\CmsBundle\Media\Library\UnreadableSvgException;
use OpenStudio\CmsBundle\Media\Library\UnreadableSvgReason;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The contract of the cleaning of a drawing, written once and run with each
 * adapter: a test case of the adapter gives its cleaner.
 */
trait SvgCleanerContract
{
    /** The cleaner of the host. */
    abstract protected function cleaner(): SvgCleaner;

    /**
     * @return array<string, array{string, UnreadableSvgReason}>
     */
    public static function refusedDocuments(): array
    {
        $svg = self::namespaceDeclaration();

        return [
            'an internal DOCTYPE subset' => [
                '<!DOCTYPE svg [<!ATTLIST svg version CDATA "1.1">]><svg '.$svg.' viewBox="0 0 10 10"/>',
                UnreadableSvgReason::Doctype,
            ],
            'an ENTITY declaration' => [
                '<!DOCTYPE svg [<!ENTITY name "value">]><svg '.$svg.' viewBox="0 0 10 10"/>',
                UnreadableSvgReason::Entity,
            ],
            'bytes that are not UTF-8' => [
                '<svg '.$svg.' viewBox="0 0 10 10"><text>'."\xE9".'</text></svg>',
                UnreadableSvgReason::NotUtf8,
            ],
            'another encoding declared' => [
                '<?xml version="1.0" encoding="ISO-8859-1"?><svg '.$svg.' viewBox="0 0 10 10"/>',
                UnreadableSvgReason::NotUtf8,
            ],
            'an element never closed' => [
                '<svg '.$svg.' viewBox="0 0 10 10"><rect></svg>',
                UnreadableSvgReason::MalformedXml,
            ],
            'nothing at all' => [
                '',
                UnreadableSvgReason::MalformedXml,
            ],
            'text that is not XML' => [
                'not a drawing',
                UnreadableSvgReason::MalformedXml,
            ],
            'a root that is not svg' => [
                '<html '.$svg.'/>',
                UnreadableSvgReason::NotSvgRoot,
            ],
            'an svg root of another namespace' => [
                '<svg xmlns="http://example.com/other" viewBox="0 0 10 10"/>',
                UnreadableSvgReason::NotSvgRoot,
            ],
            'more than 5 MB' => [
                '<svg '.$svg.' viewBox="0 0 10 10"><!--'.str_repeat('a', 5 * 1024 * 1024 - 80).'--></svg>',
                UnreadableSvgReason::TooLarge,
            ],
            'more than 50 000 elements' => [
                '<svg '.$svg.' viewBox="0 0 10 10">'.str_repeat('<g/>', 50000).'</svg>',
                UnreadableSvgReason::TooLarge,
            ],
            'no dimension at all' => [
                '<svg '.$svg.'><rect/></svg>',
                UnreadableSvgReason::NoDimensions,
            ],
            'percentages alone' => [
                '<svg '.$svg.' width="100%" height="100%"/>',
                UnreadableSvgReason::NoDimensions,
            ],
            'a width with no height' => [
                '<svg '.$svg.' width="20"/>',
                UnreadableSvgReason::NoDimensions,
            ],
            'a null width' => [
                '<svg '.$svg.' width="0" height="10"/>',
                UnreadableSvgReason::NoDimensions,
            ],
        ];
    }

    #[DataProvider('refusedDocuments')]
    public function testADocumentThatCannotBeKeptIsRefusedWithItsReason(string $document, UnreadableSvgReason $reason): void
    {
        try {
            $this->cleaner()->clean($document);
        } catch (UnreadableSvgException $exception) {
            self::assertSame($reason, $exception->reason);

            return;
        }

        self::fail('The document was accepted.');
    }

    public function testADocumentOfExactlyFiveMegabytesIsNotRefusedForItsSize(): void
    {
        $prefix = '<svg '.self::namespaceDeclaration().' viewBox="0 0 10 10"><!--';
        $suffix = '--></svg>';
        $document = $prefix.str_repeat('a', 5 * 1024 * 1024 - \strlen($prefix) - \strlen($suffix)).$suffix;

        self::assertSame(5 * 1024 * 1024, \strlen($document));
        self::assertSame(10.0, $this->cleaner()->clean($document)->width);
    }

    public function testAnElementOutsideTheAllowedListIsRemovedAndReported(): void
    {
        $cleaned = $this->cleaner()->clean($this->drawing('<script>alert(1)</script><rect/>'));

        self::assertSame([[SvgChangeKind::RemovedElement, 'script']], self::changes($cleaned));
        self::assertStringNotContainsString('script', $cleaned->content);
        self::assertStringNotContainsString('alert', $cleaned->content);
        self::assertStringContainsString('<rect', $cleaned->content);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function animationElements(): array
    {
        return [
            'animate' => ['animate'],
            'animateColor' => ['animateColor'],
            'animateMotion' => ['animateMotion'],
            'animateTransform' => ['animateTransform'],
            'discard' => ['discard'],
            'mpath' => ['mpath'],
            'set' => ['set'],
        ];
    }

    #[DataProvider('animationElements')]
    public function testAnAnimationElementIsRemovedAndReported(string $element): void
    {
        $cleaned = $this->cleaner()->clean($this->drawing('<rect><'.$element.' attributeName="x"/></rect>'));

        self::assertSame([[SvgChangeKind::RemovedElement, $element]], self::changes($cleaned));
        self::assertStringNotContainsString($element, $cleaned->content);
        self::assertStringContainsString('<rect', $cleaned->content);
    }

    public function testAnAttributeOutsideTheAllowedListIsRemovedAndReported(): void
    {
        $cleaned = $this->cleaner()->clean($this->drawing('<rect onload="steal()" x="1"/>'));

        self::assertSame([[SvgChangeKind::RemovedAttribute, 'onload']], self::changes($cleaned));
        self::assertStringNotContainsString('onload', $cleaned->content);
        self::assertStringContainsString('x="1"', $cleaned->content);
    }

    public function testARemoteReferenceInHrefIsRemovedAndReported(): void
    {
        $cleaned = $this->cleaner()->clean($this->drawing('<a href="https://example.com/page"><rect/></a>'));

        self::assertSame([[SvgChangeKind::ExternalReference, 'a']], self::changes($cleaned));
        self::assertStringNotContainsString('example.com', $cleaned->content);
        self::assertStringContainsString('<rect', $cleaned->content);
    }

    public function testARemoteReferenceInXlinkHrefIsRemovedAndReported(): void
    {
        $cleaned = $this->cleaner()->clean($this->drawing('<use xlink:href="https://example.com/sprite.svg#icon"/>'));

        self::assertSame([[SvgChangeKind::ExternalReference, 'use']], self::changes($cleaned));
        self::assertStringNotContainsString('example.com', $cleaned->content);
        self::assertStringContainsString('<use', $cleaned->content);
    }

    public function testAReferenceInsideTheDocumentIsKept(): void
    {
        $document = $this->drawing('<defs><rect id="a"/></defs><use xlink:href="#a"/><use href="#a"/>');
        $cleaned = $this->cleaner()->clean($document);

        self::assertSame([], $cleaned->changes);
        self::assertSame($document, $cleaned->content);
    }

    public function testACommentIsRemovedAndReported(): void
    {
        $cleaned = $this->cleaner()->clean($this->drawing('<!-- signed --><rect/>'));

        self::assertSame([[SvgChangeKind::RemovedComment, '!--']], self::changes($cleaned));
        self::assertStringNotContainsString('<!--', $cleaned->content);
        self::assertStringNotContainsString('signed', $cleaned->content);
    }

    public function testSeveralCommentsAreReportedOnce(): void
    {
        $cleaned = $this->cleaner()->clean($this->drawing('<!-- one --><rect/><!-- two -->'));

        self::assertSame([[SvgChangeKind::RemovedComment, '!--']], self::changes($cleaned));
    }

    public function testAProcessingInstructionIsRemovedAndReported(): void
    {
        $cleaned = $this->cleaner()->clean($this->drawing('<?php echo 1; ?><rect/>'));

        self::assertSame([[SvgChangeKind::RemovedElement, '?php']], self::changes($cleaned));
        self::assertStringNotContainsString('<?php', $cleaned->content);
        self::assertStringContainsString('<rect', $cleaned->content);
    }

    public function testTheChildElementsOfTitleAndDescAreRemovedAndReportedWhereTheTextStays(): void
    {
        $cleaned = $this->cleaner()->clean($this->drawing('<title>Name<b>bold</b></title><desc>Text<i/></desc>'));

        self::assertSame(
            [[SvgChangeKind::RemovedElement, 'b'], [SvgChangeKind::RemovedElement, 'i']],
            self::changes($cleaned),
        );
        self::assertStringNotContainsString('<b', $cleaned->content);
        self::assertStringNotContainsString('<i', $cleaned->content);
        self::assertStringContainsString('<title>Name</title>', $cleaned->content);
        self::assertStringContainsString('<desc>Text</desc>', $cleaned->content);
    }

    public function testTheSvgNamespaceIsAddedWhenMissingAndReported(): void
    {
        $cleaned = $this->cleaner()->clean('<svg viewBox="0 0 10 10"><rect/></svg>');

        self::assertSame([[SvgChangeKind::AddedNamespace, 'http://www.w3.org/2000/svg']], self::changes($cleaned));
        self::assertStringContainsString('xmlns="http://www.w3.org/2000/svg"', $cleaned->content);
        self::assertStringContainsString('<rect', $cleaned->content);
    }

    public function testAViewBoxIsComputedFromAnAbsoluteWidthAndHeightAndReported(): void
    {
        $cleaned = $this->cleaner()->clean('<svg '.self::namespaceDeclaration().' width="20" height="10"><rect/></svg>');

        self::assertSame([[SvgChangeKind::AddedViewBox, '0 0 20 10']], self::changes($cleaned));
        self::assertStringContainsString('viewBox="0 0 20 10"', $cleaned->content);
        self::assertStringContainsString('width="20"', $cleaned->content);
    }

    public function testTheChangesAreListedInTheOrderOfTheDocumentEachWithItsSubject(): void
    {
        $cleaned = $this->cleaner()->clean(
            '<svg '.self::namespaceDeclaration().' viewBox="0 0 10 10" onload="a()"><script/><rect onclick="b()"/><g><set/><a href="https://example.com/"/></g><?pi x?></svg>',
        );

        self::assertSame(
            [
                [SvgChangeKind::RemovedAttribute, 'onload'],
                [SvgChangeKind::RemovedElement, 'script'],
                [SvgChangeKind::RemovedAttribute, 'onclick'],
                [SvgChangeKind::RemovedElement, 'set'],
                [SvgChangeKind::ExternalReference, 'a'],
                [SvgChangeKind::RemovedElement, '?pi'],
            ],
            self::changes($cleaned),
        );
    }

    public function testTheCommentsComeFirstThenTheNamespaceThenTheOrderOfTheDocumentAndTheViewBoxLast(): void
    {
        $cleaned = $this->cleaner()->clean(
            '<svg width="20" height="10" onload="a()"><script/><rect onclick="b()"/><?pi x?><a href="https://example.com/"/><!-- late --></svg>',
        );

        self::assertSame(
            [
                [SvgChangeKind::RemovedComment, '!--'],
                [SvgChangeKind::AddedNamespace, 'http://www.w3.org/2000/svg'],
                [SvgChangeKind::RemovedAttribute, 'onload'],
                [SvgChangeKind::RemovedElement, 'script'],
                [SvgChangeKind::RemovedAttribute, 'onclick'],
                [SvgChangeKind::RemovedElement, '?pi'],
                [SvgChangeKind::ExternalReference, 'a'],
                [SvgChangeKind::AddedViewBox, '0 0 20 10'],
            ],
            self::changes($cleaned),
        );
    }

    /**
     * @return array<string, array{string, string}> the markup of the drawing, what the page must no longer hold
     */
    public static function remoteStyles(): array
    {
        return [
            'a style attribute with a remote url' => ['<rect style="fill:url(https://example.com/a.svg#p)"/>', 'example.com'],
            'a fill with a remote url' => ['<rect fill="url(https://example.com/a.svg#p)"/>', 'example.com'],
            'a filter with a url without scheme' => ['<rect filter="url(//example.com/f.svg#f)"/>', 'example.com'],
            'a style element with a remote url' => ['<style>rect{fill:url(https://example.com/p.png)}</style><rect/>', 'example.com'],
            'a style element with an import' => ['<style>@import "https://example.com/x.css";</style><rect/>', 'example.com'],
            'a style attribute with a CSS escape' => ['<rect style="background:u\72l(https://example.com/x.png)"/>', 'example.com'],
            'a style attribute with an image set' => ['<rect style="background:image-set(&quot;https://example.com/x.png&quot; 1x)"/>', 'example.com'],
            'a style attribute with a prefixed image set' => ['<rect style="background:-WEBKIT-IMAGE-SET(&quot;x.png&quot; 1x)"/>', 'x.png'],
            'an attribute outside the presentation ones' => ['<rect color-profile="url(https://example.com/p.icc)"/>', 'example.com'],
            'an upper-case url' => ['<rect style="fill:URL(https://example.com/a)"/>', 'example.com'],
            'a remote url that mentions an embedded image' => ['<rect style="fill:url(https://example.com/data:image/png;base64,AA)"/>', 'example.com'],
            'an embedded image that is not base64' => ['<rect style="fill:url(data:image/png,AA)"/>', 'image/png'],
            'a style element with a remote attribute' => ['<style fill="url(https://example.com/a)">rect{fill:red}</style><rect/>', 'example.com'],
            'a url that is not closed' => ['<rect style="fill:url(https://example.com/a"/>', 'example.com'],
        ];
    }

    #[DataProvider('remoteStyles')]
    public function testARemoteReferenceInAStyleIsRemovedAndReported(string $markup, string $gone): void
    {
        $cleaned = $this->cleaner()->clean($this->drawing('<g>'.$markup.'<circle/></g>'));

        self::assertCount(1, $cleaned->changes);
        self::assertSame(SvgChangeKind::ExternalReference, $cleaned->changes[0]->kind);
        self::assertSame(str_starts_with($markup, '<style') ? 'style' : 'rect', $cleaned->changes[0]->subject);
        self::assertStringNotContainsString($gone, $cleaned->content);
        self::assertStringContainsString('<circle', $cleaned->content);
        self::assertSame(10.0, $cleaned->width);
        self::assertSame(10.0, $cleaned->height);
    }

    public function testARemoteStyleAttributeIsRemovedAloneAndItsSiblingsStay(): void
    {
        $cleaned = $this->cleaner()->clean($this->drawing('<rect x="1" style="fill:url(https://example.com/a.svg#p)" y="2"/>'));

        self::assertStringContainsString('<rect x="1" y="2"/>', $cleaned->content);
    }

    public function testARemoteStyleElementIsRemovedAsAWholeAndTheNextOneStays(): void
    {
        $cleaned = $this->cleaner()->clean($this->drawing('<style>a{fill:red}@import "https://example.com/x.css";</style><style>rect{fill:blue}</style><rect/>'));

        self::assertSame(1, substr_count($cleaned->content, '<style'));
        self::assertStringNotContainsString('fill:red', $cleaned->content);
        self::assertStringContainsString('<style>rect{fill:blue}</style>', $cleaned->content);
    }

    public function testARemoteStyleInACdataSectionIsRemoved(): void
    {
        $cleaned = $this->cleaner()->clean($this->drawing('<style><![CDATA[rect{fill:url(https://example.com/p.png)}]]></style><rect/>'));

        self::assertSame([[SvgChangeKind::ExternalReference, 'style']], self::changes($cleaned));
        self::assertStringNotContainsString('example.com', $cleaned->content);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function localStyles(): array
    {
        return [
            'a fill on a fragment' => ['<defs><linearGradient id="g"/></defs><rect fill="url(#g)"/>'],
            'a quoted fragment in a style attribute' => ['<defs><linearGradient id="g"/></defs><rect style="fill:url(\'#g\')"/>'],
            'a fragment with spaces and quotes' => ['<defs><linearGradient id="g"/></defs><rect style="fill:url( &quot;#g&quot; )"/>'],
            'a fragment in a style element' => ['<defs><linearGradient id="g"/></defs><style>rect{fill:url(#g)}</style><rect/>'],
            'an embedded PNG' => ['<rect style="background:url(data:image/png;base64,iVBORw0KGgo=)"/>'],
            'an embedded JPEG in capitals' => ['<rect style="background:url(DATA:IMAGE/JPEG;BASE64,/9j/4AAQ)"/>'],
            'an embedded GIF in a style element' => ['<style>rect{background:url("data:image/gif;base64,R0lGODlh")}</style><rect/>'],
            'an embedded WebP in a fill' => ['<rect fill="url(data:image/webp;base64,UklGRg==)"/>'],
            'a style with no url' => ['<rect style="fill:red;stroke:blue"/>'],
            'a style with an irregular layout' => ["<rect   x='1'  style=\"fill:red\" />"],
            'a text that only looks like a style' => ['<text>a url(https://example.com/a) @import \\ image-set(</text>'],
        ];
    }

    #[DataProvider('localStyles')]
    public function testAStyleThatStaysInsideTheDocumentIsKeptWithItsExactBytes(string $markup): void
    {
        $document = $this->drawing($markup);
        $cleaned = $this->cleaner()->clean($document);

        self::assertSame([], $cleaned->changes);
        self::assertSame($document, $cleaned->content);
    }

    public function testAnEmbeddedImageOfAnotherTypeInAStyleIsRemoved(): void
    {
        $cleaned = $this->cleaner()->clean($this->drawing('<rect style="background:url(data:image/svg+xml;base64,PHN2Zz4=)"/>'));

        self::assertSame([[SvgChangeKind::ExternalReference, 'rect']], self::changes($cleaned));
    }

    public function testTheRemoteStyleOfADocumentWithADoctypeIsRemovedAfterTheDoctypeIsReported(): void
    {
        $cleaned = $this->cleaner()->clean(
            '<!DOCTYPE svg PUBLIC "-//W3C//DTD SVG 1.1//EN" "http://www.w3.org/Graphics/SVG/1.1/DTD/svg11.dtd"><svg '.self::namespaceDeclaration().' viewBox="0 0 10 10"><rect style="fill:url(https://example.com/a)"/></svg>',
        );

        self::assertSame([[SvgChangeKind::RemovedElement, '!DOCTYPE'], [SvgChangeKind::ExternalReference, 'rect']], self::changes($cleaned));
        self::assertStringNotContainsString('DOCTYPE', $cleaned->content);
        self::assertStringNotContainsString('example.com', $cleaned->content);
    }

    public function testTheRemoteStylesComeAfterTheCommentsWhenNoViewBoxIsAdded(): void
    {
        $cleaned = $this->cleaner()->clean($this->drawing('<!-- c --><rect style="fill:url(https://example.com/a)"/>'));

        self::assertSame([[SvgChangeKind::RemovedComment, '!--'], [SvgChangeKind::ExternalReference, 'rect']], self::changes($cleaned));
    }

    public function testTheRemoteStylesComeAfterTheOtherChangesInTheOrderOfTheDocumentAndBeforeTheViewBox(): void
    {
        $cleaned = $this->cleaner()->clean(
            '<svg width="20" height="10"><!-- c --><style>@import "https://example.com/x.css";</style><a href="https://example.com/"/><rect fill="url(https://example.com/a#b)" onclick="b()"/><circle style="fill:url(//example.com/a)"/></svg>',
        );

        self::assertSame(
            [
                [SvgChangeKind::RemovedComment, '!--'],
                [SvgChangeKind::AddedNamespace, 'http://www.w3.org/2000/svg'],
                [SvgChangeKind::ExternalReference, 'a'],
                [SvgChangeKind::RemovedAttribute, 'onclick'],
                [SvgChangeKind::ExternalReference, 'style'],
                [SvgChangeKind::ExternalReference, 'rect'],
                [SvgChangeKind::ExternalReference, 'circle'],
                [SvgChangeKind::AddedViewBox, '0 0 20 10'],
            ],
            self::changes($cleaned),
        );
        self::assertStringNotContainsString('example.com', $cleaned->content);
    }

    public function testADocumentCleanedOfARemoteStyleNeedsNoFurtherChange(): void
    {
        $first = $this->cleaner()->clean($this->drawing('<style>@import "https://example.com/x.css";</style><rect fill="url(https://example.com/a#b)"/>'));
        $second = $this->cleaner()->clean($first->content);

        self::assertCount(2, $first->changes);
        self::assertSame([], $second->changes);
        self::assertSame($first->content, $second->content);
    }

    public function testTheStylesAreReadInTheDocumentAsItCameEvenOnAnElementTheCleaningRemoves(): void
    {
        $cleaned = $this->cleaner()->clean($this->drawing('<blink style="fill:url(https://example.com/p.png)"/><rect/>'));

        self::assertSame(
            [[SvgChangeKind::RemovedElement, 'blink'], [SvgChangeKind::ExternalReference, 'blink']],
            self::changes($cleaned),
        );
        self::assertStringNotContainsString('example.com', $cleaned->content);
    }

    public function testADoctypeThatDeclaresNothingIsRemovedAndReported(): void
    {
        $cleaned = $this->cleaner()->clean(
            '<!DOCTYPE svg PUBLIC "-//W3C//DTD SVG 1.1//EN" "http://www.w3.org/Graphics/SVG/1.1/DTD/svg11.dtd"><svg '.self::namespaceDeclaration().' viewBox="0 0 10 10"><rect/></svg>',
        );

        self::assertSame([[SvgChangeKind::RemovedElement, '!DOCTYPE']], self::changes($cleaned));
        self::assertStringNotContainsString('DOCTYPE', $cleaned->content);
        self::assertStringContainsString('<rect', $cleaned->content);
    }

    public function testADocumentThatNeedsNoChangeKeepsItsExactBytes(): void
    {
        $document = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<svg   xmlns='http://www.w3.org/2000/svg' viewBox=\"0 0 24 12\">\r\n\t<title>é</title>\n\t<rect   x=\"1\"   y='2' width=\"5\" height=\"5\" />\n</svg>\n";

        $cleaned = $this->cleaner()->clean($document);

        self::assertSame([], $cleaned->changes);
        self::assertSame($document, $cleaned->content);
    }

    public function testACleanedDocumentNeedsNoFurtherChange(): void
    {
        $first = $this->cleaner()->clean($this->drawing('<script/><rect onclick="x()"/><!-- c -->'));
        $second = $this->cleaner()->clean($first->content);

        self::assertSame([], $second->changes);
        self::assertSame($first->content, $second->content);
        self::assertSame($first->width, $second->width);
    }

    public function testTheDimensionsComeFromTheViewBox(): void
    {
        $cleaned = $this->cleaner()->clean('<svg '.self::namespaceDeclaration().' viewBox="5 7 24.5 12.25"/>');

        self::assertSame([], $cleaned->changes);
        self::assertSame(24.5, $cleaned->width);
        self::assertSame(12.25, $cleaned->height);
    }

    public function testTheViewBoxWinsOverTheWidthAndHeight(): void
    {
        $cleaned = $this->cleaner()->clean('<svg '.self::namespaceDeclaration().' width="50" height="60" viewBox="0 0 24 12"/>');

        self::assertSame([], $cleaned->changes);
        self::assertSame(24.0, $cleaned->width);
        self::assertSame(12.0, $cleaned->height);
    }

    /**
     * Pixels by the CSS ratios: 96 px to the inch, 2.54 cm to the inch, 72 pt to the inch.
     *
     * @return array<string, array{string, string, float, float}>
     */
    public static function absoluteDimensions(): array
    {
        return [
            'pixels' => ['40px', '20px', 40.0, 20.0],
            'no unit' => ['40', '20', 40.0, 20.0],
            'points' => ['30pt', '15pt', 30 * 96 / 72, 15 * 96 / 72],
            'millimetres' => ['25.4mm', '10mm', 96.0, 10 * 96 / 25.4],
            'centimetres' => ['2.54cm', '1cm', 96.0, 96 / 2.54],
            'inches' => ['1in', '0.5in', 96.0, 48.0],
            'picas' => ['2pc', '1pc', 32.0, 16.0],
            'a fraction with no integer part' => ['.5in', '.25in', 48.0, 24.0],
            'mixed units' => ['1in', '10px', 96.0, 10.0],
        ];
    }

    #[DataProvider('absoluteDimensions')]
    public function testTheDimensionsAreAbsoluteLengthsTurnedIntoPixels(string $width, string $height, float $expectedWidth, float $expectedHeight): void
    {
        $cleaned = $this->cleaner()->clean('<svg '.self::namespaceDeclaration().' width="'.$width.'" height="'.$height.'"/>');

        self::assertEqualsWithDelta($expectedWidth, $cleaned->width, 0.0001);
        self::assertEqualsWithDelta($expectedHeight, $cleaned->height, 0.0001);
        self::assertCount(1, $cleaned->changes);
        self::assertSame(SvgChangeKind::AddedViewBox, $cleaned->changes[0]->kind);
    }

    /**
     * What the cleaning keeps today: the elements (spelt as the SVG
     * specification does) and the attributes it leaves in a drawing. The
     * reference of every adapter, which must keep each of them. Some names
     * come from HTML and MathML, the cleaning keeps them all.
     *
     * @return array<string, array{string}>
     */
    public static function allowedElements(): array
    {
        $cases = [];

        foreach ([
            'a',
            'altGlyph',
            'altGlyphDef',
            'altGlyphItem',
            'circle',
            'clipPath',
            'defs',
            'desc',
            'ellipse',
            'feBlend',
            'feColorMatrix',
            'feComponentTransfer',
            'feComposite',
            'feConvolveMatrix',
            'feDiffuseLighting',
            'feDisplacementMap',
            'feDistantLight',
            'feFlood',
            'feFuncA',
            'feFuncB',
            'feFuncG',
            'feFuncR',
            'feGaussianBlur',
            'feMerge',
            'feMergeNode',
            'feMorphology',
            'feOffset',
            'fePointLight',
            'feSpecularLighting',
            'feSpotLight',
            'feTile',
            'feTurbulence',
            'filter',
            'font',
            'g',
            'glyph',
            'glyphRef',
            'hkern',
            'image',
            'line',
            'linearGradient',
            'marker',
            'mask',
            'metadata',
            'path',
            'pattern',
            'polygon',
            'polyline',
            'radialGradient',
            'rect',
            'stop',
            'style',
            'svg',
            'switch',
            'symbol',
            'text',
            'textPath',
            'title',
            'tref',
            'tspan',
            'use',
            'view',
            'vkern',
        ] as $name) {
            $cases[$name] = [$name];
        }

        return $cases;
    }

    #[DataProvider('allowedElements')]
    public function testAnAllowedElementIsKept(string $element): void
    {
        $document = $this->drawing('<'.$element.'/>');
        $cleaned = $this->cleaner()->clean($document);

        self::assertSame([], $cleaned->changes);
        self::assertSame($document, $cleaned->content);
        self::assertStringContainsString('<'.$element.'/>', $cleaned->content);
    }

    /**
     * What the cleaning keeps today: the attributes it leaves in a drawing.
     * The reference of every adapter, which must keep each of them.
     *
     * @return array<string, array{string}>
     */
    public static function allowedAttributes(): array
    {
        $cases = [];

        foreach ([
            'about',
            'accent',
            'accent-height',
            'accentunder',
            'accept',
            'accumulate',
            'action',
            'align',
            'alignment-baseline',
            'alt',
            'ascent',
            'attributeName',
            'attributeType',
            'autocomplete',
            'azimuth',
            'background',
            'baseFrequency',
            'baseline-shift',
            'begin',
            'bevelled',
            'bgcolor',
            'bias',
            'border',
            'by',
            'cellpadding',
            'cellspacing',
            'checked',
            'cite',
            'class',
            'clear',
            'clip',
            'clip-path',
            'clip-rule',
            'close',
            'color',
            'color-interpolation',
            'color-interpolation-filters',
            'color-profile',
            'color-rendering',
            'cols',
            'colspan',
            'columnlines',
            'columnsalign',
            'columnspan',
            'coords',
            'crossorigin',
            'cx',
            'cy',
            'd',
            'datetime',
            'default',
            'denomalign',
            'depth',
            'diffuseConstant',
            'dir',
            'direction',
            'disabled',
            'display',
            'displaystyle',
            'divisor',
            'dominant-baseline',
            'download',
            'dur',
            'dx',
            'dy',
            'edgeMode',
            'elevation',
            'encoding',
            'enctype',
            'end',
            'face',
            'fence',
            'fill',
            'fill-opacity',
            'fill-rule',
            'filter',
            'filterUnits',
            'flood-color',
            'flood-opacity',
            'font-family',
            'font-size',
            'font-size-adjust',
            'font-stretch',
            'font-style',
            'font-variant',
            'font-weight',
            'for',
            'frame',
            'fx',
            'fy',
            'g1',
            'g2',
            'glyph-name',
            'gradientTransform',
            'gradientUnits',
            'headers',
            'height',
            'hidden',
            'high',
            'href',
            'id',
            'image-rendering',
            'in',
            'in2',
            'integrity',
            'ismap',
            'k',
            'k1',
            'k2',
            'k3',
            'k4',
            'kernelMatrix',
            'kernelUnitLength',
            'kerning',
            'keyPoints',
            'keySplines',
            'keyTimes',
            'label',
            'lang',
            'largeop',
            'length',
            'lengthAdjust',
            'letter-spacing',
            'lighting-color',
            'linethickness',
            'list',
            'local',
            'loop',
            'low',
            'lquote',
            'lspace',
            'marker-end',
            'marker-mid',
            'marker-start',
            'markerHeight',
            'markerUnits',
            'markerWidth',
            'mask',
            'maskContentUnits',
            'maskUnits',
            'mathbackground',
            'mathcolor',
            'mathsize',
            'mathvariant',
            'max',
            'maxlength',
            'maxsize',
            'media',
            'method',
            'min',
            'minsize',
            'mode',
            'movablelimits',
            'multiple',
            'name',
            'noshade',
            'notation',
            'novalidate',
            'nowrap',
            'numOctaves',
            'numalign',
            'offset',
            'opacity',
            'open',
            'operator',
            'optimum',
            'order',
            'orient',
            'orientation',
            'origin',
            'overflow',
            'paint-order',
            'path',
            'pathLength',
            'pattern',
            'patternContentUnits',
            'patternTransform',
            'patternUnits',
            'placeholder',
            'points',
            'poster',
            'preload',
            'preserveAlpha',
            'preserveAspectRatio',
            'pubdate',
            'r',
            'radiogroup',
            'radius',
            'readonly',
            'refX',
            'refY',
            'rel',
            'repeatCount',
            'repeatDur',
            'required',
            'restart',
            'result',
            'rev',
            'reversed',
            'role',
            'rotate',
            'rowalign',
            'rowlines',
            'rows',
            'rowspacing',
            'rowspan',
            'rquote',
            'rspace',
            'rx',
            'ry',
            'scale',
            'scope',
            'scriptlevel',
            'scriptminsize',
            'scriptsizemultiplier',
            'seed',
            'selected',
            'selection',
            'separator',
            'separators',
            'shape',
            'shape-rendering',
            'size',
            'sizes',
            'slope',
            'span',
            'specularConstant',
            'specularExponent',
            'spellcheck',
            'spreadMethod',
            'src',
            'srclang',
            'start',
            'stdDeviation',
            'step',
            'stitchTiles',
            'stop-color',
            'stop-opacity',
            'stretchy',
            'stroke',
            'stroke-dasharray',
            'stroke-dashoffset',
            'stroke-linecap',
            'stroke-linejoin',
            'stroke-miterlimit',
            'stroke-opacity',
            'stroke-width',
            'style',
            'subscriptshift',
            'summary',
            'supscriptshift',
            'surfaceScale',
            'symmetric',
            'tabindex',
            'targetX',
            'targetY',
            'text-anchor',
            'text-decoration',
            'text-rendering',
            'textLength',
            'title',
            'transform',
            'type',
            'u1',
            'u2',
            'unicode',
            'usemap',
            'valign',
            'value',
            'values',
            'vector-effect',
            'version',
            'vert-adv-y',
            'vert-origin-x',
            'vert-origin-y',
            'viewBox',
            'visibility',
            'voffset',
            'width',
            'word-spacing',
            'wrap',
            'writing-mode',
            'x',
            'x1',
            'x2',
            'xChannelSelector',
            'xlink:href',
            'xlink:title',
            'xml:id',
            'xml:space',
            'xmlns',
            'xmlns:xlink',
            'y',
            'y1',
            'y2',
            'yChannelSelector',
            'z',
            'zoomAndPan',
        ] as $name) {
            $cases[$name] = [$name];
        }

        return $cases;
    }

    #[DataProvider('allowedAttributes')]
    public function testAnAllowedAttributeIsKept(string $attribute): void
    {
        $value = match ($attribute) {
            'href', 'xlink:href' => '#a',
            'style' => 'fill:red',
            'xmlns' => 'http://www.w3.org/2000/svg',
            'xmlns:xlink' => 'http://www.w3.org/1999/xlink',
            'xml:space' => 'preserve',
            default => '1',
        };
        $document = $this->drawing('<rect '.$attribute.'="'.$value.'"/>');
        $cleaned = $this->cleaner()->clean($document);

        self::assertSame([], $cleaned->changes);
        self::assertSame($document, $cleaned->content);
        self::assertStringContainsString(' '.$attribute.'="'.$value.'"', $cleaned->content);
    }

    private static function namespaceDeclaration(): string
    {
        return 'xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink"';
    }

    private function drawing(string $content): string
    {
        return '<svg '.self::namespaceDeclaration().' viewBox="0 0 10 10">'.$content.'</svg>';
    }

    /**
     * @return list<array{SvgChangeKind, string}>
     */
    private static function changes(CleanedSvg $cleaned): array
    {
        return array_map(static fn (SvgChange $change): array => [$change->kind, $change->subject], $cleaned->changes);
    }
}

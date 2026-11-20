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

namespace OpenStudio\CmsBundle\Symfony\Media;

use OpenStudio\CmsBundle\Media\Library\CleanedSvg;
use OpenStudio\CmsBundle\Media\Library\RemoteStyleReferences;
use OpenStudio\CmsBundle\Media\Library\SvgChange;
use OpenStudio\CmsBundle\Media\Library\SvgChangeKind;
use OpenStudio\CmsBundle\Media\Library\SvgCleaner;
use OpenStudio\CmsBundle\Media\Library\UnreadableSvgException;
use OpenStudio\CmsBundle\Media\Library\UnreadableSvgReason;

/**
 * Cleans a drawing with the DOM and libxml of PHP: what a page may not run is
 * taken out and listed. The document is refused on its size, its DOCTYPE
 * subset and its entities before libxml reads it; it is read with no entity
 * substitution, no DTD and no network.
 */
final readonly class DomSvgCleaner implements SvgCleaner
{
    private const int MAXIMUM_ELEMENTS = 50000;
    /** libxml error code of an `xml:id` that is not an NCName: the value is the author's, it is kept. */
    private const int XML_ID_NOT_A_NAME = 539;
    private const string SVG_NAMESPACE = 'http://www.w3.org/2000/svg';
    private const string XLINK_NAMESPACE = 'http://www.w3.org/1999/xlink';
    private const string XML_NAMESPACE = 'http://www.w3.org/XML/1998/namespace';
    private const string ABSOLUTE_LENGTH = '/^\s*(\d+(?:\.\d+)?|\.\d+)(px|pt|pc|mm|cm|in)?\s*$/';
    private const string EMBEDDED_IMAGE = '/^data:image\/(?:png|jpeg|gif|webp|avif);base64,/i';

    /** Pixels in one unit of length, by the CSS ratios. */
    private const array PIXELS_PER_UNIT = [
        '' => 1.0,
        'px' => 1.0,
        'pt' => 96 / 72,
        'pc' => 16.0,
        'mm' => 96 / 25.4,
        'cm' => 96 / 2.54,
        'in' => 96.0,
    ];

    /** Element names kept, as the SVG specification spells them. */
    private const array ALLOWED_ELEMENTS = [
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
    ];

    /** Attribute names kept (`xlink:` and `xml:` are the prefixes of their namespaces). */
    private const array ALLOWED_ATTRIBUTES = [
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
    ];

    public function __construct(private RemoteStyleReferences $remoteStyleReferences = new RemoteStyleReferences())
    {
    }

    public function clean(string $document): CleanedSvg
    {
        return $this->remoteStyleReferences->cleanWith($document, $this->cleanOnce(...));
    }

    private function cleanOnce(string $document): CleanedSvg
    {
        if (self::MAXIMUM_BYTES < \strlen($document)) {
            throw new UnreadableSvgException(UnreadableSvgReason::TooLarge);
        }

        $this->refuseWhatLibxmlMustNotRead($document);

        $dom = $this->parse($document);
        $root = $dom->documentElement;

        if (null === $root || 'svg' !== $root->localName) {
            throw new UnreadableSvgException(UnreadableSvgReason::NotSvgRoot);
        }

        $namespaceChanges = [];

        if (null === $root->namespaceURI) {
            $dom = $this->parse(preg_replace('/^<svg(?=[\s\/>])/', '<svg xmlns="'.self::SVG_NAMESPACE.'"', (string) $dom->saveXML($root), 1) ?? '');
            $root = $dom->documentElement;
            $namespaceChanges[] = new SvgChange(SvgChangeKind::AddedNamespace, self::SVG_NAMESPACE);
        }

        if (null === $root || self::SVG_NAMESPACE !== $root->namespaceURI) {
            throw new UnreadableSvgException(UnreadableSvgReason::NotSvgRoot);
        }

        if (self::MAXIMUM_ELEMENTS < $dom->getElementsByTagName('*')->length) {
            throw new UnreadableSvgException(UnreadableSvgReason::TooLarge);
        }

        $changes = [];
        $hadComment = false;
        $this->cleanChildren($dom, array_flip(self::ALLOWED_ELEMENTS), array_flip(self::ALLOWED_ATTRIBUTES), $changes, $hadComment);

        [$width, $height] = $this->dimensions($root);
        $viewBoxChanges = [];

        if (!$this->hasValidViewBox($root)) {
            $root->setAttribute('viewBox', $viewBox = '0 0 '.$this->number($width).' '.$this->number($height));
            $viewBoxChanges[] = new SvgChange(SvgChangeKind::AddedViewBox, $viewBox);
        }

        $allChanges = [
            ...($hadComment ? [new SvgChange(SvgChangeKind::RemovedComment, '!--')] : []),
            ...$namespaceChanges,
            ...$changes,
            ...$viewBoxChanges,
        ];

        // A CDATA section is read as text by libxml: the page would read the rewritten layout differently.
        if ([] === $allChanges && !str_contains($document, '<![CDATA[')) {
            return new CleanedSvg($document, [], $width, $height);
        }

        return new CleanedSvg((string) $dom->saveXML($root), $allChanges, $width, $height);
    }

    private function refuseWhatLibxmlMustNotRead(string $document): void
    {
        if ('' === trim($document) || str_contains($document, "\0")) {
            throw new UnreadableSvgException(UnreadableSvgReason::MalformedXml);
        }

        if (1 === preg_match('/<!ENTITY/i', $document)) {
            throw new UnreadableSvgException(UnreadableSvgReason::Entity);
        }

        $internalSubset = preg_match('/<!DOCTYPE(?:[^\[>"\']++|"[^"]*+"|\'[^\']*+\')*+\[/i', $document);

        if (false === $internalSubset) {
            throw new UnreadableSvgException(UnreadableSvgReason::MalformedXml);
        }

        if (1 === $internalSubset) {
            throw new UnreadableSvgException(UnreadableSvgReason::Doctype);
        }

        if (1 !== preg_match('//u', $document)) {
            throw new UnreadableSvgException(UnreadableSvgReason::NotUtf8);
        }

        if (1 === preg_match('/^(?:\xEF\xBB\xBF)?\s*<\?xml\s[^>]*?encoding\s*=\s*(["\'])(.*?)\1/is', $document, $declaration) && 0 !== strcasecmp('UTF-8', $declaration[2])) {
            throw new UnreadableSvgException(UnreadableSvgReason::NotUtf8);
        }
    }

    private function parse(string $document): \DOMDocument
    {
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();

        try {
            $dom = new \DOMDocument();
            $loaded = $dom->loadXML($document, \LIBXML_NONET | \LIBXML_NOCDATA);
            $fatal = array_filter(libxml_get_errors(), static fn (\LibXMLError $error): bool => \LIBXML_ERR_ERROR <= $error->level && self::XML_ID_NOT_A_NAME !== $error->code);
        } catch (\ValueError $exception) {
            throw new UnreadableSvgException(UnreadableSvgReason::MalformedXml, $exception);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        if (!$loaded || [] !== $fatal) {
            throw new UnreadableSvgException(UnreadableSvgReason::MalformedXml);
        }

        if (null !== $dom->doctype && '' !== (string) $dom->doctype->internalSubset) {
            throw new UnreadableSvgException(UnreadableSvgReason::Doctype);
        }

        return $dom;
    }

    /**
     * @param array<string, int> $elements
     * @param array<string, int> $attributes
     * @param list<SvgChange>    $changes
     */
    private function cleanChildren(\DOMNode $parent, array $elements, array $attributes, array &$changes, bool &$hadComment): void
    {
        foreach (iterator_to_array($parent->childNodes, false) as $node) {
            if ($node instanceof \DOMComment) {
                $parent->removeChild($node);
                $hadComment = true;
            } elseif ($node instanceof \DOMProcessingInstruction) {
                $parent->removeChild($node);
                $changes[] = new SvgChange(SvgChangeKind::RemovedElement, '?'.$node->target);
            } elseif ($node instanceof \DOMDocumentType) {
                $changes[] = new SvgChange(SvgChangeKind::RemovedElement, '!DOCTYPE');
            } elseif ($node instanceof \DOMElement) {
                if ($this->isKept($node, $parent, $elements)) {
                    $this->cleanAttributes($node, $attributes, $changes);
                    $this->cleanChildren($node, $elements, $attributes, $changes, $hadComment);
                } else {
                    $parent->removeChild($node);
                    $changes[] = new SvgChange(SvgChangeKind::RemovedElement, $node->nodeName);
                }
            }
        }
    }

    /**
     * @param array<string, int> $elements
     */
    private function isKept(\DOMElement $element, \DOMNode $parent, array $elements): bool
    {
        if (self::SVG_NAMESPACE !== $element->namespaceURI || !isset($elements[$element->localName])) {
            return false;
        }

        return !($parent instanceof \DOMElement && \in_array($parent->localName, ['title', 'desc'], true));
    }

    /**
     * @param array<string, int> $attributes
     * @param list<SvgChange>    $changes
     */
    private function cleanAttributes(\DOMElement $element, array $attributes, array &$changes): void
    {
        foreach (iterator_to_array($element->attributes, false) as $attribute) {
            $name = match ($attribute->namespaceURI) {
                null => $attribute->localName,
                self::XLINK_NAMESPACE => 'xlink:'.$attribute->localName,
                self::XML_NAMESPACE => 'xml:'.$attribute->localName,
                default => '{'.$attribute->namespaceURI.'}'.$attribute->localName,
            };

            if (!isset($attributes[$name])) {
                $element->removeAttributeNode($attribute);
                $changes[] = new SvgChange(SvgChangeKind::RemovedAttribute, $attribute->nodeName);
            } elseif (\in_array($name, ['href', 'xlink:href'], true) && !$this->isInsideTheDocument($attribute->value)) {
                $element->removeAttributeNode($attribute);
                $changes[] = new SvgChange(SvgChangeKind::ExternalReference, $element->nodeName);
            }
        }
    }

    private function isInsideTheDocument(string $reference): bool
    {
        $reference = trim($reference);

        return str_starts_with($reference, '#') || 1 === preg_match(self::EMBEDDED_IMAGE, $reference);
    }

    /**
     * @return array{float, float}
     */
    private function dimensions(\DOMElement $root): array
    {
        $viewBox = $this->viewBox($root);

        if (null !== $viewBox) {
            return $viewBox;
        }

        $width = $this->absoluteLength($root->getAttribute('width'));
        $height = $this->absoluteLength($root->getAttribute('height'));

        if (null === $width || null === $height) {
            throw new UnreadableSvgException(UnreadableSvgReason::NoDimensions);
        }

        return [$width, $height];
    }

    private function hasValidViewBox(\DOMElement $root): bool
    {
        return null !== $this->viewBox($root);
    }

    /**
     * @return array{float, float}|null
     */
    private function viewBox(\DOMElement $root): ?array
    {
        $parts = preg_split('/[\s,]+/', trim($root->getAttribute('viewBox')), -1, \PREG_SPLIT_NO_EMPTY);

        if (false === $parts || 4 !== \count($parts) || array_filter($parts, static fn (string $part): bool => !is_numeric($part)) !== []) {
            return null;
        }

        [$width, $height] = [(float) $parts[2], (float) $parts[3]];

        return 0.0 < $width && 0.0 < $height ? [$width, $height] : null;
    }

    private function absoluteLength(string $length): ?float
    {
        if (1 !== preg_match(self::ABSOLUTE_LENGTH, $length, $matches)) {
            return null;
        }

        $pixels = (float) $matches[1] * self::PIXELS_PER_UNIT[strtolower($matches[2] ?? '')];

        return 0.0 < $pixels ? $pixels : null;
    }

    private function number(float $value): string
    {
        return rtrim(rtrim(\sprintf('%.6F', $value), '0'), '.');
    }
}

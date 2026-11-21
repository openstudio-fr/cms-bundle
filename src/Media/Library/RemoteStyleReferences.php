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

namespace OpenStudio\CmsBundle\Media\Library;

/**
 * Takes the remote references out of the styles of a cleaned drawing: the
 * `style` attribute, the presentation attributes that take a `url()` and the
 * text of a `<style>` element. A style is remote when it names a resource
 * outside the document, imports a sheet, picks an image from a set, or holds a
 * CSS escape (which can hide a `url(`). An attribute is removed alone, a
 * `<style>` as a whole; each removal is reported as an external reference.
 */
final readonly class RemoteStyleReferences
{
    private const string SVG_NAMESPACE = 'http://www.w3.org/2000/svg';
    private const string EMBEDDED_IMAGE = '/^data:image\/(?:png|jpeg|gif|webp);base64,/i';

    /** Presentation attributes read as a style even when they hold no `url(`. */
    private const array STYLE_ATTRIBUTES = [
        'style',
        'fill',
        'stroke',
        'filter',
        'mask',
        'clip-path',
        'marker-start',
        'marker-mid',
        'marker-end',
    ];

    /**
     * Cleans a drawing, then reads the styles of the document as it came: a
     * document that holds a remote style is cleaned again without it, and the
     * removals are listed after the other changes. Every adapter goes this way,
     * so that a remote style on an element the cleaning removes anyway is
     * reported alike.
     *
     * @param \Closure(string): CleanedSvg $clean the cleaning of the adapter, which refuses a document before it is read here
     */
    public function cleanWith(string $document, \Closure $clean): CleanedSvg
    {
        $cleaned = $clean($document);
        $stripped = $this->remove(new CleanedSvg($document, [], $cleaned->width, $cleaned->height));

        if ([] === $stripped->changes) {
            return $cleaned;
        }

        return $this->withChanges($clean($stripped->content), $stripped->changes);
    }

    /**
     * A document with no remote style is returned as it came, with its exact
     * bytes. A document that holds something outside its root (a DOCTYPE, a
     * comment) is written whole, the others from their root.
     */
    public function remove(CleanedSvg $cleaned): CleanedSvg
    {
        $dom = $this->parse($cleaned->content);
        $root = $dom->documentElement;

        if (null === $root) {
            return $cleaned;
        }

        $changes = [];
        $this->cleanElement($root, $changes);

        if ([] === $changes) {
            return $cleaned;
        }

        $rewritten = [] === array_filter(
            iterator_to_array($dom->childNodes, false),
            static fn (\DOMNode $node): bool => $node !== $root,
        ) ? $dom->saveXML($root) : $dom->saveXML();

        return $this->withChanges(new CleanedSvg((string) $rewritten, $cleaned->changes, $cleaned->width, $cleaned->height), $changes);
    }

    /**
     * The changes put after the others and before the `viewBox` added, if the
     * cleaning added one.
     *
     * @param list<SvgChange> $changes
     */
    public function withChanges(CleanedSvg $cleaned, array $changes): CleanedSvg
    {
        $last = $cleaned->changes[\count($cleaned->changes) - 1] ?? null;
        $viewBox = null !== $last && SvgChangeKind::AddedViewBox === $last->kind ? [$last] : [];

        return new CleanedSvg(
            $cleaned->content,
            [...\array_slice($cleaned->changes, 0, \count($cleaned->changes) - \count($viewBox)), ...$changes, ...$viewBox],
            $cleaned->width,
            $cleaned->height,
        );
    }

    /**
     * @param list<SvgChange> $changes
     */
    private function cleanElement(\DOMElement $element, array &$changes): void
    {
        foreach (iterator_to_array($element->attributes, false) as $attribute) {
            if ($this->isStyleAttribute($attribute) && $this->isRemote($attribute->value)) {
                $element->removeAttributeNode($attribute);
                $changes[] = new SvgChange(SvgChangeKind::ExternalReference, $element->nodeName);
            }
        }

        foreach (iterator_to_array($element->childNodes, false) as $child) {
            if (!$child instanceof \DOMElement) {
                continue;
            }

            if ('style' === $child->localName && (null === $child->namespaceURI || self::SVG_NAMESPACE === $child->namespaceURI)) {
                $this->cleanElement($child, $changes);

                if ($this->isRemote($child->textContent)) {
                    $element->removeChild($child);
                    $changes[] = new SvgChange(SvgChangeKind::ExternalReference, 'style');
                }

                continue;
            }

            $this->cleanElement($child, $changes);
        }
    }

    private function isStyleAttribute(\DOMAttr $attribute): bool
    {
        return (null === $attribute->namespaceURI && \in_array($attribute->localName, self::STYLE_ATTRIBUTES, true))
            || false !== stripos($attribute->value, 'url(');
    }

    private function isRemote(string $style): bool
    {
        if (1 === preg_match('/@import|image-set\(|\\\\/i', $style)) {
            return true;
        }

        if (false === preg_match_all('/url\(([^)]*)(?:\)|$)/i', $style, $matches)) {
            return true;
        }

        foreach ($matches[1] as $target) {
            $target = trim($target, " \t\r\n\f\"'");

            if (!str_starts_with($target, '#') && 1 !== preg_match(self::EMBEDDED_IMAGE, $target)) {
                return true;
            }
        }

        return false;
    }

    private function parse(string $content): \DOMDocument
    {
        $previous = libxml_use_internal_errors(true);

        try {
            $dom = new \DOMDocument();
            $loaded = $dom->loadXML($content, \LIBXML_NONET | \LIBXML_NOCDATA);
        } catch (\ValueError $exception) {
            throw new UnreadableSvgException(UnreadableSvgReason::MalformedXml, $exception);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        if (!$loaded) {
            throw new UnreadableSvgException(UnreadableSvgReason::MalformedXml);
        }

        return $dom;
    }
}

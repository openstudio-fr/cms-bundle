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

namespace OpenStudio\CmsBundle\Generation;

use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Content\RichTextSection;
use OpenStudio\CmsBundle\Content\Section;

/**
 * The free text sections an answer leaves without text.
 *
 * `html` is optional, for an editor adds the section before writing it: a
 * model that leaves the key out, or names it otherwise, passes the validator
 * with an empty text. The section draws nothing, and a translation would
 * write that nothing over the text of its source.
 */
final readonly class EmptyRichText
{
    /**
     * @param Document      $answer a validated document
     * @param Document|null $before the document the request started from: a section already empty there is not the answer's
     *
     * @return list<string> one problem for each section, written for the model
     */
    public static function problems(Document $answer, ?Document $before, bool $mayLeaveOut): array
    {
        $problems = [];

        foreach ($answer->sections as $index => $section) {
            if (!self::isEmpty($section)) {
                continue;
            }

            $held = $before?->section($section->id);

            if (null !== $held && self::isEmpty($held)) {
                continue;
            }

            $problems[] = \sprintf('Section %d ("%s"): "html" holds no text. Write the text of the section in its `html` prop%s.', $index + 1, $section->id, $mayLeaveOut ? ', or leave the section out' : '');
        }

        return $problems;
    }

    private static function isEmpty(Section $section): bool
    {
        if (RichTextSection::NAME !== $section->component) {
            return false;
        }

        $html = $section->props['html'] ?? null;

        if (!\is_string($html)) {
            return true;
        }

        // A picture is something to show without a word.
        $text = html_entity_decode(strip_tags($html, '<img>'), \ENT_QUOTES | \ENT_HTML5);

        return '' === preg_replace('/[\s\x{A0}]+/u', '', $text);
    }
}

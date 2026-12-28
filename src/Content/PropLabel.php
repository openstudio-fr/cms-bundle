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

namespace OpenStudio\CmsBundle\Content;

use OpenStudio\CmsBundle\Locale\TranslatableText;

/**
 * What the screens call a prop: the label its component gives, in the words
 * of the site, or words of its own, translated like the rest of the screen,
 * for a prop of the theme labelled by its bare name.
 */
final class PropLabel
{
    /** Names of props whose plain reading would mislead an editor. */
    private const array LABELS = [
        'href' => 'Link',
        'alt' => 'Text of the picture',
        'note' => 'Score',
        'max_note' => 'Highest score',
        'embed_url' => 'Address of the video',
        'file_url' => 'Address of the file',
        'thumbnail_image_id' => 'Poster image',
        'tag' => 'Heading level',
        'title_tag' => 'Level of the heading',
        'title_style' => 'Appearance of the heading',
        'container' => 'Width',
        'strong_text' => 'Text in bold',
        'link_label' => 'Text of the link',
        'img_width' => 'Width of the picture',
        'img_height' => 'Height of the picture',
        'wish_button' => 'Wishlist button',
        'in_wishlist' => 'Drawn as in the wishlist',
    ];

    public static function of(Prop $prop): string|TranslatableText
    {
        return self::isBare($prop) ? TranslatableText::of(self::words($prop)) : $prop->label;
    }

    public static function isBare(Prop $prop): bool
    {
        return $prop->label === $prop->name || '' === $prop->label;
    }

    /**
     * The words of a prop labelled by its bare name; the `id` of a row that
     * names a record reads as the kind of record.
     */
    public static function words(Prop $prop): string
    {
        return self::humanize('id' === $prop->name && null !== $prop->record ? $prop->record : $prop->name);
    }

    /**
     * `max_note` reads "Highest score", `product_ids` "Products": the name of
     * a prop, said the way an editor would.
     */
    public static function humanize(string $name): string
    {
        $words = array_values(array_filter(explode(' ', strtolower((string) preg_replace(['/([a-z])([A-Z])/', '/[_\-]+/'], ['$1 $2', ' '], $name)))));
        $key = implode('_', $words);

        if (isset(self::LABELS[$key])) {
            return self::LABELS[$key];
        }

        $last = array_pop($words);

        if ('ids' === $last && [] !== $words) {
            $words[\count($words) - 1] .= 's';
        } elseif ('id' !== $last || [] === $words) {
            $words[] = $last;
        }

        return ucfirst(implode(' ', $words));
    }
}

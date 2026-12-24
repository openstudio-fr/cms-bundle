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

namespace OpenStudio\CmsBundle\Generation\Component;

use OpenStudio\CmsBundle\Content\InvalidDocumentException;
use OpenStudio\CmsBundle\Content\SectionCatalog;
use OpenStudio\CmsBundle\Content\Site\SiteComponent;
use OpenStudio\CmsBundle\Content\Site\SiteTemplateRenderer;
use OpenStudio\CmsBundle\Content\Theme\ThemeComponentSection;
use Twig\Error\Error;

/**
 * What the components of the theme draw inside one of the site: their markup
 * for the model, and whether the example it answers with still draws them.
 *
 * The markup is the one of the components of the theme one of the site draws, with
 * the example of the theme: what the model reads to write styles on their classes.
 * Only what a stylesheet can use is kept: no comment, no script, no outline
 * of an icon, no long address.
 */
final readonly class DrawnThemeMarkup
{
    /** What is sent of one component: the repeated rows of a long one say nothing more. */
    public const int MAX_LENGTH = 8000;

    private const int MAX_VALUE = 120;

    public function __construct(
        private SectionCatalog $catalog,
        private SiteTemplateRenderer $renderer,
    ) {
    }

    /**
     * @return array<string, string> the markup by the name of the component, empty for one that draws nothing with its example (a record the shop does not have)
     */
    public function of(SiteComponent $component, string $locale): array
    {
        $offered = $this->catalog->offered();
        $markup = [];

        foreach ($this->renderer->nesting($component->template) as $call) {
            $drawn = $offered[$call->name()] ?? null;

            if (!$drawn instanceof ThemeComponentSection || isset($markup[$drawn->name()])) {
                continue;
            }

            $markup[$drawn->name()] = self::reduced(self::example($drawn, $locale));
        }

        return $markup;
    }

    /**
     * The components of the theme the sample leaves empty although it hands
     * them values and they draw their own example: a value in a form they do
     * not read (`4,5` for `4.5`) empties their place without a word, beside
     * parts that do show.
     *
     * @return list<string> one sentence each
     */
    public function emptiedBySample(SiteComponent $component, string $locale): array
    {
        $offered = $this->catalog->offered();
        $problems = [];

        foreach ($this->renderer->nesting($component->template) as $call) {
            $drawn = $offered[$call->name()] ?? null;
            $values = array_map(static fn (string $prop): mixed => $component->sample[$prop] ?? null, $call->props);

            // One left empty on purpose may well draw nothing.
            if (!$drawn instanceof ThemeComponentSection || \in_array(true, array_map(static fn (mixed $value): bool => \in_array($value, [null, '', []], true), $values), true)) {
                continue;
            }

            try {
                $shown = $drawn->render($drawn->normalizeProps($values + $call->written), $locale);
            } catch (InvalidDocumentException|Error) {
                $shown = '';
            }

            if ('' === trim($shown) && '' !== trim(self::example($drawn, $locale))) {
                $problems[] = \sprintf('With the sample, `%s` draws nothing: hand it values in the form of its own example, a number as `4.5` and not `4,5`.', $drawn->name());
            }
        }

        return array_values(array_unique($problems));
    }

    private static function example(ThemeComponentSection $drawn, string $locale): string
    {
        try {
            return $drawn->renderExample($locale);
        } catch (InvalidDocumentException|Error) {
            return '';
        }
    }

    private static function reduced(string $html): string
    {
        $html = (string) preg_replace(
            ['/<!--.*?-->/s', '#<(script|style)\b.*?</\1\s*>#is', '/(\sd=)"[^"]*"/', '/\s+/'],
            ['', '', '$1"…"', ' '],
            $html,
        );
        // A class list is what is read here: it is never shortened.
        $html = (string) preg_replace_callback(
            '/(\s(?!class=)[\w:.@-]+=)(["\'])(.*?)\2/s',
            static fn (array $attribute): string => mb_strlen($attribute[3]) > self::MAX_VALUE ? $attribute[1].$attribute[2].'…'.$attribute[2] : $attribute[0],
            $html,
        );
        // It is written inside a fence of the message.
        $html = trim(str_replace('```', '', $html));

        return mb_strlen($html) > self::MAX_LENGTH ? mb_substr($html, 0, self::MAX_LENGTH).' […]' : $html;
    }
}

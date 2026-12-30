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

namespace OpenStudio\CmsBundle\Settings\Admin;

use OpenStudio\CmsBundle\Address\PublicPageUrls;
use OpenStudio\CmsBundle\Page\Storage\ListedPage;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Settings\FontStacks;
use OpenStudio\CmsBundle\Settings\SiteFonts;
use OpenStudio\CmsBundle\Settings\SiteStyles;
use OpenStudio\CmsBundle\Settings\SiteStylesCss;
use OpenStudio\CmsBundle\Settings\Style\StyleChoices;
use OpenStudio\CmsBundle\Settings\Style\StyleKind;
use OpenStudio\CmsBundle\Settings\Style\ThemeSetting;
use OpenStudio\CmsBundle\Settings\Style\ThemeSettings;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * What the screen of the styles draws: the settings of the theme in groups an administrator recognises, the fonts they
 * may take, the texts whose contrast is watched and the pages the preview offers. The labels are English, translated
 * where they are drawn.
 *
 * @phpstan-type Setting array{variable: string, kind: string, label: string, written: string, value: string, choice: string}
 */
final readonly class SiteStylesScreen
{
    /** Pages the preview offers by name; the links of the page on display lead to the others. */
    private const int PAGES = 200;

    /** The colours of Flexy, in the groups of its toolkit. */
    private const array COLORS = [
        'Brand' => [
            'dark' => 'Dark',
            'base' => 'Main',
            'medium' => 'Medium',
            'light' => 'Light',
            'lighter' => 'Lighter',
            'lightest' => 'Lightest',
            'focus' => 'Outline of the active element',
        ],
        'Neutrals' => [
            'black' => 'Black',
            'grey-darker' => 'Grey, darker',
            'grey-dark' => 'Grey, dark',
            'grey' => 'Grey',
            'grey-lighter' => 'Grey, lighter',
            'grey-lightest' => 'Grey, lightest',
            'white' => 'White',
        ],
        'States' => [
            'error-dark' => 'Error, dark',
            'error' => 'Error',
            'error-light' => 'Error, light',
            'error-lightest' => 'Error, lightest',
            'success-dark' => 'Success, dark',
            'success' => 'Success',
            'success-lightest' => 'Success, lightest',
            'warning-dark' => 'Warning, dark',
            'warning' => 'Warning',
            'warning-lightest' => 'Warning, lightest',
            'validated' => 'Validated',
            'validated-lightest' => 'Validated, lightest',
            'informative' => 'Information',
            'informative-lightest' => 'Information, lightest',
            'processing' => 'In progress',
            'processing-lightest' => 'In progress, lightest',
        ],
    ];

    private const array FONTS = [
        '--font-sans' => 'Main font',
        '--font-roboto' => 'Second font',
        '--font-condensed' => 'Font of the labels',
    ];

    private const array BUTTONS = [
        '--font-size-button-l' => 'Large button',
        '--font-size-button-m' => 'Medium button',
        '--font-size-button-s' => 'Small button',
    ];

    /** A text, its background and what a visitor reads there. */
    private const array CONTRASTS = [
        ['--color-black', '--color-white', 'The text of the pages'],
        ['--color-grey-dark', '--color-white', 'The secondary texts'],
        ['--color-grey', '--color-white', 'The quiet texts'],
        ['--color-white', '--color-black', 'The main buttons'],
        ['--color-white', '--color-grey-dark', 'The main buttons, under the pointer'],
        ['--color-black', '--color-base', 'The texts on the main colour of the brand'],
        ['--color-black', '--color-lightest', 'The texts on the lightest colour of the brand'],
        ['--color-error', '--color-white', 'The error messages'],
    ];

    public function __construct(
        private ThemeSettings $theme,
        private SiteStyles $styles,
        private SiteStylesCss $css,
        private SiteFonts $files,
        private FontStacks $stacks,
        private UrlGeneratorInterface $urls,
        private PageRows $pages,
        private PublicPageUrls $pageUrls,
    ) {
    }

    /**
     * @return array{
     *     colors: list<array{label: string, settings: list<Setting>}>,
     *     fonts: list<Setting>,
     *     headings: list<array{level: int, weight: ?Setting, desktop: list<Setting>, mobile: list<Setting>}>,
     *     paragraphs: list<array{label: string, number: ?int, settings: list<Setting>}>,
     *     buttons: list<Setting>,
     *     contrasts: list<array{text: string, background: string, label: string}>,
     * }
     */
    public function settings(): array
    {
        $theme = $this->theme->all();
        $choices = $this->styles->choices();
        $setting = static fn (string $variable, string $label): ?array => isset($theme[$variable]) ? self::describe($theme[$variable], $label, $choices) : null;

        return [
            'colors' => self::colors($theme, $choices),
            'fonts' => array_values(array_map(
                static fn (ThemeSetting $font): array => self::describe($font, self::FONTS[$font->variable] ?? self::nameOf($font->variable, '--font-'), $choices),
                array_filter($theme, static fn (ThemeSetting $one): bool => StyleKind::Font === $one->kind),
            )),
            'headings' => self::headings($setting),
            'paragraphs' => self::paragraphs($setting),
            'buttons' => array_values(array_filter(array_map($setting, array_keys(self::BUTTONS), self::BUTTONS))),
            'contrasts' => array_values(array_map(
                static fn (array $pair): array => ['text' => $pair[0], 'background' => $pair[1], 'label' => $pair[2]],
                array_filter(self::CONTRASTS, static fn (array $pair): bool => isset($theme[$pair[0]], $theme[$pair[1]])),
            )),
        ];
    }

    /**
     * What a font setting may take, each with the CSS it stands for.
     *
     * @return array{theme: list<array{choice: string, label: string, css: string}>, files: list<array{choice: string, label: string, css: string, file: string, url: string}>, stacks: list<array{choice: string, label: string, css: string}>}
     */
    public function fontChoices(): array
    {
        $theme = [];
        $stacks = [];

        foreach ($this->theme->fonts() as $variable => $css) {
            $theme[] = ['choice' => 'theme:'.$variable, 'label' => trim(explode(',', $css)[0], '"\' '), 'css' => $css];
        }

        foreach ($this->stacks->labels() as $key => $label) {
            $stacks[] = ['choice' => 'stack:'.$key, 'label' => $label, 'css' => (string) $this->stacks->css($key)];
        }

        return ['theme' => $theme, 'files' => array_map($this->fontFile(...), $this->files->all()), 'stacks' => $stacks];
    }

    /**
     * An uploaded font, as the choice of a setting.
     *
     * @return array{choice: string, label: string, css: string, file: string, url: string}
     */
    public function fontFile(string $file): array
    {
        $url = $this->urls->generate('cms.site_font', ['file' => $file]);

        return [
            'choice' => 'file:'.$file,
            'label' => SiteStylesCss::familyOf($file),
            'css' => (string) $this->css->fontOf('file:'.$file, [$file => $url], []),
            'file' => $file,
            'url' => $url,
        ];
    }

    /**
     * The pages online in a language, by title, each by its path: the preview shows them on the address of the back
     * office, the only one whose pages its script may reach.
     *
     * @return list<array{title: string, path: string}>
     */
    public function pages(string $locale): array
    {
        $now = new \DateTimeImmutable();
        $live = array_filter($this->pages->publishedListing($locale), static fn (ListedPage $listed): bool => $listed->page->isLive($now));
        $addresses = $this->pageUrls->urls(array_values(array_map(static fn (ListedPage $listed): int => $listed->page->id, $live)), $locale);
        $pages = [];

        foreach ($live as $listed) {
            $path = (string) parse_url($addresses[$listed->page->id] ?? '', \PHP_URL_PATH);

            // The home page has an entry of its own.
            if ('' !== trim($path, '/')) {
                $pages[] = ['title' => (string) $listed->texts->title, 'path' => $path];
            }
        }

        usort($pages, static fn (array $one, array $other): int => strnatcasecmp($one['title'], $other['title']));

        return \array_slice($pages, 0, self::PAGES);
    }

    /**
     * @param array<string, ThemeSetting> $theme
     *
     * @return list<array{label: string, settings: list<Setting>}>
     */
    private static function colors(array $theme, StyleChoices $choices): array
    {
        $left = array_filter($theme, static fn (ThemeSetting $one): bool => StyleKind::Color === $one->kind);
        $groups = [];

        foreach (self::COLORS as $group => $colors) {
            $settings = [];

            foreach ($colors as $name => $label) {
                if (isset($left['--color-'.$name])) {
                    $settings[] = self::describe($left['--color-'.$name], $label, $choices);
                    unset($left['--color-'.$name]);
                }
            }

            if ([] !== $settings) {
                $groups[] = ['label' => $group, 'settings' => $settings];
            }
        }

        // The colours of a theme that is not Flexy, or that adds its own.
        if ([] !== $left) {
            $groups[] = ['label' => 'Other colours of the theme', 'settings' => array_values(array_map(
                static fn (ThemeSetting $color): array => self::describe($color, self::nameOf($color->variable, '--color-'), $choices),
                $left,
            ))];
        }

        return $groups;
    }

    /**
     * @param \Closure(string, string): ?Setting $setting
     *
     * @return list<array{level: int, weight: ?Setting, desktop: list<Setting>, mobile: list<Setting>}>
     */
    private static function headings(\Closure $setting): array
    {
        $headings = [];

        foreach (range(1, 6) as $level) {
            $heading = [
                'level' => $level,
                'weight' => $setting('--font-weight-h'.$level, 'Weight'),
                'desktop' => array_values(array_filter([$setting('--font-size-h'.$level.'-d', 'Size'), $setting('--line-height-h'.$level.'-d', 'Line height')])),
                'mobile' => array_values(array_filter([$setting('--font-size-h'.$level.'-m', 'Size'), $setting('--line-height-h'.$level.'-m', 'Line height')])),
            ];

            if (null !== $heading['weight'] || [] !== $heading['desktop'] || [] !== $heading['mobile']) {
                $headings[] = $heading;
            }
        }

        return $headings;
    }

    /**
     * @param \Closure(string, string): ?Setting $setting
     *
     * @return list<array{label: string, number: ?int, settings: list<Setting>}>
     */
    private static function paragraphs(\Closure $setting): array
    {
        $paragraphs = [];

        foreach (range(1, 9) as $number) {
            $paragraphs[] = ['label' => 'Paragraph %number%', 'number' => $number, 'settings' => [$setting('--font-size-paragraph-'.$number, 'Size'), $setting('--line-height-paragraph-'.$number, 'Line height')]];
        }

        $paragraphs[] = ['label' => 'Labels', 'number' => null, 'settings' => [$setting('--font-size-indication', 'Size'), $setting('--font-weight-indication', 'Weight')]];
        $paragraphs[] = ['label' => 'Small labels', 'number' => null, 'settings' => [$setting('--font-size-indication-small', 'Size')]];

        $offered = [];

        foreach ($paragraphs as $paragraph) {
            $paragraph['settings'] = array_values(array_filter($paragraph['settings']));

            if ([] !== $paragraph['settings']) {
                $offered[] = $paragraph;
            }
        }

        return $offered;
    }

    /**
     * @return Setting
     */
    private static function describe(ThemeSetting $setting, string $label, StyleChoices $choices): array
    {
        return [
            'variable' => $setting->variable,
            'kind' => $setting->kind->value,
            'label' => $label,
            'written' => $setting->written,
            'value' => $setting->value,
            'choice' => $choices->values[$setting->variable] ?? '',
        ];
    }

    /** The name a theme gave a variable, as words: `--color-brand-2` is "Brand 2". */
    private static function nameOf(string $variable, string $prefix): string
    {
        return ucfirst(str_replace('-', ' ', substr($variable, \strlen($prefix))));
    }
}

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

namespace OpenStudio\CmsBundle\Settings\Style;

use OpenStudio\CmsBundle\Theme\FrontTheme;

/**
 * What the front theme lets a site change, read where the theme declares it: the variables of its `@theme` and `:root`
 * blocks. A file is read in the theme, or in the nearest parent that has it, as every file of a theme.
 *
 * A theme without these files offers nothing, and the screen says so.
 */
final readonly class ThemeSettings
{
    /** Where the variables are declared; Flexy declares its main font beside the typography. */
    public const array FILES = ['assets/styles/variables.css', 'components/Atoms/Typography/Typography.css'];

    /** Where the buttons of Flexy take their size: before 1.5.2, and from 1.6.0 to 1.6.2, they ignore the variables. */
    private const string BUTTONS = 'components/Molecules/Button/Base.css';

    /** What Tailwind declares and a theme points at without declaring it. */
    private const array TAILWIND = [
        '--text-xs' => '0.75rem',
        '--text-sm' => '0.875rem',
        '--text-base' => '1rem',
        '--text-lg' => '1.125rem',
        '--text-xl' => '1.25rem',
        '--text-2xl' => '1.5rem',
        '--font-weight-light' => '300',
        '--font-weight-normal' => '400',
        '--font-weight-medium' => '500',
        '--font-weight-semibold' => '600',
        '--font-weight-bold' => '700',
        '--font-weight-extrabold' => '800',
    ];

    /** A variable that points at a variable, and so on: enough for any theme, and an end to a loop. */
    private const int DEPTH = 8;

    public function __construct(
        private FrontTheme $theme,
    ) {
    }

    /**
     * @return array<string, ThemeSetting> by variable, in the order the theme declares them
     */
    public function all(): array
    {
        $declared = $this->declared();
        $settings = [];

        foreach ($declared as $variable => $written) {
            $kind = StyleKind::of($variable);
            $value = null === $kind ? null : self::read($kind, self::resolve($written, $declared));

            if (null !== $kind && null !== $value && $this->isRead($variable)) {
                $settings[$variable] = new ThemeSetting($variable, $kind, $written, $value);
            }
        }

        return $settings;
    }

    /**
     * The fonts of the theme, for the choice that takes one of them in the place of another.
     *
     * @return array<string, string> the list of families, by variable
     */
    public function fonts(): array
    {
        return array_map(
            static fn (ThemeSetting $setting): string => $setting->value,
            array_filter($this->all(), static fn (ThemeSetting $setting): bool => StyleKind::Font === $setting->kind),
        );
    }

    /**
     * @return array<string, string>
     */
    private function declared(): array
    {
        $declared = [];

        foreach (self::FILES as $file) {
            $declared += self::variablesIn($this->cssOf($file) ?? '');
        }

        return $declared;
    }

    /** A setting that changes nothing is not offered: the size of a button its component does not read. */
    private function isRead(string $variable): bool
    {
        if (!str_starts_with($variable, '--font-size-button-')) {
            return true;
        }

        $buttons = $this->cssOf(self::BUTTONS);

        // A theme with buttons of its own reads what it declares, as for every other variable.
        return null === $buttons || 1 === preg_match('/var\(\s*'.$variable.'\s*[,)]/', $buttons);
    }

    /** A stylesheet of the nearest theme that has it, without its comments. */
    private function cssOf(string $file): ?string
    {
        foreach ($this->theme->directories() as $directory) {
            $path = rtrim($directory, '/\\').\DIRECTORY_SEPARATOR.$file;

            if (is_file($path)) {
                return (string) preg_replace('#/\*.*?\*/#s', '', (string) file_get_contents($path));
            }
        }

        return null;
    }

    /**
     * @return array<string, string>
     */
    private static function variablesIn(string $css): array
    {
        preg_match_all('/(?:@theme[^{};]*|:root\s*)\{([^{}]*)\}/', $css, $blocks);
        $variables = [];

        foreach ($blocks[1] as $block) {
            preg_match_all('/(--[a-z][a-z0-9-]*)\s*:\s*([^;]+);/', $block, $declarations, \PREG_SET_ORDER);

            foreach ($declarations as $declaration) {
                // Declared twice, the last one wins, as in a browser.
                $variables[$declaration[1]] = trim((string) preg_replace('/\s+/', ' ', $declaration[2]));
            }
        }

        return $variables;
    }

    /**
     * @param array<string, string> $declared
     */
    private static function resolve(string $value, array $declared): string
    {
        for ($depth = 0; $depth < self::DEPTH && 1 === preg_match('/^var\(\s*(--[a-z0-9-]+)\s*\)$/D', $value, $match); ++$depth) {
            $value = $declared[$match[1]] ?? self::TAILWIND[$match[1]] ?? '';
        }

        return $value;
    }

    /** The value in the form the screen shows, or null when it is not a plain one (`clamp()`, `oklch()`, `initial`). */
    private static function read(StyleKind $kind, string $value): ?string
    {
        if (StyleKind::Color === $kind) {
            $value = strtolower($value);

            if (1 === preg_match('/^#([0-9a-f])([0-9a-f])([0-9a-f])$/D', $value, $digits)) {
                $value = '#'.$digits[1].$digits[1].$digits[2].$digits[2].$digits[3].$digits[3];
            }
        }

        $plain = match ($kind) {
            StyleKind::Color => '/^#[0-9a-f]{6}$/D',
            StyleKind::Size => '/^\d*\.?\d+(?:rem|px)$/D',
            StyleKind::LineHeight => '/^\d*\.?\d+(?:rem|px)?$/D',
            StyleKind::Weight => '/^[1-9]00$/D',
            StyleKind::Font => '/^[\w\s"\',.-]+$/D',
        };

        return 1 === preg_match($plain, $value) && 'initial' !== $value ? $value : null;
    }
}

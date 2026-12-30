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

namespace OpenStudio\CmsBundle\Tests\Unit\Settings;

use OpenStudio\CmsBundle\Settings\Style\StyleKind;
use OpenStudio\CmsBundle\Settings\Style\ThemeSetting;
use OpenStudio\CmsBundle\Settings\Style\ThemeSettings;
use OpenStudio\CmsBundle\Tests\Support\InMemoryFrontTheme;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

/**
 * What a theme lets a site change, read in the files where it declares its variables.
 */
final class ThemeSettingsTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().\DIRECTORY_SEPARATOR.'theme-settings-'.bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->directory);
    }

    public function testTheVariablesOfTheThemeAreOfferedWithWhatTheyComeTo(): void
    {
        $settings = $this->settings(<<<'CSS'
            @theme {
              --color-*: initial;
              --color-dark: #FF4822; /* the brand */
              --color-white: #fff;
              --color-focus: var(--color-dark);
              /* --color-gone: #123456; */
              --font-roboto: "Roboto", sans-serif;
              --font-size-paragraph-1: var(--text-lg);
              --line-height-paragraph-1: 1.6875rem;
              --font-weight-h1: 800;
              --font-size-h1-d: 2.375rem;
              --font-size-h1-m: .5rem;
            }
            CSS);

        self::assertSame([
            '--color-dark' => ['color', '#FF4822', '#ff4822'],
            '--color-white' => ['color', '#fff', '#ffffff'],
            '--color-focus' => ['color', 'var(--color-dark)', '#ff4822'],
            '--font-roboto' => ['font', '"Roboto", sans-serif', '"Roboto", sans-serif'],
            '--font-size-paragraph-1' => ['size', 'var(--text-lg)', '1.125rem'],
            '--line-height-paragraph-1' => ['line-height', '1.6875rem', '1.6875rem'],
            '--font-weight-h1' => ['weight', '800', '800'],
            '--font-size-h1-d' => ['size', '2.375rem', '2.375rem'],
            '--font-size-h1-m' => ['size', '.5rem', '.5rem'],
        ], array_map(static fn (ThemeSetting $setting): array => [$setting->kind->value, $setting->written, $setting->value], $settings->all()));
        self::assertSame(['--font-roboto' => '"Roboto", sans-serif'], $settings->fonts());
    }

    public function testWhatTheScreenCannotShowIsNotOffered(): void
    {
        $settings = $this->settings(<<<'CSS'
            @theme {
              --color-night: oklch(20% 0.1 250);
              --color-lost: var(--color-nowhere);
              --color-loop: var(--color-loop);
              --font-size-h1-d: clamp(1rem, 4vw, 3rem);
              --font-family-paragraph-1: var(--font-sans);
              --radius-large: 1rem;
            }
            .card { --color-card: #ffffff; }
            CSS);

        self::assertSame([], $settings->all());
    }

    public function testTheSizeOfAButtonIsOfferedOnlyWhenTheButtonOfTheThemeReadsIt(): void
    {
        $variables = '@theme { --font-size-button-m: 0.875rem; --font-size-button-s: 0.75rem; }';
        $offered = fn (): array => array_keys($this->settings($variables)->all());

        self::assertSame(['--font-size-button-m', '--font-size-button-s'], $offered(), 'A theme with buttons of its own reads what it declares.');

        $this->write('theme/components/Molecules/Button/Base.css', '/* var(--font-size-button-m) */ @theme inline { --button-font-size: var(--text-sm); }');
        self::assertSame([], $offered());

        $this->write('theme/components/Molecules/Button/Base.css', '@theme inline { --button-font-size: var(--font-size-button-m); }');
        self::assertSame(['--font-size-button-m'], $offered());
    }

    public function testTheButtonOfTheNearestThemeDecides(): void
    {
        $this->write('parent/assets/styles/variables.css', '@theme { --font-size-button-m: 0.875rem; }');
        $this->write('parent/components/Molecules/Button/Base.css', '.button { font-size: var(--font-size-button-m); }');
        $this->write('child/components/Molecules/Button/Base.css', '.button { font-size: var(--text-sm); }');

        self::assertSame([], (new ThemeSettings(new InMemoryFrontTheme([$this->directory.'/child', $this->directory.'/parent'])))->all());
    }

    public function testEachFileIsReadInTheNearestThemeThatHasIt(): void
    {
        $this->write('child/assets/styles/variables.css', ':root { --color-base: #111111; }');
        $this->write('parent/assets/styles/variables.css', '@theme static { --color-base: #222222; --color-dark: #333333; }');
        $this->write('parent/components/Atoms/Typography/Typography.css', '@theme { --font-sans: "Poppins", sans-serif; }');

        $settings = new ThemeSettings(new InMemoryFrontTheme([$this->directory.'/child', $this->directory.'/parent']));

        self::assertSame(['--color-base' => '#111111', '--font-sans' => '"Poppins", sans-serif'], array_map(static fn (ThemeSetting $setting): string => $setting->value, $settings->all()), 'A file of the theme hides the same file of its parent, whole.');
    }

    public function testAThemeWithoutVariablesOffersNothing(): void
    {
        self::assertSame([], (new ThemeSettings(new InMemoryFrontTheme([$this->directory])))->all());
        self::assertSame([], (new ThemeSettings(new InMemoryFrontTheme()))->all());
    }

    public function testAVariableNobodyOffersHasNoKind(): void
    {
        self::assertNull(StyleKind::of('--spacing-1'));
        self::assertNull(StyleKind::of('color-base'));
        self::assertNull(StyleKind::of("--color-base: red;} body{--color-x\n"));
        self::assertNull(StyleKind::of('--font-size-button-xl'));
    }

    private function settings(string $css): ThemeSettings
    {
        $this->write('theme/assets/styles/variables.css', $css);

        return new ThemeSettings(new InMemoryFrontTheme([$this->directory.'/theme']));
    }

    private function write(string $path, string $css): void
    {
        (new Filesystem())->dumpFile($this->directory.'/'.$path, $css);
    }
}

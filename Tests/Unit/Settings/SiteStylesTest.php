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

use OpenStudio\CmsBundle\Settings\FontStacks;
use OpenStudio\CmsBundle\Settings\SiteFonts;
use OpenStudio\CmsBundle\Settings\SiteStyles;
use OpenStudio\CmsBundle\Settings\Style\StyleChoices;
use OpenStudio\CmsBundle\Tests\Support\InMemorySettingStore;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * What a site chose in the place of its theme: what is accepted, what is online, and the version before.
 */
final class SiteStylesTest extends TestCase
{
    private InMemorySettingStore $store;
    private SiteStyles $styles;

    protected function setUp(): void
    {
        $this->store = new InMemorySettingStore();
        $this->styles = new SiteStyles($this->store, new FontStacks(), new SiteFonts(sys_get_temp_dir().'/no-such-fonts'));
    }

    public function testNothingIsChosenAtFirst(): void
    {
        self::assertTrue($this->styles->isEmpty());
        self::assertNull($this->styles->previousChoices());
        self::assertFalse($this->styles->restorePrevious());
    }

    public function testAPublicationKeepsTheVersionBeforeAndARestorationSwapsThem(): void
    {
        $version = $this->styles->version();
        self::assertTrue($this->styles->publish(self::choices(['--color-base' => '#112233'])));
        self::assertNotSame($version, $this->styles->version(), 'The browsers fetch the stylesheet again.');
        self::assertSame([], $this->styles->previousChoices()?->values, 'The version before the first one is the theme.');

        self::assertTrue($this->styles->publish(self::choices(['--color-base' => '#445566'])));
        self::assertFalse($this->styles->publish(self::choices(['--color-base' => '#445566'])), 'The same again changes nothing.');
        self::assertSame(['--color-base' => '#112233'], $this->styles->previousChoices()?->values);

        self::assertTrue($this->styles->restorePrevious());
        self::assertSame(['--color-base' => '#112233'], $this->styles->choices()->values);
        self::assertTrue($this->styles->restorePrevious());
        self::assertSame(['--color-base' => '#445566'], $this->styles->choices()->values);
    }

    public function testBackToTheThemeIsAVersionLikeAnother(): void
    {
        $this->styles->publish(self::choices(['--font-weight-h1' => '400']));
        $this->styles->publish(StyleChoices::none());

        self::assertTrue($this->styles->isEmpty());
        self::assertSame(['--font-weight-h1' => '400'], $this->styles->previousChoices()?->values);
    }

    public function testAFontIsInUseAsLongAsTheVersionBeforeWritesWithIt(): void
    {
        $this->styles->publish(self::choices(['--font-sans' => 'file:Recoleta.woff2']));
        $this->styles->publish(StyleChoices::none());
        self::assertSame(['Recoleta.woff2'], $this->styles->fontFilesInUse());

        $this->styles->publish(self::choices(['--color-base' => '#112233']));
        self::assertSame([], $this->styles->fontFilesInUse());
    }

    public function testADamagedSettingReadsAsTheTheme(): void
    {
        $this->store->set(SiteStyles::CHOICES, '{"--color-base":');
        self::assertTrue($this->styles->choices()->isEmpty());

        $this->store->set(SiteStyles::CHOICES, '{"--color-base":"red;}body{display:none","--color-dark":"#010203"}');
        self::assertSame(['--color-dark' => '#010203'], $this->styles->choices()->values);
    }

    /**
     * @return iterable<string, array{string, mixed, bool}>
     */
    public static function values(): iterable
    {
        yield 'a colour' => ['--color-base', '#a1b2c3', true];
        yield 'a colour by name' => ['--color-base', 'red', false];
        yield 'a colour that closes the rule' => ['--color-base', '#a1b2c3;}', false];
        yield 'a colour followed by a new line' => ['--color-base', "#a1b2c3\n", false];
        yield 'a size' => ['--font-size-h1-d', '2.375rem', true];
        yield 'a size of nothing' => ['--font-size-h1-d', '0rem', false];
        yield 'a size without a unit' => ['--font-size-h1-d', '12', false];
        yield 'a size too long to be one' => ['--font-size-h1-d', '123456rem', false];
        yield 'a line height as a length' => ['--line-height-h1-d', '3rem', true];
        yield 'a line height as a ratio' => ['--line-height-h1-d', '1.5', true];
        yield 'a weight' => ['--font-weight-h1', '900', true];
        yield 'a weight between two' => ['--font-weight-h1', '450', false];
        yield 'a stack' => ['--font-sans', 'stack:garamond', true];
        yield 'a stack nobody made' => ['--font-sans', 'stack:comic', false];
        yield 'a font file' => ['--font-sans', 'file:Recoleta-Bold.woff2', true];
        yield 'a font file elsewhere' => ['--font-sans', 'file:../Recoleta.woff2', false];
        yield 'another font of the theme' => ['--font-sans', 'theme:--font-roboto', true];
        yield 'a colour in the place of a font' => ['--font-sans', 'theme:--color-base', false];
        yield 'a font as CSS' => ['--font-sans', 'Arial', false];
        yield 'a variable nobody offers' => ['--spacing-1', '1rem', false];
        yield 'not a text' => ['--color-base', ['#a1b2c3'], false];
    }

    #[DataProvider('values')]
    public function testAChoiceHasTheShapeOfItsKindOrIsRefused(string $variable, mixed $value, bool $accepted): void
    {
        self::assertSame($accepted ? [$variable => $value] : [], self::choices([$variable => $value])->values);
        self::assertSame($accepted ? [] : [$variable], StyleChoices::refusedIn([$variable => $value], new FontStacks()));
    }

    public function testAFontFileIsRenamedOrGivenBackToTheTheme(): void
    {
        $choices = self::choices(['--font-sans' => 'file:A.woff2', '--font-roboto' => 'file:B.woff2', '--color-base' => '#112233']);

        self::assertSame(['--color-base' => '#112233', '--font-roboto' => 'file:A.woff2', '--font-sans' => 'file:B.woff2'], $choices->withFontFiles(['A.woff2' => 'B.woff2', 'B.woff2' => 'A.woff2'])->values, 'Each is renamed once.');
        self::assertSame(['--color-base', '--font-roboto'], array_keys($choices->withFontFiles(['A.woff2' => null])->values));
    }

    /**
     * @param array<string, mixed> $values
     */
    private static function choices(array $values): StyleChoices
    {
        return StyleChoices::fromArray($values, new FontStacks());
    }
}

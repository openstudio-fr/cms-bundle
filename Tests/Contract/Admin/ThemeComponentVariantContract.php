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

namespace OpenStudio\CmsBundle\Tests\Contract\Admin;

use OpenStudio\CmsBundle\Content\Site\SiteComponentRepository;
use OpenStudio\CmsBundle\Security\AccessLevel;
use OpenStudio\CmsBundle\Security\CmsResources;

/**
 * A variant of a component of the theme, made from its screen: played beside ComponentScreenContract, whose requests and
 * ports it uses, by a host whose theme opens a component that can have a variant and one that cannot.
 */
trait ThemeComponentVariantContract
{
    /** A component of the theme whose every prop a component of the site can hold. */
    abstract protected function aThemeComponent(): string;

    /** @return array{string, string} a component of the theme that can have no variant, and the prop that prevents it */
    abstract protected function aThemeComponentWithoutVariant(): array;

    public function testAVariantOfAComponentOfTheThemeIsAPrototypeThatDrawsItAlike(): void
    {
        $source = $this->aThemeComponent();
        $screen = $this->openScreen(self::COMPONENTS.'/'.$source);

        self::assertSame(1, $screen->filterXPath('//button[@data-testid="cms-theme-component-variant-open"][not(@disabled)]')->count());
        self::assertSame(1, $screen->filterXPath('//dialog[@id="cms-theme-component-variant"]//form[@data-testid="cms-theme-component-variant-form"]')->count());

        self::assertSame(302, $this->makeAVariant($source, 'VariantDark'));
        self::assertSame(self::COMPONENTS.'/Site:VariantDark', parse_url($this->lastLocation(), \PHP_URL_PATH));

        $variant = $this->siteComponents()->find('VariantDark');
        self::assertNotNull($variant);
        self::assertSame('Dark variant', $variant->label);
        self::assertSame(SiteComponentRepository::STATUS_DRAFT, $this->siteComponents()->status('VariantDark'), 'A variant is a prototype.');

        $this->sectionCatalog()->reset();
        $original = $this->sectionCatalog()->find($source);
        $section = $this->sectionCatalog()->find('Site:VariantDark');
        self::assertNotNull($original);
        self::assertNotNull($section);
        $drawn = $original->render($original->normalizeProps($original->sample()), $this->locale());

        self::assertNotSame('', trim($drawn));
        self::assertSame('<div class="cms-site cms-site--variant-dark cms-site-bare">'.$drawn.'</div>', $section->render($section->normalizeProps($section->sample()), $this->locale()), 'The markup of the theme, inside the element its styles are held to.');
    }

    public function testAVariantAndItsSourceNameEachOther(): void
    {
        $source = $this->aThemeComponent();
        $this->makeAVariant($source, 'VariantDark');

        $draws = $this->openScreen(self::COMPONENTS.'/Site:VariantDark')->filterXPath('//*[@data-testid="cms-site-component-draws"]//a');
        self::assertSame(1, $draws->count());
        self::assertSame(self::COMPONENTS.'/'.$source, rawurldecode((string) parse_url((string) $draws->attr('href'), \PHP_URL_PATH)));

        $callers = $this->openScreen(self::COMPONENTS.'/'.$source)->filterXPath('//*[@data-testid="cms-site-component-callers"]//a');
        self::assertSame('Dark variant', $callers->text(''));
        self::assertStringContainsString('Dark variant', $this->openScreen(self::COMPONENTS)->filterXPath(\sprintf('//*[@data-testid="cms-component-callers-%s"]', $source))->text(''), 'The list too.');
    }

    public function testPuttingTheSourceAwayNamesItsVariantsBeforeAndAfter(): void
    {
        $source = $this->aThemeComponent();
        $switch = \sprintf('//*[@data-testid="cms-component-toggle-%s"]', $source);
        self::assertStringNotContainsString('confirm', (string) $this->openScreen(self::COMPONENTS)->filterXPath($switch)->attr('onchange'), 'Nothing draws it yet.');

        $this->makeAVariant($source, 'VariantDark');
        self::assertStringContainsString('confirm', (string) $this->openScreen(self::COMPONENTS)->filterXPath($switch)->attr('onchange'));
        self::assertStringContainsString('one\u0020component', (string) $this->lastScreen()->filterXPath($switch)->attr('onchange'));

        self::assertSame(302, $this->sendRequest('POST', self::COMPONENTS.'/availability', ['_token' => $this->scriptToken($this->lastScreen()), 'component' => $source, 'offered' => '0']));
        self::assertStringContainsString('is drawn by Dark variant, which now draws nothing in its place.', $this->sayings($this->followTheRedirect()));

        self::assertStringNotContainsString('confirm', (string) $this->openScreen(self::COMPONENTS)->filterXPath($switch)->attr('onchange'), 'Offering it again takes nothing away.');
        self::assertSame(1, $this->openScreen(self::COMPONENTS.'/Site:VariantDark')->filterXPath('//*[@data-testid="cms-site-component-draws"]//*[contains(@class, "text-danger")]')->count(), 'The variant says that it draws nothing there.');

        $put = $this->openScreen(self::COMPONENTS.'/'.$source);
        self::assertSame(1, $put->filterXPath('//button[@data-testid="cms-theme-component-variant-open"][@disabled]')->count(), 'No other variant is offered.');
        self::assertSame(302, $this->makeAVariant($source, 'VariantLight'));
        self::assertNull($this->siteComponents()->find('VariantLight'));
    }

    public function testAComponentWithAPropThatCannotBeCarriedSaysWhichAndIsRefusedByTheServerToo(): void
    {
        [$source, $prop] = $this->aThemeComponentWithoutVariant();
        $screen = $this->openScreen(self::COMPONENTS.'/'.$source);

        $button = $screen->filterXPath('//button[@data-testid="cms-theme-component-variant-open"][@disabled]');
        self::assertSame(1, $button->count());
        self::assertStringContainsString($prop, $screen->filterXPath(\sprintf('//*[@id="%s"]', $button->attr('aria-describedby')))->text(''));
        self::assertSame(0, $screen->filterXPath('//*[@data-testid="cms-theme-component-variant-form"]')->count());

        self::assertSame(302, $this->makeAVariant($source, 'VariantDark'));
        self::assertSame(self::COMPONENTS.'/'.$source, rawurldecode((string) parse_url($this->lastLocation(), \PHP_URL_PATH)));
        self::assertStringContainsString($prop, $this->sayings($this->followTheRedirect()));
        self::assertNull($this->siteComponents()->find('VariantDark'));
    }

    public function testAVariantUnderACodeTakenOrMalformedLeavesNothingBehind(): void
    {
        $source = $this->aThemeComponent();
        $this->makeAVariant($source, 'VariantDark');
        $before = $this->siteComponents()->find('VariantDark');

        foreach (['VariantDark', 'lowercase', ''] as $code) {
            self::assertSame(302, $this->makeAVariant($source, $code, 'Another'));
            self::assertSame(self::COMPONENTS.'/'.$source, rawurldecode((string) parse_url($this->lastLocation(), \PHP_URL_PATH)), '"'.$code.'" is refused.');
        }

        self::assertEquals($before, $this->siteComponents()->find('VariantDark'), 'The component of that code is as it was.');
        self::assertNull($this->siteComponents()->find('lowercase'));
    }

    public function testOnlyAComponentOfTheThemeHasAVariantByThisAddress(): void
    {
        self::assertSame(404, $this->makeAVariant('cms:richtext', 'VariantDark', from: self::COMPONENTS));
        self::assertSame(404, $this->makeAVariant('Molecules:Nowhere:Base', 'VariantDark', from: self::COMPONENTS));
        self::assertSame(0, $this->openScreen(self::COMPONENTS.'/cms:richtext')->filterXPath('//*[@data-testid="cms-theme-component-variant-open"]')->count());
    }

    public function testMakingAVariantTakesTheRightToMakeAComponentAndTheToken(): void
    {
        $source = $this->aThemeComponent();
        self::assertSame(403, $this->sendRequest('POST', self::SITE.'/variant', ['component' => $source, 'code' => 'VariantDark', 'label' => 'Dark variant']), 'Without the token.');

        $this->signInWithRights([CmsResources::SETTINGS => [AccessLevel::View, AccessLevel::Update]]);

        self::assertSame(0, $this->openScreen(self::COMPONENTS.'/'.$source)->filterXPath('//*[@data-testid="cms-theme-component-variant-open"] | //*[@data-testid="cms-theme-component-variant-form"]')->count());
        self::assertSame(403, $this->makeAVariant($source, 'VariantDark'));
        self::assertNull($this->siteComponents()->find('VariantDark'));
    }

    private function makeAVariant(string $source, string $code, string $label = 'Dark variant', ?string $from = null): int
    {
        $token = $this->scriptToken($this->openScreen($from ?? self::COMPONENTS.'/'.$source));

        return $this->sendRequest('POST', self::SITE.'/variant', ['_token' => $token, 'component' => $source, 'code' => $code, 'label' => $label]);
    }
}

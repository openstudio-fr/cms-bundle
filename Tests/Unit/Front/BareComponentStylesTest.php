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

namespace OpenStudio\CmsBundle\Tests\Unit\Front;

use OpenStudio\CmsBundle\Content\Site\SiteComponentSection;
use PHPUnit\Framework\TestCase;

/**
 * A component of the site that only draws one of the theme takes the place of
 * the original: neither the width of the components of the site, nor the
 * layout of a page of blocks where the original gets the one of a document.
 */
final class BareComponentStylesTest extends TestCase
{
    public function testItNeverMakesAPageOfBlocksOfAPageOfTheTheme(): void
    {
        $css = $this->css();

        self::assertGreaterThan(5, substr_count($css, '[class*="cms-"]'));
        self::assertSame(
            substr_count($css, '[class*="cms-"]'),
            substr_count($css, \sprintf('[class*="cms-"]:not(:where(.%s))', SiteComponentSection::BARE_CLASS)),
            'Every rule of a page without a block leaves it out, at the weight it had.',
        );
    }

    public function testItGivesUpTheWidthOfTheComponentsOfTheSite(): void
    {
        $css = $this->css();
        $site = strpos($css, "  .cms-site {\n");
        $bare = strpos($css, \sprintf("  .%s {\n", SiteComponentSection::BARE_CLASS));

        self::assertIsInt($site);
        self::assertIsInt($bare);
        self::assertGreaterThan($site, $bare, 'At the same weight, the last rule wins.');
        self::assertMatchesRegularExpression('/^  \.cms-site-bare \{\s*display: flex;\s*flex-direction: column;\s*gap: inherit;\s*margin-inline: 0;\s*width: auto;\s*\}/', substr($css, $bare));
    }

    private function css(): string
    {
        return (string) file_get_contents(\dirname(__DIR__, 3).'/assets/blocks.css');
    }
}

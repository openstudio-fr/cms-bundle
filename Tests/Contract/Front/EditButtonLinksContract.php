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

namespace OpenStudio\CmsBundle\Tests\Contract\Front;

use OpenStudio\CmsBundle\Front\EditButtonLinks;
use Symfony\Component\HttpFoundation\Request;

/**
 * Where the edit button of the site leads, on every host: the content screen of a page, opened on the language
 * the site is read in; and the document of a catalogue item only where the host has one printed on the page.
 *
 * A host writes the language its own way (Thelia `edit_language_id=<id>`, a Symfony host `edit_locale=<locale>`),
 * which is the one thing each host's test says.
 */
trait EditButtonLinksContract
{
    abstract protected function links(): EditButtonLinks;

    /**
     * The query of the address of a screen that names the edited language, as the host writes it.
     *
     * @return array<string, string>
     */
    abstract protected function languageQueryOf(string $locale): array;

    /**
     * The two languages the host serves.
     *
     * @return array{0: string, 1: string}
     */
    abstract protected function twoLocalesOfTheSite(): array;

    public function testAPageLeadsToItsContentScreenInTheLanguageGiven(): void
    {
        foreach ($this->twoLocalesOfTheSite() as $locale) {
            $address = $this->links()->ofPage(4821, $locale);

            self::assertSame('/admin/cms/pages/4821/content', parse_url($address, \PHP_URL_PATH), $locale);
            parse_str((string) parse_url($address, \PHP_URL_QUERY), $query);
            self::assertSame($this->languageQueryOf($locale), $query, 'The language is named the way the host names it: '.$locale);
        }
    }

    public function testTwoLanguagesGiveTwoAddresses(): void
    {
        [$first, $second] = $this->twoLocalesOfTheSite();

        self::assertNotSame($this->links()->ofPage(4821, $first), $this->links()->ofPage(4821, $second));
    }

    public function testARequestThatPrintedNoDocumentOfAnItemLeadsNowhere(): void
    {
        [$locale] = $this->twoLocalesOfTheSite();
        $aProductPage = Request::create('/fiche-de-test?product_id=4821');
        $aProductPage->attributes->set('_view', 'product');

        self::assertNull($this->links()->ofCatalogueItem(Request::create('/'), $locale), 'A page about no item.');
        self::assertNull($this->links()->ofCatalogueItem($aProductPage, $locale), 'A page of an item whose document was not printed.');
    }
}

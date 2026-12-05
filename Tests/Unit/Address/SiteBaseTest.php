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

namespace OpenStudio\CmsBundle\Tests\Unit\Address;

use OpenStudio\CmsBundle\Address\SiteBase;
use OpenStudio\CmsBundle\Locale\Language;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use OpenStudio\CmsBundle\Tests\Support\InMemoryHostValues;
use OpenStudio\CmsBundle\Tests\Support\InMemoryLanguages;

/**
 * The base a visitor reaches the site on, in each of its steps.
 */
final class SiteBaseTest extends TestCase
{
    public function testTheDomainOfAnActiveLanguageComesFirst(): void
    {
        $base = $this->base('https://site.example', [new Language('fr_FR', 'fr', 'F', 'https://fr.example'), new Language('en_US', 'en', 'E', 'https://en.example')], 'http://request.example/');

        self::assertSame('https://fr.example', $base->of('fr_FR'));
        self::assertSame('https://en.example', $base->of('en_US'));
        self::assertSame('https://en.example/img/a.png', $base->absolute('/img/a.png', 'en_US'));
    }

    public function testTheDomainOfALanguageSwitchedOffOrUnknownIsNotUsed(): void
    {
        $base = $this->base('https://site.example', [new Language('fr_FR', 'fr', 'F'), new Language('de_DE', 'de', 'D', 'https://de.example', active: false)]);

        self::assertSame('https://site.example', $base->of('de_DE'), 'Switched off.');
        self::assertSame('https://site.example', $base->of('fr_FR'), 'No domain of its own.');
        self::assertSame('https://site.example', $base->of('xx_XX'), 'Unknown.');
    }

    public function testTheAddressOfTheSiteComesBeforeTheRequest(): void
    {
        $base = $this->base('https://site.example/shop/', [new Language('fr_FR', 'fr', 'F')], 'http://request.example');

        self::assertSame('https://site.example/shop/', $base->of('fr_FR'));
        self::assertSame('https://site.example/shop/img/a.png', $base->absolute('img/a.png', 'fr_FR'), 'One slash, whatever the two sides carry.');
    }

    public function testWithoutAnAddressOfTheSiteTheSchemeAndHostOfTheRequestAreUsed(): void
    {
        $base = $this->base('', [new Language('fr_FR', 'fr', 'F')], 'http://request.example:8080/a/b?c=d');

        self::assertSame('http://request.example:8080', $base->of('fr_FR'));
        self::assertSame('http://request.example:8080/img/a.png', $base->absolute('/img/a.png', 'fr_FR'));
    }

    public function testWithNothingAtAllThePathStaysAsItIs(): void
    {
        $base = $this->base('', [new Language('fr_FR', 'fr', 'F')]);

        self::assertSame('', $base->of('fr_FR'));
        self::assertSame('/img/a.png', $base->absolute('/img/a.png', 'fr_FR'));
    }

    public function testTheRequestBeingServedIsTheMainOneNotTheCurrentOne(): void
    {
        $requests = new RequestStack();
        $requests->push(Request::create('http://main.example/a'));
        $requests->push(Request::create('http://sub.example/b'));
        $base = new SiteBase(new InMemoryHostValues(), new InMemoryLanguages([new Language('fr_FR', 'fr', 'F')]), $requests);

        self::assertSame('http://main.example', $base->of('fr_FR'));
    }

    public function testAPathWithNothingToGoUnderStaysAsItIsWhateverItsFirstCharacter(): void
    {
        $base = $this->base('', [new Language('fr_FR', 'fr', 'F')]);

        self::assertSame('img/a.png', $base->absolute('img/a.png', 'fr_FR'));
    }

    public function testAFullAddressIsNeverRewritten(): void
    {
        $base = $this->base('https://site.example', [new Language('fr_FR', 'fr', 'F')]);

        self::assertSame('HTTPS://CDN.EXAMPLE/a.png', $base->absolute('HTTPS://CDN.EXAMPLE/a.png', 'fr_FR'), 'The scheme is read in any case.');

        self::assertSame('https://cdn.example/a.png', $base->absolute('https://cdn.example/a.png', 'fr_FR'));
        self::assertSame('//cdn.example/a.png', $base->absolute('//cdn.example/a.png', 'fr_FR'));
    }

    public function testASiteUnderASubFolderIsReachedThereWhenTheRequestIsTheOnlyAddressItHas(): void
    {
        $base = $this->base('', [new Language('fr_FR', 'fr', 'F')], 'http://request.example/sub/page', ['SCRIPT_NAME' => '/sub/index.php', 'SCRIPT_FILENAME' => '/sub/index.php']);

        self::assertSame('http://request.example/sub', $base->of('fr_FR'));
        self::assertSame('http://request.example/sub/img/a.png', $base->absolute('/img/a.png', 'fr_FR'));
        self::assertSame('http://request.example/sub/atelier', $base->absolute('atelier', 'fr_FR'));
    }

    public function testTheFolderOfTheRequestIsNotAddedToAnAddressTheHostGaveOrToADomain(): void
    {
        $server = ['SCRIPT_NAME' => '/sub/index.php', 'SCRIPT_FILENAME' => '/sub/index.php'];
        $configured = $this->base('https://site.example/shop', [new Language('fr_FR', 'fr', 'F')], 'http://request.example/sub/page', $server);
        $domain = $this->base('https://site.example', [new Language('fr_FR', 'fr', 'F', 'https://fr.example')], 'http://request.example/sub/page', $server);

        self::assertSame('https://site.example/shop', $configured->of('fr_FR'), 'The address of the site already says where the site is.');
        self::assertSame('https://fr.example', $domain->of('fr_FR'));
        self::assertSame('https://fr.example/atelier', $domain->absolute('/atelier', 'fr_FR'));
    }

    public function testASiteServedAtTheRootOfItsHostHasNoFolderToAdd(): void
    {
        $base = $this->base('', [new Language('fr_FR', 'fr', 'F')], 'http://request.example/page', ['SCRIPT_NAME' => '/index.php', 'SCRIPT_FILENAME' => '/index.php']);

        self::assertSame('http://request.example', $base->of('fr_FR'));
    }

    /**
     * @param list<Language>        $languages
     * @param array<string, string> $server
     */
    private function base(string $siteUrl, array $languages, ?string $requestUrl = null, array $server = []): SiteBase
    {
        $requests = new RequestStack();

        if (null !== $requestUrl) {
            $requests->push(Request::create($requestUrl, 'GET', [], [], [], $server));
        }

        return new SiteBase(new InMemoryHostValues(siteUrl: $siteUrl), new InMemoryLanguages($languages), $requests);
    }
}

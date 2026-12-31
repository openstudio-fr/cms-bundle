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

namespace OpenStudio\CmsBundle\Tests\Contract\Page;

use OpenStudio\CmsBundle\Address\PageUrls;
use OpenStudio\CmsBundle\Address\PublicPageUrls;
use OpenStudio\CmsBundle\Address\SiteBase;
use OpenStudio\CmsBundle\Locale\Language;
use OpenStudio\CmsBundle\Locale\Languages;
use OpenStudio\CmsBundle\Page\AdvertisedLanguages;
use OpenStudio\CmsBundle\Page\Head\PageAlternates;
use OpenStudio\CmsBundle\Page\Head\PageHeads;
use OpenStudio\CmsBundle\Page\PageImage;
use OpenStudio\CmsBundle\Page\PublishedPage;
use OpenStudio\CmsBundle\Page\PublishedPageRepository;
use OpenStudio\CmsBundle\Page\Storage\PagePlace;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Settings\CmsSettings;
use OpenStudio\CmsBundle\Settings\HostValues;
use OpenStudio\CmsBundle\Settings\SettingStore;
use OpenStudio\CmsBundle\Tests\Support\InMemoryHostValues;
use OpenStudio\CmsBundle\Tests\Support\InMemoryLanguages;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * The head of a page, written once: every value a head carries and the rule it comes from, over the
 * ports of a host (pages, contents, addresses, settings) and a site of four languages that the case
 * sets as given. The site is `https://site.example`; the host's own base for the address of a page
 * (`PageUrls`) may differ, so addresses read through it are compared by their path.
 */
trait PageHeadContract
{
    /** @var array<int, array<string, array<string, int|string|null>>> the texts stored by page and locale */
    private array $texts = [];

    abstract protected function pageRows(): PageRows;

    abstract protected function settingStore(): SettingStore;

    abstract protected function publishedPages(): PublishedPageRepository;

    abstract protected function pageUrlsFor(Languages $languages, HostValues $host): PageUrls;

    /**
     * @param array<string, int|string|null> $columns
     */
    abstract protected function storePage(array $columns = []): int;

    /**
     * @param array<string, int|string|null> $columns
     */
    abstract protected function storeTexts(int $pageId, string $locale, array $columns): void;

    /**
     * @param array<string, int|string|null> $columns
     */
    abstract protected function storeContent(int $pageId, string $locale, array $columns): void;

    abstract protected function writeAddress(int $pageId, string $locale, string $address): void;

    public function testTheTitleIsTheMetaTitleElseThePageTitleElseTheNameOfTheSite(): void
    {
        $heads = $this->heads(siteName: 'La boutique');
        $withMeta = $this->aPage(['fr_FR' => ['title' => 'Titre', 'meta_title' => 'Titre pour Google']]);
        $plain = $this->aPage(['fr_FR' => ['title' => 'Autre titre']]);
        $blankMeta = $this->aPage(['fr_FR' => ['title' => 'Troisième', 'meta_title' => '   ']]);
        $untitled = $this->aPage(['fr_FR' => ['title' => '']]);
        $blankTitle = $this->aPage(['fr_FR' => ['title' => '   ']]);

        self::assertSame('Titre pour Google', $heads->of($this->view($withMeta, 'fr_FR'))->title);
        self::assertSame('Autre titre', $heads->of($this->view($plain, 'fr_FR'))->title);
        self::assertSame('Troisième', $heads->of($this->view($blankMeta, 'fr_FR'))->title, 'A blank meta title is none.');
        self::assertSame('La boutique', $heads->of($this->view($untitled, 'fr_FR'))->title);
        self::assertSame('La boutique', $heads->of($this->view($blankTitle, 'fr_FR'))->title, 'A blank page title is none.');
        self::assertSame('', $this->heads(siteName: '  ')->of($this->view($untitled, 'fr_FR'))->title, 'Nor a blank name of the site: nothing is better than blanks.');
    }

    public function testTheDescriptionIsTheMetaDescriptionElseTheOneOfTheSiteNeverTheSummary(): void
    {
        $withMeta = $this->aPage(['fr_FR' => ['title' => 'A', 'meta_description' => 'Pour Google', 'chapo' => 'Le résumé']]);
        $withoutMeta = $this->aPage(['fr_FR' => ['title' => 'B', 'chapo' => 'Le résumé', 'description' => 'Le texte']]);

        $described = $this->heads(siteDescription: 'La boutique en ligne');
        self::assertSame('Pour Google', $described->of($this->view($withMeta, 'fr_FR'))->description);
        self::assertSame('La boutique en ligne', $described->of($this->view($withoutMeta, 'fr_FR', chapo: 'Le résumé', description: 'Le texte'))->description);
        self::assertSame('', $this->heads()->of($this->view($withoutMeta, 'fr_FR', chapo: 'Le résumé'))->description, 'No site description: empty, not the summary.');
        self::assertSame('', $this->heads(siteDescription: '   ')->of($this->view($withoutMeta, 'fr_FR'))->description, 'A blank description of the site is none.');
    }

    public function testTheRobotsMetaAndTheRobotsHeaderOfTheFourCombinations(): void
    {
        $heads = $this->heads();
        $expected = [
            [0, 0, null, null],
            [1, 0, 'noindex, follow', 'noindex'],
            [0, 1, 'index, nofollow', null],
            [1, 1, 'noindex, nofollow', 'noindex, nofollow'],
        ];

        foreach ($expected as [$noindex, $nofollow, $meta, $header]) {
            $page = $this->aPage(['fr_FR' => ['title' => 'T', 'noindex' => $noindex, 'nofollow' => $nofollow]]);
            $head = $heads->of($this->view($page, 'fr_FR'));

            self::assertSame($meta, $head->metaRobots, "noindex $noindex, nofollow $nofollow");
            self::assertSame($header, $head->robotsHeader, "noindex $noindex, nofollow $nofollow");
        }
    }

    public function testTheCanonicalIsTheAddressOfThePageInItsLanguage(): void
    {
        $heads = $this->heads();
        $page = $this->aPage(['fr_FR' => ['title' => 'T'], 'en_US' => ['title' => 'T']]);
        $other = $this->aPage(['fr_FR' => ['title' => 'U']]);

        $french = $heads->of($this->view($page, 'fr_FR'));
        $english = $heads->of($this->view($page, 'en_US'));

        self::assertSame('https://site.example/'.$this->address($page, 'fr_FR'), $french->canonical);
        self::assertSame('https://site.example/'.$this->address($page, 'en_US'), $english->canonical);
        self::assertSame('https://site.example/'.$this->address($other, 'fr_FR'), $heads->of($this->view($other, 'fr_FR'))->canonical);
        self::assertTrue($french->canonicalIsDefault);
    }

    public function testTheHomePageIsOnTheRootOfTheSite(): void
    {
        $home = $this->aPage(['fr_FR' => ['title' => 'Accueil'], 'en_US' => ['title' => 'Home']]);
        $other = $this->aPage(['fr_FR' => ['title' => 'Autre']]);
        $this->settings()->saveHomePageId($home);
        $heads = $this->heads();

        self::assertSame('https://site.example/', $heads->of($this->view($home, 'fr_FR'))->canonical);
        self::assertSame('https://site.example/', $heads->of($this->view($home, 'en_US'))->canonical);
        self::assertSame([], $heads->of($this->view($home, 'fr_FR'))->alternates, 'Every language on one address: no other address to give.');
        self::assertNull($heads->of($this->view($home, 'fr_FR'))->xDefault);
        self::assertSame('https://site.example/'.$this->address($other, 'fr_FR'), $heads->of($this->view($other, 'fr_FR'))->canonical);
    }

    public function testTheHomePageOfALanguageTheRootDoesNotServeIsOnItsOwnAddress(): void
    {
        $home = $this->aPage(['fr_FR' => ['title' => 'Accueil'], 'en_US' => ['title' => 'Home'], 'es_ES' => ['title' => 'Inicio']]);
        $this->settings()->saveHomePageId($home);
        $heads = $this->heads(offRoot: ['en_US']);

        $french = $heads->of($this->view($home, 'fr_FR'));
        $english = $heads->of($this->view($home, 'en_US'));
        $spanish = $heads->of($this->view($home, 'es_ES'));

        self::assertSame('https://site.example/', $french->canonical, 'The root serves it.');
        self::assertSame('https://site.example/'.$this->address($home, 'en_US'), $english->canonical, 'Its own address: the root would serve another language.');
        self::assertSame('https://site.example/', $spanish->canonical);
        $byLocale = [];

        foreach ($french->alternates as $alternate) {
            $byLocale[$alternate->locale] = $alternate->url;
        }

        self::assertSame(['fr_FR' => 'https://site.example/', 'en_US' => 'https://site.example/'.$this->address($home, 'en_US')], $byLocale, 'One language per address: French is the default one, Spanish shares its address.');
        self::assertSame('https://site.example/', $french->xDefault);
        self::assertEquals($french->alternates, $spanish->alternates, 'The same list in every language.');
    }

    public function testTheHomePageOfALanguageOnADomainOfItsOwnIsOnTheRootOfThatDomainWhateverTheRootServes(): void
    {
        $home = $this->aPage(['fr_FR' => ['title' => 'Accueil'], 'en_US' => ['title' => 'Home']]);
        $this->settings()->saveHomePageId($home);
        $heads = $this->heads(englishDomain: 'https://en.site.example', offRoot: ['en_US']);

        self::assertSame('https://en.site.example/', $heads->of($this->view($home, 'en_US'))->canonical);
    }

    public function testACanonicalTypedInThePageWinsWhenItIsAnAddressOrAPath(): void
    {
        $heads = $this->heads();
        $typed = $this->aPage(['fr_FR' => ['title' => 'A', 'canonical' => 'https://www.example.com/tarifs']]);
        $path = $this->aPage(['fr_FR' => ['title' => 'B', 'canonical' => '/tarifs/groupes']]);

        $typedHead = $heads->of($this->view($typed, 'fr_FR'));
        self::assertSame('https://www.example.com/tarifs', $typedHead->canonical);
        self::assertFalse($typedHead->canonicalIsDefault);
        self::assertSame('/tarifs/groupes', $heads->of($this->view($path, 'fr_FR'))->canonical, 'A path stays a path.');
    }

    public function testACanonicalThatIsNeitherAnAddressNorAPathIsIgnored(): void
    {
        $heads = $this->heads();
        $invalid = $this->aPage(['fr_FR' => ['title' => 'A', 'canonical' => 'tarifs sans adresse']]);

        $head = $heads->of($this->view($invalid, 'fr_FR'));

        self::assertSame('https://site.example/'.$this->address($invalid, 'fr_FR'), $head->canonical);
        self::assertTrue($head->canonicalIsDefault);
    }

    public function testAStandInNamesItsOwnAddressBeforeAnythingTyped(): void
    {
        $heads = $this->heads();
        $page = $this->aPage(['fr_FR' => ['title' => 'Introuvable', 'canonical' => 'https://www.example.com/ailleurs']]);

        $standIn = $heads->of($this->view($page, 'fr_FR'), standIn: true);

        self::assertSame('https://site.example/'.$this->address($page, 'fr_FR'), $standIn->canonical);
        self::assertFalse($standIn->canonicalIsDefault);
        self::assertTrue($standIn->standIn);
        self::assertFalse($heads->of($this->view($page, 'fr_FR'))->standIn);
    }

    public function testAStandInWithNoAddressInItsLanguageKeepsWhatWasTypedElseNothing(): void
    {
        $heads = $this->heads();
        // Published in French only: no address in English.
        $typed = $this->aPage(['fr_FR' => ['title' => 'T'], 'en_US' => ['title' => 'T', 'canonical' => 'https://www.example.com/typed']], published: false);
        $this->storeContent($typed, 'fr_FR', ['published_html' => '<p>x</p>', 'published_at' => '2026-01-02 10:00:00']);
        $bare = $this->aPage(['en_US' => ['title' => 'B']], published: false);

        $head = $heads->of($this->view($typed, 'en_US'), standIn: true);

        self::assertSame('https://www.example.com/typed', $head->canonical);
        self::assertFalse($head->canonicalIsDefault);
        self::assertSame('', $heads->of($this->view($bare, 'en_US'), standIn: true)->canonical);
        self::assertTrue($heads->of($this->view($bare, 'en_US'), standIn: true)->canonicalIsDefault);
    }

    public function testTheAlternatesLeaveOutALanguageNotPublishedNoindexOrNotVisibleAndKeepTheOrderOfTheSite(): void
    {
        $heads = $this->heads();
        // Published in French, English and Italian (not visible); Spanish has no content.
        $page = $this->aPage(['fr_FR' => ['title' => 'T'], 'en_US' => ['title' => 'T'], 'it_IT' => ['title' => 'T']]);
        $quiet = $this->aPage(['fr_FR' => ['title' => 'T'], 'en_US' => ['title' => 'T', 'noindex' => 1], 'es_ES' => ['title' => 'T']]);

        $head = $heads->of($this->view($page, 'fr_FR'));
        $quietHead = $heads->of($this->view($quiet, 'fr_FR'));

        self::assertSame(['fr_FR', 'en_US'], array_map(static fn ($alternate): string => $alternate->locale, $head->alternates));
        self::assertSame(['fr-FR', 'en-US'], array_map(static fn ($alternate): string => $alternate->hreflang, $head->alternates));
        self::assertSame(['https://site.example/'.$this->address($page, 'fr_FR'), 'https://site.example/'.$this->address($page, 'en_US')], array_map(static fn ($alternate): string => $alternate->url, $head->alternates));
        self::assertSame(['fr_FR', 'es_ES'], array_map(static fn ($alternate): string => $alternate->locale, $quietHead->alternates), 'Noindex in English: left out; the same page elsewhere keeps its languages.');
        self::assertNull($quietHead->alternateOf('en_US'));
        self::assertSame('en-US', $head->alternateOf('en_US')?->hreflang);

        $reversed = $this->heads(order: ['es_ES', 'en_US', 'fr_FR', 'it_IT']);
        self::assertSame(['es_ES', 'fr_FR'], array_map(static fn ($alternate): string => $alternate->locale, $reversed->of($this->view($quiet, 'fr_FR'))->alternates), 'The order of the site, not the one of the pages.');
    }

    public function testXDefaultIsTheAddressOfTheDefaultLanguageWhenThePageIsAdvertisedInIt(): void
    {
        $page = $this->aPage(['fr_FR' => ['title' => 'T'], 'en_US' => ['title' => 'T']]);
        $quiet = $this->aPage(['fr_FR' => ['title' => 'T'], 'en_US' => ['title' => 'T', 'noindex' => 1]]);

        $french = $this->heads();
        self::assertSame('https://site.example/'.$this->address($page, 'fr_FR'), $french->of($this->view($page, 'en_US'))->xDefault, 'French is the default language of this site.');
        self::assertSame('https://site.example/'.$this->address($quiet, 'fr_FR'), $french->of($this->view($quiet, 'fr_FR'))->xDefault);

        $english = $this->heads(order: ['en_US', 'fr_FR', 'es_ES', 'it_IT']);
        self::assertSame('https://site.example/'.$this->address($page, 'en_US'), $english->of($this->view($page, 'fr_FR'))->xDefault);
        self::assertNull($english->of($this->view($quiet, 'fr_FR'))->xDefault, 'The default language is left out for this page: no x-default.');
    }

    public function testTheShareTitleAndDescriptionFallBackOnTheTitleAndTheDescription(): void
    {
        $heads = $this->heads(siteDescription: 'La boutique');
        $social = $this->aPage(['fr_FR' => ['title' => 'T', 'meta_title' => 'M', 'meta_description' => 'D', 'og_title' => 'Partage', 'og_description' => 'Pour partager']]);
        $plain = $this->aPage(['fr_FR' => ['title' => 'T2', 'meta_title' => 'M2', 'meta_description' => 'D2']]);
        $bare = $this->aPage(['fr_FR' => ['title' => 'T3']]);

        $socialHead = $heads->of($this->view($social, 'fr_FR'));
        $plainHead = $heads->of($this->view($plain, 'fr_FR'));
        $bareHead = $heads->of($this->view($bare, 'fr_FR'));

        self::assertSame('Partage', $socialHead->shareTitle);
        self::assertSame('Pour partager', $socialHead->shareDescription);
        self::assertSame('M2', $plainHead->shareTitle);
        self::assertSame('D2', $plainHead->shareDescription);
        self::assertSame('T3', $bareHead->shareTitle);
        self::assertSame('La boutique', $bareHead->shareDescription);
    }

    public function testTheShareImageIsTheSocialImageElseTheImageOfThePageElseNoneAndIsAbsolute(): void
    {
        $heads = $this->heads();
        $page = $this->aPage(['fr_FR' => ['title' => 'T']]);
        $social = new PageImage(1, '/image-library/1/social.jpg', null, null, null);
        $own = new PageImage(2, '/image-library/2/page.jpg', null, null, null);
        $remote = new PageImage(3, 'https://cdn.example/remote.jpg', null, null, null);

        self::assertSame('https://site.example/image-library/1/social.jpg', $heads->of($this->view($page, 'fr_FR', image: $own, ogImage: $social))->shareImage);
        self::assertSame('https://site.example/image-library/2/page.jpg', $heads->of($this->view($page, 'fr_FR', image: $own))->shareImage);
        self::assertSame('https://cdn.example/remote.jpg', $heads->of($this->view($page, 'fr_FR', image: $remote))->shareImage, 'A full address stays as it is.');
        self::assertNull($heads->of($this->view($page, 'fr_FR'))->shareImage);
    }

    public function testALanguageWithADomainOfItsOwnIsReachedOnIt(): void
    {
        $home = $this->aPage(['fr_FR' => ['title' => 'Accueil'], 'en_US' => ['title' => 'Home']]);
        $page = $this->aPage(['fr_FR' => ['title' => 'Tarifs'], 'en_US' => ['title' => 'Prices']]);
        $this->settings()->saveHomePageId($home);
        $heads = $this->heads(englishDomain: 'https://en.site.example');
        $image = new PageImage(1, '/image-library/1/a.jpg', null, null, null);

        $english = $heads->of($this->view($page, 'en_US', image: $image));
        $french = $heads->of($this->view($page, 'fr_FR', image: $image));

        self::assertSame('https://en.site.example/'.$this->address($page, 'en_US'), $english->canonical);
        self::assertSame('https://en.site.example/image-library/1/a.jpg', $english->shareImage);
        self::assertSame('https://site.example/image-library/1/a.jpg', $french->shareImage);
        self::assertSame(['fr_FR' => 'https://site.example/'.$this->address($page, 'fr_FR'), 'en_US' => 'https://en.site.example/'.$this->address($page, 'en_US')], array_column(array_map(static fn ($alternate): array => ['locale' => $alternate->locale, 'url' => $alternate->url], $english->alternates), 'url', 'locale'));
        self::assertSame('https://en.site.example/', $heads->of($this->view($home, 'en_US'))->canonical, 'The root of the language, not of the site.');
        self::assertSame('https://site.example/', $heads->of($this->view($home, 'fr_FR'))->canonical);
    }

    public function testTheHomePageIsOnTheRootEvenWithoutAnAddressOfItsOwn(): void
    {
        $home = $this->aPage(['fr_FR' => ['title' => 'Accueil']], addressed: false);
        $this->settings()->saveHomePageId($home);

        $head = $this->heads()->of($this->view($home, 'fr_FR'));

        self::assertSame('https://site.example/', $head->canonical);
        self::assertSame(['https://site.example/'], array_map(static fn ($alternate): string => $alternate->url, $head->alternates));
    }

    public function testTheCardIsTheSmallOneOnlyWhenAskedAndTheTypeIsArticle(): void
    {
        $heads = $this->heads(siteName: 'La boutique');
        $page = $this->aPage(['fr_FR' => ['title' => 'T']]);

        self::assertSame('summary', $heads->of($this->view($page, 'fr_FR', twitterCard: 'summary'))->twitterCard);
        self::assertSame('summary_large_image', $heads->of($this->view($page, 'fr_FR', twitterCard: 'summary_large_image'))->twitterCard);
        self::assertSame('summary_large_image', $heads->of($this->view($page, 'fr_FR'))->twitterCard);
        self::assertSame('summary_large_image', $heads->of($this->view($page, 'fr_FR', twitterCard: 'player'))->twitterCard, 'A card the networks do not know is no choice.');
        self::assertSame('article', $heads->of($this->view($page, 'fr_FR'))->shareType);
        self::assertSame('La boutique', $heads->of($this->view($page, 'fr_FR'))->siteName);
    }

    public function testTheLanguageCodeAndThePageAreThoseOfTheHead(): void
    {
        $heads = $this->heads();
        $page = $this->aPage(['fr_FR' => ['title' => 'T'], 'en_US' => ['title' => 'T']]);

        $english = $heads->of($this->view($page, 'en_US'));

        self::assertSame('en', $english->languageCode);
        self::assertSame('en_US', $english->locale);
        self::assertSame($page, $english->pageId);
        self::assertSame('fr', $heads->of($this->view($page, 'fr_FR'))->languageCode);
        self::assertSame('de', $heads->of($this->view($page, 'de_DE'))->languageCode, 'A language the site does not list: the code of its locale.');
    }

    public function testAPageTheStorageDoesNotKnowHasNoTrailNoAlternateAndNoAddress(): void
    {
        $head = $this->heads()->of(new PublishedPage(id: 987654, locale: 'fr_FR', title: 'Fantôme', pageType: 'default', html: ''));

        self::assertSame([], $head->breadcrumb);
        self::assertSame([], $head->alternates);
        self::assertSame('', $head->canonical);
        self::assertSame('', $head->structuredData['url']);
        self::assertNull($head->xDefault);
    }

    public function testTheStructuredDataIsTheWebPageWithTheDescriptionAsTyped(): void
    {
        $heads = $this->heads(siteDescription: 'La boutique');
        $typed = $this->aPage(['fr_FR' => ['title' => 'Tarifs', 'meta_description' => 'Nos prix']]);
        $untyped = $this->aPage(['fr_FR' => ['title' => 'Horaires']]);
        $blank = $this->aPage(['fr_FR' => ['title' => 'Contact', 'meta_description' => '  ']]);

        $data = $heads->of($this->view($typed, 'fr_FR'))->structuredData;
        $untypedData = $heads->of($this->view($untyped, 'fr_FR'))->structuredData;

        self::assertSame('https://schema.org/', $data['@context']);
        self::assertSame('WebPage', $data['@type']);
        self::assertSame('Tarifs', $data['name']);
        self::assertSame('Nos prix', $data['description']);
        self::assertStringEndsWith('/'.$this->address($typed, 'fr_FR'), $data['url']);
        self::assertNull($untypedData['description'], 'The description as typed: none, not the one of the site.');
        self::assertSame('  ', $heads->of($this->view($blank, 'fr_FR'))->structuredData['description'], 'Raw.');
    }

    public function testTheStructuredDataNamesThePageNotItsMetaTitleAndIsAtItsOwnAddressInItsLanguage(): void
    {
        $heads = $this->heads(siteName: 'La boutique');
        $page = $this->aPage([
            'fr_FR' => ['title' => 'Tarifs', 'meta_title' => 'Tarifs pour Google', 'canonical' => 'https://www.example.com/tarifs'],
            'en_US' => ['title' => 'Prices', 'meta_description' => 'Our prices'],
        ]);
        $untitled = $this->aPage(['fr_FR' => ['title' => '']]);

        $french = $heads->of($this->view($page, 'fr_FR'))->structuredData;
        $english = $heads->of($this->view($page, 'en_US'))->structuredData;

        self::assertSame('Tarifs', $french['name'], 'The title of the page, not the meta title.');
        self::assertStringEndsWith('/'.$this->address($page, 'fr_FR'), $french['url'], 'Its own address, not the typed canonical.');
        self::assertSame('Prices', $english['name'], 'The texts of the language of the head.');
        self::assertSame('Our prices', $english['description']);
        self::assertNull($french['description']);
        self::assertSame('', $heads->of($this->view($untitled, 'fr_FR'))->structuredData['name'], 'No title: none, not the name of the site.');
    }

    public function testTheBreadcrumbListsTheAncestorsThenThePage(): void
    {
        $heads = $this->heads();
        $top = $this->aPage(['fr_FR' => ['title' => 'Services']]);
        $middle = $this->aPage(['fr_FR' => ['title' => 'Conseil']], parent: $top);
        $leaf = $this->aPage(['fr_FR' => ['title' => 'Audit']], parent: $middle);
        $lone = $this->aPage(['fr_FR' => ['title' => 'Seule']]);

        $trail = $heads->of($this->view($leaf, 'fr_FR'))->breadcrumb;

        self::assertSame(['Services', 'Conseil', 'Audit'], array_map(static fn ($crumb): string => $crumb->title, $trail));
        self::assertStringEndsWith('/'.$this->address($top, 'fr_FR'), $trail[0]->url);
        self::assertStringEndsWith('/'.$this->address($leaf, 'fr_FR'), $trail[2]->url);
        self::assertSame(['Seule'], array_map(static fn ($crumb): string => $crumb->title, $heads->of($this->view($lone, 'fr_FR'))->breadcrumb));
        self::assertSame(['Services'], array_map(static fn ($crumb): string => $crumb->title, $heads->of($this->view($top, 'fr_FR'))->breadcrumb));
    }

    public function testAnAncestorNobodyCanOpenIsLeftOutOfTheTrail(): void
    {
        $heads = $this->heads();
        $draft = $this->aPage(['fr_FR' => ['title' => 'Brouillon']], published: false);
        $hidden = $this->aPage(['fr_FR' => ['title' => 'Caché']], parent: $draft, pageColumns: ['visible' => 0]);
        $englishOnly = $this->aPage(['en_US' => ['title' => 'English only']]);
        $leaf = $this->aPage(['fr_FR' => ['title' => 'Feuille'], 'en_US' => ['title' => 'Leaf']], parent: $englishOnly);
        $under = $this->aPage(['fr_FR' => ['title' => 'Dessous']], parent: $hidden);

        self::assertSame(['Dessous'], array_map(static fn ($crumb): string => $crumb->title, $heads->of($this->view($under, 'fr_FR'))->breadcrumb), 'Not published, not visible: both left out.');
        self::assertSame(['Feuille'], array_map(static fn ($crumb): string => $crumb->title, $heads->of($this->view($leaf, 'fr_FR'))->breadcrumb), 'Not published in this language.');
        self::assertSame(['English only', 'Leaf'], array_map(static fn ($crumb): string => $crumb->title, $heads->of($this->view($leaf, 'en_US'))->breadcrumb), 'Published in that one.');
    }

    public function testTheHomePageHasNoTrailAndIsNotInTheTrailOfItsChildren(): void
    {
        $home = $this->aPage(['fr_FR' => ['title' => 'Accueil']]);
        $child = $this->aPage(['fr_FR' => ['title' => 'Enfant']], parent: $home);
        $other = $this->aPage(['fr_FR' => ['title' => 'Autre']]);
        $this->settings()->saveHomePageId($home);
        $heads = $this->heads();

        self::assertSame([], $heads->of($this->view($home, 'fr_FR'))->breadcrumb);
        self::assertSame(['Enfant'], array_map(static fn ($crumb): string => $crumb->title, $heads->of($this->view($child, 'fr_FR'))->breadcrumb));
        self::assertSame(['Autre'], array_map(static fn ($crumb): string => $crumb->title, $heads->of($this->view($other, 'fr_FR'))->breadcrumb));
    }

    public function testACycleOfParentsStopsTheTrail(): void
    {
        $first = $this->aPage(['fr_FR' => ['title' => 'Premier']]);
        $second = $this->aPage(['fr_FR' => ['title' => 'Deuxième']], parent: $first);
        $this->pageRows()->arrange([new PagePlace($first, $second, 0)], null);

        $trail = $this->heads()->of($this->view($second, 'fr_FR'))->breadcrumb;

        self::assertSame(['Premier', 'Deuxième'], array_map(static fn ($crumb): string => $crumb->title, $trail));
    }

    public function testACycleThePageIsNotPartOfStopsTheTrail(): void
    {
        $start = $this->aPage(['fr_FR' => ['title' => 'Départ']]);
        $loopA = $this->aPage(['fr_FR' => ['title' => 'Boucle A']], parent: $start);
        $loopB = $this->aPage(['fr_FR' => ['title' => 'Boucle B']], parent: $loopA);
        $leaf = $this->aPage(['fr_FR' => ['title' => 'Feuille']], parent: $loopB);
        $this->pageRows()->arrange([new PagePlace($loopA, $loopB, 0)], null);

        $trail = $this->heads()->of($this->view($leaf, 'fr_FR'))->breadcrumb;

        self::assertSame(['Boucle A', 'Boucle B', 'Feuille'], array_map(static fn ($crumb): string => $crumb->title, $trail));
    }

    /**
     * @param list<string>|null $order         the locales of the site in order, French first when none
     * @param string|null       $englishDomain the domain of the English language, when the site serves one per language
     * @param list<string>      $offRoot       the locales the root of the site does not answer in
     */
    private function heads(string $siteName = '', string $siteDescription = '', ?array $order = null, ?string $englishDomain = null, array $offRoot = []): PageHeads
    {
        $known = [
            'fr_FR' => new Language('fr_FR', 'fr', 'Français'),
            'en_US' => new Language('en_US', 'en', 'English', $englishDomain),
            'es_ES' => new Language('es_ES', 'es', 'Español'),
            'it_IT' => new Language('it_IT', 'it', 'Italiano', visible: false),
        ];
        $languages = new InMemoryLanguages(array_map(static fn (string $locale): Language => $known[$locale], $order ?? array_keys($known)), visitor: 'es_ES', offRoot: $offRoot);
        $host = new InMemoryHostValues(siteName: $siteName, siteDescription: $siteDescription, siteUrl: 'https://site.example');
        $settings = $this->settings();
        $urls = new PublicPageUrls($this->pageUrlsFor($languages, $host), $settings, $languages);
        $advertised = new AdvertisedLanguages($languages, $this->pageRows());
        $base = new SiteBase($host, $languages, new RequestStack());

        return new PageHeads(
            $host,
            $settings,
            $urls,
            $this->publishedPages(),
            $this->pageRows(),
            $advertised,
            $languages,
            new PageAlternates($this->publishedPages(), $urls, $settings, $base, $advertised),
            $base,
        );
    }

    private function settings(): CmsSettings
    {
        return new CmsSettings($this->settingStore());
    }

    /**
     * A page stored with its texts, and published and addressed in each language it has texts in.
     *
     * @param array<string, array<string, int|string|null>> $texts       by locale
     * @param array<string, int|string|null>                $pageColumns
     */
    private function aPage(array $texts, int $parent = 0, bool $published = true, array $pageColumns = [], bool $addressed = true): int
    {
        $page = $this->storePage(array_merge(['parent' => $parent, 'visible' => 1], $pageColumns));

        foreach ($texts as $locale => $columns) {
            $this->storeTexts($page, $locale, $columns);

            if ($published) {
                $this->storeContent($page, $locale, ['published_html' => '<p>Texte</p>', 'published_at' => '2026-01-02 10:00:00']);
            }

            if ($addressed) {
                $this->writeAddress($page, $locale, $this->address($page, $locale));
            }
        }

        $this->texts[$page] = $texts;

        return $page;
    }

    private function address(int $pageId, string $locale): string
    {
        return 'p'.$pageId.'-'.strtolower(substr($locale, 0, 2));
    }

    /**
     * The page as the repository hands it to the head, from the texts stored for it.
     */
    private function view(int $pageId, string $locale, ?string $chapo = null, ?string $description = null, ?PageImage $image = null, ?PageImage $ogImage = null, ?string $twitterCard = null): PublishedPage
    {
        $columns = $this->texts[$pageId][$locale] ?? [];
        $blank = static fn (mixed $value): ?string => null === $value || '' === trim((string) $value) ? null : (string) $value;

        return new PublishedPage(
            id: $pageId,
            locale: $locale,
            title: (string) ($columns['title'] ?? ''),
            pageType: 'default',
            html: '<p>Texte</p>',
            chapo: $chapo,
            description: $description,
            image: $image,
            metaTitle: $blank($columns['meta_title'] ?? null),
            metaDescription: $blank($columns['meta_description'] ?? null),
            noindex: 1 === ($columns['noindex'] ?? 0),
            nofollow: 1 === ($columns['nofollow'] ?? 0),
            ogTitle: $blank($columns['og_title'] ?? null),
            ogDescription: $blank($columns['og_description'] ?? null),
            ogImage: $ogImage,
            twitterCard: $twitterCard,
            canonical: $blank($columns['canonical'] ?? null),
        );
    }
}

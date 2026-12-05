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

namespace OpenStudio\CmsBundle\Tests\Contract\ReadApi;

use OpenStudio\CmsBundle\Generation\GeneratorSettings;
use OpenStudio\CmsBundle\Page\Document\PageDocuments;
use OpenStudio\CmsBundle\Page\Document\PageDocumentText;
use OpenStudio\CmsBundle\Page\Head\PageHeadNormalizer;
use OpenStudio\CmsBundle\Page\Head\PageHeads;
use OpenStudio\CmsBundle\Page\PublishedPage;
use OpenStudio\CmsBundle\Page\PublishedPageRepository;
use OpenStudio\CmsBundle\Page\Storage\PageTypeRows;
use OpenStudio\CmsBundle\ReadApi\PagePayload;
use OpenStudio\CmsBundle\Settings\SettingStore;
use OpenStudio\CmsBundle\Settings\SiteStylesheets;

/**
 * What the read API says of a page, on whichever host plays it: two pages and two languages wherever a language or a
 * set is read, the site French then English. The switcher reads the page served on the current request, which the
 * host sets in `inRequestOf()`.
 */
trait PagePayloadContract
{
    private const string MARK = '{"ai_generated":true,"usage":"theliacms.page_generation","model":"model-x","generated_at":"2026-01-02T03:04:05+00:00","log_id":7}';

    abstract protected function payload(): PagePayload;

    abstract protected function pages(): PublishedPageRepository;

    abstract protected function heads(): PageHeads;

    abstract protected function normalizer(): PageHeadNormalizer;

    abstract protected function stylesheets(): SiteStylesheets;

    abstract protected function settings(): SettingStore;

    abstract protected function pageTypes(): PageTypeRows;

    abstract protected function documents(): PageDocuments;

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

    /**
     * Runs the closure while the request on the stack is the one of the page served (null: no page) read by a visitor in this language.
     */
    abstract protected function inRequestOf(?int $pageId, string $visitor, \Closure $then): mixed;

    public function testAPageIsDescribedInItsOwnLanguageWithItsDocument(): void
    {
        $recipe = $this->aPage('Tarte', 'Pie', mark: null);
        $plain = $this->aPage('Simple', 'Plain', type: 'default', mark: null, published: ['fr_FR']);

        $french = $this->payloadOf($recipe, 'fr_FR');
        self::assertSame(200, $french['status']);
        self::assertSame('fr_FR', $french['locale']);
        self::assertFalse($french['standIn']);
        self::assertSame($recipe, $french['page']['id']);
        self::assertSame('recipe-5g1', $french['page']['type']);
        self::assertSame('Tarte', $french['page']['title']);
        self::assertTrue($french['page']['titleBand']);
        self::assertSame('<p>Résumé Tarte</p>', $french['page']['chapo']);
        self::assertSame('<p>Résumé Pie</p>', $this->payloadOf($recipe, 'en_US')['page']['chapo']);
        self::assertSame('<p>Corps Tarte</p>', $french['html']);

        $english = $this->payloadOf($recipe, 'en_US');
        self::assertSame('en_US', $english['locale']);
        self::assertSame('Pie', $english['page']['title']);
        self::assertSame('<p>Corps Pie</p>', $english['html']);

        $other = $this->payloadOf($plain, 'fr_FR');
        self::assertSame($plain, $other['page']['id']);
        self::assertSame('default', $other['page']['type']);
        self::assertFalse($other['page']['titleBand'], 'A page that opens on its own sections.');
        self::assertSame('<p>Corps Simple</p>', $other['html']);
    }

    public function testTheLiveBlocksOfTheDocumentAreDrawn(): void
    {
        $page = $this->aPage('Tarte', 'Pie', mark: null, html: '<p>Avant</p><div data-cms-partial="cms-form" data-props="{&quot;form&quot;:999999}"></div>');

        $html = $this->payloadOf($page, 'fr_FR')['html'];

        self::assertStringNotContainsString('data-cms-partial', $html, 'The placeholder is replaced by what the block draws.');
        self::assertStringStartsWith('<p>Avant</p>', $html);
    }

    public function testTheFieldsOfTheTypeAreWrittenInTheLanguageOfThePage(): void
    {
        $recipe = $this->aPage('Tarte', 'Pie', mark: null);
        $plain = $this->aPage('Simple', 'Plain', type: 'default', mark: null);

        self::assertSame([
            ['code' => 'servings', 'label' => 'Personnes', 'text' => '4'],
            ['code' => 'cooking', 'label' => 'Cuisson', 'text' => '1 h 30 min'],
            ['code' => 'tip', 'label' => 'Astuce', 'text' => 'Servir tiède'],
        ], $this->payloadOf($recipe, 'fr_FR')['page']['fields']);
        self::assertSame([
            ['code' => 'servings', 'label' => 'Servings', 'text' => '4'],
            ['code' => 'cooking', 'label' => 'Cooking', 'text' => '1 h 30 min'],
            ['code' => 'tip', 'label' => 'Tip', 'text' => 'Serve warm'],
        ], $this->payloadOf($recipe, 'en_US')['page']['fields']);
        self::assertSame([], $this->payloadOf($plain, 'fr_FR')['page']['fields']);
    }

    public function testTheDocumentsOfThePageAreListedInTheOrderOfTheEditorAndNoOtherPageShowsThem(): void
    {
        $recipe = $this->aPage('Tarte', 'Pie', mark: null);
        $plain = $this->aPage('Simple', 'Plain', type: 'default', mark: null);
        $this->documents()->add($recipe, 'tarifs-abc.zip', 'Tarifs.zip', 'application/zip', 2048, 2);
        $this->documents()->add($recipe, 'notice-abc.pdf', 'Notice.pdf', 'application/pdf', 48213, 1, ['fr_FR' => new PageDocumentText('Programme'), 'en_US' => new PageDocumentText('Schedule')]);

        $documents = $this->payloadOf($recipe, 'fr_FR')['page']['documents'];

        self::assertCount(2, $documents);
        self::assertSame(['title', 'url', 'size', 'mime'], array_keys($documents[0]));
        self::assertSame(48213, $documents[0]['size']);
        self::assertSame('application/pdf', $documents[0]['mime']);
        self::assertStringContainsString('notice-abc.pdf', $documents[0]['url']);
        self::assertSame(2048, $documents[1]['size']);
        self::assertSame('application/zip', $documents[1]['mime']);
        self::assertSame('Programme', $documents[0]['title']);
        self::assertSame('Schedule', $this->payloadOf($recipe, 'en_US')['page']['documents'][0]['title']);
        self::assertSame('Schedule', $this->payloadOf($recipe, 'en_US', 'fr_FR')['page']['documents'][0]['title'], 'The language of the page, not of the visitor.');
        self::assertSame([], $this->payloadOf($plain, 'fr_FR')['page']['documents']);
    }

    public function testTheMarkAndTheSentenceOfAGeneratedPageAreGivenOnlyWhenValidAndShown(): void
    {
        $marked = $this->aPage('Marquée', 'Marked', mark: self::MARK);
        $invalid = $this->aPage('Invalide', 'Invalid', mark: 'not a mark');
        $none = $this->aPage('Libre', 'Free', mark: null);

        $page = $this->payloadOf($marked, 'fr_FR')['page'];
        self::assertSame([
            'data-ai-generated' => 'true',
            'data-ai-usage' => 'theliacms.page_generation',
            'data-ai-model' => 'model-x',
            'data-ai-generated-at' => '2026-01-02T03:04:05+00:00',
        ], $page['provenance']);
        self::assertSame('', $page['aiLabel'], 'The sentence is off by default.');

        self::assertNull($this->payloadOf($invalid, 'fr_FR')['page']['provenance']);
        self::assertNull($this->payloadOf($none, 'fr_FR')['page']['provenance']);

        $this->settings()->set(GeneratorSettings::AI_LABEL, '1');

        self::assertSame('Contenu généré par une IA (model-x) le 2026-01-02.', $this->payloadOf($marked, 'fr_FR')['page']['aiLabel']);
        self::assertSame('Content generated by an AI (model-x) on 2026-01-02.', $this->payloadOf($marked, 'en_US')['page']['aiLabel']);
        self::assertSame('', $this->payloadOf($invalid, 'fr_FR')['page']['aiLabel']);
        self::assertSame('', $this->payloadOf($none, 'fr_FR')['page']['aiLabel']);
    }

    public function testAPageIsDescribedInItsOwnLanguageWhateverTheVisitorReads(): void
    {
        $marked = $this->aPage('Tarte', 'Pie', mark: self::MARK);
        $this->documents()->add($marked, 'notice-abc.pdf', 'Notice.pdf', 'application/pdf', 48213, 1);
        $this->settings()->set(GeneratorSettings::AI_LABEL, '1');

        $payload = $this->payloadOf($marked, 'en_US', 'fr_FR');

        self::assertSame('Pie', $payload['page']['title']);
        self::assertSame('Servings', $payload['page']['fields'][0]['label']);
        self::assertSame('Content generated by an AI (model-x) on 2026-01-02.', $payload['page']['aiLabel']);
        self::assertCount(1, $payload['page']['documents']);
    }

    public function testTheMarkIsGivenUnescapedEvenWhenItsValuesNeedEscaping(): void
    {
        $page = $this->aPage('Tarte', 'Pie', mark: '{"ai_generated":true,"usage":"theliacms.page_generation","model":"x & <y> \\"z\\"","generated_at":"2026-01-02T03:04:05+00:00","log_id":7}');

        self::assertSame('x & <y> "z"', $this->payloadOf($page, 'fr_FR')['page']['provenance']['data-ai-model']);
    }

    public function testTheStylesheetsAreThoseTheSiteLinksInTheOrderItLinksThem(): void
    {
        $page = $this->aPage('Tarte', 'Pie', mark: null);

        $stylesheets = $this->payloadOf($page, 'fr_FR')['stylesheets'];

        self::assertSame($this->stylesheets()->hrefs(), $stylesheets);
        self::assertNotSame([], $stylesheets);
        self::assertStringContainsString('/cms/blocks.css?v=', $stylesheets[0]);
    }

    public function testTheHeadIsTheHeadOfThePageNormalizedAndNothingElse(): void
    {
        $first = $this->aPage('Tarte', 'Pie', mark: null);
        $this->aPage('Autre', 'Other', mark: null);

        foreach (['fr_FR', 'en_US'] as $locale) {
            $page = $this->published($first, $locale);
            $head = $this->heads()->of($page);
            $payload = $this->payloadOf($first, $locale);

            self::assertSame($this->normalizer()->normalize($head), $payload['head']);
            self::assertSame($page->title, $payload['head']['title']);
            self::assertSame($locale, $payload['head']['locale']);
            self::assertCount(2, $payload['head']['alternates']);
            self::assertSame(['locale', 'hreflang', 'url'], array_keys($payload['head']['alternates'][0]));
        }
    }

    public function testTheSwitcherListsTheLanguagesThePageIsLiveInAndFlagsTheCurrentOne(): void
    {
        $both = $this->aPage('Tarte', 'Pie', mark: null);
        $frenchOnly = $this->aPage('Seule', 'Only', mark: null, published: ['fr_FR']);

        $french = $this->payloadOf($both, 'fr_FR')['alternates'];
        self::assertSame(['fr_FR', 'en_US'], array_column($french, 'locale'));
        self::assertSame([true, false], array_column($french, 'current'));
        self::assertSame(['locale', 'code', 'title', 'url', 'current'], array_keys($french[0]));
        self::assertStringContainsString($this->addresses[$both]['en_US'], $french[1]['url']);

        self::assertSame([false, true], array_column($this->payloadOf($both, 'en_US')['alternates'], 'current'));

        $only = $this->payloadOf($frenchOnly, 'fr_FR')['alternates'];
        self::assertSame(['fr_FR'], array_column($only, 'locale'), 'A language the page is not live in is left out.');
    }

    public function testAStandInIsTheSamePayloadWithTheNotFoundStatusAndItsFlag(): void
    {
        $page = $this->aPage('Introuvable', 'Not found', mark: null);
        $published = $this->published($page, 'fr_FR');

        $payload = $this->inRequestOf($page, 'fr_FR', fn (): array => $this->payload()->of($published, $this->heads()->of($published, standIn: true), 404, true));

        self::assertSame(404, $payload['status']);
        self::assertTrue($payload['standIn']);
        self::assertTrue($payload['head']['standIn']);
        self::assertSame('Introuvable', $payload['page']['title']);
    }

    /** @var array<int, array<string, string>> */
    private array $addresses = [];

    /**
     * @param list<string>|null $published the locales the page is published in, null for both
     */
    private function aPage(string $french, string $english, string $type = 'recipe-5g1', ?string $mark = null, ?array $published = null, ?string $html = null): int
    {
        if (!$this->pageTypes()->has('recipe-5g1')) {
            $this->pageTypes()->add('recipe-5g1');
            $this->pageTypes()->writeFields('recipe-5g1', json_encode([
                ['code' => 'servings', 'kind' => 'integer', 'labels' => ['fr_FR' => 'Personnes', 'en_US' => 'Servings']],
                ['code' => 'cooking', 'kind' => 'duration', 'labels' => ['fr_FR' => 'Cuisson', 'en_US' => 'Cooking']],
                ['code' => 'tip', 'kind' => 'text', 'labels' => ['fr_FR' => 'Astuce', 'en_US' => 'Tip'], 'translated' => true],
            ], \JSON_THROW_ON_ERROR));
        }

        $recipe = 'recipe-5g1' === $type;
        $page = $this->storePage(['parent' => 0, 'visible' => 1, 'page_type' => $type, 'title_band' => $recipe ? 1 : 0, 'fields' => $recipe ? '{"servings":4,"cooking":90}' : null]);

        foreach (['fr_FR' => $french, 'en_US' => $english] as $locale => $title) {
            $tip = 'fr_FR' === $locale ? 'Servir tiède' : 'Serve warm';
            $this->storeTexts($page, $locale, ['title' => $title, 'chapo' => '<p>Résumé '.$title.'</p>', 'translated_fields' => $recipe ? json_encode(['tip' => $tip], \JSON_THROW_ON_ERROR) : null]);

            if (null === $published || \in_array($locale, $published, true)) {
                $this->storeContent($page, $locale, ['published_html' => $html ?? '<p>Corps '.$title.'</p>', 'published_at' => '2026-01-02 10:00:00', 'published_provenance' => $mark]);
            }

            $address = 'p'.$page.'-'.strtolower(substr($locale, 0, 2));
            $this->writeAddress($page, $locale, $address);
            $this->addresses[$page][$locale] = $address;
        }

        return $page;
    }

    private function published(int $pageId, string $locale): PublishedPage
    {
        $page = $this->pages()->find($pageId, $locale);
        self::assertNotNull($page);

        return $page;
    }

    /**
     * @return array<string, mixed>
     */
    private function payloadOf(int $pageId, string $locale, ?string $visitor = null): array
    {
        $page = $this->published($pageId, $locale);

        return $this->inRequestOf($pageId, $visitor ?? $locale, fn (): array => $this->payload()->of($page, $this->heads()->of($page)));
    }
}

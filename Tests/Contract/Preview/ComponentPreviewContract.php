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

namespace OpenStudio\CmsBundle\Tests\Contract\Preview;

use OpenStudio\CmsBundle\Content\ImageSection;
use OpenStudio\CmsBundle\Content\RichTextSection;
use OpenStudio\CmsBundle\Content\SectionCatalog;
use OpenStudio\CmsBundle\Content\Site\SiteComponentRepository;
use OpenStudio\CmsBundle\Generation\Admin\SectionFormBuilder;
use OpenStudio\CmsBundle\Generation\Ledger\GenerationLedger;
use OpenStudio\CmsBundle\Http\ContentSecurityPolicyMode;
use OpenStudio\CmsBundle\Preview\ComponentPreviewLink;
use OpenStudio\CmsBundle\Tests\Contract\Admin\GivesComponentCandidates;
use OpenStudio\CmsBundle\Tests\Support\Component\PriceTable;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The signed frame that draws a component of the catalogue or a candidate (`cms.component.preview`), requested over HTTP
 * through the whole kernel: what the link opens, what it refuses, the headers of the answer, and the props typed in the
 * controls of the page of a component, which only an administrator with the token of the back office may post. Played
 * by Thelia and by a Symfony application.
 */
trait ComponentPreviewContract
{
    use GivesComponentCandidates;

    private const string FORM = SectionFormBuilder::COMPONENT_FORM;

    /**
     * @param array<string, mixed> $parameters
     *
     * @return array{status: int, body: string, headers: array<string, string>}
     */
    abstract protected function fetchPreview(string $method, string $address, array $parameters = []): array;

    /**
     * The values of the form of the controls on the page of the component, opened by the administrator signed in.
     *
     * @return array<string, mixed>
     */
    abstract protected function controlValues(string $component): array;

    abstract protected function componentPreviewLink(): ComponentPreviewLink;

    abstract protected function siteComponents(): SiteComponentRepository;

    abstract protected function sectionCatalog(): SectionCatalog;

    abstract protected function generationLedger(): GenerationLedger;

    /** The content security policy of the site is on: a page the module marks gets it. */
    abstract protected function enforceTheContentSecurityPolicy(ContentSecurityPolicyMode $mode): void;

    /** The visitor of the next requests is signed in nowhere. */
    abstract protected function browseAsAnonymous(): void;

    /** @return array{string, string} two locales the host serves */
    abstract protected function twoPreviewLocales(): array;

    public function testASignedLinkDrawsTheComponentWithItsSample(): void
    {
        $answer = $this->fetchPreview('GET', $this->link(RichTextSection::NAME));

        self::assertSame(200, $answer['status']);
        self::assertStringContainsString('A paragraph of text', $answer['body']);
    }

    public function testTheComponentAloneIsDrawnWithoutThePageAroundIt(): void
    {
        $full = $this->fetchPreview('GET', $this->link(RichTextSection::NAME));
        $alone = $this->fetchPreview('GET', $this->link(RichTextSection::NAME).'?content=1');

        self::assertSame(200, $alone['status']);
        self::assertStringContainsString('A paragraph of text', $alone['body']);
        self::assertSame(1, substr_count($full['body'], '<h1'), 'The whole page draws the name of the component as its title.');
        self::assertSame(0, substr_count($alone['body'], '<h1'), 'The component alone does not.');
        self::assertLessThan(\strlen($full['body']), \strlen($alone['body']));
    }

    public function testTheAnswerIsNeverIndexedNorKeptNorGivenAway(): void
    {
        foreach ([$this->fetchPreview('GET', $this->link(RichTextSection::NAME)), $this->fetchPreview('GET', $this->link(RichTextSection::NAME).'?content=1')] as $answer) {
            self::assertSame(200, $answer['status']);
            self::assertSame('noindex, nofollow', $answer['headers']['x-robots-tag'] ?? null);
            self::assertSame('no-referrer', $answer['headers']['referrer-policy'] ?? null);
            self::assertStringContainsString('no-store', $answer['headers']['cache-control'] ?? '');
            self::assertStringContainsString('private', $answer['headers']['cache-control'] ?? '');
            self::assertStringNotContainsString('public', $answer['headers']['cache-control'] ?? '');
        }
    }

    public function testThePolicyOfTheSiteIsSentWithAPreview(): void
    {
        $this->enforceTheContentSecurityPolicy(ContentSecurityPolicyMode::Enforce);

        $answer = $this->fetchPreview('GET', $this->link(RichTextSection::NAME));

        self::assertStringStartsWith("img-src 'self' data:", $answer['headers']['content-security-policy'] ?? '', 'A preview is marked for the policy of the site.');
    }

    public function testNoSessionIsNeededToOpenAPreview(): void
    {
        $this->browseAsAnonymous();

        self::assertSame(200, $this->fetchPreview('GET', $this->link(RichTextSection::NAME))['status'], 'The route is public by design: the signature is the whole authorisation.');
    }

    public function testAComponentOfTheSiteIsDrawnWithItsScopedStyles(): void
    {
        $this->siteComponents()->save(PriceTable::component(css: '.plan--featured { border: 2px solid var(--cms-color-accent); }'), SiteComponentRepository::STATUS_READY);
        $this->sectionCatalog()->reset();

        $answer = $this->fetchPreview('GET', $this->link('Site:PriceTable'));

        self::assertSame(200, $answer['status']);
        self::assertStringContainsString('class="cms-site cms-site--price-table"', $answer['body']);
        self::assertStringContainsString('Our plans', $answer['body']);
        self::assertStringContainsString('.cms-site--price-table .plan--featured', $answer['body'], 'Its stylesheet is printed scoped.');
    }

    public function testThePageOfTheFrameIsMarkedNotToBeIndexedInItsOwnRobotsMeta(): void
    {
        $robots = (new Crawler($this->fetchPreview('GET', $this->link(RichTextSection::NAME))['body']))->filterXPath('//meta[@name="robots"]');

        self::assertSame(1, $robots->count(), 'Not only the header says it.');
        self::assertStringContainsString('noindex', (string) $robots->attr('content'));
        self::assertStringContainsString('nofollow', (string) $robots->attr('content'));
    }

    public function testAStylesheetThatClosesItsOwnTagCannotLeaveTheStyleElementOfTheFrame(): void
    {
        $this->siteComponents()->save(PriceTable::component(css: '.plan::after { content: "</style><script>alert(1)</script>"; }'), SiteComponentRepository::STATUS_READY);
        $this->sectionCatalog()->reset();

        $answer = $this->fetchPreview('GET', $this->link('Site:PriceTable'));

        self::assertSame(200, $answer['status']);
        self::assertStringNotContainsString('<script>alert(1)', $answer['body']);
        self::assertStringContainsString('\\3c /style>', $answer['body'], 'The "<" is written as a CSS escape.');
    }

    public function testACandidateIsDrawnWithItsSampleBeforeAnythingIsKept(): void
    {
        $candidate = $this->givenACandidate(PriceTable::component(css: '.plan--featured { border: 1px solid; }'));

        $answer = $this->fetchPreview('GET', $this->componentPreviewLink()->candidate($candidate, $this->twoPreviewLocales()[0]));

        self::assertSame(200, $answer['status']);
        self::assertStringContainsString('class="cms-site cms-site--price-table"', $answer['body'], 'The sample is drawn in the theme.');
        self::assertStringContainsString('.cms-site--price-table .plan--featured', $answer['body']);
        self::assertSame('noindex, nofollow', $answer['headers']['x-robots-tag'] ?? null);
        self::assertNull($this->siteComponents()->find('PriceTable'), 'Nothing was kept.');
    }

    public function testAnExpiredLinkIsNotFound(): void
    {
        $locale = $this->twoPreviewLocales()[0];
        $old = new \DateTimeImmutable('-'.(ComponentPreviewLink::LIFETIME_IN_SECONDS + 60).' seconds');
        $fresh = new \DateTimeImmutable('-'.(ComponentPreviewLink::LIFETIME_IN_SECONDS - 600).' seconds');

        self::assertSame(404, $this->fetchPreview('GET', $this->componentPreviewLink()->section(RichTextSection::NAME, $locale, $old))['status']);
        self::assertSame(200, $this->fetchPreview('GET', $this->componentPreviewLink()->section(RichTextSection::NAME, $locale, $fresh))['status'], 'Just inside its lifetime, the link opens.');
    }

    public function testAForgedSignatureIsNotFound(): void
    {
        [$first, $second] = $this->twoPreviewLocales();
        $link = $this->componentPreviewLink()->section(RichTextSection::NAME, $first);
        $last = substr($link, -1);

        self::assertSame(200, $this->fetchPreview('GET', $link)['status'], 'Control: the link opens.');
        self::assertSame(404, $this->fetchPreview('GET', substr($link, 0, -1).('0' === $last ? '1' : '0'))['status'], 'One character of the signature changed.');
        self::assertSame(404, $this->fetchPreview('GET', str_replace('section-'.RichTextSection::NAME, 'section-'.ImageSection::NAME, $link))['status'], 'The signature of one component does not open another.');
        self::assertSame(404, $this->fetchPreview('GET', str_replace('/'.$first.'/', '/'.$second.'/', $link))['status'], 'Nor does it open another language.');
    }

    public function testAComponentOrACandidateThatDoesNotExistIsNotFound(): void
    {
        $locale = $this->twoPreviewLocales()[0];

        self::assertSame(404, $this->fetchPreview('GET', $this->link('cms:nothing'))['status'], 'A name the catalogue does not hold.');
        self::assertSame(404, $this->fetchPreview('GET', $this->link('Site:Nothing'))['status']);
        self::assertSame(404, $this->fetchPreview('GET', $this->componentPreviewLink()->candidate(999999999, $locale))['status'], 'A candidate that was never written.');
    }

    public function testACandidateWithNoComponentIsNotFound(): void
    {
        $candidate = $this->givenACandidate(PriceTable::component(), status: 'refused');

        self::assertSame(404, $this->fetchPreview('GET', $this->componentPreviewLink()->candidate($candidate, $this->twoPreviewLocales()[0]))['status']);
    }

    public function testTheTypedPropsOfAnAdministratorAreDrawnInTheFrame(): void
    {
        $values = $this->controlValues(RichTextSection::NAME);
        $values[self::FORM] = ['html' => '<p>Typed in the controls</p>'];

        $answer = $this->fetchPreview('POST', $this->link(RichTextSection::NAME), $values);

        self::assertSame(200, $answer['status']);
        self::assertStringContainsString('Typed in the controls', $answer['body']);
        self::assertStringNotContainsString('A paragraph of text', $answer['body'], 'The sample gives way to what is typed.');
        self::assertSame('noindex, nofollow', $answer['headers']['x-robots-tag'] ?? null);
        self::assertSame('no-referrer', $answer['headers']['referrer-policy'] ?? null);
        self::assertStringContainsString('no-store', $answer['headers']['cache-control'] ?? '');

        $alone = $this->fetchPreview('POST', $this->link(RichTextSection::NAME).'?content=1', $values);
        self::assertSame(200, $alone['status']);
        self::assertStringContainsString('Typed in the controls', $alone['body']);
        self::assertSame(0, substr_count($alone['body'], '<h1'), 'The component alone, with what is typed.');
    }

    public function testTheTypedPropsOfAComponentOfTheSiteKeepItsStylesAndTakeTheRowsTyped(): void
    {
        $this->siteComponents()->save(PriceTable::component(css: '.plan--featured { border: 2px solid var(--cms-color-accent); }'), SiteComponentRepository::STATUS_READY);
        $this->sectionCatalog()->reset();
        $values = $this->controlValues('Site:PriceTable');
        $values[self::FORM] = ['title' => 'Typed plans', 'tone' => 'dark', 'plans' => [['name' => 'Solo', 'price' => '5 €', 'details' => '<p>One</p>', 'featured' => '1']]];

        $answer = $this->fetchPreview('POST', $this->link('Site:PriceTable'), $values);

        self::assertSame(200, $answer['status']);
        self::assertStringContainsString('Typed plans', $answer['body']);
        self::assertStringContainsString('Solo', $answer['body']);
        self::assertStringNotContainsString('>Pro<', $answer['body'], 'The rows typed replace the ones of the sample.');
        self::assertStringContainsString('.cms-site--price-table .plan--featured', $answer['body']);
        self::assertStringContainsString('plan plan--featured', $answer['body'], 'A ticked box is a true.');
    }

    public function testAPostWithoutTheTokenOfTheBackOfficeIsRefused(): void
    {
        $values = $this->controlValues(RichTextSection::NAME);
        $values[self::FORM] = ['html' => '<p>Typed</p>'];
        $without = $values;
        unset($without['_token']);

        self::assertSame(403, $this->fetchPreview('POST', $this->link(RichTextSection::NAME), $without)['status'], 'No token.');
        self::assertSame(403, $this->fetchPreview('POST', $this->link(RichTextSection::NAME), ['_token' => 'not-the-token'] + $values)['status'], 'Another token.');
        self::assertSame(200, $this->fetchPreview('POST', $this->link(RichTextSection::NAME), $values)['status'], 'Control: the token of the controls.');
    }

    public function testAPostWithTheTokenButNoAdministratorIsRefused(): void
    {
        $values = $this->controlValues(RichTextSection::NAME);
        $values[self::FORM] = ['html' => '<p>Typed</p>'];
        $this->browseAsAnonymous();

        self::assertSame(403, $this->fetchPreview('POST', $this->link(RichTextSection::NAME), $values)['status']);
    }

    public function testAPostNeedsTheSignatureToo(): void
    {
        $values = $this->controlValues(RichTextSection::NAME);
        $values[self::FORM] = ['html' => '<p>Typed</p>'];
        $link = $this->link(RichTextSection::NAME);

        self::assertSame(404, $this->fetchPreview('POST', substr($link, 0, -1).('0' === substr($link, -1) ? '1' : '0'), $values)['status']);
        self::assertSame(404, $this->fetchPreview('POST', $this->componentPreviewLink()->section(RichTextSection::NAME, $this->twoPreviewLocales()[0], new \DateTimeImmutable('-2 hours')), $values)['status'], 'Nor does an expired link take a post.');
        self::assertSame(404, $this->fetchPreview('POST', $this->link('cms:nothing'), $values)['status'], 'Nor a component that is not there.');
    }

    public function testPropsTheComponentRefusesAreSaidInTheFrameWithA422(): void
    {
        $values = $this->controlValues(ImageSection::NAME);
        $values[self::FORM] = ['image' => '', 'image__url' => 'http://example.com/a.png', 'width' => 'narrow'];

        $answer = $this->fetchPreview('POST', $this->link(ImageSection::NAME), $values);
        $page = new Crawler($answer['body']);

        self::assertSame(422, $answer['status']);
        self::assertSame(1, $page->filterXPath('//*[@data-testid="cms-component-preview-refusal"]')->count());
        self::assertGreaterThan(0, $page->filterXPath('//li')->count(), 'The reasons are listed.');
        self::assertStringContainsString('https', $page->filterXPath('//li')->first()->text(''), 'The reason is the one of the content screen, readable.');
        self::assertSame('noindex, nofollow', $answer['headers']['x-robots-tag'] ?? null);
        self::assertSame('no-referrer', $answer['headers']['referrer-policy'] ?? null);
        self::assertStringContainsString('no-store', $answer['headers']['cache-control'] ?? '');
    }

    public function testAChoiceOutsideTheListIsRefusedWithA422AndThePolicyOfTheSite(): void
    {
        $this->enforceTheContentSecurityPolicy(ContentSecurityPolicyMode::Enforce);
        $values = $this->controlValues(ImageSection::NAME);
        $values[self::FORM] = ['image' => '', 'width' => 'enormous'];

        $answer = $this->fetchPreview('POST', $this->link(ImageSection::NAME), $values);

        self::assertSame(422, $answer['status']);
        self::assertSame(1, (new Crawler($answer['body']))->filterXPath('//*[@data-testid="cms-component-preview-refusal"]')->count());
        self::assertStringStartsWith("img-src 'self' data:", $answer['headers']['content-security-policy'] ?? '', 'The refusal page is marked for the policy too.');
    }

    private function link(string $name): string
    {
        return $this->componentPreviewLink()->section($name, $this->twoPreviewLocales()[0]);
    }
}

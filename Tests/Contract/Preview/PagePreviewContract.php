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

use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Http\ContentSecurityPolicyMode;
use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Page\Admin\PageDraft;
use OpenStudio\CmsBundle\Page\Admin\PageForm;
use OpenStudio\CmsBundle\Preview\PreviewLink;

/**
 * The signed link that shows the draft of a page (`cms.page.preview`), requested over HTTP through the whole kernel with
 * no session: what the link opens, what it refuses, and the headers of the answer. Played by Thelia and by a Symfony
 * application.
 */
trait PagePreviewContract
{
    abstract protected function writer(): CmsPageWriter;

    abstract protected function previewLinks(): PreviewLink;

    /** @return array{status: int, body: string, headers: array<string, string>} */
    abstract protected function fetchPreview(string $address): array;

    /** The content security policy of the site is on: a page the module marks gets it. */
    abstract protected function enforceTheContentSecurityPolicy(ContentSecurityPolicyMode $mode): void;

    /** The visitor of the next requests has no session at all. */
    abstract protected function browseAsAnonymous(): void;

    /** @return array{string, string} two locales the host serves */
    abstract protected function twoPageLocales(): array;

    public function testASignedLinkShowsTheDraftOfThePageAndNotItsPublishedVersion(): void
    {
        $locale = $this->twoPageLocales()[0];
        $page = $this->draftPage('Preview heading of the page', 'Preview text of the draft', $locale);
        $this->writer()->publish($page, $locale);
        $this->writer()->saveContent($page, $locale, Document::richText('<p>Preview text written after publication</p>'));
        $this->browseAsAnonymous();

        $answer = $this->fetchPreview($this->previewLinks()->urlFor($page, $locale));

        self::assertSame(200, $answer['status']);
        self::assertStringContainsString('Preview heading of the page', $answer['body']);
        self::assertStringContainsString('Preview text written after publication', $answer['body']);
        self::assertStringNotContainsString('Preview text of the draft', $answer['body'], 'The draft replaces what was published.');
    }

    public function testTheContentOnlyLinkShowsTheSectionsWithoutThePageTemplate(): void
    {
        $locale = $this->twoPageLocales()[0];
        $page = $this->draftPage('Preview title kept out', 'Preview section alone', $locale);
        $this->browseAsAnonymous();

        $full = $this->fetchPreview($this->previewLinks()->urlFor($page, $locale));
        $alone = $this->fetchPreview($this->previewLinks()->contentUrlFor($page, $locale));

        self::assertSame(200, $alone['status']);
        self::assertStringContainsString('Preview section alone', $alone['body']);
        self::assertStringContainsString('Preview title kept out', self::bodyOf($full['body']), 'The template of the page draws the title.');
        self::assertStringNotContainsString('Preview title kept out', self::bodyOf($alone['body']), 'The title belongs to the template of the page.');
        self::assertLessThan(\strlen(self::bodyOf($full['body'])), \strlen(self::bodyOf($alone['body'])));
    }

    public function testTheAnswerIsNeverIndexedNorKeptNorGivenAway(): void
    {
        $locale = $this->twoPageLocales()[0];
        $page = $this->draftPage('Preview headers', 'Preview headers text', $locale);
        $this->browseAsAnonymous();

        $answer = $this->fetchPreview($this->previewLinks()->urlFor($page, $locale));

        self::assertSame(200, $answer['status']);
        self::assertSame('noindex, nofollow', $answer['headers']['x-robots-tag'] ?? null);
        self::assertSame('no-referrer', $answer['headers']['referrer-policy'] ?? null);
        self::assertStringContainsString('no-store', $answer['headers']['cache-control'] ?? '');
        self::assertStringContainsString('private', $answer['headers']['cache-control'] ?? '');
        self::assertStringNotContainsString('public', $answer['headers']['cache-control'] ?? '');
    }

    public function testThePolicyOfTheSiteIsSentWithAPreview(): void
    {
        $locale = $this->twoPageLocales()[0];
        $page = $this->draftPage('Preview policy', 'Preview policy text', $locale);
        $this->enforceTheContentSecurityPolicy(ContentSecurityPolicyMode::Enforce);
        $this->browseAsAnonymous();

        $answer = $this->fetchPreview($this->previewLinks()->urlFor($page, $locale));

        self::assertStringStartsWith("img-src 'self' data:", $answer['headers']['content-security-policy'] ?? '', 'A preview is marked for the policy of the site.');
    }

    public function testAnExpiredLinkIsNotFound(): void
    {
        $locale = $this->twoPageLocales()[0];
        $page = $this->draftPage('Preview expired', 'Preview expired text', $locale);
        $this->browseAsAnonymous();

        $old = new \DateTimeImmutable('-'.(PreviewLink::LIFETIME_IN_SECONDS + 60).' seconds');
        $stale = $this->previewLinks()->urlFor($page, $locale, $old);
        $fresh = new \DateTimeImmutable('-'.(PreviewLink::LIFETIME_IN_SECONDS - 600).' seconds');

        self::assertSame(404, $this->fetchPreview($stale)['status']);
        self::assertSame(200, $this->fetchPreview($this->previewLinks()->urlFor($page, $locale, $fresh))['status'], 'Just inside its lifetime, the link opens.');
    }

    public function testAForgedSignatureIsNotFound(): void
    {
        [$first, $second] = $this->twoPageLocales();
        $page = $this->draftPage('Preview forged', 'Preview forged text', $first);
        $this->draftIn($page, $second, 'Preview forged in second');
        $other = $this->draftPage('Preview other page', 'Preview other page text', $first);
        $this->browseAsAnonymous();
        $link = $this->previewLinks()->urlFor($page, $first);

        $last = substr($link, -1);
        $forged = substr($link, 0, -1).('0' === $last ? '1' : '0');

        self::assertSame(200, $this->fetchPreview($link)['status'], 'Control: the link opens.');
        self::assertSame(404, $this->fetchPreview($forged)['status'], 'One character of the signature changed.');
        self::assertSame(404, $this->fetchPreview((string) preg_replace('#/cms-preview/\d+/#', '/cms-preview/'.$other.'/', $link))['status'], 'The signature of one page does not open another.');
        self::assertSame(404, $this->fetchPreview((string) preg_replace('#/'.$first.'/#', '/'.$second.'/', $link))['status'], 'Nor does it open another language.');
    }

    public function testASignedLinkOfAPageThatDoesNotExistIsNotFound(): void
    {
        $this->browseAsAnonymous();

        self::assertSame(404, $this->fetchPreview($this->previewLinks()->urlFor(999999999, $this->twoPageLocales()[0]))['status']);
    }

    public function testALanguageWithNoDraftIsNotFound(): void
    {
        [$first, $second] = $this->twoPageLocales();
        $page = $this->draftPage('Preview one language', 'Preview one language text', $first);
        $this->browseAsAnonymous();

        self::assertSame(200, $this->fetchPreview($this->previewLinks()->urlFor($page, $first))['status']);
        self::assertSame(404, $this->fetchPreview($this->previewLinks()->urlFor($page, $second))['status']);
    }

    public function testNoSessionIsNeededToOpenAPreview(): void
    {
        $locale = $this->twoPageLocales()[0];
        $page = $this->draftPage('Preview public', 'Preview public text', $locale);
        $this->browseAsAnonymous();

        self::assertSame(200, $this->fetchPreview($this->previewLinks()->urlFor($page, $locale))['status'], 'The route is public by design: the signature is the whole authorisation.');
    }

    /** What the page shows: the head of a document holds the title in its meta tags whatever the mode. */
    private static function bodyOf(string $html): string
    {
        return 1 === preg_match('#<body\b.*</body>#s', $html, $found) ? $found[0] : $html;
    }

    private function draftIn(int $page, string $locale, string $title): void
    {
        $this->writer()->saveDraft($page, $locale, new PageDraft(title: $title), new PageForm());
        $this->writer()->saveContent($page, $locale, Document::richText(\sprintf('<p>%s</p>', htmlspecialchars($title))));
    }

    private function draftPage(string $title, string $text, string $locale): int
    {
        $page = $this->writer()->saveDraft(null, $locale, new PageDraft(title: $title), new PageForm());
        $this->writer()->saveContent($page, $locale, Document::richText(\sprintf('<p>%s</p>', htmlspecialchars($text))));

        return $page;
    }
}

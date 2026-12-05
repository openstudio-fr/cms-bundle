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

namespace OpenStudio\CmsBundle\Tests\Contract\Menu;

use OpenStudio\CmsBundle\Menu\MenuTargetIssue;
use OpenStudio\CmsBundle\Menu\ResolvedTarget;
use OpenStudio\CmsBundle\Menu\Storage\MenuEntryValues;

/**
 * What a menu entry resolves to, on each host: a page of the site (linked in the language where it is published,
 * reported elsewhere, missing in the bin), an address, a heading. The catalogue is the business of each adapter.
 * The site is `fr_FR`, then `en_US`.
 */
trait MenuTargetResolverContract
{
    /**
     * A page titled in French and published in French only, visible unless told otherwise; its address is
     * `<something>-fr`.
     */
    abstract protected function aPageInFrench(string $title, bool $visible = true): int;

    abstract protected function putInTheBin(int $pageId): void;

    /**
     * @param array<string, string> $labels by locale
     */
    abstract protected function resolveEntry(MenuEntryValues $values, array $labels, string $locale): ResolvedTarget;

    public function testAnEntryOnAPageLinksItWithItsTitleOrItsOwnLabel(): void
    {
        $page = $this->aPageInFrench('Atelier');

        $titled = $this->resolveEntry(new MenuEntryValues(0, 1, 'page', $page), [], 'fr_FR');
        $labelled = $this->resolveEntry(new MenuEntryValues(0, 2, 'page', $page), ['fr_FR' => 'Notre atelier'], 'fr_FR');

        self::assertNull($titled->issue);
        self::assertSame('Atelier', $titled->label, 'With no label of its own, the title of the page in the language.');
        self::assertNotNull($titled->url);
        self::assertSame('Notre atelier', $labelled->label, 'The label of the entry wins over the title.');
        self::assertSame($titled->url, $labelled->url);
    }

    public function testAPageNotPublishedInTheLanguageIsReportedNotLinked(): void
    {
        $page = $this->aPageInFrench('Atelier');

        $english = $this->resolveEntry(new MenuEntryValues(0, 1, 'page', $page), [], 'en_US');

        self::assertSame(MenuTargetIssue::TargetOffline, $english->issue, 'Published in French only: no link that answers 404 in English.');
        self::assertNull($english->url);
    }

    public function testAHiddenPageIsOfflineAndAPageInTheBinOrUnknownIsMissing(): void
    {
        $hidden = $this->aPageInFrench('Masquée', visible: false);
        $binned = $this->aPageInFrench('Corbeille');
        $this->putInTheBin($binned);

        self::assertSame(MenuTargetIssue::TargetOffline, $this->resolveEntry(new MenuEntryValues(0, 1, 'page', $hidden), [], 'fr_FR')->issue);
        self::assertSame(MenuTargetIssue::TargetMissing, $this->resolveEntry(new MenuEntryValues(0, 2, 'page', $binned), [], 'fr_FR')->issue);
        self::assertSame(MenuTargetIssue::TargetMissing, $this->resolveEntry(new MenuEntryValues(0, 3, 'page', 999999999), ['fr_FR' => 'Page perdue'], 'fr_FR')->issue);
    }

    public function testAnAddressIsLinkedAndOneThatIsMissingOrForbiddenIsReported(): void
    {
        $labelled = $this->resolveEntry(new MenuEntryValues(0, 1, 'url', null, 'https://example.com/a'), ['fr_FR' => 'Contact'], 'fr_FR');
        $bare = $this->resolveEntry(new MenuEntryValues(0, 2, 'url', null, 'https://example.com/b'), [], 'fr_FR');
        $forbidden = $this->resolveEntry(new MenuEntryValues(0, 3, 'url', null, 'javascript:alert(1)'), ['fr_FR' => 'Piège'], 'fr_FR');
        $empty = $this->resolveEntry(new MenuEntryValues(0, 4, 'url', null, '  '), ['fr_FR' => 'Rien'], 'fr_FR');

        self::assertSame('Contact', $labelled->label);
        self::assertSame('https://example.com/a', $labelled->url);
        self::assertNull($labelled->issue);
        self::assertSame(MenuTargetIssue::LabelMissing, $bare->issue);
        self::assertSame(MenuTargetIssue::AddressNotAllowed, $forbidden->issue);
        self::assertNull($forbidden->url);
        self::assertSame(MenuTargetIssue::AddressMissing, $empty->issue);
        self::assertNull($empty->url);
    }

    public function testAHeadingHasALabelAndNoAddress(): void
    {
        $heading = $this->resolveEntry(new MenuEntryValues(0, 1, 'none'), ['fr_FR' => 'Nos offres', 'en_US' => 'Our plans'], 'fr_FR');
        $english = $this->resolveEntry(new MenuEntryValues(0, 2, 'none'), ['fr_FR' => 'Nos offres', 'en_US' => 'Our plans'], 'en_US');
        $unnamed = $this->resolveEntry(new MenuEntryValues(0, 3, 'none'), [], 'fr_FR');

        self::assertSame('Nos offres', $heading->label);
        self::assertSame('Our plans', $english->label);
        self::assertNull($heading->url);
        self::assertNull($heading->issue);
        self::assertSame(MenuTargetIssue::LabelMissing, $unnamed->issue);
    }
}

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

namespace App\Tests\Admin;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Twig\Environment;

/**
 * The neutral partials of `@CmsAdmin` as the bundle draws them on a Symfony application: the pagination, and the two
 * that have nothing to print there (the scripts of a rich-text editor, the cards of the hooks of a host).
 */
final class AdminPartialsTest extends KernelTestCase
{
    public function testThePaginationHasPreviousNextTheFirstAndLastPagesAndAnEllipsisForTheRest(): void
    {
        $html = $this->render('_pagination.html.twig', ['route' => 'admin.cms.pages.list', 'current_page' => 10, 'last_page' => 21, 'route_params' => ['q' => 'a b', 'tag' => '', 'edit_locale' => 'fr_FR'], 'testid' => 'cms-pages-pagination']);
        $nav = new Crawler($html);

        self::assertSame(1, $nav->filterXPath('//nav[@data-testid="cms-pages-pagination"]')->count());
        self::assertSame(
            ['‹', '1', '…', '8', '9', '10', '11', '12', '…', '21', '›'],
            $nav->filterXPath('//li')->each(static fn (Crawler $item): string => trim($item->text(''))),
            'Previous, the first page, a gap, two pages each side of the current one, a gap, the last page, next.',
        );
        self::assertSame('10', trim($nav->filterXPath('//li[contains(@class, "active")]')->text('')));
        self::assertSame('page', $nav->filterXPath('//li[contains(@class, "active")]')->attr('aria-current') ? 'page' : '', 'The current page is marked.');
        $links = $nav->filterXPath('//a')->each(static fn (Crawler $link): string => (string) $link->attr('href'));
        self::assertContains('/admin/cms/pages?q=a%20b&edit_locale=fr_FR&page=9', $links, 'Previous, with the filters and without the empty one.');
        self::assertContains('/admin/cms/pages?q=a%20b&edit_locale=fr_FR&page=11', $links);
        self::assertContains('/admin/cms/pages?q=a%20b&edit_locale=fr_FR&page=21', $links);
    }

    public function testThePaginationDisablesPreviousOnTheFirstPageAndNextOnTheLast(): void
    {
        $first = new Crawler($this->render('_pagination.html.twig', ['route' => 'admin.cms.pages.list', 'current_page' => 1, 'last_page' => 3, 'route_params' => [], 'testid' => 't']));
        $last = new Crawler($this->render('_pagination.html.twig', ['route' => 'admin.cms.pages.list', 'current_page' => 3, 'last_page' => 3, 'route_params' => [], 'testid' => 't']));

        self::assertSame(0, $first->filterXPath('//li[contains(@class, "disabled")]//a')->count());
        self::assertSame('‹', trim($first->filterXPath('//li[contains(@class, "disabled")]')->text('')));
        self::assertSame('›', trim($last->filterXPath('//li[contains(@class, "disabled")]')->text('')));
        self::assertSame('/admin/cms/pages?page=2', $first->filterXPath('//a[@aria-label="Next"]')->attr('href'), 'Next goes to the page after the current one.');
        self::assertSame('/admin/cms/pages?page=2', $last->filterXPath('//a[@aria-label="Previous"]')->attr('href'), 'Previous goes to the page before the current one.');
        self::assertSame(['1', '2', '3'], \array_slice($first->filterXPath('//li//a')->each(static fn (Crawler $link): string => trim($link->text(''))), 0, 3));
    }

    public function testThePaginationPrintsNothingForASinglePage(): void
    {
        self::assertSame('', trim($this->render('_pagination.html.twig', ['route' => 'admin.cms.pages.list', 'current_page' => 1, 'last_page' => 1, 'route_params' => [], 'testid' => 't'])));
    }

    public function testTheEditorScriptsAndTheCardsOfTheHooksAreEmpty(): void
    {
        self::assertSame('', trim($this->render('_editor_scripts.html.twig', ['location' => 'cms-page-edit-js'])));
        self::assertSame('', trim($this->render('_hook_cards.html.twig', ['hooks' => ['cmspage.seo.update-form'], 'parameters' => ['id' => 1]])));
    }

    /**
     * @param array<string, mixed> $parameters
     */
    private function render(string $template, array $parameters): string
    {
        self::bootKernel();
        $twig = self::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);

        return $twig->render('@CmsAdmin/'.$template, $parameters);
    }
}

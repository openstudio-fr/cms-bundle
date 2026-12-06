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

use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Generation\Brief;
use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Page\Admin\PageDraft;
use OpenStudio\CmsBundle\Page\Admin\PageForm;
use OpenStudio\CmsBundle\Page\PageCard;
use OpenStudio\CmsBundle\Page\PageListQuery;
use OpenStudio\CmsBundle\Page\PageTagWriter;
use OpenStudio\CmsBundle\Page\PageTypeWriter;
use OpenStudio\CmsBundle\Page\PublishedPageRepository;

/**
 * What the theme reads of the pages that are online (lot 8G5): a page with the fields of its type, the list of a type
 * sorted, filtered and limited on those fields, the pages a tag gathers and the tag a page carries. The pages are
 * written by the writer of the core and read by the service the theme calls, never by a query of the case.
 */
trait PublishedPagesContract
{
    abstract protected function pageTypeWriter(): PageTypeWriter;

    abstract protected function pageWriter(): CmsPageWriter;

    abstract protected function pageTags(): PageTagWriter;

    abstract protected function publishedPages(): PublishedPageRepository;

    abstract protected function locale(): string;

    /** Dates the publication of the page in every language, as the storage holds it (`Y-m-d H:i:s`). */
    abstract protected function datePagePublication(int $page, string $at): void;

    public function testThePublishedPageCarriesItsFields(): void
    {
        $this->givenTheRecipeType();
        $page = $this->givenARecipe('Tarte', ['servings' => 6, 'cooking_time' => 90]);

        $published = $this->publishedPages()->find($page, $this->locale());

        self::assertSame(6, $published?->fields['servings']);
        self::assertSame(90, $published?->withHtml('')->fields['cooking_time'], 'The fields survive the dynamic blocks being resolved.');
    }

    public function testAListOfTheTypeSortsAndFiltersOnTheFields(): void
    {
        $this->givenTheRecipeType();
        $model = $this->pageWriter()->createModel('recipe-published', $this->locale(), 'Recette (modèle)');
        $this->pageWriter()->saveFields($model, $this->locale(), ['servings' => 4, 'cooking_time' => 45, 'tip' => 'Servir tiède.']);
        $this->givenARecipe('Tarte', ['servings' => 6, 'cooking_time' => 45]);
        $this->givenARecipe('Salade', ['servings' => 2, 'cooking_time' => 0]);
        $this->givenARecipe('Crumble', ['servings' => 4, 'cooking_time' => 30]);
        $this->givenARecipe('Brouillon', ['servings' => 4, 'cooking_time' => 5], publish: false);
        $this->givenAPage('Une page d’un autre type', 'default', null, null, true);

        $titles = static fn (array $cards): array => array_map(static fn (PageCard $card): string => $card->title, $cards);

        self::assertSame(['Salade', 'Crumble', 'Tarte'], $titles($this->publishedPages()->ofType('recipe-published', $this->locale(), new PageListQuery(sort: 'cooking_time'))), 'Online pages of the type only, the model left out.');
        self::assertSame(['Tarte', 'Crumble'], $titles($this->publishedPages()->ofType('recipe-published', $this->locale(), PageListQuery::fromArray(['sort' => 'servings', 'direction' => 'desc', 'filter' => ['servings' => ['min' => 4]]]))));
        self::assertSame(['Salade'], $titles($this->publishedPages()->ofType('recipe-published', $this->locale(), new PageListQuery(sort: 'cooking_time', limit: 1))));

        $card = $this->publishedPages()->ofType('recipe-published', $this->locale(), new PageListQuery(sort: PageListQuery::SORT_TITLE))[0];

        self::assertSame('Crumble', $card->title);
        self::assertSame(['servings' => 4, 'cooking_time' => 30, 'tip' => null], $card->fields);
        self::assertSame([], $this->publishedPages()->ofType('not a code', $this->locale()));
    }

    public function testThePagesOfATagComeMostRecentlyPublishedFirst(): void
    {
        $tag = $this->pageTags()->add('Recette');
        $oldest = $this->givenAPage('Première recette', 'default', $tag->id, null, true);
        $newest = $this->givenAPage('Seconde recette', 'default', $tag->id, null, true);
        $middle = $this->givenAPage('Troisième recette', 'default', $tag->id, null, true);
        // Written in the reverse of the order expected: a list left as the storage gives it, or turned round, differs.
        $this->datePagePublication($oldest, '2020-01-01 10:00:00');
        $this->datePagePublication($newest, '2022-01-01 10:00:00');
        $this->datePagePublication($middle, '2021-01-01 10:00:00');

        $ids = array_map(static fn (PageCard $card): int => $card->id, $this->publishedPages()->withTag('Recette', $this->locale()));

        self::assertSame([$newest, $middle, $oldest], $ids);
    }

    public function testThePublishedPageCarriesTheNameOfItsTag(): void
    {
        $tagged = $this->givenAPage('Gratin de pâtes', 'default', $this->pageTags()->add('Recette')->id, null, true);
        $untagged = $this->givenAPage('Sans étiquette', 'default', null, null, true);

        self::assertSame('Recette', $this->publishedPages()->find($tagged, $this->locale())?->tag);
        self::assertNull($this->publishedPages()->find($untagged, $this->locale())?->tag);
    }

    private function givenTheRecipeType(): void
    {
        $writer = $this->pageTypeWriter();
        $writer->add('recipe-published');
        $writer->describe('recipe-published', $this->locale(), 'Recette', 'Les recettes du site.', new Brief('Une recette de saison, pas à pas.', 'chaleureux'));
        $writer->saveField('recipe-published', null, $this->locale(), ['code' => 'servings', 'kind' => 'integer', 'label' => 'Personnes', 'required' => true, 'min' => 1]);
        $writer->saveField('recipe-published', null, $this->locale(), ['code' => 'cooking_time', 'kind' => 'duration', 'label' => 'Cuisson']);
        $writer->saveField('recipe-published', null, $this->locale(), ['code' => 'tip', 'kind' => 'text', 'label' => 'Astuce', 'translated' => true]);
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function givenARecipe(string $title, array $fields, bool $publish = true): int
    {
        return $this->givenAPage($title, 'recipe-published', null, $fields, $publish);
    }

    /**
     * @param array<string, mixed>|null $fields
     */
    private function givenAPage(string $title, string $type, ?int $tagId, ?array $fields, bool $publish): int
    {
        $writer = $this->pageWriter();
        $page = $writer->saveDraft(null, $this->locale(), new PageDraft(title: $title, fields: $fields), new PageForm(pageType: $type, tagId: $tagId));
        $writer->saveContent($page, $this->locale(), Document::richText(\sprintf('<h2>%s</h2>', htmlspecialchars($title))));

        if ($publish) {
            $writer->publish($page, $this->locale());
        }

        return $page;
    }
}

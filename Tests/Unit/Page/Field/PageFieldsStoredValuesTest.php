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

namespace OpenStudio\CmsBundle\Tests\Unit\Page\Field;

use OpenStudio\CmsBundle\Page\Field\PageFields;
use OpenStudio\CmsBundle\Page\PageTypeRepository;
use OpenStudio\CmsBundle\Page\Storage\StoredPage;
use OpenStudio\CmsBundle\Page\Storage\StoredPageTexts;
use OpenStudio\CmsBundle\Tests\Support\InMemoryItemTemplateRows;
use OpenStudio\CmsBundle\Tests\Support\InMemoryPageContentRows;
use OpenStudio\CmsBundle\Tests\Support\InMemoryPageListRows;
use OpenStudio\CmsBundle\Tests\Support\InMemoryPageRows;
use OpenStudio\CmsBundle\Tests\Support\InMemoryPageTypeRows;
use PHPUnit\Framework\TestCase;

/**
 * The values of the fields of a page read from the storage (`valuesFrom()`): the fields written once for the page,
 * the ones written for each language, read through the definition of the type of the page.
 */
final class PageFieldsStoredValuesTest extends TestCase
{
    private PageFields $fields;

    protected function setUp(): void
    {
        $rows = new InMemoryPageTypeRows();
        $rows->writeFields('recipe', json_encode([
            ['code' => 'servings', 'kind' => 'integer', 'labels' => ['fr_FR' => 'Nombre de personnes'], 'min' => 1, 'max' => 20],
            ['code' => 'origin', 'kind' => 'text', 'labels' => ['fr_FR' => 'Origine'], 'translated' => true],
        ], \JSON_THROW_ON_ERROR));
        $this->fields = new PageFields(new PageTypeRepository($rows, $pages = new InMemoryPageRows(), new InMemoryPageListRows($pages, new InMemoryPageContentRows($pages)), new InMemoryItemTemplateRows()));
    }

    public function testTheFieldsOfThePageAndTheOnesOfTheLanguageAreReadTogether(): void
    {
        $values = $this->fields->valuesFrom($this->page('recipe', '{"servings":4}'), $this->texts('fr_FR', '{"origin":"France"}'));

        self::assertSame(['servings' => 4, 'origin' => 'France'], $values);
    }

    public function testTheFieldsOfAnotherLanguageAreNotThoseOfThisOne(): void
    {
        $page = $this->page('recipe', '{"servings":4}');

        self::assertSame('France', $this->fields->valuesFrom($page, $this->texts('fr_FR', '{"origin":"France"}'))['origin']);
        self::assertNull($this->fields->valuesFrom($page, $this->texts('en_US', null))['origin']);
    }

    public function testAFieldWrittenForTheLanguageIsNotReadFromThePageNorTheOtherWayRound(): void
    {
        $values = $this->fields->valuesFrom($this->page('recipe', '{"origin":"Page"}'), $this->texts('fr_FR', '{"servings":9}'));

        // The columns are merged, a code is read from whichever holds it: the definition decides what a value is.
        self::assertSame(['servings' => 9, 'origin' => 'Page'], $values);
    }

    public function testTheLanguageWinsWhenBothHoldTheSameCode(): void
    {
        $values = $this->fields->valuesFrom($this->page('recipe', '{"origin":"Page"}'), $this->texts('fr_FR', '{"origin":"Langue"}'));

        self::assertSame('Langue', $values['origin']);
    }

    public function testAValueTheFieldRefusesReadsNoneAndAFieldTheTypeDoesNotDefineIsNotRead(): void
    {
        $values = $this->fields->valuesFrom($this->page('recipe', '{"servings":"many","unknown":1}'), $this->texts('fr_FR', null));

        self::assertSame(['servings' => null, 'origin' => null], $values);
    }

    public function testAPageWhoseTypeHasNoFieldsHasNoValues(): void
    {
        self::assertSame([], $this->fields->valuesFrom($this->page('default', '{"servings":4}'), $this->texts('fr_FR', '{"origin":"France"}')));
    }

    public function testTheDefinitionsAreThoseOfTheTypeOfThePage(): void
    {
        self::assertSame(['servings', 'origin'], array_map(static fn ($field): string => $field->code, $this->fields->definitionsOfStored($this->page('recipe', null))->fields));
        self::assertSame([], $this->fields->definitionsOfStored($this->page('default', null))->fields);
    }

    private function page(string $type, ?string $fields): StoredPage
    {
        return new StoredPage(1, 0, 0, 1, $type, 0, null, 1, $fields, null, null, null, null, null, null, null, null, null);
    }

    private function texts(string $locale, ?string $translatedFields): StoredPageTexts
    {
        return new StoredPageTexts($locale, translatedFields: $translatedFields);
    }
}

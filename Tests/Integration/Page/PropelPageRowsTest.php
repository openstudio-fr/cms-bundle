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

namespace TheliaCMS\Tests\Integration\Page;

use OpenStudio\CmsBundle\Page\Storage\PageRows;
use Propel\Runtime\Map\TableMap;
use Propel\Runtime\Propel;
use Thelia\Test\IntegrationTestCase;
use TheliaCMS\Model\CmsPage;
use TheliaCMS\Model\CmsPageI18n;
use TheliaCMS\Model\CmsPageQuery;
use TheliaCMS\Page\PropelPageRows;
use TheliaCMS\Page\PropelPageTagRows;
use TheliaCMS\Tests\Contract\Page\PageRowsContract;

/**
 * The pages on Thelia, through the Propel models of `cms_page` and `cms_page_i18n`. The rows of the cases are written
 * by the models, and by SQL for the stored form of four-byte characters.
 *
 * Without the instance pool of Propel for the contract: a read would otherwise give back the object written.
 */
final class PropelPageRowsTest extends IntegrationTestCase
{
    use PageRowsContract;

    private int $lastTag = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Propel::disableInstancePooling();
    }

    protected function tearDown(): void
    {
        Propel::enableInstancePooling();

        parent::tearDown();
    }

    /** The models spell four-byte characters out; a read that passes them by decodes the column itself. */
    public function testFourByteCharactersStoredAsReferencesAreReadAsCharacters(): void
    {
        $id = $this->storePage();
        $this->storeTexts($id, 'fr_FR', ['title' => 'Titre']);
        $connection = Propel::getConnection('TheliaMain');
        $connection->prepare('UPDATE cms_page SET content_kind = ?, fields = ? WHERE id = ?')->execute(['k&#128512;', '{"a":"&#128512;"}', $id]);
        $connection->prepare('UPDATE cms_page_i18n SET title = ?, slug = ?, fixed_url = ?, chapo = ?, description = ?, meta_title = ?, meta_description = ?, og_title = ?, og_description = ?, twitter_card = ?, canonical = ?, translated_fields = ? WHERE id = ? AND locale = ?')
            ->execute(['T&#128512;', 's&#128512;', 'f&#128512;', 'C&#128512;', 'D&#128512;', 'MT&#128512;', 'MD&#128512;', 'OT&#128512;', 'OD&#128512;', 'tc&#128512;', 'https://example.test/&#128512;', '{"b":"&#128512;"}', $id, 'fr_FR']);

        $page = $this->pageRows()->find($id);
        $texts = $this->pageRows()->textsIn($id, 'fr_FR');

        self::assertSame("k\u{1F600}", $page?->contentKind);
        self::assertSame("{\"a\":\"\u{1F600}\"}", $page->fields);
        self::assertSame("T\u{1F600}", $texts->title);
        self::assertSame("s\u{1F600}", $texts->slug);
        self::assertSame("f\u{1F600}", $texts->fixedUrl);
        self::assertSame("C\u{1F600}", $texts->chapo);
        self::assertSame("D\u{1F600}", $texts->description);
        self::assertSame("MT\u{1F600}", $texts->metaTitle);
        self::assertSame("MD\u{1F600}", $texts->metaDescription);
        self::assertSame("OT\u{1F600}", $texts->ogTitle);
        self::assertSame("OD\u{1F600}", $texts->ogDescription);
        self::assertSame("tc\u{1F600}", $texts->twitterCard);
        self::assertSame("https://example.test/\u{1F600}", $texts->canonical);
        self::assertSame("{\"b\":\"\u{1F600}\"}", $texts->translatedFields);
    }

    /** The pool of a site is on: an object modified and never saved stays in it, and the read gives the table. */
    public function testAPageModifiedInMemoryAndNeverSavedIsReadAsTheTableHoldsIt(): void
    {
        $id = $this->storePage(['visible' => 1, 'page_type' => 'saved']);
        $this->storeTexts($id, 'fr_FR', ['title' => 'Enregistré']);
        Propel::enableInstancePooling();

        $page = CmsPageQuery::create()->findPk($id);
        self::assertNotNull($page);
        $page->setVisible(0)->setPageType('unsaved');
        $page->setLocale('fr_FR')->setTitle('Jamais enregistré');

        self::assertSame(1, $this->pageRows()->find($id)?->visible);
        self::assertSame('saved', $this->pageRows()->find($id)->pageType);
        self::assertSame('Enregistré', $this->pageRows()->textsIn($id, 'fr_FR')->title);
    }

    protected function pageRows(): PageRows
    {
        return new PropelPageRows();
    }

    protected function storePage(array $columns = []): int
    {
        $page = new CmsPage();
        $page->fromArray($columns, TableMap::TYPE_FIELDNAME);
        $page->save();

        return (int) $page->getId();
    }

    protected function storeTexts(int $pageId, string $locale, array $columns): void
    {
        $texts = new CmsPageI18n();
        $texts->fromArray(['id' => $pageId, 'locale' => $locale] + $columns, TableMap::TYPE_FIELDNAME);
        $texts->save();
    }

    protected function aTag(): int
    {
        return (new PropelPageTagRows())->add('Étiquette de contrat '.++$this->lastTag.uniqid(), null, null)->id;
    }
}

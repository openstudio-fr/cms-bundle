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
use Symfony\Component\DomCrawler\Form;
use TheliaCMS\Media\CmsMediaLibrary;
use TheliaCMS\Model\Map\CmsPageTableMap;
use TheliaCMS\Page\PageTagWriter;
use TheliaCMS\Page\PageTypeWriter;
use TheliaCMS\Tests\Integration\Security\AdminScreenTestCase;
use TheliaLibrary\Model\LibraryImage;

/**
 * The settings form of a page, posted as a browser posts it: what the table holds afterwards is what the form carried,
 * for a page that exists and for the page the form creates.
 */
final class PageSettingsScreenTest extends AdminScreenTestCase
{
    private const string TYPE = 'settings-screen-recipe';

    private LibraryImage $image;

    private LibraryImage $sharedImage;

    public function testEveryValueOfTheFormIsSavedOnAnExistingPage(): void
    {
        $this->givenTheRecipeType();
        $tag = $this->getService(PageTagWriter::class)->add('Atelier');
        $parent = $this->createPage('Un parent');
        $page = $this->createPage('Page à régler', published: false);

        $url = \sprintf('/admin/cms/pages/%d', $page->getId());
        // The fields offered are the ones of the type the page holds: the type changes first.
        $form = $this->screen($url)->filter('[data-testid="cms-page-save"]')->form();
        $form['cms_page[pageType]'] = self::TYPE;
        self::assertSame(302, $this->send('POST', $form->getUri(), $form->getPhpValues()));
        self::assertSame(self::TYPE, $this->getService(PageRows::class)->find((int) $page->getId())?->pageType);

        $form = $this->screen($url)->filter('[data-testid="cms-page-save"]')->form();
        $this->fill($form, (int) $parent->getId(), (int) $tag->id);

        self::assertSame(302, $this->send('POST', $form->getUri(), $form->getPhpValues()));

        $this->assertEveryValueIsStored((int) $page->getId(), (int) $parent->getId(), (int) $tag->id);
    }

    public function testEveryValueOfTheFormIsSavedOnTheNewPageItCreatesAndItOpens(): void
    {
        $this->givenTheRecipeType();
        $tag = $this->getService(PageTagWriter::class)->add('Atelier');
        $parent = $this->createPage('Un parent');

        $form = $this->screen('/admin/cms/pages/new?page_type='.self::TYPE)->filter('[data-testid="cms-page-save"]')->form();
        $this->fill($form, (int) $parent->getId(), (int) $tag->id);

        // "Save and publish" is posted at the top level of the request: a page that does not exist yet is not published.
        self::assertSame(302, $this->send('POST', $form->getUri(), [...$form->getPhpValues(), 'save_and_publish' => '1']));

        CmsPageTableMap::clearInstancePool();
        $id = (int) $this->getPropelConnection()->query("SELECT MAX(id) FROM cms_page WHERE page_type = '".self::TYPE."'")->fetchColumn();
        self::assertGreaterThan(0, $id, 'The page is created.');
        $this->assertEveryValueIsStored($id, (int) $parent->getId(), (int) $tag->id);

        $location = (string) $this->client->getResponse()->headers->get('Location');
        self::assertStringContainsString(\sprintf('/admin/cms/pages/%d', $id), $location, 'The screen opens the page it created.');
        $after = $this->screen($location);
        self::assertSame(0, $after->filter('[data-testid="bo-flash-danger"]')->count(), 'No publication was tried.');
        self::assertSame(1, $after->filter('[data-testid="bo-flash-success"]')->count());
    }

    public function testAnImageTheLibraryOfTheCmsDoesNotHoldIsNotKeptAsTheSharingImage(): void
    {
        $page = $this->createPage('Page à régler', published: false);
        $stranger = new LibraryImage();
        $stranger->setLocale($this->locale())->setFileName('stranger.jpg')->setTitle('stranger.jpg')->save();

        $form = $this->screen(\sprintf('/admin/cms/pages/%d', $page->getId()))->filter('[data-testid="cms-page-save"]')->form();
        $form['cms_page[ogImage]'] = (string) $stranger->getId();
        $form['cms_page[image]'] = (string) $stranger->getId();

        self::assertSame(302, $this->send('POST', $form->getUri(), $form->getPhpValues()));

        CmsPageTableMap::clearInstancePool();
        self::assertNull($this->getService(PageRows::class)->find((int) $page->getId())?->imageId);
        self::assertNull($this->getService(PageRows::class)->textsIn((int) $page->getId(), $this->locale())->ogImageId);
    }

    public function testAPageOfATypeWithNoModelIsStartedBlankUnderATitleCutTo255Characters(): void
    {
        $this->givenTheRecipeType();

        $form = $this->screen('/admin/cms/pages')->filter('[data-testid="cms-pages-from-type"]')->form();
        $form['page_type'] = self::TYPE;
        $form['title'] = str_repeat('é', 300);

        self::assertSame(302, $this->send('POST', $form->getUri(), $form->getPhpValues()));

        CmsPageTableMap::clearInstancePool();
        $id = (int) $this->getPropelConnection()->query("SELECT MAX(id) FROM cms_page WHERE page_type = '".self::TYPE."'")->fetchColumn();
        self::assertGreaterThan(0, $id, 'The page is of the type asked.');
        self::assertSame(str_repeat('é', 255), $this->getService(PageRows::class)->textsIn($id, $this->locale())->title);
        self::assertStringContainsString(\sprintf('/admin/cms/pages/%d', $id), (string) $this->client->getResponse()->headers->get('Location'));
    }

    private function givenTheRecipeType(): void
    {
        $types = $this->getService(PageTypeWriter::class);
        $types->saveField(self::TYPE, null, $this->locale(), ['code' => 'servings', 'kind' => 'integer', 'label' => 'Personnes']);
        $types->saveField(self::TYPE, null, $this->locale(), ['code' => 'tip', 'kind' => 'text', 'label' => 'Astuce', 'translated' => true]);
        $this->image = $this->cmsImage('page.jpg');
        $this->sharedImage = $this->cmsImage('shared.jpg');
    }

    private function cmsImage(string $fileName): LibraryImage
    {
        $image = new LibraryImage();
        $image->setLocale($this->locale())->setFileName($fileName)->setTitle($fileName);
        $image->save();
        $this->getService(CmsMediaLibrary::class)->tag((int) $image->getId());

        return $image;
    }

    private function fill(Form $form, int $parent, int $tag): void
    {
        $form['cms_page[title]'] = 'Page réglée';
        $form['cms_page[fixedUrl]'] = '/Atelier/Poterie/';
        $form['cms_page[chapo]'] = '<p>Le chapeau</p>';
        $form['cms_page[description]'] = '<p>La description</p>';
        $form['cms_page[parent]'] = (string) $parent;
        $form['cms_page[pageType]'] = self::TYPE;
        $form['cms_page[tag]'] = (string) $tag;
        $form['cms_page[image]'] = (string) $this->image->getId();
        $form['cms_page[ogImage]'] = (string) $this->sharedImage->getId();
        $form['cms_page[visible]'] = '0';
        $form['cms_page[titleBand]'] = '0';
        $form['cms_page[publishAt]'] = '2031-05-01T10:00';
        $form['cms_page[unpublishAt]'] = '2032-05-01T10:00';
        $form['cms_page[metaTitle]'] = 'Titre de la balise';
        $form['cms_page[metaDescription]'] = 'Description de la balise';
        $form['cms_page[ogTitle]'] = 'Titre partagé';
        $form['cms_page[ogDescription]'] = 'Description partagée';
        $form['cms_page[twitterCard]'] = 'summary';
        $form['cms_page[canonical]'] = 'https://example.com/atelier';
        $form['cms_page[noindex]'] = '1';
        $form['cms_page[nofollow]'] = '1';
        $form['cms_page[fields][servings]'] = '6';
        $form['cms_page[fields][tip]'] = 'Servir chaud.';
    }

    private function assertEveryValueIsStored(int $id, int $parent, int $tag): void
    {
        CmsPageTableMap::clearInstancePool();
        $stored = $this->getService(PageRows::class)->find($id);
        $texts = $this->getService(PageRows::class)->textsIn($id, $this->locale());
        self::assertNotNull($stored);
        self::assertSame(
            [$parent, self::TYPE, $tag, (int) $this->image->getId(), 0, 0, '2031-05-01 10:00:00', '2032-05-01 10:00:00', '{"servings":6}'],
            [$stored->parent, $stored->pageType, $stored->tagId, $stored->imageId, $stored->visible, $stored->titleBand, $stored->publishAt?->format('Y-m-d H:i:s'), $stored->unpublishAt?->format('Y-m-d H:i:s'), $stored->fields],
        );
        self::assertSame(
            ['Page réglée', 'atelier/poterie', '<p>Le chapeau</p>', '<p>La description</p>', 'Titre de la balise', 'Description de la balise', 'Titre partagé', 'Description partagée', (int) $this->sharedImage->getId(), 'summary', 'https://example.com/atelier', 1, 1, '{"tip":"Servir chaud."}'],
            [$texts->title, $texts->fixedUrl, $texts->chapo, $texts->description, $texts->metaTitle, $texts->metaDescription, $texts->ogTitle, $texts->ogDescription, $texts->ogImageId, $texts->twitterCard, $texts->canonical, $texts->noindex, $texts->nofollow, $texts->translatedFields],
        );
    }
}

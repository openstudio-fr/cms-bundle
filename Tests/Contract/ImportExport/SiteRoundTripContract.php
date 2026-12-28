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

namespace OpenStudio\CmsBundle\Tests\Contract\ImportExport;

use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Content\RichTextSection;
use OpenStudio\CmsBundle\Content\Section;
use OpenStudio\CmsBundle\Content\SectionAppearance;
use OpenStudio\CmsBundle\Generation\Brief;
use OpenStudio\CmsBundle\ImportExport\ExportFormat;
use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Page\Admin\PageDraft;
use OpenStudio\CmsBundle\Page\Admin\PageForm;
use OpenStudio\CmsBundle\Page\PageTypeRepository;
use OpenStudio\CmsBundle\Page\PageTypeWriter;
use OpenStudio\CmsBundle\Page\PublishedPageRepository;
use OpenStudio\CmsBundle\Page\Storage\PageTagRows;

/**
 * The export file is the backup of a site. What it has to hold is not "most of
 * the content" but all of it: emptying the tables and importing the file back
 * has to give the same site.
 */
trait SiteRoundTripContract
{
    use TransfersASite;

    /** The mark the core puts on what a model wrote. */
    private const string MARK = '{"ai_generated":true,"usage":"openstudio_cms.page_generation","model":"fake-model","generated_at":"2026-10-28T10:00:00+00:00","log_id":1}';

    public function testEmptyingTheSiteAndImportingItBackRestoresTheContent(): void
    {
        $writer = $this->serviceOfTheSite(CmsPageWriter::class);
        $locale = $this->localeOfTheSite();
        $tag = $this->tagNamed('Étiquette aller-retour');
        $this->serviceOfTheSite(PageTypeWriter::class)->add('wide-round-trip');
        $parent = $this->writtenPage('Nos services', '<h1>Nos services</h1><p>Ce que nous faisons.</p>', form: new PageForm(
            pageType: 'wide-round-trip',
            imageId: $this->anImageNamed('round-trip-page-image.jpg'),
            tagId: $tag,
            chapo: '<p>Un résumé reconnaissable.</p>',
            description: '<p>Une description reconnaissable.</p>',
        ));
        $this->writtenPage('Conseil et accompagnement', '<h1>Conseil</h1><p>Un texte reconnaissable, 42.</p>', form: new PageForm(parent: $parent));
        $this->writtenPage('Brouillon en cours', published: false);
        // A page the generator wrote, then published: the file carries the mark
        // of its draft and of its publication.
        $generated = $this->writtenPage('Page générée', published: false);
        $writer->saveContent($generated, $locale, Document::richText('<h1>Page générée</h1><p>Écrite par le modèle.</p>'), self::MARK);
        $writer->publish($generated, $locale);

        $file = $this->exportedSite();
        $before = $this->comparable($file);

        self::assertSame('nos-services', $before['Nos services']['address']);
        self::assertSame('wide-round-trip', $before['Nos services']['page_type']);
        self::assertSame('Étiquette aller-retour', $before['Nos services']['tag']);
        self::assertSame('round-trip-page-image.jpg', $before['Nos services']['image']);
        self::assertSame('<p>Un résumé reconnaissable.</p>', $before['Nos services']['translations'][$locale]['chapo']);
        self::assertNull($before['Nos services']['contents'][$locale]['published_provenance'], 'A page a person wrote has no mark.');
        self::assertSame('Nos services', $before['Conseil et accompagnement']['parent']);
        self::assertSame('nos-services/conseil-et-accompagnement', $before['Conseil et accompagnement']['address']);
        self::assertStringContainsString('reconnaissable, 42', (string) $before['Conseil et accompagnement']['contents'][$locale]['published_html']);
        self::assertNull($before['Brouillon en cours']['contents'][$locale]['published_at']);
        self::assertSame(self::MARK, $before['Page générée']['contents'][$locale]['published_provenance']);

        $this->emptyTheSite();
        self::assertSame([], $this->exportedSite()['pages'], 'The site was not emptied, so the import proves nothing.');

        $report = $this->import($file);

        self::assertSame([], $report->warnings());
        self::assertSame($before, $this->comparable($this->exportedSite()));
    }

    public function testAMarkOfAFileThatIsNotOneTheCoreWroteIsLeftOut(): void
    {
        $locale = $this->localeOfTheSite();
        $page = $this->pageOfAFile('Marque inventée', '<p>Bonjour</p>');
        $page['contents'][$locale]['draft_provenance'] = '{"ai_generated":true,"usage":"x","model":"<script>alert(1)</script>"}';
        $page['contents'][$locale]['published_provenance'] = 'not json';

        $this->import(['pages' => [$page]]);

        $content = $this->contentOf('Marque inventée');
        self::assertNull($content['draft_provenance'], 'A mark missing a field of the core is not one.');
        self::assertNull($content['published_provenance']);
    }

    public function testASecondImportChangesNothing(): void
    {
        $this->writtenPage('Page idempotente', '<h1>Page idempotente</h1>');
        $file = $this->exportedSite();

        $this->import($file);
        $afterFirst = $this->comparable($this->exportedSite());

        $report = $this->import($file);

        self::assertSame($afterFirst, $this->comparable($this->exportedSite()), 'Importing the same file twice duplicated content.');
        self::assertSame([], $report->createdCounts(), 'Nothing was new, so nothing should have been created.');
    }

    /**
     * A page holding an emoji survives being exported and imported back.
     */
    public function testAPageHoldingAnEmojiComesBackFromTheExportUnchanged(): void
    {
        $this->writtenPage('Page expressive', "<h1>Page expressive</h1><p>Photo \u{1F4F7} du studio</p>");
        $file = $this->exportedSite();
        $before = $this->contentOf('Page expressive')['published_html'];

        self::assertStringContainsString("Photo \u{1F4F7} du studio", html_entity_decode((string) $before));

        $this->emptyTheSite();
        $report = $this->import($file);

        self::assertSame([], $report->warnings());
        self::assertSame($before, $this->contentOf('Page expressive')['published_html'], 'The emoji did not come back the way it went in.');
    }

    public function testThePreciseRoomOfASectionComesBackFromTheExport(): void
    {
        $writer = $this->serviceOfTheSite(CmsPageWriter::class);
        $page = $this->writtenPage('Page espacée', published: false);
        $writer->saveContent($page, $this->localeOfTheSite(), new Document([
            new Section('intro', RichTextSection::NAME, ['html' => '<p>Texte</p>'], new SectionAppearance(background: '#f8d7d7', padding_top: '0px', padding_bottom: '64px', margin_top: '2rem')),
        ]));
        $writer->publish($page, $this->localeOfTheSite());

        $before = $this->contentOf('Page espacée')['published_html'];
        self::assertStringContainsString('padding-top:0px;padding-bottom:64px;margin-top:2rem', (string) $before);

        $file = $this->exportedSite();
        $this->emptyTheSite();
        $report = $this->import($file);

        self::assertSame([], $report->warnings());
        self::assertSame($before, $this->contentOf('Page espacée')['published_html']);
        self::assertSame(
            ['background' => '#f8d7d7', 'padding_top' => '0px', 'padding_bottom' => '64px', 'margin_top' => '2rem'],
            Document::fromJson((string) $this->contentOf('Page espacée')['draft_document'])?->section('intro')?->appearance->toArray(),
            'The document of the draft carries the room as it was written.',
        );
    }

    public function testAnImportedPageIsNotFlaggedAsChangedSinceItsPublication(): void
    {
        $this->writtenPage('Page publiée', '<h1>Page publiée</h1>');
        $file = $this->exportedSite();
        $this->emptyTheSite();

        $this->import($file);

        $content = $this->contentOf('Page publiée');
        self::assertNotNull($content['published_at']);
        self::assertLessThanOrEqual($content['published_at'], $content['updated_at'], 'The restored page says it holds unpublished work, so the back office asks to publish it again.');
    }

    /**
     * A file written by 1.x holds the markup of the former editor: its pages
     * come in without content, and the report says so once.
     */
    public function testAFileWrittenByTheFormerEditorImportsEverythingButTheContents(): void
    {
        $locale = $this->localeOfTheSite();
        $document = [
            'format' => 'thelia-cms',
            'version' => 1,
            'module_version' => '1.5.0',
            'locales' => [$locale],
            'pages' => [[
                'uid' => 'page-1',
                'parent' => null,
                'position' => 0,
                'visible' => true,
                'page_type' => 'default',
                'translations' => [$locale => ['title' => 'Page venue de 1.5.0', 'slug' => 'page-venue-de-1-5-0']],
                'contents' => [$locale => [
                    'project_data' => '{"pages":[]}',
                    'draft_html' => '<div class="cms-page-content"><p>Ancien</p></div>',
                    'draft_css' => '',
                    'published_html' => '<div class="cms-page-content"><p>Ancien</p></div>',
                    'published_css' => '',
                    'published_at' => '2026-01-01T00:00:00+00:00',
                ]],
            ]],
        ];

        $report = $this->import($document);

        self::assertCount(1, $report->warnings());
        self::assertStringContainsString('earlier version of the module', $report->warnings()[0]);

        $rows = $this->rowsOfTheSite(
            "SELECT i.title, c.published_at, c.draft_document
             FROM cms_page_i18n i
             LEFT JOIN cms_page_content c ON c.page_id = i.id AND c.locale = i.locale
             WHERE i.title = 'Page venue de 1.5.0'",
        );

        self::assertCount(1, $rows, 'The page itself is imported.');
        self::assertNull($rows[0]['published_at'], 'Markup without a document cannot go online.');
        self::assertNull($rows[0]['draft_document']);
    }

    /**
     * A file written before the blocks were removed: the rest comes in, and
     * the report says the blocks were left out.
     */
    public function testTheBlocksOfAnEarlierFileAreLeftOutAndSaidSo(): void
    {
        $locale = $this->localeOfTheSite();
        $document = [
            'format' => 'thelia-cms',
            'version' => 2,
            'module_version' => '2.0.0',
            'locales' => [$locale],
            'pages' => [[
                'uid' => 'page-1',
                'parent' => null,
                'position' => 0,
                'visible' => true,
                'page_type' => 'default',
                'translations' => [$locale => ['title' => 'Page à côté des blocs', 'slug' => 'page-a-cote-des-blocs']],
            ]],
            'blocks' => [
                ['code' => 'reassurance', 'translations' => [$locale => ['title' => 'Réassurance']], 'contents' => []],
                ['code' => 'horaires', 'translations' => [$locale => ['title' => 'Horaires']], 'contents' => []],
            ],
        ];

        $report = $this->import($document);

        self::assertSame(['This file holds 2 block(s), which this version of the module no longer has: they were left out.'], $report->warnings());
        self::assertCount(1, $this->rowsOfTheSite("SELECT id FROM cms_page_i18n WHERE title = 'Page à côté des blocs'"), 'The page is imported.');
    }

    public function testThePageTypesTheirModelAndTheFieldsOfThePagesComeBack(): void
    {
        $types = $this->serviceOfTheSite(PageTypeWriter::class);
        $types->add('recipe-round-trip');
        $types->describe('recipe-round-trip', $this->localeOfTheSite(), 'Recette', 'Les recettes.', new Brief('Une recette de saison.', 'chaleureux'), instructions: '- 300 mots au plus.');
        $types->saveField('recipe-round-trip', null, $this->localeOfTheSite(), ['code' => 'servings', 'kind' => 'integer', 'label' => 'Personnes']);
        $types->saveField('recipe-round-trip', null, $this->localeOfTheSite(), ['code' => 'tip', 'kind' => 'text', 'label' => 'Astuce', 'translated' => true]);
        $model = $this->serviceOfTheSite(CmsPageWriter::class)->createModel('recipe-round-trip', $this->localeOfTheSite(), 'Recette (modèle)');
        $this->serviceOfTheSite(CmsPageWriter::class)->saveFields($model, $this->localeOfTheSite(), ['servings' => 4]);
        $page = $this->writtenPage('Tarte aux pommes');
        $this->serviceOfTheSite(CmsPageWriter::class)->saveDraft($page, $this->localeOfTheSite(), new PageDraft(title: 'Tarte aux pommes', fields: ['servings' => 6, 'tip' => 'Servir tiède.']), new PageForm(pageType: 'recipe-round-trip'));

        $document = $this->exportedSite();

        $this->emptyTheSite();
        $this->writeOnTheSite("DELETE FROM cms_page_type WHERE code = 'recipe-round-trip'");
        $this->forgetWhatIsInMemory();

        $report = $this->import($document);

        self::assertSame([], $report->warnings());

        $repository = $this->serviceOfTheSite(PageTypeRepository::class);
        $details = $repository->details('recipe-round-trip');
        self::assertSame('Recette', $details->title($this->localeOfTheSite()));
        self::assertSame('chaleureux', $details->brief()?->tone);
        self::assertSame('- 300 mots au plus.', $details->instructions(), 'The instructions travel with the type.');
        self::assertSame(['servings', 'tip'], array_map(static fn ($field): string => $field->code, $details->fields()->fields));

        $importedModel = $repository->modelOf('recipe-round-trip');
        self::assertNotNull($importedModel, 'The model comes back as the model.');

        $pages = array_values(array_filter($this->exportedSite()['pages'], static fn (array $page): bool => 'recipe-round-trip' === $page['page_type'] && !$page['model']));
        self::assertCount(1, $pages);
        self::assertSame(['servings' => 6], $pages[0]['fields']);
        self::assertSame(['tip' => 'Servir tiède.'], $pages[0]['translations'][$this->localeOfTheSite()]['fields']);
    }

    /**
     * The model of a type is never published, and the front shows nothing but
     * published content: a file whose model carries a published version, edited
     * by hand or written elsewhere, must not put the model online, even when
     * the model is set visible.
     */
    public function testAModelImportedWithAPublishedVersionIsNotOnline(): void
    {
        $this->serviceOfTheSite(PageTypeWriter::class)->add('recipe-model-online');
        $this->serviceOfTheSite(CmsPageWriter::class)->createModel('recipe-model-online', $this->localeOfTheSite(), 'Recette (modèle) en ligne');

        $document = $this->exportedSite();

        foreach ($document['pages'] as $index => $page) {
            if (true === $page['model'] && 'recipe-model-online' === $page['page_type']) {
                // Online, as the model of this shop is: its visibility is a
                // setting of the edit screen, and the file carries it.
                $document['pages'][$index]['visible'] = true;
                $document['pages'][$index]['contents'][$this->localeOfTheSite()]['published_html'] = '<div class="cms-page-content"><p>Modèle publié</p></div>';
                $document['pages'][$index]['contents'][$this->localeOfTheSite()]['published_at'] = '2026-01-01T10:00:00+00:00';
            }
        }

        $this->emptyTheSite();
        $this->writeOnTheSite("DELETE FROM cms_page_type WHERE code = 'recipe-model-online'");
        $this->forgetWhatIsInMemory();

        $this->import($document);

        $imported = $this->serviceOfTheSite(PageTypeRepository::class)->modelOf('recipe-model-online');

        self::assertNotNull($imported, 'The model comes back as the model.');
        self::assertSame(0, $imported->visible, 'A model comes in offline, whatever the file says.');
        self::assertNull(
            $this->serviceOfTheSite(PublishedPageRepository::class)->find($imported->id, $this->localeOfTheSite()),
            'The model of a type is never served to a visitor.',
        );
        self::assertSame([], $this->serviceOfTheSite(PublishedPageRepository::class)->publishedLocales($imported->id), 'The model is published in no language.');
    }

    /**
     * A file written before the types had instructions: the type comes in
     * with its brief, and without instructions.
     */
    public function testATypeOfAFileWithoutInstructionsImports(): void
    {
        $document = [
            ...ExportFormat::header('test', [$this->localeOfTheSite()], new \DateTimeImmutable()),
            'page_types' => [['code' => 'recipe-before-instructions', 'brief' => 'Une recette de saison.', 'brief_tone' => null, 'brief_audience' => null, 'fields' => [], 'translations' => []]],
        ];

        $report = $this->import($document);

        self::assertSame([], $report->warnings());
        $details = $this->serviceOfTheSite(PageTypeRepository::class)->details('recipe-before-instructions');
        self::assertSame('Une recette de saison.', $details->brief()?->text);
        self::assertNull($details->instructions());
    }

    public function testATypeTheSiteDescribedAlreadyKeepsItsFields(): void
    {
        $types = $this->serviceOfTheSite(PageTypeWriter::class);
        $types->add('recipe-kept');
        $types->saveField('recipe-kept', null, $this->localeOfTheSite(), ['code' => 'servings', 'kind' => 'integer', 'label' => 'Personnes']);

        $document = [
            ...ExportFormat::header('test', [$this->localeOfTheSite()], new \DateTimeImmutable()),
            'page_types' => [['code' => 'recipe-kept', 'fields' => [['code' => 'people', 'kind' => 'integer']], 'translations' => []]],
        ];

        $report = $this->import($document);

        self::assertCount(1, $report->warnings());
        self::assertStringContainsString('recipe-kept', $report->warnings()[0]);
        self::assertNotNull($this->serviceOfTheSite(PageTypeRepository::class)->details('recipe-kept')->fields()->find('servings'));
    }

    private function tagNamed(string $name): int
    {
        return $this->serviceOfTheSite(PageTagRows::class)->add($name, null, null)->id;
    }

    /**
     * The pages of a file by their title, without the ids: the ones of an imported site are new, and comparing them
     * would only prove that auto-increment works.
     *
     * @param array<string, mixed> $file
     *
     * @return array<string, array<string, mixed>>
     */
    private function comparable(array $file): array
    {
        $locale = $this->localeOfTheSite();
        $titles = array_map(static fn (array $page): string => $page['translations'][$locale]['title'] ?? '', array_column($file['pages'], null, 'uid'));
        $images = array_column($file['media'], 'file_name', 'id');
        $pages = [];

        foreach ($file['pages'] as $page) {
            $title = $titles[$page['uid']];
            $page['address'] = $page['model'] || $page['zone'] ? null : $this->addressOf((int) substr($page['uid'], \strlen('page-')), $locale);
            $page['parent'] = null === $page['parent'] ? null : $titles[$page['parent']];
            $page['image'] = null === $page['image_id'] ? null : $images[$page['image_id']];
            unset($page['uid'], $page['image_id']);
            $pages[$title] = $page;
        }

        ksort($pages);

        return $pages;
    }
}

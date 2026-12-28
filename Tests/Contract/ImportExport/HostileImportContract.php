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
use OpenStudio\CmsBundle\Content\DocumentValidator;
use OpenStudio\CmsBundle\Content\RichTextSection;
use OpenStudio\CmsBundle\Content\SectionCatalog;
use OpenStudio\CmsBundle\ImportExport\ImportOptions;
use OpenStudio\CmsBundle\Tests\Support\Component\PriceTable;

/**
 * An export file is not a trusted author: whoever can hand one to the import
 * would otherwise put on the front what no back-office account may
 * publish. What it carries goes through the checks of the screens.
 */
trait HostileImportContract
{
    use TransfersASite;

    private const string HOSTILE = '<p>Bonjour</p><script>alert(1)</script><img src="/x.png" onerror="alert(2)" alt=""><a href="javascript:alert(3)">lien</a>';

    private const string EMBED = '<iframe src="https://www.youtube.com/embed/abc"></iframe>';

    public function testTheMarkupOfAPageIsFilteredLikeAPublication(): void
    {
        $report = $this->import(['pages' => [$this->pageOfAFile('Page hostile', self::HOSTILE.self::EMBED)]]);

        $content = $this->contentOf('Page hostile');

        foreach (['draft' => $content['draft_html'], 'published' => $content['published_html']] as $state => $html) {
            self::assertStringContainsString('<p>Bonjour</p>', (string) $html, \sprintf('The %s keeps what a page may hold.', $state));
            self::assertStringNotContainsString('<script', (string) $html, \sprintf('The %s loses its script.', $state));
            self::assertStringNotContainsString('onerror', (string) $html);
            self::assertStringNotContainsString('javascript:', (string) $html);
            self::assertStringNotContainsString('<iframe', (string) $html, 'Custom code needs the import to allow it.');
        }

        self::assertStringNotContainsString('alert(1)', (string) $this->rowsOfTheSite('SELECT content FROM cms_page_search WHERE page_id = '.$content['page_id'])[0]['content'], 'The search index is built from the filtered markup.');
        $this->assertWarned($report, 'Page hostile', 'filtered');
        $this->assertWarned($report, 'Page hostile', 'custom code');
    }

    public function testCustomCodeComesInWhenTheImportAllowsIt(): void
    {
        $report = $this->import(['pages' => [$this->pageOfAFile('Page avec vidéo', self::HOSTILE.self::EMBED)]], new ImportOptions(allowCustomCode: true));

        $html = (string) $this->contentOf('Page avec vidéo')['published_html'];

        self::assertStringContainsString('<iframe', $html, 'Allowed, the embed is kept.');
        self::assertStringNotContainsString('<script', $html, 'A script never is.');
        $this->assertNotWarned($report, 'custom code');
    }

    public function testADocumentTheCatalogueRefusesIsLeftOut(): void
    {
        $refused = json_encode(['version' => 1, 'sections' => [['id' => 'Not an id', 'component' => RichTextSection::NAME, 'props' => ['html' => '<p>Bonjour</p>']]]], \JSON_THROW_ON_ERROR);
        $page = $this->pageOfAFile('Page au document refusé', '<p>Bonjour</p>');
        $page['contents'][$this->localeOfTheSite()]['draft_document'] = $refused;
        $page['contents'][$this->localeOfTheSite()]['published_document'] = '{"sections": "none"}';

        $report = $this->import(['pages' => [$page]]);
        $content = $this->contentOf('Page au document refusé');

        self::assertNull($content['draft_document'], 'A document the screen would refuse is not stored.');
        self::assertNull($content['published_document'], 'Nor is one that is not shaped like a document.');
        self::assertStringContainsString('<p>Bonjour</p>', (string) $content['published_html'], 'The page still shows its filtered markup.');
        $this->assertWarned($report, 'Page au document refusé', 'document');
    }

    public function testAnAcceptedDocumentIsStoredAsTheValidatorWritesIt(): void
    {
        $this->import(['pages' => [$this->pageOfAFile('Page saine', '<p>Bonjour</p>')]]);

        self::assertSame(
            $this->serviceOfTheSite(DocumentValidator::class)->validate(Document::richText('<p>Bonjour</p>'))->toJson(),
            $this->contentOf('Page saine')['draft_document'],
        );
    }

    public function testAPageMadeOfAMissingComponentOfTheSiteKeepsItsDocument(): void
    {
        $ghost = json_encode(['version' => 1, 'sections' => [['id' => 'x', 'component' => 'Site:Ghost', 'props' => []]]], \JSON_THROW_ON_ERROR);
        $page = $this->pageOfAFile('Page fantôme', '<div></div>');
        $page['contents'][$this->localeOfTheSite()]['draft_document'] = $ghost;

        $this->import(['pages' => [$page]]);

        self::assertSame($ghost, $this->contentOf('Page fantôme')['draft_document'], 'It is saved again once the component is made here.');
    }

    public function testAMissingComponentOfTheSiteDoesNotShieldTheOtherSections(): void
    {
        $page = $this->pageOfAFile('Page fantôme piégée', '<div></div>');
        $page['contents'][$this->localeOfTheSite()]['draft_document'] = json_encode(['version' => 1, 'sections' => [
            ['id' => 'x', 'component' => 'Site:Ghost', 'props' => []],
            ['id' => 'Not an id', 'component' => RichTextSection::NAME, 'props' => ['html' => '<p>Bonjour</p>']],
        ]], \JSON_THROW_ON_ERROR);

        $report = $this->import(['pages' => [$page]]);

        self::assertNull($this->contentOf('Page fantôme piégée')['draft_document']);
        $this->assertWarned($report, 'Page fantôme piégée', 'document');
    }

    public function testAPageIsCheckedAgainstTheComponentsOfItsOwnFile(): void
    {
        $component = PriceTable::component();
        $page = $this->pageOfAFile('Page de tarifs', '<div></div>');
        $page['contents'][$this->localeOfTheSite()]['draft_document'] = json_encode(['version' => 1, 'sections' => [
            ['id' => 'plans', 'component' => $component->name(), 'props' => ['plans' => 'pas une liste']],
        ]], \JSON_THROW_ON_ERROR);
        // A catalogue already read in this process, before the component came in.
        $this->serviceOfTheSite(SectionCatalog::class)->all();

        $report = $this->import([
            'components' => [['code' => $component->code, 'label' => $component->label, 'description' => $component->description, 'props' => $component->props, 'sample' => $component->sample, 'template' => $component->template, 'css' => $component->css]],
            'pages' => [$page],
        ]);

        self::assertNull($this->contentOf('Page de tarifs')['draft_document'], 'The component came with the file, so its sections are read against it.');
        $this->assertWarned($report, 'Page de tarifs', 'document');
    }

    public function testAFormIsCheckedLikeTheFormScreenChecksIt(): void
    {
        $report = $this->import(['forms' => [
            self::form('hostile"><script>alert(1)</script>'),
            self::form('import-contact', recipients: 'ventes@example.com, pas-une-adresse, compta@example.com', retentionDays: -1),
            self::form('import-devis', retentionDays: 999999),
            self::form('import-rappel', retentionDays: 'toujours'),
        ]]);

        self::assertSame([], $this->rowsOfTheSite("SELECT id FROM cms_form WHERE code LIKE 'hostile%'"), 'A code the screen refuses is not imported.');
        $this->assertWarned($report, 'hostile', 'code');

        $contact = $this->formOf('import-contact');
        self::assertSame('ventes@example.com, compta@example.com', $contact['recipients'], 'Only the addresses that are addresses are kept.');
        $this->assertWarned($report, 'pas-une-adresse', 'address');
        self::assertSame(365, (int) $contact['retention_days'], 'A negative duration, which would keep the answers forever, falls back to the default.');

        self::assertSame(3650, (int) $this->formOf('import-devis')['retention_days'], 'The longest duration the screen accepts.');
        self::assertSame(365, (int) $this->formOf('import-rappel')['retention_days'], 'A duration that is not a number is not zero, which keeps forever.');
        $this->assertWarned($report, 'import-devis', 'kept');
    }

    /**
     * @return array<string, mixed>
     */
    private static function form(string $code, ?string $recipients = 'ventes@example.com', mixed $retentionDays = 365): array
    {
        return [
            'code' => $code,
            'active' => true,
            'recipients' => $recipients,
            'store_submissions' => true,
            'retention_days' => $retentionDays,
            'translations' => [],
            'fields' => [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formOf(string $code): array
    {
        return $this->rowsOfTheSite(\sprintf("SELECT recipients, retention_days FROM cms_form WHERE code = '%s'", $code))[0] ?? self::fail(\sprintf('The form "%s" was not imported.', $code));
    }
}

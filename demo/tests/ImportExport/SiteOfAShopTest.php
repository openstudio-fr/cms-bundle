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

namespace App\Tests\ImportExport;

use OpenStudio\CmsBundle\ImportExport\ImportOptions;
use OpenStudio\CmsBundle\Settings\CmsSettings;
use OpenStudio\CmsBundle\Tests\Contract\ImportExport\TransfersASite;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The export of a Thelia shop on an application that sells nothing: what is not of the shop comes in, and the report
 * names what is.
 */
final class SiteOfAShopTest extends KernelTestCase
{
    use TransfersASite;
    use TransfersASymfonySite;

    public function testThePagesComeInAndWhatBelongsToTheShopIsNamed(): void
    {
        $report = $this->import([
            'pages' => [$this->pageOfAFile('Nos services', '<p>Bonjour</p>')],
            'catalogue_contents' => [[
                'type' => 'product',
                'key' => ['reference' => 'SOFA-3', 'urls' => []],
                'contents' => $this->pageOfAFile('Fiche', '<p>Un canapé.</p>')['contents'],
            ]],
            'menus' => [['code' => 'main', 'translations' => ['fr_FR' => ['title' => 'Principal']], 'items' => [
                ['uid' => 'item-1', 'parent' => null, 'position' => 1, 'target_type' => 'page', 'target' => 'page-'.md5('Nos services'), 'translations' => ['fr_FR' => ['label' => 'Nos services']]],
                ['uid' => 'item-2', 'parent' => null, 'position' => 2, 'target_type' => 'category', 'target_id' => 7, 'translations' => ['fr_FR' => ['label' => 'Canapés']]],
            ]]],
            'settings' => ['site_mode' => 'vitrine', 'home_page' => 'page-'.md5('Nos services')],
        ], new ImportOptions(withSettings: true));

        self::assertStringContainsString('Bonjour', (string) $this->contentOf('Nos services')['published_html']);
        self::assertSame([], $this->rowsOfTheSite("SELECT name FROM cms_setting WHERE name = '".CmsSettings::SITE_MODE."'"), 'The application has no such mode to follow.');
        self::assertSame((string) $this->idOfThePage('Nos services'), $this->rowsOfTheSite("SELECT value FROM cms_setting WHERE name = 'home_page_id'")[0]['value'], 'The rest of the settings is applied.');
        self::assertSame([
            'The CMS content of the product with the reference "SOFA-3" was left out: this site has no such item.',
            'A menu entry points at a category of the catalogue by its number (7), which this site does not have: the entry was kept, and the menu screen lists it as having no target.',
        ], $report->warnings());
        self::assertSame(['page', 'category'], array_column($this->rowsOfTheSite('SELECT target_type FROM cms_menu_item ORDER BY position'), 'target_type'));
    }
}

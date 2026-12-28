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

use OpenStudio\CmsBundle\ImportExport\ImportOptions;

/**
 * The shape an import gives the tree of pages and the entries of a menu.
 */
trait ImportStructureContract
{
    use TransfersASite;

    public function testAMenuReplacedByTheImportKeepsOnlyTheEntriesOfTheFile(): void
    {
        $this->import(['menus' => [$this->menu('structure-menu', ['Ancienne entrée', 'Autre ancienne entrée'])]]);

        self::assertSame(['Ancienne entrée', 'Autre ancienne entrée'], $this->entriesOf('structure-menu'));

        $report = $this->import(['menus' => [$this->menu('structure-menu', ['Entrée du fichier'])]], new ImportOptions(replace: true));

        self::assertSame(1, $report->replacedCounts()['menus'] ?? null);
        self::assertSame(['Entrée du fichier'], $this->entriesOf('structure-menu'), 'The entries the site had are not merged with the ones of the file.');
    }

    public function testImportedPagesKeepThePositionTheFileGivesThem(): void
    {
        $this->import(['pages' => [
            $this->placedPage('Racine placée', null, 3),
            $this->placedPage('Enfant placé en cinq', 'Racine placée', 5),
            $this->placedPage('Enfant placé en quatre', 'Racine placée', 4),
        ]]);

        self::assertSame(3, $this->positionOf('Racine placée'));
        self::assertSame(5, $this->positionOf('Enfant placé en cinq'));
        self::assertSame(4, $this->positionOf('Enfant placé en quatre'));
    }

    /**
     * @param list<string> $labels
     *
     * @return array<string, mixed>
     */
    private function menu(string $code, array $labels): array
    {
        $items = [];

        foreach ($labels as $position => $label) {
            $items[] = [
                'uid' => 'item-'.$position,
                'parent' => null,
                'position' => $position + 1,
                'target_type' => 'url',
                'url' => '/'.$position,
                'translations' => [$this->localeOfTheSite() => ['label' => $label]],
            ];
        }

        return ['code' => $code, 'translations' => [$this->localeOfTheSite() => ['title' => $code]], 'items' => $items];
    }

    /**
     * @return list<string>
     */
    private function entriesOf(string $menu): array
    {
        return array_column($this->rowsOfTheSite(\sprintf(
            "SELECT t.label FROM cms_menu_item_i18n t INNER JOIN cms_menu_item i ON i.id = t.id INNER JOIN cms_menu m ON m.id = i.menu_id WHERE m.code = '%s' AND t.locale = '%s' ORDER BY i.position",
            $menu,
            $this->localeOfTheSite(),
        )), 'label');
    }

    /**
     * @return array<string, mixed>
     */
    private function placedPage(string $title, ?string $parentTitle, int $position): array
    {
        return [...$this->pageOfAFile($title, ''), 'parent' => null === $parentTitle ? null : 'page-'.md5($parentTitle), 'position' => $position, 'contents' => []];
    }

    private function positionOf(string $title): int
    {
        return (int) $this->rowsOfTheSite('SELECT position FROM cms_page WHERE id = '.$this->idOfThePage($title))[0]['position'];
    }
}

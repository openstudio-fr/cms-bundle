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

namespace OpenStudio\CmsBundle\Tests\Unit\ImportExport;

use OpenStudio\CmsBundle\ImportExport\Archive\FileRefusal;
use PHPUnit\Framework\TestCase;

/**
 * What an import says is a template and its values: a sentence missing from a catalogue shows in English on a screen in
 * another language, and one that lost a value stops the report from being shown.
 */
final class TransferMessagesCatalogueTest extends TestCase
{
    public function testEverySentenceOfAnImportIsInBothCatalogues(): void
    {
        $root = \dirname(__DIR__, 3);
        $english = require $root.'/translations/openstudio_cms.en_US.php';
        $french = require $root.'/translations/openstudio_cms.fr_FR.php';
        $templates = array_map(static fn (FileRefusal $refusal): string => $refusal->message(), FileRefusal::cases());

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root.'/src/ImportExport', \FilesystemIterator::SKIP_DOTS)) as $file) {
            $source = (string) file_get_contents($file->getPathname());
            preg_match_all("/(?:TranslatableText::of|->warn|::because)\\(\\s*'((?:[^'\\\\]|\\\\.)*)'/", $source, $found);
            array_push($templates, ...array_map(stripslashes(...), $found[1]));

            self::assertDoesNotMatchRegularExpression('/->warn\(\s*\\\\?sprintf/', $source, 'A sentence already filled matches no key: '.$file->getFilename());
        }

        $templates = array_unique($templates);
        self::assertGreaterThanOrEqual(65, \count($templates), 'The templates are found in the sources.');

        foreach ($templates as $template) {
            self::assertArrayHasKey($template, $english, 'In English: '.$template);
            self::assertSame($template, $english[$template]);
            self::assertArrayHasKey($template, $french, 'In French: '.$template);
            self::assertNotSame($template, $french[$template], 'Translated: '.$template);
            self::assertSame(self::placeholders($template), self::placeholders($french[$template]), 'Same values: '.$template);
        }
    }

    /**
     * @return list<string>
     */
    private static function placeholders(string $sentence): array
    {
        preg_match_all('/%(?:\d+\$)?[sd]/', $sentence, $found);

        return $found[0];
    }
}

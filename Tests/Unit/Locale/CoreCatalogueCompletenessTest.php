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

namespace OpenStudio\CmsBundle\Tests\Unit\Locale;

use PHPUnit\Framework\TestCase;

/**
 * Every text a template of the core or a `trans()` of `src/` writes under the domain `openstudio_cms` is a key of the
 * catalogues of the bundle: a host that reads `translations/` of the bundle, and Thelia once the adapter hands them to
 * its translator, find it there. A key missing from `en_US` is shown as typed, and one missing from `fr_FR` is
 * shown in English to the editors.
 *
 * Only a literal key is read: a key built at run time (`status.label|trans`, `trans($message)`) is not seen here.
 */
final class CoreCatalogueCompletenessTest extends TestCase
{
    /**
     * The twig filter, `'key'|trans({…}, 'openstudio_cms')`, and the PHP call, `->trans('key', …, TranslationDomain::NAME…)`.
     */
    private const string TWIG_TRANS = '/\'((?:[^\'\\\\\n]|\\\\.)+)\'\s*\|\s*trans\(\s*(?:\{[^\n]*?\}|\[\])\s*,\s*\'openstudio_cms\'\s*\)/';
    private const string PHP_TRANS = '/->trans\(\s*\'((?:[^\'\\\\\n]|\\\\.)+)\'\s*,(?:(?!;)[\s\S])*?TranslationDomain::NAME/';

    /**
     * French keys the catalogue leaves as they are on purpose: none.
     *
     * @var list<string>
     */
    private const array LEFT_IN_ENGLISH_IN_FRENCH = [];

    public function testEveryLiteralKeyOfTheTemplatesAndOfTheCoreIsInTheEnglishCatalogue(): void
    {
        $catalogue = $this->catalogue('en_US');
        $missing = array_values(array_diff(array_keys($this->usedKeys()), array_keys($catalogue)));

        self::assertSame([], $missing, 'Keys written under openstudio_cms and missing from translations/openstudio_cms.en_US.php.');
    }

    public function testEveryLiteralKeyOfTheTemplatesAndOfTheCoreIsInTheFrenchCatalogue(): void
    {
        $catalogue = $this->catalogue('fr_FR');
        $missing = array_values(array_diff(array_keys($this->usedKeys()), array_keys($catalogue), self::LEFT_IN_ENGLISH_IN_FRENCH));

        self::assertSame([], $missing, 'Keys written under openstudio_cms and missing from translations/openstudio_cms.fr_FR.php.');
    }

    public function testTheExtractionSeesTheKeysItIsMeantTo(): void
    {
        $used = $this->usedKeys();

        self::assertGreaterThan(800, \count(array_filter($used, static fn (string $file): bool => str_ends_with($file, '.twig'))), 'The templates give their keys.');
        self::assertGreaterThan(50, \count(array_filter($used, static fn (string $file): bool => str_ends_with($file, '.php'))), 'The PHP calls give their keys.');
        self::assertArrayHasKey('Add a tag', $used);
    }

    public function testTheTwoCataloguesCarryTheSameKeys(): void
    {
        self::assertSame(array_keys($this->catalogue('en_US')), array_keys($this->catalogue('fr_FR')));
    }

    /**
     * @return array<string, string> the key, and a file that writes it
     */
    private function usedKeys(): array
    {
        $root = \dirname(__DIR__, 3);
        $used = [];

        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root.'/src', \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if ('php' === $file->getExtension()) {
                $this->collect(self::PHP_TRANS, (string) file_get_contents($file->getPathname()), $file->getPathname(), $used);
            }
        }

        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root.'/templates', \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if (str_ends_with($file->getFilename(), '.twig')) {
                $this->collect(self::TWIG_TRANS, (string) file_get_contents($file->getPathname()), $file->getPathname(), $used);
            }
        }

        return $used;
    }

    /**
     * @param array<string, string> $used
     */
    private function collect(string $pattern, string $source, string $path, array &$used): void
    {
        if (1 > preg_match_all($pattern, $source, $found)) {
            return;
        }

        foreach ($found[1] as $key) {
            $used[(string) preg_replace('/\\\\([\'\\\\])/', '$1', $key)] ??= $path;
        }
    }

    /**
     * @return array<string, string>
     */
    private function catalogue(string $locale): array
    {
        $catalogue = require \dirname(__DIR__, 3).'/translations/openstudio_cms.'.$locale.'.php';
        self::assertIsArray($catalogue);

        return $catalogue;
    }
}

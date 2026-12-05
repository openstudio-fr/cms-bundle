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

namespace App\Tests\Page;

use Doctrine\DBAL\Connection;
use OpenStudio\CmsBundle\Locale\Language;
use OpenStudio\CmsBundle\Page\AdvertisedLanguages;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Symfony\Locale\ConfiguredLanguages;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageRows;
use OpenStudio\CmsBundle\Symfony\Settings\SiteConfiguration;
use OpenStudio\CmsBundle\Tests\Contract\Page\AdvertisedLanguagesContract;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * What a crawler is told of, on a Symfony application: the languages come from
 * its configuration (`visible`), the pages from the tables through DBAL.
 */
final class AdvertisedLanguagesTest extends KernelTestCase
{
    use AdvertisedLanguagesContract;

    protected function setUp(): void
    {
        $this->connection()->executeStatement('DELETE FROM '.DbalPageRows::TABLE);
    }

    public function testTheContainerGivesTheRuleOverTheConfiguredLanguages(): void
    {
        $rule = self::getContainer()->get('test.'.AdvertisedLanguages::class);
        self::assertInstanceOf(AdvertisedLanguages::class, $rule);

        // As Kernel.php configures them: German is switched off, the others shown.
        self::assertSame(['fr_FR', 'en_US'], $rule->locales());
    }

    public function testALanguageIsShownUnlessItsConfigurationSaysOtherwise(): void
    {
        $languages = (new SiteConfiguration(languages: [
            ['locale' => 'fr_FR'],
            ['locale' => 'it_IT', 'visible' => false],
            ['locale' => 'en_US', 'visible' => true],
        ]))->languages();

        self::assertSame([true, false, true], array_map(static fn (Language $language): bool => $language->visible, $languages));
    }

    protected function ruleFor(array $languages): AdvertisedLanguages
    {
        $configured = array_map(static fn (Language $language): array => [
            'locale' => $language->locale,
            'code' => $language->code,
            'title' => $language->title,
            'active' => $language->active,
            'visible' => $language->visible,
        ], $languages);
        $rows = self::getContainer()->get('test.'.PageRows::class);
        self::assertInstanceOf(PageRows::class, $rows);

        return new AdvertisedLanguages(new ConfiguredLanguages(new SiteConfiguration(languages: $configured), new RequestStack()), $rows);
    }

    protected function storePage(): int
    {
        $this->connection()->insert(DbalPageRows::TABLE, []);

        return (int) $this->connection()->lastInsertId();
    }

    protected function storeTexts(int $pageId, string $locale, array $columns): void
    {
        $this->connection()->insert(DbalPageRows::TEXTS, ['id' => $pageId, 'locale' => $locale] + $columns);
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}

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

namespace App\Tests\Skill;

use Doctrine\DBAL\Connection;
use OpenStudio\CmsBundle\Skill\Skill;
use OpenStudio\CmsBundle\Skill\SkillFiles;
use OpenStudio\CmsBundle\Skill\SkillRepository;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The skills a Symfony application ships: the nine of the core, `catalogue` and `page-structure` without a word of a shop.
 * Read through the repository, which sows an empty table with what the files of the container give.
 */
final class ShippedSkillsTest extends KernelTestCase
{
    protected function setUp(): void
    {
        $this->connection()->executeStatement('DELETE FROM cms_skill');
    }

    protected function tearDown(): void
    {
        $this->connection()->executeStatement('DELETE FROM cms_skill');

        parent::tearDown();
    }

    public function testASymfonyHostListsTheNineSkillsOfTheCoreAndNothingElse(): void
    {
        $skills = $this->skills();

        self::assertSame(
            ['accessibility', 'catalogue', 'content-migration', 'copywriting', 'design-system', 'motion', 'page-structure', 'seo', 'translation'],
            array_column($skills, 'code'),
        );
        self::assertSame(range(1, 9), array_column($skills, 'position'));
        self::assertSame(array_fill(0, 9, Skill::ORIGIN_MODULE), array_column($skills, 'origin'));
    }

    public function testCatalogueAndPageStructureCarryTheTextOfTheCoreWithoutAShop(): void
    {
        $byCode = [];

        foreach ($this->skills() as $skill) {
            $byCode[$skill->code] = $skill;
        }

        foreach (['catalogue', 'page-structure'] as $code) {
            $file = SkillFiles::defaultSkillsDirectory().'/'.$code.'/SKILL.md';
            self::assertSame(SkillFiles::parse((string) file_get_contents($file), $file)['body'], $byCode[$code]->body, $code.' is the text of the core.');
            self::assertSame(0, preg_match('/search_products|search_categories|product|categor/i', $byCode[$code]->body), $code.' names no shop.');
        }
    }

    /**
     * @return list<Skill>
     */
    private function skills(): array
    {
        $repository = self::getContainer()->get('test.'.SkillRepository::class);
        self::assertInstanceOf(SkillRepository::class, $repository);

        return $repository->all();
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}

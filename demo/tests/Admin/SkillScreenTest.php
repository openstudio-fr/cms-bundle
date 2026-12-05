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

namespace App\Tests\Admin;

use OpenStudio\CmsBundle\Skill\SkillRepository;
use OpenStudio\CmsBundle\Skill\Storage\SkillRows;
use OpenStudio\CmsBundle\Tests\Contract\Admin\SkillScreenContract;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The skills screen on a Symfony application, in the minimal layout of the bundle: the contract of the screen.
 */
final class SkillScreenTest extends WebTestCase
{
    use ScreenHost;
    use SkillScreenContract;

    protected function setUp(): void
    {
        $this->startScreenHost();
        $this->clean();
    }

    protected function tearDown(): void
    {
        $this->clean();

        parent::tearDown();
    }

    protected function skillRows(): SkillRows
    {
        $rows = self::getContainer()->get('test.'.SkillRows::class);
        self::assertInstanceOf(SkillRows::class, $rows);

        return $rows;
    }

    protected function sowSkills(): void
    {
        $repository = self::getContainer()->get('test.'.SkillRepository::class);
        self::assertInstanceOf(SkillRepository::class, $repository);
        $repository->sow();
    }

    private function clean(): void
    {
        $this->connection()->executeStatement('DELETE FROM cms_skill');
    }
}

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

namespace OpenStudio\CmsBundle\Tests\Unit\Skill;

use OpenStudio\CmsBundle\Skill\Skill;
use OpenStudio\CmsBundle\Skill\SkillFiles;
use OpenStudio\CmsBundle\Tests\Support\InMemoryFrontTheme;
use OpenStudio\CmsBundle\Theme\FrontTheme;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

/**
 * A skill file opens with a front matter and the rules follow: what the
 * module ships has to read, and a file without a name or a description is
 * refused rather than sown nameless.
 */
final class SkillFilesTest extends TestCase
{
    public function testAFileIsReadIntoItsFrontMatterAndItsBody(): void
    {
        $parsed = SkillFiles::parse("---\nname: copywriting\ndescription: How to write.\nalways: true\n---\n\n# Writing\n\nShort sentences.\n", 'test.md');

        self::assertSame('copywriting', $parsed['name']);
        self::assertSame('How to write.', $parsed['description']);
        self::assertTrue($parsed['always']);
        self::assertSame("# Writing\n\nShort sentences.", $parsed['body']);
    }

    public function testAlwaysDefaultsToFalse(): void
    {
        self::assertFalse(SkillFiles::parse("---\nname: seo\ndescription: Engines.\n---\nBody", 'test.md')['always']);
    }

    public function testAFileWithoutAFrontMatterIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('does not open with a front matter');

        SkillFiles::parse("# No front matter\n", 'test.md');
    }

    public function testAFileWithoutADescriptionIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('must declare a name and a description');

        SkillFiles::parse("---\nname: seo\n---\nBody", 'test.md');
    }

    public function testEveryShippedSkillReads(): void
    {
        $files = glob(\dirname(__DIR__, 3).'/skills/*/SKILL.md') ?: [];

        self::assertCount(9, $files);

        foreach ($files as $file) {
            $parsed = SkillFiles::parse((string) file_get_contents($file), $file);

            self::assertNotSame('', $parsed['body'], $file);
            self::assertSame(basename(\dirname($file)), $parsed['name'], 'The name of a shipped skill is the name of its directory.');
        }
    }

    public function testTheSkillsOfTheThemeAndOfItsParentsComeAfterTheModulesAndTheNearestOneWins(): void
    {
        $root = sys_get_temp_dir().'/theliacms-skills-'.bin2hex(random_bytes(4));

        try {
            $this->skill($root.'/module', 'seo', 'module seo');
            $this->skill($root.'/parent/skills', 'seo', 'parent seo');
            $this->skill($root.'/parent/skills', 'parent-only', 'parent only');
            $this->skill($root.'/parent/skills', 'both', 'parent both');
            $this->skill($root.'/child/skills', 'seo', 'child seo');
            $this->skill($root.'/child/skills', 'child-only', 'child only');
            $this->skill($root.'/child/skills', 'both', 'child both');

            $skills = (new SkillFiles(new InMemoryFrontTheme([$root.'/child', $root.'/parent']), $root.'/module'))->all();

            self::assertSame(['seo', 'both', 'parent-only', 'child-only'], array_column($skills, 'code'));
            self::assertSame(
                ['child seo', 'child both', 'parent only', 'child only'],
                array_column($skills, 'description'),
                'A skill of the same code is read from the nearest folder of the theme, which beats the module.',
            );
            self::assertSame([Skill::ORIGIN_THEME, Skill::ORIGIN_THEME, Skill::ORIGIN_THEME, Skill::ORIGIN_THEME], array_column($skills, 'origin'));
        } finally {
            (new Filesystem())->remove($root);
        }
    }

    public function testTheSkillsOfTheModuleAreReadFromItsOwnFolderByDefault(): void
    {
        self::assertNotSame([], glob(SkillFiles::defaultSkillsDirectory().'/*/SKILL.md'), 'The folder of the module that holds its skills.');
        self::assertSame(
            array_map(static fn (string $file): string => basename(\dirname($file)), glob(SkillFiles::defaultSkillsDirectory().'/*/SKILL.md') ?: []),
            array_column((new SkillFiles(new InMemoryFrontTheme()))->all(), 'code'),
        );
    }

    public function testASiteWhoseThemeCannotBeReadShipsTheSkillsOfTheModuleOnly(): void
    {
        $root = sys_get_temp_dir().'/theliacms-skills-'.bin2hex(random_bytes(4));

        try {
            $this->skill($root.'/module', 'seo', 'module seo');
            $theme = $this->createStub(FrontTheme::class);
            $theme->method('directories')->willThrowException(new \RuntimeException('No template.'));

            self::assertSame(['seo'], array_column((new SkillFiles($theme, $root.'/module'))->all(), 'code'));
        } finally {
            (new Filesystem())->remove($root);
        }
    }

    public function testASkillOfTheHostReplacesTheModulesAtTheSameCodeAndKeepsItsRank(): void
    {
        $root = sys_get_temp_dir().'/theliacms-skills-'.bin2hex(random_bytes(4));

        try {
            $this->skill($root.'/module', 'alpha', 'module alpha');
            $this->skill($root.'/module', 'beta', 'module beta');
            $this->skill($root.'/module', 'gamma', 'module gamma');
            $this->skill($root.'/host', 'beta', 'host beta');
            $this->skill($root.'/host', 'delta', 'host delta');
            $this->skill($root.'/host', 'gamma', 'host gamma', always: true);

            $skills = (new SkillFiles(new InMemoryFrontTheme(), $root.'/module', [$root.'/host']))->all();

            self::assertSame(['alpha', 'beta', 'gamma', 'delta'], array_column($skills, 'code'));
            self::assertSame(['module alpha', 'host beta', 'host gamma', 'host delta'], array_column($skills, 'description'));
            self::assertSame([1, 2, 3, 4], array_column($skills, 'position'), 'A replacement keeps the rank of the skill it replaces, and takes no rank of its own.');
            self::assertSame(array_fill(0, 4, Skill::ORIGIN_MODULE), array_column($skills, 'origin'));
            self::assertSame([false, false, true, false], array_column($skills, 'always'), 'A replacement keeps what its own file says, always included.');
        } finally {
            (new Filesystem())->remove($root);
        }
    }

    public function testTheThemeBeatsTheHostAndTheHostBeatsTheModule(): void
    {
        $root = sys_get_temp_dir().'/theliacms-skills-'.bin2hex(random_bytes(4));

        try {
            $this->skill($root.'/module', 'seo', 'module seo');
            $this->skill($root.'/module', 'tone', 'module tone');
            $this->skill($root.'/host', 'seo', 'host seo');
            $this->skill($root.'/host', 'tone', 'host tone');
            $this->skill($root.'/theme/skills', 'seo', 'theme seo');

            $skills = (new SkillFiles(new InMemoryFrontTheme([$root.'/theme']), $root.'/module', [$root.'/host']))->all();

            self::assertSame(['seo', 'tone'], array_column($skills, 'code'));
            self::assertSame(['theme seo', 'host tone'], array_column($skills, 'description'));
            self::assertSame([Skill::ORIGIN_THEME, Skill::ORIGIN_MODULE], array_column($skills, 'origin'));
            self::assertSame([3, 2], array_column($skills, 'position'), 'The theme still takes the next rank when it replaces: only the host keeps the rank it replaces.');
        } finally {
            (new Filesystem())->remove($root);
        }
    }

    public function testWithoutAFolderOfTheHostTheListIsTheModulesAndAFolderThatDoesNotExistAddsNothing(): void
    {
        $root = sys_get_temp_dir().'/theliacms-skills-'.bin2hex(random_bytes(4));

        try {
            $this->skill($root.'/module', 'seo', 'module seo');
            $theme = new InMemoryFrontTheme();

            $alone = (new SkillFiles($theme, $root.'/module'))->all();

            self::assertSame(['seo'], array_column($alone, 'code'));
            self::assertEquals($alone, (new SkillFiles($theme, $root.'/module', []))->all());
            self::assertEquals($alone, (new SkillFiles($theme, $root.'/module', [$root.'/nothing-here']))->all());
        } finally {
            (new Filesystem())->remove($root);
        }
    }

    private function skill(string $directory, string $code, string $description, bool $always = false): void
    {
        (new Filesystem())->dumpFile($directory.'/'.$code.'/SKILL.md', "---\nname: ".$code."\ndescription: ".$description."\n".($always ? "always: true\n" : '')."---\nBody of ".$code."\n");
    }
}

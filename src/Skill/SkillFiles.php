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

namespace OpenStudio\CmsBundle\Skill;

use OpenStudio\CmsBundle\Theme\FrontTheme;

/**
 * The skills shipped as files: `skills/<code>/SKILL.md` in the module, the
 * same layout in the folders the host gives (the adapter of a host that
 * knows more of its site), then in the active theme and its parents.
 *
 * A file opens with a front matter — `name`, `description`, `always` — and
 * the body follows. The code is the name of the directory. A skill read later
 * with the code of one read earlier replaces it: the host knows its shop, the
 * theme knows its site. A host skill that replaces one of the module keeps the
 * rank of the one it replaces, so the order of the skills in the prompt does
 * not depend on who wrote the text; a theme skill goes last, as it always has.
 */
final readonly class SkillFiles
{
    public function __construct(
        private FrontTheme $theme,
        private ?string $moduleSkillsDirectory = null,
        /** @var list<string> folders of skills the host ships, read after the module's and before the theme's; the last one wins */
        private array $hostSkillsDirectories = [],
    ) {
    }

    /** The folder of the skills the module ships: `skills` at its root. */
    public static function defaultSkillsDirectory(): string
    {
        return \dirname(__DIR__, 2).'/skills';
    }

    /**
     * @return list<Skill> in the order they are shipped: the module's, then the theme's
     */
    public function all(): array
    {
        $skills = [];
        $position = 0;

        foreach (self::readDirectory($this->moduleSkillsDirectory ?? self::defaultSkillsDirectory(), Skill::ORIGIN_MODULE, $position) as $skill) {
            $skills[$skill->code] = $skill;
        }

        foreach ($this->hostSkillsDirectories as $directory) {
            $hostPosition = 0;

            foreach (self::readDirectory($directory, Skill::ORIGIN_MODULE, $hostPosition) as $skill) {
                $skills[$skill->code] = self::atPosition($skill, isset($skills[$skill->code]) ? $skills[$skill->code]->position : ++$position);
            }
        }

        foreach (array_reverse($this->themeDirectories()) as $directory) {
            foreach (self::readDirectory($directory.'/skills', Skill::ORIGIN_THEME, $position) as $skill) {
                $skills[$skill->code] = $skill;
            }
        }

        return array_values($skills);
    }

    /**
     * @return array{name: string, description: string, always: bool, body: string}
     *
     * @throws \InvalidArgumentException when the file has no readable front matter
     */
    public static function parse(string $content, string $file): array
    {
        if (1 !== preg_match('/\A---\s*\n(.*?)\n---\s*\n(.*)\z/s', $content, $match)) {
            throw new \InvalidArgumentException(\sprintf('%s does not open with a front matter between two "---" lines.', $file));
        }

        $front = [];

        foreach (preg_split('/\R/', $match[1]) ?: [] as $line) {
            if (1 === preg_match('/^([a-z_]+):\s*(.*)$/', trim($line), $pair)) {
                $front[$pair[1]] = trim($pair[2], " \t\"'");
            }
        }

        if ('' === ($front['name'] ?? '') || '' === ($front['description'] ?? '')) {
            throw new \InvalidArgumentException(\sprintf('%s must declare a name and a description in its front matter.', $file));
        }

        return [
            'name' => $front['name'],
            'description' => $front['description'],
            'always' => \in_array(strtolower($front['always'] ?? 'false'), ['true', 'yes', '1'], true),
            'body' => trim($match[2]),
        ];
    }

    /**
     * @return list<Skill>
     */
    private static function readDirectory(string $directory, string $origin, int &$position): array
    {
        if (!is_dir($directory)) {
            return [];
        }

        $files = glob(rtrim($directory, '/').'/*/SKILL.md') ?: [];
        sort($files);
        $skills = [];

        foreach ($files as $file) {
            $parsed = self::parse((string) file_get_contents($file), $file);
            $code = basename(\dirname($file));

            $skills[] = new Skill(
                code: $code,
                name: $parsed['name'],
                description: $parsed['description'],
                body: $parsed['body'],
                origin: $origin,
                position: ++$position,
                always: $parsed['always'],
                shippedBody: $parsed['body'],
            );
        }

        return $skills;
    }

    private static function atPosition(Skill $skill, int $position): Skill
    {
        return new Skill(
            code: $skill->code,
            name: $skill->name,
            description: $skill->description,
            body: $skill->body,
            origin: $skill->origin,
            position: $position,
            enabled: $skill->enabled,
            always: $skill->always,
            shippedBody: $skill->shippedBody,
        );
    }

    /**
     * @return list<string> the active theme first, then its parents
     */
    private function themeDirectories(): array
    {
        try {
            return $this->theme->directories();
        } catch (\Throwable) {
            return [];
        }
    }
}

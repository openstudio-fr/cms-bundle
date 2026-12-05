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

namespace OpenStudio\CmsBundle\Tests\Support;

use OpenStudio\CmsBundle\Skill\Storage\SkillCodeTakenException;
use OpenStudio\CmsBundle\Skill\Storage\SkillRows;
use OpenStudio\CmsBundle\Skill\Storage\SkillValues;
use OpenStudio\CmsBundle\Skill\Storage\StoredSkill;
use OpenStudio\CmsBundle\Storage\StoredTime;

/**
 * The skills in memory, for the unit tests of the code that reads or writes
 * them: it holds to SkillRowsContract as the adapters do.
 */
final class InMemorySkillRows implements SkillRows
{
    private int $last = 0;

    /** @var array<string, array{id: int, name: string, description: ?string, body: ?string, shipped: ?string, origin: string, position: int, enabled: bool, always: bool, updatedBy: ?int, dates: array{string, string}}> */
    private array $rows = [];

    public function all(): array
    {
        $codes = array_keys($this->rows);
        usort($codes, fn (string $a, string $b): int => [$this->rows[$a]['position'], strcasecmp($a, $b)] <=> [$this->rows[$b]['position'], 0]);

        return array_map($this->stored(...), $codes);
    }

    public function find(string $code): ?StoredSkill
    {
        return isset($this->rows[$code]) ? $this->stored($code) : null;
    }

    public function add(SkillValues $values): int
    {
        if (isset($this->rows[$values->code])) {
            throw new SkillCodeTakenException(\sprintf('A skill already holds the code "%s".', $values->code));
        }

        $now = StoredTime::now();
        $this->rows[$values->code] = [
            'id' => ++$this->last,
            'name' => $values->name,
            'description' => $values->description,
            'body' => $values->body,
            'shipped' => $values->shippedBody,
            'origin' => $values->origin,
            'position' => $values->position,
            'enabled' => $values->enabled,
            'always' => $values->always,
            'updatedBy' => null,
            'dates' => [$now, $now],
        ];

        return $this->last;
    }

    public function write(string $code, string $body, bool $enabled, ?int $position, ?int $author): void
    {
        if (isset($this->rows[$code])) {
            $this->rows[$code]['body'] = $body;
            $this->rows[$code]['enabled'] = $enabled;
            $this->rows[$code]['position'] = $position ?? $this->rows[$code]['position'];
            $this->touch($code, $author);
        }
    }

    public function setBody(string $code, ?string $body, ?int $author): void
    {
        if (isset($this->rows[$code])) {
            $this->rows[$code]['body'] = $body;
            $this->touch($code, $author);
        }
    }

    public function moveTo(string $code, int $position): void
    {
        if (isset($this->rows[$code])) {
            $this->rows[$code]['position'] = $position;
            $this->rows[$code]['dates'][1] = StoredTime::now();
        }
    }

    public function reship(string $code, string $name, ?string $description, string $shippedBody, bool $always, bool $replaceBody): void
    {
        if (isset($this->rows[$code])) {
            $this->rows[$code]['name'] = $name;
            $this->rows[$code]['description'] = $description;
            $this->rows[$code]['shipped'] = $shippedBody;
            $this->rows[$code]['always'] = $always;
            $this->rows[$code]['body'] = $replaceBody ? $shippedBody : $this->rows[$code]['body'];
            $this->rows[$code]['dates'][1] = StoredTime::now();
        }
    }

    /**
     * @return array{string, string}
     */
    public function dates(string $code): array
    {
        return $this->rows[$code]['dates'];
    }

    private function touch(string $code, ?int $author): void
    {
        $this->rows[$code]['updatedBy'] = $author;
        $this->rows[$code]['dates'][1] = StoredTime::now();
    }

    private function stored(string $code): StoredSkill
    {
        $row = $this->rows[$code];

        return new StoredSkill(
            $row['id'],
            $code,
            $row['name'],
            $row['description'],
            $row['body'],
            $row['shipped'],
            $row['origin'],
            $row['position'],
            $row['enabled'],
            $row['always'],
            $row['updatedBy'],
            StoredTime::read($row['dates'][0]),
            StoredTime::read($row['dates'][1]),
        );
    }
}

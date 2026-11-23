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

namespace TheliaCMS\Skill;

use OpenStudio\CmsBundle\Security\AdministratorAccess;
use OpenStudio\CmsBundle\Skill\Skill;
use OpenStudio\CmsBundle\Skill\Storage\SkillRows;
use OpenStudio\CmsBundle\Skill\Storage\SkillValues;
use OpenStudio\CmsBundle\Skill\Storage\StoredSkill;

/**
 * The skills of the site, as `cms_skill` holds them.
 *
 * The shipped files are the seed and the reference: the first read sows them,
 * every read afterwards updates `shipped_body` where a file changed, and the
 * body itself only when the site never rewrote it. A skill the files no longer
 * ship is kept: the site may have come to depend on it.
 */
final readonly class SkillRepository
{
    public function __construct(
        private SkillRows $rows,
        private SkillFiles $files,
        private AdministratorAccess $access,
    ) {
    }

    /**
     * @return list<Skill> every skill, enabled or not, in position order
     */
    public function all(): array
    {
        $this->sow();

        return array_map(self::fromStored(...), $this->rows->all());
    }

    /**
     * @return list<Skill> the skills the generator reads, in position order
     */
    public function enabled(): array
    {
        return array_values(array_filter($this->all(), static fn (Skill $skill): bool => $skill->enabled));
    }

    public function find(string $code): ?Skill
    {
        $this->sow();
        $row = $this->rows->find($code);

        return null === $row ? null : self::fromStored($row);
    }

    /**
     * @throws \InvalidArgumentException when the code names no skill
     */
    public function save(string $code, string $body, bool $enabled, ?int $position = null): Skill
    {
        if (null === $this->rows->find($code)) {
            throw new \InvalidArgumentException(\sprintf('No skill is called "%s".', $code));
        }

        $this->rows->write($code, trim($body), $enabled, $position, $this->access->administratorId());

        return $this->find($code) ?? throw new \LogicException(\sprintf('The skill "%s" is gone.', $code));
    }

    /**
     * Moves the skill one slot up (`$direction` < 0) or down among all the
     * skills, then numbers every position again from 1: positions typed in the
     * edit form may repeat or leave gaps, and a swap needs one slot per skill.
     *
     * @throws \InvalidArgumentException when the code names no skill
     */
    public function move(string $code, int $direction): void
    {
        $this->sow();
        $rows = $this->rows->all();
        $codes = array_map(static fn (StoredSkill $row): string => $row->code, $rows);
        $offset = array_search($code, $codes, true);

        if (!\is_int($offset)) {
            throw new \InvalidArgumentException(\sprintf('No skill is called "%s".', $code));
        }

        $target = $offset + ($direction < 0 ? -1 : 1);

        if ($target >= 0 && $target < \count($rows)) {
            [$rows[$offset], $rows[$target]] = [$rows[$target], $rows[$offset]];
        }

        foreach ($rows as $index => $row) {
            if ($row->position !== $index + 1) {
                $this->rows->moveTo($row->code, $index + 1);
            }
        }
    }

    /**
     * Puts the shipped text back.
     *
     * @throws \InvalidArgumentException when the code names no skill, or one the files never shipped
     */
    public function restore(string $code): Skill
    {
        $row = $this->rows->find($code);

        if (null === $row || null === $row->shippedBody) {
            throw new \InvalidArgumentException(\sprintf('"%s" is not a shipped skill: there is nothing to restore.', $code));
        }

        $this->rows->setBody($code, $row->shippedBody, $this->access->administratorId());

        return $this->find($code) ?? throw new \LogicException(\sprintf('The skill "%s" is gone.', $code));
    }

    /**
     * Writes the shipped files into the table: new rows for new files, a new
     * `shipped_body` where a file changed, and the body too unless the site
     * rewrote it.
     *
     * An empty table takes the order of the files. Once it holds skills, their
     * positions are the site's: a new file goes after the last one, the rank
     * it has among the files being already taken.
     */
    public function sow(): void
    {
        $existing = [];
        $lastPosition = 0;

        foreach ($this->rows->all() as $row) {
            $existing[$row->code] = $row;
            $lastPosition = max($lastPosition, $row->position);
        }

        $sowingAnEmptyTable = [] === $existing;

        foreach ($this->files->all() as $shipped) {
            $row = $existing[$shipped->code] ?? null;

            if (null === $row) {
                $this->rows->add(new SkillValues(
                    $shipped->code,
                    $shipped->name,
                    $shipped->description,
                    $shipped->body,
                    $shipped->body,
                    $shipped->origin,
                    $sowingAnEmptyTable ? $shipped->position : ++$lastPosition,
                    true,
                    $shipped->always,
                ));

                continue;
            }

            if ($row->shippedBody === $shipped->body && $row->name === $shipped->name && $row->description === $shipped->description) {
                continue;
            }

            $this->rows->reship($shipped->code, $shipped->name, $shipped->description, $shipped->body, $shipped->always, $row->body === $row->shippedBody);
        }
    }

    private static function fromStored(StoredSkill $row): Skill
    {
        return new Skill(
            code: $row->code,
            name: $row->name,
            description: (string) $row->description,
            body: (string) $row->body,
            origin: $row->origin,
            position: $row->position,
            enabled: $row->enabled,
            always: $row->always,
            shippedBody: $row->shippedBody,
        );
    }
}

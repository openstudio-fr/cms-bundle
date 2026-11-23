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

namespace OpenStudio\CmsBundle\Skill\Storage;

/**
 * The storage of the skills of the site (`cms_skill`): one row each, a unique code, no translation.
 * Sowing the shipped files stays with the code that reads them; the storage only keeps what is given.
 */
interface SkillRows
{
    /**
     * @return list<StoredSkill> by position, then by code
     */
    public function all(): array;

    public function find(string $code): ?StoredSkill;

    /**
     * Adds a skill, both dates stamped, no author, and returns its id.
     *
     * @throws SkillCodeTakenException when a skill holds the code, even one added a moment before
     */
    public function add(SkillValues $values): int;

    /**
     * The text the site wrote, whether the generator reads it, and the author of the change; the
     * position only when given. `updated_at` stamped. An unknown code changes nothing.
     */
    public function write(string $code, string $body, bool $enabled, ?int $position, ?int $author): void;

    /** The text alone, and the author of the change, `updated_at` stamped. An unknown code changes nothing. */
    public function setBody(string $code, ?string $body, ?int $author): void;

    /** A new place, `updated_at` stamped, the author left. An unknown code changes nothing. */
    public function moveTo(string $code, int $position): void;

    /**
     * A shipped file that changed: its name, description, text and mark of always read, and the text
     * the site reads too when `$replaceBody`. `updated_at` stamped, the author left. An unknown code
     * changes nothing.
     */
    public function reship(string $code, string $name, ?string $description, string $shippedBody, bool $always, bool $replaceBody): void;
}

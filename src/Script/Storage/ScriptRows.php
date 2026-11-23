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

namespace OpenStudio\CmsBundle\Script\Storage;

/**
 * The storage of the snippets (`cms_script`): one row each, no translation.
 * Every adapter gives the same rows and the same order.
 */
interface ScriptRows
{
    /**
     * Every snippet, in the order it was added.
     *
     * @return list<StoredScript>
     */
    public function all(): array;

    /**
     * The active snippets of one place, in the order they were added; none for a
     * place no snippet was written in.
     *
     * @return list<StoredScript>
     */
    public function activeIn(string $placement): array;

    public function find(int $id): ?StoredScript;

    /**
     * Adds a snippet, both dates stamped, and returns its id. The author is stored as given, for the
     * creation and the last change alike.
     */
    public function add(ScriptValues $values, ?int $author): int;

    /**
     * Rewrites every value of the snippet and the author of the change, `updated_at` stamped,
     * `created_at` and the creator kept. An unknown id changes nothing.
     */
    public function change(int $id, ScriptValues $values, ?int $author): void;

    /** An unknown id is no error. */
    public function remove(int $id): void;
}

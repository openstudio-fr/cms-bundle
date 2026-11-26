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

namespace OpenStudio\CmsBundle\Script\Admin;

use OpenStudio\CmsBundle\Script\ScriptPlacement;
use OpenStudio\CmsBundle\Script\Storage\ScriptRows;
use OpenStudio\CmsBundle\Script\Storage\StoredScript;

/**
 * Reads the snippets the scripts screen lists and edits.
 */
final readonly class CmsScriptRepository
{
    public function __construct(
        private ScriptRows $scripts,
    ) {
    }

    /**
     * Every snippet, in the order it was added, under the place it is written
     * in; a place with no snippet is there with an empty list.
     *
     * @return array<string, list<StoredScript>>
     */
    public function byPlacement(): array
    {
        $grouped = [];

        foreach (ScriptPlacement::cases() as $placement) {
            $grouped[$placement->value] = [];
        }

        foreach ($this->scripts->all() as $script) {
            $grouped[ScriptPlacement::fromStorage($script->placement)->value][] = $script;
        }

        return $grouped;
    }

    public function find(int $id): ?StoredScript
    {
        return $this->scripts->find($id);
    }
}

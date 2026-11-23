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

namespace TheliaCMS\Script;

use OpenStudio\CmsBundle\Script\ConsentGate;
use OpenStudio\CmsBundle\Script\ScriptPlacement;
use OpenStudio\CmsBundle\Script\Storage\ScriptRows;

/**
 * Writes the active snippets of one placement into the page, each held back or
 * not according to the vendor it names.
 */
final readonly class ScriptRenderer
{
    public function __construct(
        private ScriptRows $scripts,
    ) {
    }

    public function render(ScriptPlacement $placement): string
    {
        $out = [];

        foreach ($this->scripts->activeIn($placement->value) as $script) {
            $content = trim((string) $script->content);

            if ('' === $content) {
                continue;
            }

            $out[] = ConsentGate::wrap($content, $script->consentCategory);
        }

        return implode("\n", $out);
    }
}

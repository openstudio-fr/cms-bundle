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

// Usage (in the container, from the worktree): php tools/measure/probes/7k/skills-probe.php main|after
// main  = the core folder only (what Thelia builds today)
// after = the core folder, then the folder of the Thelia adapter (Skill/skills), theme empty
$loader = require __DIR__.'/../../../../var/worktree-autoload.php';
$loader->addPsr4('TheliaCMS\\Tests\\', __DIR__.'/../../../../Tests/', true);

use OpenStudio\CmsBundle\Skill\SkillFiles;
use OpenStudio\CmsBundle\Skill\SkillRepository;
use TheliaCMS\Tests\Support\InMemoryAdministratorAccess;
use TheliaCMS\Tests\Support\InMemoryFrontTheme;
use TheliaCMS\Tests\Support\InMemorySkillRows;

$mode = $argv[1] ?? 'main';
$root = dirname(__DIR__, 4);
$theme = new InMemoryFrontTheme();
$files = 'main' === $mode
    ? new SkillFiles($theme)
    : new SkillFiles($theme, null, [$root.'/Skill/skills']);

echo "== SkillFiles::all()\n";
echo var_export(array_map(static fn ($skill): array => get_object_vars($skill), $files->all()), true), "\n";

$rows = new InMemorySkillRows();
(new SkillRepository($rows, $files, new InMemoryAdministratorAccess()))->sow();

echo "== rows after sow() on an empty table\n";
echo var_export(array_map(static function ($row): array {
    $values = get_object_vars($row);
    unset($values['createdAt'], $values['updatedAt']);

    return $values;
}, $rows->all()), true), "\n";

// A second sow on the sown table: nothing to reship.
$before = serialize(array_map(static fn ($row) => get_object_vars($row), $rows->all()));
(new SkillRepository($rows, $files, new InMemoryAdministratorAccess()))->sow();
echo '== second sow changes nothing (reship) except dates: ', $before === serialize(array_map(static fn ($row) => get_object_vars($row), $rows->all())) ? 'yes' : 'no', "\n";

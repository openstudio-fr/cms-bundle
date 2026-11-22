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

namespace OpenStudio\CmsBundle\Symfony\Storage;

use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Types\Types;

/**
 * What every table of the module shares in a Symfony application, so that its
 * columns are those of `Config/TheliaMain.sql` (StorageSchemaTest of the
 * demonstration host compares them).
 */
final class CmsTables
{
    /** The options of every table of `TheliaMain.sql`. */
    public const array OPTIONS = [
        'engine' => 'InnoDB',
        'charset' => 'utf8mb4',
        'collation' => 'utf8mb4_general_ci',
        'row_format' => 'DYNAMIC',
    ];

    /**
     * A TIMESTAMP column that may be null. DBAL has no TIMESTAMP type: the
     * column is a DATETIME to Doctrine, created as TIMESTAMP by its definition,
     * which the comparison of schemas leaves out, so a migration never turns
     * it into a DATETIME.
     */
    public static function timestamp(string $name): Column
    {
        return Column::editor()
            ->setUnquotedName($name)
            ->setTypeName(Types::DATETIME_IMMUTABLE)
            ->setNotNull(false)
            ->setColumnDefinition('TIMESTAMP NULL')
            ->create();
    }
}

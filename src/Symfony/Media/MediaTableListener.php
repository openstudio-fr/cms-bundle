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

namespace OpenStudio\CmsBundle\Symfony\Media;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Doctrine\ORM\Tools\ToolEvents;

/**
 * Adds the tables of the media library to the schema Doctrine builds from the
 * mapping, so that `doctrine:schema:update` creates them and
 * `doctrine:migrations:diff` neither forgets nor drops them.
 */
#[AsDoctrineListener(event: ToolEvents::postGenerateSchema)]
final readonly class MediaTableListener
{
    public function postGenerateSchema(GenerateSchemaEventArgs $event): void
    {
        $event->setSchema(DbalMediaTags::withTables(DbalMediaLibrary::withTables($event->getSchema())));
    }
}

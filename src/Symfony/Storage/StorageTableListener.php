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

use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Doctrine\ORM\Tools\ToolEvents;
use OpenStudio\CmsBundle\Symfony\Content\DbalComponentRows;
use OpenStudio\CmsBundle\Symfony\Content\DbalContentStepRows;
use OpenStudio\CmsBundle\Symfony\Form\DbalFormRows;
use OpenStudio\CmsBundle\Symfony\Form\DbalSubmissionRows;
use OpenStudio\CmsBundle\Symfony\Form\DbalThrottleCounter;
use OpenStudio\CmsBundle\Symfony\Generation\DbalGenerationLedger;
use OpenStudio\CmsBundle\Symfony\Media\DbalIconNameRows;
use OpenStudio\CmsBundle\Symfony\Media\DbalVideoConversionRows;
use OpenStudio\CmsBundle\Symfony\Menu\DbalMenuRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageDocuments;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageRevisionRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageTagRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageTypeRows;
use OpenStudio\CmsBundle\Symfony\Script\DbalScriptRows;
use OpenStudio\CmsBundle\Symfony\Skill\DbalSkillRows;

/**
 * Adds the tables of the module, those of `Config/TheliaMain.sql`, to the
 * schema Doctrine builds from the mapping, so that `doctrine:schema:update`
 * creates them and `doctrine:migrations:diff` neither forgets nor drops them.
 */
#[AsDoctrineListener(event: ToolEvents::postGenerateSchema)]
final readonly class StorageTableListener
{
    public function postGenerateSchema(GenerateSchemaEventArgs $event): void
    {
        $schema = DbalPageDocuments::withTables($event->getSchema());
        $schema = DbalIconNameRows::withTable($schema);
        $schema = DbalGenerationLedger::withTable($schema);
        $schema = DbalMenuRows::withTables($schema);
        $schema = DbalFormRows::withTables($schema);
        $schema = DbalSubmissionRows::withTable($schema);
        $schema = DbalThrottleCounter::withTable($schema);
        $schema = DbalScriptRows::withTable($schema);
        $schema = DbalComponentRows::withTable($schema);
        $schema = DbalSkillRows::withTable($schema);
        $schema = DbalPageRevisionRows::withTable($schema);
        $schema = DbalContentStepRows::withTable($schema);
        $schema = DbalPageTypeRows::withTables($schema);
        $schema = DbalPageTagRows::withTable($schema);

        $event->setSchema(DbalVideoConversionRows::withTable($schema));
    }
}

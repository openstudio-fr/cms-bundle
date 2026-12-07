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

namespace OpenStudio\CmsBundle\Tests\Unit\Tags;

use OpenStudio\CmsBundle\Content\Kind\ContentKind;
use OpenStudio\CmsBundle\Content\Kind\ContentKinds;
use OpenStudio\CmsBundle\Content\SectionCatalog;
use OpenStudio\CmsBundle\Content\SectionDefinitionInterface;
use OpenStudio\CmsBundle\Content\SectionProviderInterface;
use OpenStudio\CmsBundle\Generation\Tool\GeneratorToolInterface;
use OpenStudio\CmsBundle\Generation\Tool\GeneratorTools;
use OpenStudio\CmsBundle\Http\CachePurger;
use OpenStudio\CmsBundle\Http\CachePurgerInterface;
use OpenStudio\CmsBundle\Maintenance\MaintenancePurge;
use OpenStudio\CmsBundle\Maintenance\MaintenancePurges;
use OpenStudio\CmsBundle\Media\Svg\Optimization\SvgOptimizationLevel;
use OpenStudio\CmsBundle\Media\Svg\Optimization\SvgOptimizationLevels;
use OpenStudio\CmsBundle\Partial\PartialDefinitionInterface;
use OpenStudio\CmsBundle\Partial\PartialRegistry;
use OpenStudio\CmsBundle\Theme\Place\PlaceWriter;
use OpenStudio\CmsBundle\Theme\Place\PlaceWriters;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;

/**
 * Once 1.0.0 is out, renaming a service tag breaks every host or module that
 * writes it as a string. The tags of the bundle are held under one prefix.
 */
final class ServiceTagNamesTest extends TestCase
{
    private const string PREFIX = 'openstudio_cms.';

    /**
     * @return iterable<string, array{class-string, class-string, string}>
     */
    public static function taggedServices(): iterable
    {
        yield 'content kind' => [ContentKind::class, ContentKinds::class, 'openstudio_cms.content_kind'];
        yield 'section' => [SectionDefinitionInterface::class, SectionCatalog::class, 'openstudio_cms.section'];
        yield 'section provider' => [SectionProviderInterface::class, SectionCatalog::class, 'openstudio_cms.section_provider'];
        yield 'partial' => [PartialDefinitionInterface::class, PartialRegistry::class, 'openstudio_cms.partial'];
        yield 'place writer' => [PlaceWriter::class, PlaceWriters::class, 'openstudio_cms.place_writer'];
        yield 'generator tool' => [GeneratorToolInterface::class, GeneratorTools::class, 'openstudio_cms.generator_tool'];
        yield 'cache purger' => [CachePurgerInterface::class, CachePurger::class, 'openstudio_cms.cache_purger'];
        yield 'svg optimization level' => [SvgOptimizationLevel::class, SvgOptimizationLevels::class, 'openstudio_cms.svg_optimization_level'];
        yield 'maintenance purge' => [MaintenancePurge::class, MaintenancePurges::class, 'openstudio_cms.maintenance_purge'];
    }

    /**
     * @param class-string $tagged
     * @param class-string $collector
     */
    #[DataProvider('taggedServices')]
    public function testTheInterfaceTagsItsServicesUnderTheFinalName(string $tagged, string $collector, string $expected): void
    {
        $names = [];
        foreach ((new \ReflectionClass($tagged))->getAttributes(AutoconfigureTag::class) as $attribute) {
            foreach ($attribute->newInstance()->tags as $tag) {
                $names[] = (string) array_key_first($tag);
            }
        }

        self::assertSame([$expected], $names);
        self::assertStringStartsWith(self::PREFIX, $expected);
    }

    /**
     * @param class-string $tagged
     * @param class-string $collector
     */
    #[DataProvider('taggedServices')]
    public function testTheCollectorReadsTheNameTheInterfaceDeclares(string $tagged, string $collector, string $expected): void
    {
        $collected = [];
        $constructor = (new \ReflectionClass($collector))->getConstructor();
        self::assertNotNull($constructor);
        foreach ($constructor->getParameters() as $parameter) {
            foreach ($parameter->getAttributes(AutowireIterator::class) as $attribute) {
                $argument = $attribute->newInstance()->value;
                self::assertInstanceOf(TaggedIteratorArgument::class, $argument);
                $collected[] = $argument->getTag();
            }
        }

        self::assertContains($expected, $collected);
    }

    public function testEveryTagConstantOfTheBundleCarriesThePrefix(): void
    {
        $constants = [
            ContentKind::class => ['TAG'],
            SectionCatalog::class => ['TAG', 'PROVIDER_TAG'],
            PartialRegistry::class => ['TAG'],
            PlaceWriter::class => ['TAG'],
            GeneratorTools::class => ['TAG'],
            SvgOptimizationLevel::class => ['TAG'],
            MaintenancePurge::class => ['TAG'],
        ];

        foreach ($constants as $class => $names) {
            foreach ($names as $name) {
                self::assertStringStartsWith(self::PREFIX, (string) (new \ReflectionClassConstant($class, $name))->getValue(), $class.'::'.$name);
            }
        }
    }
}

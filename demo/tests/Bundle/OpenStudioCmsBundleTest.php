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

namespace App\Tests\Bundle;

use OpenStudio\CmsBundle\Generation\Ai\Gateway\GeneratorUsages;
use OpenStudio\CmsBundle\ImportExport\Archive\ArchiveLimits;
use OpenStudio\CmsBundle\OpenStudioCmsBundle;
use OpenStudio\CmsBundle\Symfony\Address\PageAddressListener;
use OpenStudio\CmsBundle\Symfony\Ai\AiConfiguration;
use OpenStudio\CmsBundle\Symfony\Front\PageController;
use OpenStudio\CmsBundle\Symfony\Generation\ConfiguredReferenceFileJudging;
use OpenStudio\CmsBundle\Symfony\Media\SiteMediaLibraryFill;
use OpenStudio\CmsBundle\Symfony\Routing\BundleRoutes;
use OpenStudio\CmsBundle\Symfony\Routing\GenerationRoutes;
use OpenStudio\CmsBundle\Symfony\Security\SymfonyAdministratorAccess;
use OpenStudio\CmsBundle\Symfony\Settings\SiteConfiguration;
use OpenStudio\CmsBundle\Symfony\SymfonyServices;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Configuration;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;

/**
 * The bundle class: where it finds its folders, the tree of `openstudio_cms:` (defaults and refusals, each naming the key),
 * and what `loadExtension()` sets in the container from it (parameters, the arguments of the site, the AI).
 */
final class OpenStudioCmsBundleTest extends TestCase
{
    private const array MINIMAL = ['sign_in_route' => 'app_login', 'media_directory' => '/srv/media'];

    public function testThePathOfTheBundleIsTheRootOfTheRepositoryAndHoldsTheFoldersTheNextLotsRead(): void
    {
        $bundle = new OpenStudioCmsBundle();

        // `AbstractBundle::getPath()` is the parent of the folder of the class: `src/` is below the root.
        self::assertSame(\dirname(__DIR__, 3), $bundle->getPath());
        self::assertSame('OpenStudioCmsBundle', $bundle->getName());

        foreach (['templates', 'skills', 'assets'] as $folder) {
            self::assertDirectoryExists($bundle->getPath().'/'.$folder);
        }
    }

    public function testTheExtensionAliasIsOpenstudioCmsAndNotTheOneSymfonyDerivesFromTheClassName(): void
    {
        self::assertSame('openstudio_cms', (new OpenStudioCmsBundle())->getContainerExtension()?->getAlias());
    }

    public function testTheDefaultsAreTheOnesTheHostsGotBefore(): void
    {
        $config = $this->process(self::MINIMAL);

        self::assertSame(PageController::class, $config['page_controller']);
        self::assertNull($config['page_document_directory']);
        self::assertNull($config['font_directory']);
        self::assertNull($config['site_icon_file']);
        self::assertNull($config['countries']);
        self::assertNull($config['admin_form_themes']);
        self::assertSame(['directories' => null, 'namespace' => null, 'heading_looks' => null], $config['theme']);
        self::assertSame(['max_bytes' => null, 'max_files' => null], $config['transfer']);
        self::assertArrayNotHasKey('ai', $config);

        self::assertEquals(new SiteConfiguration(), $this->siteOf($config));
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('refusals')]
    public function testAValueThatIsNotValidIsRefusedWithTheNameOfItsKey(array $config, string $named): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage($named);

        $this->process($config);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function refusals(): iterable
    {
        $base = self::MINIMAL;

        yield 'no media directory' => [['sign_in_route' => 'app_login'], '"media_directory" under "openstudio_cms"'];
        yield 'no sign-in route' => [['media_directory' => '/m'], '"sign_in_route" under "openstudio_cms"'];
        yield 'an empty media directory' => [['sign_in_route' => 'x', 'media_directory' => ''], 'openstudio_cms.media_directory'];
        yield 'countries that are not a list' => [$base + ['countries' => 'FR'], 'openstudio_cms.countries'];
        yield 'countries that are a map' => [$base + ['countries' => ['first' => 'FR']], 'openstudio_cms.countries'];
        yield 'a country that is not a string' => [$base + ['countries' => [12]], 'openstudio_cms.countries'];
        yield 'no form theme' => [$base + ['admin_form_themes' => []], 'openstudio_cms.admin_form_themes'];
        yield 'an empty form theme' => [$base + ['admin_form_themes' => ['']], 'openstudio_cms.admin_form_themes'];
        yield 'no theme directory' => [$base + ['theme' => ['directories' => []]], 'openstudio_cms.theme.directories'];
        yield 'an empty theme directory' => [$base + ['theme' => ['directories' => ['']]], 'openstudio_cms.theme.directories'];
        yield 'an empty font directory' => [$base + ['font_directory' => ''], 'openstudio_cms.font_directory'];
        yield 'an archive of no byte' => [$base + ['transfer' => ['max_bytes' => 0]], 'openstudio_cms.transfer.max_bytes'];
        yield 'an archive of no file' => [$base + ['transfer' => ['max_files' => 0]], 'openstudio_cms.transfer.max_files'];
        yield 'an empty page document directory' => [$base + ['page_document_directory' => ''], 'openstudio_cms.page_document_directory'];
        yield 'a heading check mode that does not exist' => [$base + ['site' => ['heading_check_mode' => 'maybe']], 'openstudio_cms.site.heading_check_mode'];
        yield 'an accessibility check mode that does not exist' => [$base + ['site' => ['accessibility_check_mode' => 'off']], 'openstudio_cms.site.accessibility_check_mode'];
        yield 'no language' => [$base + ['site' => ['languages' => []]], 'openstudio_cms.site.languages'];
        yield 'a language with no locale' => [$base + ['site' => ['languages' => [['code' => 'fr']]]], 'openstudio_cms.site.languages'];
        yield 'a default language that is not offered' => [$base + ['site' => ['languages' => [['locale' => 'fr_FR', 'active' => false]]]], 'openstudio_cms.site.languages'];
        yield 'an AI with no platform' => [$base + ['ai' => ['models' => ['fast' => 'm']]], 'openstudio_cms.ai'];
        yield 'an AI with a range that does not exist' => [$base + ['ai' => ['platform' => 'p', 'models' => ['turbo' => 'm']]], 'turbo'];
        yield 'an AI with a usage that does not exist' => [$base + ['ai' => ['platform' => 'p', 'usages' => ['nothing' => 'm']]], 'nothing'];
        yield 'an AI with a model with no name' => [$base + ['ai' => ['platform' => 'p', 'models' => ['fast' => '']]], 'models.fast'];
        yield 'an AI with an effort that does not exist' => [$base + ['ai' => ['platform' => 'p', 'effort' => 'max']], 'openstudio_cms.ai.effort'];
        yield 'an AI with a judge that does not exist' => [$base + ['ai' => ['platform' => 'p', 'reference_file_judge' => 'maybe']], 'openstudio_cms.ai.reference_file_judge'];
        yield 'an AI that keeps the prompts for no day' => [$base + ['ai' => ['platform' => 'p', 'prompt_retention_days' => 0]], 'prompt_retention_days'];
        yield 'a key that does not exist' => [$base + ['colour' => 'blue'], 'openstudio_cms'];
    }

    public function testTheParametersAreSetFromTheConfigurationAndOnlyThoseThatAreGiven(): void
    {
        $builder = $this->load(self::MINIMAL);

        self::assertSame('/srv/media', $builder->getParameter(SymfonyServices::MEDIA_DIRECTORY));

        foreach ([SymfonyServices::PAGE_DOCUMENT_DIRECTORY, SymfonyServices::FONT_DIRECTORY, SymfonyServices::SITE_ICON_FILE, SymfonyServices::COUNTRIES, SymfonyServices::ADMIN_FORM_THEMES, SymfonyServices::THEME_DIRECTORIES, SymfonyServices::THEME_NAMESPACE, SymfonyServices::THEME_HEADING_LOOKS, ArchiveLimits::MAXIMUM_BYTES, ArchiveLimits::MAXIMUM_FILES] as $name) {
            self::assertFalse($builder->hasParameter($name), $name.' is left to its default when nobody gave it.');
        }

        $builder = $this->load(self::MINIMAL + [
            'page_document_directory' => '/srv/docs',
            'font_directory' => '/srv/type',
            'site_icon_file' => '/srv/icon.png',
            'countries' => ['FR', 'BE'],
            'transfer' => ['max_bytes' => 1000, 'max_files' => 20],
            'admin_form_themes' => ['form.html.twig'],
            'theme' => ['directories' => ['/srv/theme', '/srv/parent'], 'namespace' => 'Parts', 'heading_looks' => true],
        ]);

        self::assertSame('/srv/docs', $builder->getParameter(SymfonyServices::PAGE_DOCUMENT_DIRECTORY));
        self::assertSame('/srv/type', $builder->getParameter(SymfonyServices::FONT_DIRECTORY));
        self::assertSame('/srv/icon.png', $builder->getParameter(SymfonyServices::SITE_ICON_FILE));
        self::assertSame(['FR', 'BE'], $builder->getParameter(SymfonyServices::COUNTRIES));
        self::assertSame([1000, 20], [$builder->getParameter(ArchiveLimits::MAXIMUM_BYTES), $builder->getParameter(ArchiveLimits::MAXIMUM_FILES)]);
        self::assertSame(['form.html.twig'], $builder->getParameter(SymfonyServices::ADMIN_FORM_THEMES));
        self::assertSame(['/srv/theme', '/srv/parent'], $builder->getParameter(SymfonyServices::THEME_DIRECTORIES));
        self::assertSame('Parts', $builder->getParameter(SymfonyServices::THEME_NAMESPACE));
        self::assertTrue($builder->getParameter(SymfonyServices::THEME_HEADING_LOOKS));
    }

    public function testAnEmptyListOfCountriesIsAGivenValueAndNotAnAbsentOne(): void
    {
        self::assertSame([], $this->load(self::MINIMAL + ['countries' => []])->getParameter(SymfonyServices::COUNTRIES));
    }

    public function testASingleThemeDirectoryMayBeGivenAsAString(): void
    {
        self::assertSame('/srv/theme', $this->load(self::MINIMAL + ['theme' => ['directories' => '/srv/theme']])->getParameter(SymfonyServices::THEME_DIRECTORIES));
    }

    public function testTheValuesOfTheSiteReachTheSiteConfigurationOfTheContainer(): void
    {
        $builder = $this->load(self::MINIMAL + ['site' => [
            'name' => 'My site',
            'description' => 'About it',
            'sender_address' => 'cms@example.com',
            'url' => 'https://www.example.com',
            'sender_rate_limit_active' => false,
            'sender_attempts' => 3,
            'sender_minutes' => 15,
            'cache_ttl' => 120,
            'heading_check_mode' => 'block',
            'accessibility_check_mode' => 'block',
            'footer_menu_hook' => true,
            'item_content_hook' => false,
            'typography' => '{"h1":{"size":"2rem"}}',
            'languages' => [
                ['locale' => 'fr_FR', 'code' => 'fr', 'title' => 'Français'],
                ['locale' => 'en_US', 'domain' => 'https://en.example.com', 'active' => true, 'visible' => false],
            ],
        ]]);

        self::assertEquals([
            '$siteName' => 'My site',
            '$siteDescription' => 'About it',
            '$senderAddress' => 'cms@example.com',
            '$siteUrl' => 'https://www.example.com',
            '$senderRateLimitActive' => false,
            '$senderAttempts' => 3,
            '$senderMinutes' => 15,
            '$cacheTtl' => 120,
            '$headingCheckMode' => 'block',
            '$accessibilityCheckMode' => 'block',
            '$footerMenuHook' => true,
            '$itemContentHook' => false,
            '$siteTypography' => '{"h1":{"size":"2rem"}}',
            '$languages' => [
                ['locale' => 'fr_FR', 'code' => 'fr', 'title' => 'Français'],
                ['locale' => 'en_US', 'domain' => 'https://en.example.com', 'active' => true, 'visible' => false],
            ],
        ], $builder->getDefinition(SiteConfiguration::class)->getArguments());
    }

    public function testTheSignInRouteIsGivenToTheAdministratorAccess(): void
    {
        $builder = $this->load(['sign_in_route' => 'my_sign_in', 'media_directory' => '/m']);

        self::assertSame('my_sign_in', $builder->getDefinition(SymfonyAdministratorAccess::class)->getArgument('$signInRoute'));
    }

    public function testThePageControllerIsTheOneOfTheBundleUnlessTheHostGivesNullOrAnother(): void
    {
        self::assertSame(PageController::class, $this->load(self::MINIMAL)->getDefinition(PageAddressListener::class)->getArgument('$pageController'));
        self::assertNull($this->load(self::MINIMAL + ['page_controller' => null])->getDefinition(PageAddressListener::class)->getArgument('$pageController'));
        self::assertSame('App\\Page', $this->load(self::MINIMAL + ['page_controller' => 'App\\Page'])->getDefinition(PageAddressListener::class)->getArgument('$pageController'));
    }

    public function testWithoutAiTheHostHasNoGeneratorAndTheRoutesOfTheGeneratorAreNotServed(): void
    {
        $builder = $this->load(self::MINIMAL);

        self::assertFalse($builder->hasDefinition(AiConfiguration::class));
        self::assertFalse($builder->getDefinition(GenerationRoutes::class)->getArgument('$served'));
    }

    public function testTheAiOfTheConfigurationIsTheAiConfigurationOfTheContainer(): void
    {
        $builder = $this->load(self::MINIMAL + ['ai' => [
            'platform' => 'app.platform',
            'models' => ['fast' => 'small', 'advanced' => 'large'],
            'usages' => [GeneratorUsages::PAGE_GENERATION => 'special'],
            'prompt_retention_days' => 7,
            'effort' => 'anthropic',
            'reference_file_judge' => 'off',
        ]]);

        self::assertEquals([
            '$platform' => 'app.platform',
            '$models' => ['fast' => 'small', 'advanced' => 'large'],
            '$usages' => [GeneratorUsages::PAGE_GENERATION => 'special'],
            '$promptRetentionDays' => 7,
            '$effort' => 'anthropic',
        ], $builder->getDefinition(AiConfiguration::class)->getArguments());
        self::assertTrue($builder->getDefinition(GenerationRoutes::class)->getArgument('$served'));
        self::assertSame('off', $builder->getDefinition(ConfiguredReferenceFileJudging::class)->getArgument('$mode'));
    }

    public function testTheAiTakesItsDefaultsFromTheConfigurationClass(): void
    {
        $ai = $this->process(self::MINIMAL + ['ai' => ['platform' => 'app.platform']])['ai'];

        self::assertSame(['platform' => 'app.platform', 'models' => [], 'usages' => [], 'prompt_retention_days' => AiConfiguration::DEFAULT_PROMPT_RETENTION_DAYS, 'effort' => AiConfiguration::EFFORT_NONE, 'reference_file_judge' => AiConfiguration::REFERENCE_FILE_JUDGE_BLOCK], $ai);
    }

    public function testTheRoutesLoaderAndTheFillOfTheMediaLibraryAreDefinedForTheBundle(): void
    {
        $builder = $this->load(self::MINIMAL);

        self::assertTrue($builder->getDefinition(BundleRoutes::class)->hasTag('routing.loader'));
        self::assertTrue($builder->getDefinition(SiteMediaLibraryFill::class)->isPublic(), 'boot() takes the fill from the container.');
    }

    public function testAnEmptyConfigurationLoadsNothingIntoTheContainer(): void
    {
        $builder = $this->load([]);

        self::assertSame(['service_container'], array_keys($builder->getDefinitions()));
        self::assertFalse($builder->hasParameter(SymfonyServices::MEDIA_DIRECTORY));
    }

    public function testAConfigurationThatWritesAKeyAsksForTheTwoRequiredOnes(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('"sign_in_route" under "openstudio_cms"');

        $this->load(['site' => ['name' => 'x']]);
    }

    /**
     * @param list<array<string, mixed>> $configs the files of one application, in the order they are merged
     */
    #[DataProvider('aFullConfigurationAndAnEmptyOne')]
    public function testAnEmptyConfigurationMergedWithAFullOneInEitherOrderLeavesTheBundleConfigured(array $configs): void
    {
        $builder = $this->loadAll($configs);

        self::assertTrue($builder->hasDefinition(SiteMediaLibraryFill::class));
        self::assertSame('/srv/media', $builder->getParameter(SymfonyServices::MEDIA_DIRECTORY));
        self::assertSame('app_login', $builder->getDefinition(SymfonyAdministratorAccess::class)->getArgument('$signInRoute'));
    }

    /**
     * @return iterable<string, array{list<array<string, mixed>>}>
     */
    public static function aFullConfigurationAndAnEmptyOne(): iterable
    {
        yield 'the full one, then `~` (a `when@test` file)' => [[self::MINIMAL, []]];
        yield '`~`, then the full one' => [[[], self::MINIMAL]];
    }

    /**
     * @param list<array<string, mixed>> $configs
     */
    #[DataProvider('aKeyWrittenAndAnEmptyConfiguration')]
    public function testAKeyWrittenInOneFileAsksForTheRequiredOnesWhateverTheOrderOfTheFiles(array $configs): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('The child config "sign_in_route" under "openstudio_cms" must be configured.');

        $this->loadAll($configs);
    }

    /**
     * @return iterable<string, array{list<array<string, mixed>>}>
     */
    public static function aKeyWrittenAndAnEmptyConfiguration(): iterable
    {
        yield 'a key, then `~`' => [[['site' => ['name' => 'x']], []]];
        yield '`~`, then a key' => [[[], ['site' => ['name' => 'x']]]];
    }

    /**
     * @param list<array<string, mixed>> $configs
     */
    private function loadAll(array $configs): ContainerBuilder
    {
        $builder = new ContainerBuilder(new ParameterBag(['kernel.environment' => 'test', 'kernel.build_dir' => sys_get_temp_dir().'/openstudio-cms-demo/bundle-test', 'kernel.debug' => true]));
        (new OpenStudioCmsBundle())->getContainerExtension()?->load($configs, $builder);

        return $builder;
    }

    /**
     * @param array<string, mixed> $config
     *
     * @return array<string, mixed>
     */
    private function process(array $config): array
    {
        $bundle = new OpenStudioCmsBundle();

        return (new Processor())->processConfiguration(new Configuration($bundle, new ContainerBuilder(), 'openstudio_cms'), [$config]);
    }

    /**
     * @param array<string, mixed> $config
     */
    private function load(array $config): ContainerBuilder
    {
        $builder = new ContainerBuilder(new ParameterBag(['kernel.environment' => 'test', 'kernel.build_dir' => sys_get_temp_dir().'/openstudio-cms-demo/bundle-test', 'kernel.debug' => true]));
        (new OpenStudioCmsBundle())->getContainerExtension()?->load([$config], $builder);

        return $builder;
    }

    /**
     * @param array<string, mixed> $config
     */
    private function siteOf(array $config): SiteConfiguration
    {
        $site = $config['site'];

        return new SiteConfiguration($site['name'], $site['description'], $site['sender_address'], $site['url'], $site['sender_rate_limit_active'], $site['sender_attempts'], $site['sender_minutes'], $site['cache_ttl'], $site['heading_check_mode'], $site['accessibility_check_mode'], $site['footer_menu_hook'], $site['item_content_hook'], $site['typography'], $site['languages']);
    }
}

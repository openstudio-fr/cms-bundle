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
use OpenStudio\CmsBundle\OpenStudioCmsBundle;
use OpenStudio\CmsBundle\Symfony\Ai\AiConfiguration;
use OpenStudio\CmsBundle\Symfony\Form\ConfiguredCountries;
use OpenStudio\CmsBundle\Symfony\SymfonyServices;
use OpenStudio\CmsBundle\Symfony\Theme\TwigFrontTheme;
use OpenStudio\CmsBundle\Symfony\Twig\AdminFormThemesExtension;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\Compiler\MergeExtensionConfigurationPass;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Dumper\PhpDumper;
use Symfony\Component\DependencyInjection\ParameterBag\ContainerBag;

/**
 * The list keys of `openstudio_cms:` (`countries`, `admin_form_themes`, `theme.directories`) given by an environment variable,
 * through the processors of Symfony (`%env(json:NAME)%`). The value is only known when the container runs, so the tree lets the
 * placeholder through when the container is built and the reader of the parameter refuses a value that is not valid, with the name of
 * the parameter, as it refuses the same value written in the configuration.
 *
 * The container is the real one: the extension loaded by `MergeExtensionConfigurationPass`, the parameters compiled and dumped, the
 * environment read by the dumped class.
 */
final class ConfigurationEnvTest extends TestCase
{
    private const array MINIMAL = ['sign_in_route' => 'app_login', 'media_directory' => '/srv/media'];

    private const string VARIABLE = 'OPENSTUDIO_CMS_ENV_TEST';

    private static int $dumped = 0;

    protected function tearDown(): void
    {
        putenv(self::VARIABLE);
    }

    /**
     * @param array<string, mixed> $written the key as a host writes it in the configuration
     * @param array<string, mixed> $inEnv   the same key, given by the variable
     */
    #[DataProvider('keys')]
    public function testAKeyGivenByAnEnvironmentVariableIsReadAsTheSameValueWrittenInClear(array $written, array $inEnv, string $variable, string $parameter): void
    {
        $plain = $this->runtime(self::MINIMAL + $written);
        putenv(self::VARIABLE.'='.$variable);
        $fromEnv = $this->runtime(self::MINIMAL + $inEnv);

        self::assertSame($plain->getParameter($parameter), $fromEnv->getParameter($parameter));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, array<string, mixed>, string, string}>
     */
    public static function keys(): iterable
    {
        $placeholder = '%env(json:'.self::VARIABLE.')%';

        yield 'countries' => [['countries' => ['FR', 'BE']], ['countries' => $placeholder], '["FR","BE"]', SymfonyServices::COUNTRIES];
        yield 'no country' => [['countries' => []], ['countries' => $placeholder], '[]', SymfonyServices::COUNTRIES];
        yield 'countries by the csv processor' => [['countries' => ['FR', 'BE']], ['countries' => '%env(csv:'.self::VARIABLE.')%'], 'FR,BE', SymfonyServices::COUNTRIES];
        yield 'admin form themes' => [['admin_form_themes' => ['form.html.twig', 'other.html.twig']], ['admin_form_themes' => $placeholder], '["form.html.twig","other.html.twig"]', SymfonyServices::ADMIN_FORM_THEMES];
        yield 'theme directories' => [['theme' => ['directories' => ['/srv/theme', '/srv/parent']]], ['theme' => ['directories' => $placeholder]], '["\/srv\/theme","\/srv\/parent"]', SymfonyServices::THEME_DIRECTORIES];
    }

    public function testTheValuesOfTheVariablesReachTheReadersOfTheParameters(): void
    {
        putenv(self::VARIABLE.'=["fr","be"]');
        $container = $this->runtime(self::MINIMAL + ['countries' => '%env(json:'.self::VARIABLE.')%']);
        $countries = new ConfiguredCountries(new ContainerBag($container));
        self::assertCount(2, $countries->names('en'));

        putenv(self::VARIABLE.'=["form.html.twig"]');
        $container = $this->runtime(self::MINIMAL + ['admin_form_themes' => '%env(json:'.self::VARIABLE.')%']);
        self::assertSame(['cms_admin_form_themes' => ['form.html.twig']], (new AdminFormThemesExtension(new ContainerBag($container)))->getGlobals());

        putenv(self::VARIABLE.'=["\/srv\/theme\/","\/srv\/parent"]');
        $container = $this->runtime(self::MINIMAL + ['theme' => ['directories' => '%env(json:'.self::VARIABLE.')%']]);
        self::assertSame(['/srv/theme', '/srv/parent'], TwigFrontTheme::directoriesOf(new ContainerBag($container)));
    }

    public function testAnEmptyListOfThemeDirectoriesGivenByAVariableIsNoThemeAsForAParameterSetByHand(): void
    {
        putenv(self::VARIABLE.'=[]');
        $container = $this->runtime(self::MINIMAL + ['theme' => ['directories' => '%env(json:'.self::VARIABLE.')%']]);

        self::assertSame([], TwigFrontTheme::directoriesOf(new ContainerBag($container)));
    }

    public function testTheNameOfAModelMayBeGivenByAVariableAndReachesTheAiConfigurationAsAPlaceholder(): void
    {
        $merged = $this->merged(self::MINIMAL + ['ai' => [
            'platform' => 'app.platform',
            'models' => ['fast' => '%env(AI_MODEL_FAST)%'],
            'usages' => [GeneratorUsages::PAGE_GENERATION => '%env(AI_MODEL_PAGE)%'],
        ]]);

        $arguments = $merged->getDefinition(AiConfiguration::class)->getArguments();

        self::assertSame(['fast' => '%env(AI_MODEL_FAST)%'], $merged->resolveEnvPlaceholders($arguments['$models']));
        self::assertSame([GeneratorUsages::PAGE_GENERATION => '%env(AI_MODEL_PAGE)%'], $merged->resolveEnvPlaceholders($arguments['$usages']));
    }

    /**
     * @param array<string, mixed> $ai
     */
    #[DataProvider('aiKeysThatCannotBeGivenByAVariable')]
    public function testAnAiKeyThatTheContainerNeedsWhenItIsBuiltIsRefusedWithItsNameWhenAVariableGivesIt(array $ai, string $named): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage($named.' cannot be given by an environment variable');

        $this->merged(self::MINIMAL + ['ai' => $ai]);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function aiKeysThatCannotBeGivenByAVariable(): iterable
    {
        $variable = '%env('.self::VARIABLE.')%';
        $json = '%env(json:'.self::VARIABLE.')%';

        yield 'the platform' => [['platform' => $variable], '"platform"'];
        yield 'the models of the ranges' => [['platform' => 'app.platform', 'models' => $json], '"models"'];
        yield 'the models of the usages' => [['platform' => 'app.platform', 'usages' => $json], '"usages"'];
        yield 'the effort' => [['platform' => 'app.platform', 'effort' => $variable], '"effort"'];
        yield 'the days a prompt is kept' => [['platform' => 'app.platform', 'prompt_retention_days' => '%env(int:'.self::VARIABLE.')%'], '"prompt_retention_days"'];
        yield 'the judge of the joined files' => [['platform' => 'app.platform', 'reference_file_judge' => $variable], '"reference_file_judge"'];
    }

    public function testAThemeDirectoryGivenAsAPlainStringByAVariableIsOneDirectory(): void
    {
        putenv(self::VARIABLE.'=/srv/theme');
        $container = $this->runtime(self::MINIMAL + ['theme' => ['directories' => '%env('.self::VARIABLE.')%']]);

        self::assertSame(['/srv/theme'], TwigFrontTheme::directoriesOf(new ContainerBag($container)));
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('invalidValues')]
    public function testAValueOfTheVariableThatIsNotValidIsRefusedWithTheNameOfItsKey(array $config, string $value, string $named): void
    {
        putenv(self::VARIABLE.'='.$value);
        $container = $this->runtime(self::MINIMAL + $config);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($named);

        match (true) {
            isset($config['countries']) => new ConfiguredCountries(new ContainerBag($container)),
            isset($config['admin_form_themes']) => (new AdminFormThemesExtension(new ContainerBag($container)))->getGlobals(),
            default => TwigFrontTheme::directoriesOf(new ContainerBag($container)),
        };
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string, string}>
     */
    public static function invalidValues(): iterable
    {
        $placeholder = '%env(json:'.self::VARIABLE.')%';

        yield 'countries that are not a list' => [['countries' => $placeholder], '"FR"', SymfonyServices::COUNTRIES];
        yield 'countries that are a map' => [['countries' => $placeholder], '{"first":"FR"}', SymfonyServices::COUNTRIES];
        yield 'a country that is not a string' => [['countries' => $placeholder], '[12]', SymfonyServices::COUNTRIES];
        yield 'no form theme' => [['admin_form_themes' => $placeholder], '[]', SymfonyServices::ADMIN_FORM_THEMES];
        yield 'an empty form theme' => [['admin_form_themes' => $placeholder], '[""]', SymfonyServices::ADMIN_FORM_THEMES];
        yield 'form themes that are not a list' => [['admin_form_themes' => $placeholder], '"form.html.twig"', SymfonyServices::ADMIN_FORM_THEMES];
        yield 'an empty theme directory' => [['theme' => ['directories' => $placeholder]], '[""]', SymfonyServices::THEME_DIRECTORIES];
        yield 'theme directories that Symfony cannot decode as a list' => [['theme' => ['directories' => $placeholder]], '"/srv/theme"', SymfonyServices::THEME_DIRECTORIES];
        yield 'theme directories that are a map' => [['theme' => ['directories' => $placeholder]], '{"a":"/srv"}', SymfonyServices::THEME_DIRECTORIES];
    }

    /**
     * The extension loaded the way the kernel does it: its configuration processed with the environment placeholders of the
     * container, and what it defines merged in.
     *
     * @param array<string, mixed> $config
     */
    private function merged(array $config): ContainerBuilder
    {
        $builder = new ContainerBuilder();
        $builder->getParameterBag()->add(['kernel.environment' => 'test', 'kernel.build_dir' => sys_get_temp_dir().'/openstudio-cms-demo/bundle-test', 'kernel.debug' => true]);

        $extension = (new OpenStudioCmsBundle())->getContainerExtension();
        \assert(null !== $extension);
        $builder->registerExtension($extension);
        $builder->loadFromExtension('openstudio_cms', $config);

        (new MergeExtensionConfigurationPass())->process($builder);

        return $builder;
    }

    /**
     * The parameters of the extension in a container that is compiled and dumped, so that the environment is read as it is at run time.
     *
     * @param array<string, mixed> $config
     */
    private function runtime(array $config): Container
    {
        $builder = $this->merged($config);

        // Only the parameters are wanted: the services need the whole of an application to be compiled.
        $builder->setDefinitions([]);
        $builder->setAliases([]);
        $nothing = new class extends MergeExtensionConfigurationPass {
            public function process(ContainerBuilder $container): void
            {
            }
        };
        $passes = $builder->getCompilerPassConfig();
        $passes->setMergePass($nothing);
        $passes->setBeforeOptimizationPasses([]);
        $passes->setOptimizationPasses([]);
        $passes->setBeforeRemovingPasses([]);
        $passes->setRemovingPasses([]);
        $passes->setAfterRemovingPasses([]);
        $builder->compile();

        $class = 'OpenStudioCmsEnvTestContainer'.++self::$dumped.'x'.bin2hex(random_bytes(4));
        $source = (new PhpDumper($builder))->dump(['class' => $class]);
        \assert(\is_string($source));
        eval('?>'.$source);

        $container = new $class();
        \assert($container instanceof Container);

        return $container;
    }
}

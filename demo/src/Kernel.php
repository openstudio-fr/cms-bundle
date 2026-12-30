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

namespace App;

use App\Ai\AnthropicPlatformFactory;
use App\Ai\DemonstrationPlatform;
use App\Ai\SimulatedPlatform;
use App\Controller\SignInController;
use App\Place\ProbePlaceWriter;
use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Doctrine\Bundle\MigrationsBundle\DoctrineMigrationsBundle;
use Liip\ImagineBundle\LiipImagineBundle;
use OpenStudio\CmsBundle\Address\PageAddresses;
use OpenStudio\CmsBundle\Address\PageUrls;
use OpenStudio\CmsBundle\Catalogue\CatalogueItemKeys;
use OpenStudio\CmsBundle\Catalogue\CatalogueItemTitles;
use OpenStudio\CmsBundle\Catalogue\CatalogueRecords;
use OpenStudio\CmsBundle\Catalogue\Storage\ItemContentRows;
use OpenStudio\CmsBundle\Catalogue\Storage\ItemTemplateRows;
use OpenStudio\CmsBundle\Component\Admin\ToolkitAddresses;
use OpenStudio\CmsBundle\Content\Admin\SectionUsageFinder;
use OpenStudio\CmsBundle\Content\DocumentRenderer;
use OpenStudio\CmsBundle\Content\DocumentValidator;
use OpenStudio\CmsBundle\Content\Editing\ContentWriter;
use OpenStudio\CmsBundle\Content\Editing\Storage\ContentStepRows;
use OpenStudio\CmsBundle\Content\SectionAvailability;
use OpenStudio\CmsBundle\Content\SectionCatalog;
use OpenStudio\CmsBundle\Content\Site\SiteComponentRepository;
use OpenStudio\CmsBundle\Content\Site\SiteComponentUsage;
use OpenStudio\CmsBundle\Content\Site\Storage\ComponentRows;
use OpenStudio\CmsBundle\Form\Admin\CmsFormRepository;
use OpenStudio\CmsBundle\Form\Admin\CmsFormWriter;
use OpenStudio\CmsBundle\Form\Countries;
use OpenStudio\CmsBundle\Form\Storage\FormRows;
use OpenStudio\CmsBundle\Form\Storage\SubmissionRows;
use OpenStudio\CmsBundle\Form\Storage\ThrottleCounter;
use OpenStudio\CmsBundle\Front\EditButtonLinks;
use OpenStudio\CmsBundle\Generation\Admin\GenerationRunner;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\CallCosts;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\Gateway;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\KeptPrompts;
use OpenStudio\CmsBundle\Generation\AiSettingsWording;
use OpenStudio\CmsBundle\Generation\Component\CatalogueSamples;
use OpenStudio\CmsBundle\Generation\Component\ComponentGenerator;
use OpenStudio\CmsBundle\Generation\GeneratorAvailability;
use OpenStudio\CmsBundle\Generation\Ledger\GenerationLedger;
use OpenStudio\CmsBundle\Generation\PageGeneration;
use OpenStudio\CmsBundle\Generation\ProvenanceMarks;
use OpenStudio\CmsBundle\Generation\Text\TextGenerator;
use OpenStudio\CmsBundle\Generation\Tool\GeneratorTools;
use OpenStudio\CmsBundle\Generation\Tool\PublicWebClient;
use OpenStudio\CmsBundle\Http\Admin\AdminAssets;
use OpenStudio\CmsBundle\Http\Admin\AdminNavigation;
use OpenStudio\CmsBundle\Http\PageCacheListener;
use OpenStudio\CmsBundle\ImportExport\Archive\SiteArchives;
use OpenStudio\CmsBundle\ImportExport\SiteExporter;
use OpenStudio\CmsBundle\ImportExport\SiteImporter;
use OpenStudio\CmsBundle\ImportExport\Storage\ImportedMediaRows;
use OpenStudio\CmsBundle\Locale\LanguageAlternates;
use OpenStudio\CmsBundle\Locale\Languages;
use OpenStudio\CmsBundle\Maintenance\MaintenancePurges;
use OpenStudio\CmsBundle\Media\Admin\MediaCatalog;
use OpenStudio\CmsBundle\Media\Icon\IconCitations;
use OpenStudio\CmsBundle\Media\Icon\IconNameRows;
use OpenStudio\CmsBundle\Media\Icon\IconNames;
use OpenStudio\CmsBundle\Media\Library\MediaLibrary;
use OpenStudio\CmsBundle\Media\Library\MediaTags;
use OpenStudio\CmsBundle\Media\Video\VideoConversionQueue;
use OpenStudio\CmsBundle\Media\Video\VideoConversionRows;
use OpenStudio\CmsBundle\Menu\Admin\CmsMenuRepository;
use OpenStudio\CmsBundle\Menu\Admin\CmsMenuWriter;
use OpenStudio\CmsBundle\Menu\CmsMenuProvider;
use OpenStudio\CmsBundle\Menu\MenuCache;
use OpenStudio\CmsBundle\Menu\MenuTargetResolver;
use OpenStudio\CmsBundle\Menu\Storage\MenuRows;
use OpenStudio\CmsBundle\OpenStudioCmsBundle;
use OpenStudio\CmsBundle\Page\Admin\CmsPageAdminRepository;
use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Page\Admin\PageContentTargets;
use OpenStudio\CmsBundle\Page\AdvertisedLanguages;
use OpenStudio\CmsBundle\Page\CmsPageRenderer;
use OpenStudio\CmsBundle\Page\Document\PageDocumentRepository;
use OpenStudio\CmsBundle\Page\Document\PageDocuments;
use OpenStudio\CmsBundle\Page\Document\PageDocumentStorage;
use OpenStudio\CmsBundle\Page\Head\PageHeads;
use OpenStudio\CmsBundle\Page\PageInvalidator;
use OpenStudio\CmsBundle\Page\PageTagWriter;
use OpenStudio\CmsBundle\Page\PageTypeRepository;
use OpenStudio\CmsBundle\Page\PageTypeWriter;
use OpenStudio\CmsBundle\Page\PublishedPageRepository;
use OpenStudio\CmsBundle\Page\Storage\PageContentRows;
use OpenStudio\CmsBundle\Page\Storage\PageListRows;
use OpenStudio\CmsBundle\Page\Storage\PageReportRows;
use OpenStudio\CmsBundle\Page\Storage\PageRevisionRows;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Page\Storage\PageSearchRows;
use OpenStudio\CmsBundle\Page\Storage\PageTagRows;
use OpenStudio\CmsBundle\Page\Storage\PageTypeRows;
use OpenStudio\CmsBundle\Page\TrashPurger;
use OpenStudio\CmsBundle\Preview\ComponentPreviewLink;
use OpenStudio\CmsBundle\Preview\PreviewLink;
use OpenStudio\CmsBundle\Script\Storage\ScriptRows;
use OpenStudio\CmsBundle\Security\AdministratorAccess;
use OpenStudio\CmsBundle\Security\AdministratorNames;
use OpenStudio\CmsBundle\Security\CmsResources;
use OpenStudio\CmsBundle\Settings\CmsSettings;
use OpenStudio\CmsBundle\Settings\HostValues;
use OpenStudio\CmsBundle\Settings\SettingStore;
use OpenStudio\CmsBundle\Settings\SiteFonts;
use OpenStudio\CmsBundle\Settings\SiteIcon;
use OpenStudio\CmsBundle\Settings\SiteStyles;
use OpenStudio\CmsBundle\Settings\SiteStylesheets;
use OpenStudio\CmsBundle\Settings\SiteStylesPlaceWriter;
use OpenStudio\CmsBundle\Showcase\CmsComponentLibrary;
use OpenStudio\CmsBundle\Sitemap\SitemapCache;
use OpenStudio\CmsBundle\Skill\SkillRepository;
use OpenStudio\CmsBundle\Skill\Storage\SkillRows;
use OpenStudio\CmsBundle\Storage\Transactions;
use OpenStudio\CmsBundle\Symfony\Ai\AiConfiguration;
use OpenStudio\CmsBundle\Symfony\Ai\PlatformGateway;
use OpenStudio\CmsBundle\Symfony\Generation\DbalAiUsageLog;
use OpenStudio\CmsBundle\Symfony\Routing\BundleRoutes;
use OpenStudio\CmsBundle\Symfony\Security\AdministratorIdentifiers;
use OpenStudio\CmsBundle\Symfony\Security\CmsAttributes;
use OpenStudio\CmsBundle\Tests\Support\RecordingCachePurger;
use OpenStudio\CmsBundle\Theme\FrontTheme;
use OpenStudio\CmsBundle\Theme\Place\PlaceWriters;
use OpenStudio\CmsBundle\Vitrine\MaintenanceListener;
use OpenStudio\CmsBundle\Zone\HeaderZone;
use OpenStudio\UxShowcaseBundle\OpenStudioUxShowcaseBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\UX\TwigComponent\TwigComponentBundle;

/**
 * A Symfony application with Doctrine and no Thelia, that loads the services of the core the way
 * the Thelia module does, then those of the Symfony adapter. Its cache and logs go to the temporary
 * directory, out of the repository.
 *
 * Three users sign in on /login: `admin` (ROLE_CMS_ADMIN), `editor` (ROLE_CMS_EDITOR) and `viewer` (the view of
 * the pages), with their name as password.
 */
final class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    public const string MIGRATIONS_NAMESPACE = 'DoctrineMigrations';

    private const string SIGN_IN_ROUTE = 'app_login';

    public static function migrationsDirectory(): string
    {
        return sys_get_temp_dir().'/openstudio-cms-demo/migrations';
    }

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new TwigBundle();
        yield new DoctrineBundle();
        yield new DoctrineMigrationsBundle();
        yield new SecurityBundle();
        yield new LiipImagineBundle();
        yield new OpenStudioCmsBundle();

        // The component showcase, a suggestion of the bundle: `DEMO_NO_SHOWCASE=1` boots the host without it, as an application that
        // has not installed it (the package stays in `vendor/`, the bundles are not registered).
        if (self::hasShowcase()) {
            yield new TwigComponentBundle();
            yield new OpenStudioUxShowcaseBundle();
        }
    }

    public function getProjectDir(): string
    {
        return \dirname(__DIR__);
    }

    public function getCacheDir(): string
    {
        // The typography and the footer menu are settings of the application, read when the container is built: a test that
        // gives one gets a container of its own (`PlacesTest`).
        $variant = self::variable('DEMO_TYPOGRAPHY').'|'.self::variable('DEMO_FOOTER_MENU').self::variable('DEMO_SITE_URL').('' === self::variable('DEMO_GENERATOR_AVAILABLE') ? '' : '|generator').('' === self::variable('DEMO_FORM_THEMES') ? '' : '|form-themes').('' === self::variable('DEMO_THEME_COMPONENTS') ? '' : '|theme-components').('' === self::variable('DEMO_AI') ? '' : '|ai-'.self::variable('DEMO_AI').('anthropic' === self::variable('DEMO_AI') && AnthropicPlatformFactory::hasKey() ? '|key' : '')).('' === self::variable('DEMO_REFERENCE_FILE_JUDGE') ? '' : '|judge-'.self::variable('DEMO_REFERENCE_FILE_JUDGE')).('' === self::variable('DEMO_PROMPT_RETENTION_DAYS') ? '' : '|retention-'.self::variable('DEMO_PROMPT_RETENTION_DAYS')).(self::hasShowcase() ? '' : '|no-showcase').('' === self::variable('DEMO_ENGLISH_DOMAIN') ? '' : '|english-domain-'.self::variable('DEMO_ENGLISH_DOMAIN'));

        return sys_get_temp_dir().'/openstudio-cms-demo/cache/'.$this->environment.('|' === $variant ? '' : '-'.substr(md5($variant), 0, 8));
    }

    /**
     * What the environment gives a setting of the demonstration site, empty when it gives none. `getenv()` last: with a
     * `variables_order` without `E` (the default `php.ini` of the CI) the built-in server fills neither `$_SERVER` nor `$_ENV`
     * with the environment of the process.
     */
    private static function variable(string $name): string
    {
        return (string) ($_SERVER[$name] ?? $_ENV[$name] ?? (false === ($value = getenv($name)) ? '' : $value));
    }

    /**
     * `openstudio_cms.ai` of the demonstration host: none by default (no generator, as before the AI port), and with
     * `DEMO_AI=mock` the simulated platform of `symfony/ai-platform` with a made-up model for each range, so that no key is needed
     * (`mock-no-page`: the same without the range that writes pages).
     * `DEMO_REFERENCE_FILE_JUDGE` gives `reference_file_judge` (`off`: a host that turns the judge of joined files off).
     *
     * @return array<string, mixed>|null
     */
    private function ai(): ?array
    {
        $values = [
            'effort' => AiConfiguration::EFFORT_ANTHROPIC,
            'reference_file_judge' => self::variable('DEMO_REFERENCE_FILE_JUDGE') ?: AiConfiguration::REFERENCE_FILE_JUDGE_BLOCK,
        ];

        // `DEMO_PROMPT_RETENTION_DAYS` gives `prompt_retention_days` (the default of the bundle when unset).
        if ('' !== self::variable('DEMO_PROMPT_RETENTION_DAYS')) {
            $values['prompt_retention_days'] = (int) self::variable('DEMO_PROMPT_RETENTION_DAYS');
        }

        return match (self::variable('DEMO_AI')) {
            'mock' => ['platform' => SimulatedPlatform::class, 'models' => ['fast' => 'mock-fast', 'standard' => 'mock-standard', 'advanced' => 'mock-advanced']] + $values,
            // No model for the range that writes pages: a generator that is there and cannot write a page.
            'mock-no-page' => ['platform' => SimulatedPlatform::class, 'models' => ['fast' => 'mock-fast', 'standard' => 'mock-standard']] + $values,
            'demo' => ['platform' => DemonstrationPlatform::class, 'models' => ['fast' => 'demo-fast', 'standard' => 'demo-standard', 'advanced' => 'demo-advanced']] + $values,
            // Without the key the host starts without generator, as without `DEMO_AI` (a warning of the log says why, `boot()`).
            'anthropic' => AnthropicPlatformFactory::hasKey()
                ? ['platform' => AnthropicPlatformFactory::class, 'models' => ['fast' => 'claude-haiku-5-5', 'standard' => 'claude-sonnet-5-5', 'advanced' => 'claude-opus-5-5']] + $values
                : null,
            default => null,
        };
    }

    /**
     * @return list<string>
     */
    private static function everyRoleBut(string $right): array
    {
        return array_map(CmsAttributes::role(...), array_keys(array_filter(CmsAttributes::rights(), static fn (string $of): bool => $of !== $right)));
    }

    private static function hasShowcase(): bool
    {
        return '' === self::variable('DEMO_NO_SHOWCASE');
    }

    public function boot(): void
    {
        $booted = $this->booted;
        parent::boot();

        // `DEMO_AI=anthropic` without its key: no generator, and the log says why (the name of the variable, never a value).
        if (!$booted && 'anthropic' === self::variable('DEMO_AI') && !AnthropicPlatformFactory::hasKey()) {
            $this->getContainer()->get('demo.logger')->warning(\sprintf('DEMO_AI=anthropic but %s is not set: the demonstration host starts without the generator.', AnthropicPlatformFactory::KEY_VARIABLE));
        }
    }

    public function getLogDir(): string
    {
        return sys_get_temp_dir().'/openstudio-cms-demo/log';
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->parameters()->set('env(DATABASE_URL)', 'mysql://demo:demo@127.0.0.1:3306/demo?serverVersion=10.11.0-MariaDB');
        // The icon of the site, from the environment so that a test can give it or not.
        $container->parameters()->set('env(DEMO_SITE_ICON)', '');

        $configuration = [
            'sign_in_route' => self::SIGN_IN_ROUTE,
            'media_directory' => sys_get_temp_dir().'/openstudio-cms-demo/media',
            'site_icon_file' => '%env(DEMO_SITE_ICON)%',
            // The theme of the demonstration is the default theme of the bundle (its base layout, the page template of the module), with
            // two templates that probe the order of the loaders.
            // `DEMO_THEME_COMPONENTS=1` puts before them a theme that opens two components to the pages.
            'theme' => ['directories' => [
                ...('1' === self::variable('DEMO_THEME_COMPONENTS') ? [\dirname(__DIR__).'/templates/theme-components'] : []),
                \dirname(__DIR__).'/templates/theme-probes',
                \dirname(__DIR__, 2).'/templates/default-theme',
            ]],
            'site' => [
                'name' => 'OpenStudio CMS demo',
                'description' => 'A Symfony application that runs the product without Thelia',
                'sender_address' => 'cms@demo.example',
                // The address the site is served on: a browser given the site by `public/index.php` sets it, so that its links lead back to it.
                // `none` gives a host that tells no address of its site: its links are built from the request (a test of a site under a sub-folder).
                'url' => 'none' === self::variable('DEMO_SITE_URL') ? '' : (self::variable('DEMO_SITE_URL') ?: 'https://demo.example'),
                'sender_attempts' => 4,
                'cache_ttl' => 900,
                'heading_check_mode' => 'block',
                'typography' => self::variable('DEMO_TYPOGRAPHY'),
                'footer_menu_hook' => '1' === self::variable('DEMO_FOOTER_MENU'),
                // `DEMO_ENGLISH_DOMAIN` (an address, `https://en.demo.example`) gives English a domain of its own: a request for that
                // host is a visitor reading English, with nothing else telling the language.
                'languages' => [
                    ['locale' => 'fr_FR', 'code' => 'fr', 'title' => 'Français'],
                    ['locale' => 'en_US', 'code' => 'en', 'title' => 'English'] + ('' === self::variable('DEMO_ENGLISH_DOMAIN') ? [] : ['domain' => self::variable('DEMO_ENGLISH_DOMAIN')]),
                    ['locale' => 'de_DE', 'code' => 'de', 'title' => 'Deutsch', 'active' => false],
                ],
            ],
        ];

        // The form themes of the screens, from the environment so that a test can give them (`FormThemesTest`): the default ones when unset.
        if ('test' === $this->environment && '' !== self::variable('DEMO_FORM_THEMES')) {
            $configuration['admin_form_themes'] = explode(',', self::variable('DEMO_FORM_THEMES'));
        }

        if (null !== $ai = $this->ai()) {
            $configuration['ai'] = $ai;
        }

        // What the application used to give by calling `CoreServices`, `SymfonyServices` and by setting parameters: the bundle takes it.
        $container->extension('openstudio_cms', $configuration);

        $container->extension('framework', [
            'secret' => 'demo',
            'http_method_override' => false,
            'handle_all_throwables' => true,
            // Left to the site: the header is the one the pages write (the contract of the robots header).
            'disallow_search_engine_index' => false,
            'translator' => ['default_path' => '%kernel.project_dir%/translations'],
            'form' => true,
            'session' => 'test' === $this->environment ? ['storage_factory_id' => 'session.storage.factory.mock_file'] : true,
            'csrf_protection' => true,
            'test' => 'test' === $this->environment,
        ]);
        // The mails of a form: a transport that sends nothing (the tests read what was sent from the message logger).
        $container->extension('framework', ['mailer' => ['dsn' => 'null://null']]);

        $container->extension('liip_imagine', ['driver' => 'gd']);
        $container->extension('doctrine', [
            'dbal' => ['url' => '%env(DATABASE_URL)%'],
            'orm' => [],
        ]);
        // The migrations a host generates from the schema listeners (`doctrine:migrations:diff`) are written out of the repository.
        $container->extension('doctrine_migrations', [
            'migrations_paths' => [self::MIGRATIONS_NAMESPACE => self::migrationsDirectory()],
        ]);
        $container->extension('security', [
            'password_hashers' => [InMemoryUser::class => 'plaintext'],
            'providers' => [
                'demo' => ['memory' => ['users' => [
                    'admin' => ['password' => 'admin', 'roles' => ['ROLE_CMS_ADMIN']],
                    'editor' => ['password' => 'editor', 'roles' => ['ROLE_CMS_EDITOR']],
                    // May look at the pages and nothing more: what a screen shows and refuses a profile that only reads.
                    'viewer' => ['password' => 'viewer', 'roles' => ['ROLE_CMS_PAGE_VIEW']],
                    // One right each, to look at the screens of the forms, of their answers and of the settings (the skills): the
                    // screen contracts cut an administrator down to the right they test.
                    'viewer-forms' => ['password' => 'viewer', 'roles' => ['ROLE_CMS_FORM_VIEW']],
                    'viewer-answers' => ['password' => 'viewer', 'roles' => ['ROLE_CMS_FORM_ANSWERS_VIEW']],
                    'viewer-settings' => ['password' => 'viewer', 'roles' => ['ROLE_CMS_SETTINGS_VIEW']],
                    'viewer-media' => ['password' => 'viewer', 'roles' => ['ROLE_CMS_MEDIA_VIEW']],
                    'viewer-menus' => ['password' => 'viewer', 'roles' => ['ROLE_CMS_MENU_VIEW']],
                    'viewer-styles' => ['password' => 'viewer', 'roles' => ['ROLE_CMS_STYLES_VIEW']],
                    // The import / export screen: the export alone, then the import too.
                    'viewer-transfer' => ['password' => 'viewer', 'roles' => ['ROLE_CMS_TRANSFER_VIEW']],
                    'editor-transfer' => ['password' => 'editor', 'roles' => ['ROLE_CMS_TRANSFER_VIEW', 'ROLE_CMS_TRANSFER_UPDATE']],
                    // Looks at the pages and changes them, without publishing: the content editor shows no publish button and refuses it.
                    'editor-pages' => ['password' => 'editor', 'roles' => ['ROLE_CMS_PAGE_VIEW', 'ROLE_CMS_PAGE_UPDATE']],
                    // Looks at the pages and changes them and their publication, without sending any to the bin.
                    'editor-pages-no-delete' => ['password' => 'editor', 'roles' => ['ROLE_CMS_PAGE_VIEW', 'ROLE_CMS_PAGE_UPDATE', 'ROLE_CMS_PAGE_PUBLISH_VIEW', 'ROLE_CMS_PAGE_PUBLISH_UPDATE']],
                    // Looks at the pages and changes them, and only looks at their publication (what a profile that read the pages got when the right was split).
                    'editor-pages-no-publish' => ['password' => 'editor', 'roles' => ['ROLE_CMS_PAGE_VIEW', 'ROLE_CMS_PAGE_UPDATE', 'ROLE_CMS_PAGE_PUBLISH_VIEW']],
                    // Looks at the pages and changes them, and only looks at the media (the page form offers it no upload).
                    'editor-pages-no-media-add' => ['password' => 'editor', 'roles' => ['ROLE_CMS_PAGE_VIEW', 'ROLE_CMS_PAGE_UPDATE', 'ROLE_CMS_MEDIA_VIEW']],
                    // The screens of the components: the settings alone, the settings changed (no custom code), the settings and the pages looked at.
                    'editor-settings' => ['password' => 'editor', 'roles' => ['ROLE_CMS_SETTINGS_VIEW', 'ROLE_CMS_SETTINGS_UPDATE']],
                    'viewer-settings-pages' => ['password' => 'viewer', 'roles' => ['ROLE_CMS_SETTINGS_VIEW', 'ROLE_CMS_PAGE_VIEW']],
                    // Every right but one, at every level (lot 7D): a component asked of the generator takes the generator, the
                    // settings and the custom code, and the brief of a text takes the generator.
                    'editor-but-generate' => ['password' => 'editor', 'roles' => self::everyRoleBut(CmsResources::GENERATE)],
                    'editor-but-settings' => ['password' => 'editor', 'roles' => self::everyRoleBut(CmsResources::SETTINGS)],
                    'editor-but-custom-code' => ['password' => 'editor', 'roles' => self::everyRoleBut(CmsResources::CUSTOM_CODE)],
                    // Signed in to the application and nothing more: no right on the CMS, as a customer account of a host.
                    'customer' => ['password' => 'customer', 'roles' => ['ROLE_USER']],
                ]]],
            ],
            'firewalls' => [
                'main' => [
                    'lazy' => true,
                    'provider' => 'demo',
                    'form_login' => ['login_path' => self::SIGN_IN_ROUTE, 'check_path' => self::SIGN_IN_ROUTE],
                    'logout' => ['path' => 'app_logout'],
                ],
            ],
        ]);

        if (self::hasShowcase()) {
            // The screen of the showcase is open to the administrators of the demonstration (outside debug it answers 404 to anyone else).
            $container->extension('ux_showcase', ['access' => ['role' => 'ROLE_CMS_ADMIN']]);
            // What the recipe of symfony/ux-twig-component writes: optional on UX 2, required from UX 3.
            $container->extension('twig_component', [
                'anonymous_template_directory' => 'components/',
                'defaults' => ['App\\Twig\\Components\\' => 'components/'],
            ]);
        }

        $services = $container->services();
        $services->defaults()->autowire()->autoconfigure();
        $services->set(SignInController::class)->tag('controller.service_arguments');

        if (\in_array(self::variable('DEMO_AI'), ['mock', 'mock-no-page'], true)) {
            // The platform of `openstudio_cms.ai`: the simulated one of the package, which the tests of the gateway script and read.
            $services->set(SimulatedPlatform::class)->public();
        }

        if ('demo' === self::variable('DEMO_AI')) {
            // The platform that answers what it is asked, with no key (`DEMO_AI=demo`).
            $services->set(DemonstrationPlatform::class)->public();
        }

        if ('anthropic' === self::variable('DEMO_AI') && !AnthropicPlatformFactory::hasKey()) {
            // The logger of the application, public for the warning `boot()` writes.
            $services->alias('demo.logger', 'logger')->public();
        }

        if ('anthropic' === self::variable('DEMO_AI') && AnthropicPlatformFactory::hasKey()) {
            // The bridge of Anthropic: the key is read by the factory when the platform is made, never written in the container.
            $services->set(AnthropicPlatformFactory::class)->factory([AnthropicPlatformFactory::class, 'create'])->public();
        }
        // A writer of a place of the application: the tag is autoconfigured.
        $services->set(ProbePlaceWriter::class);

        if ('test' === $this->environment && '1' === self::variable('DEMO_GENERATOR_AVAILABLE')) {
            // A host that says the generator is available before it serves its routes (what step 7 brings in two moves): the content screen must still draw none of its forms.
            $services->set('App\Tests\Support\GeneratorAvailableEverywhere');
            $services->alias(GeneratorAvailability::class, 'App\Tests\Support\GeneratorAvailableEverywhere');
        }

        if ('test' === $this->environment) {
            // The logger keeps what it is given, for the tests that read the activity log (`App\Tests\Support\RecordingLogger`).
            $services->set('logger', 'App\Tests\Support\RecordingLogger');
            // A shared cache that keeps the tags it is told to drop (tagged by autoconfiguration), for the tests of the writer.
            $services->set(RecordingCachePurger::class)->public();
            // The adapters are inlined into the services that ask for the ports: the tests reach them by these aliases.
            $services->alias('test.'.AdministratorAccess::class, AdministratorAccess::class)->public();
            $services->alias('test.'.AdminAssets::class, AdminAssets::class)->public();
            $services->alias('test.'.CmsPageWriter::class, CmsPageWriter::class)->public();
            $services->alias('test.'.CmsPageAdminRepository::class, CmsPageAdminRepository::class)->public();
            $services->alias('test.'.PageInvalidator::class, PageInvalidator::class)->public();
            $services->alias('test.'.PageTypeRepository::class, PageTypeRepository::class)->public();
            $services->alias('test.'.PageTypeWriter::class, PageTypeWriter::class)->public();
            $services->alias('test.'.AdminNavigation::class, AdminNavigation::class)->public();
            $services->alias('test.'.SettingStore::class, SettingStore::class)->public();
            $services->alias('test.'.HostValues::class, HostValues::class)->public();
            $services->alias('test.'.Languages::class, Languages::class)->public();
            $services->alias('test.'.PageAddresses::class, PageAddresses::class)->public();
            $services->alias('test.'.PageUrls::class, PageUrls::class)->public();
            $services->alias('test.'.MediaLibrary::class, MediaLibrary::class)->public();
            $services->alias('test.'.MediaTags::class, MediaTags::class)->public();
            $services->alias('test.'.PageDocuments::class, PageDocuments::class)->public();
            $services->alias('test.'.Transactions::class, Transactions::class)->public();
            $services->alias('test.'.IconNameRows::class, IconNameRows::class)->public();
            $services->alias('test.'.VideoConversionRows::class, VideoConversionRows::class)->public();
            $services->alias('test.'.VideoConversionQueue::class, VideoConversionQueue::class)->public();
            $services->alias('test.'.MediaCatalog::class, MediaCatalog::class)->public();
            $services->alias('test.'.Countries::class, Countries::class)->public();
            $services->alias('test.'.PageDocumentStorage::class, PageDocumentStorage::class)->public();
            $services->alias('test.'.SiteFonts::class, SiteFonts::class)->public();
            $services->alias('test.'.DocumentRenderer::class, DocumentRenderer::class)->public();
            $services->alias('test.'.PageCacheListener::class, PageCacheListener::class)->public();
            $services->alias('test.'.MaintenanceListener::class, MaintenanceListener::class)->public();
            $services->alias('test.'.GenerationLedger::class, GenerationLedger::class)->public();
            $services->alias('test.'.GeneratorAvailability::class, GeneratorAvailability::class)->public();
            $services->alias('test.'.ToolkitAddresses::class, ToolkitAddresses::class)->public();
            $services->alias('test.'.PreviewLink::class, PreviewLink::class)->public();
            $services->alias('test.'.ComponentPreviewLink::class, ComponentPreviewLink::class)->public();
            $services->alias('test.'.SectionCatalog::class, SectionCatalog::class)->public();
            $services->alias('test.'.SectionAvailability::class, SectionAvailability::class)->public();
            $services->alias('test.'.CmsMenuWriter::class, CmsMenuWriter::class)->public();
            $services->alias('test.'.CmsMenuRepository::class, CmsMenuRepository::class)->public();
            $services->alias('test.'.IconNames::class, IconNames::class)->public();
            $services->alias('test.'.CmsFormWriter::class, CmsFormWriter::class)->public();
            $services->alias('test.'.CmsFormRepository::class, CmsFormRepository::class)->public();
            $services->alias('test.'.CatalogueItemKeys::class, CatalogueItemKeys::class)->public();
            $services->alias('test.'.SiteExporter::class, SiteExporter::class)->public();
            $services->alias('test.'.SiteArchives::class, SiteArchives::class)->public();
            $services->alias('test.'.ImportedMediaRows::class, ImportedMediaRows::class)->public();
            $services->alias('test.'.SiteImporter::class, SiteImporter::class)->public();
            $services->alias('test.'.DocumentValidator::class, DocumentValidator::class)->public();
            $services->alias('test.'.CatalogueRecords::class, CatalogueRecords::class)->public();
            $services->alias('test.'.MenuRows::class, MenuRows::class)->public();
            $services->alias('test.'.FormRows::class, FormRows::class)->public();
            $services->alias('test.'.SubmissionRows::class, SubmissionRows::class)->public();
            $services->alias('test.'.ThrottleCounter::class, ThrottleCounter::class)->public();
            $services->alias('test.'.ScriptRows::class, ScriptRows::class)->public();
            $services->alias('test.'.ComponentRows::class, ComponentRows::class)->public();
            $services->alias('test.'.SkillRows::class, SkillRows::class)->public();
            $services->alias('test.'.SkillRepository::class, SkillRepository::class)->public();
            $services->alias('test.'.PageRevisionRows::class, PageRevisionRows::class)->public();
            $services->alias('test.'.ContentStepRows::class, ContentStepRows::class)->public();
            $services->alias('test.'.PageTypeRows::class, PageTypeRows::class)->public();
            $services->alias('test.'.PageTagRows::class, PageTagRows::class)->public();
            $services->alias('test.'.PageRows::class, PageRows::class)->public();
            $services->alias('test.'.PageTagWriter::class, PageTagWriter::class)->public();
            $services->alias('test.'.PageDocumentRepository::class, PageDocumentRepository::class)->public();
            $services->alias('test.'.PageDocumentStorage::class, PageDocumentStorage::class)->public();
            $services->alias('test.'.AdvertisedLanguages::class, AdvertisedLanguages::class)->public();
            $services->alias('test.'.ItemContentRows::class, ItemContentRows::class)->public();
            $services->alias('test.'.ItemTemplateRows::class, ItemTemplateRows::class)->public();
            $services->alias('test.'.CatalogueItemTitles::class, CatalogueItemTitles::class)->public();
            $services->alias('test.'.AdministratorNames::class, AdministratorNames::class)->public();
            $services->alias('test.'.AdministratorIdentifiers::class, AdministratorIdentifiers::class)->public();
            $services->alias('test.'.ContentWriter::class, ContentWriter::class)->public();
            $services->alias('test.'.PageContentTargets::class, PageContentTargets::class)->public();
            $services->alias('test.'.IconCitations::class, IconCitations::class)->public();
            $services->alias('test.'.SiteComponentUsage::class, SiteComponentUsage::class)->public();
            $services->alias('test.'.SectionUsageFinder::class, SectionUsageFinder::class)->public();
            $services->alias('test.'.PageContentRows::class, PageContentRows::class)->public();
            $services->alias('test.'.PageListRows::class, PageListRows::class)->public();
            $services->alias('test.'.PageReportRows::class, PageReportRows::class)->public();
            $services->alias('test.'.PageSearchRows::class, PageSearchRows::class)->public();
            $services->alias('test.'.FrontTheme::class, FrontTheme::class)->public();
            $services->alias('test.'.PublishedPageRepository::class, PublishedPageRepository::class)->public();
            $services->alias('test.'.PageHeads::class, PageHeads::class)->public();
            $services->alias('test.'.CmsPageRenderer::class, CmsPageRenderer::class)->public();
            $services->alias('test.'.SiteIcon::class, SiteIcon::class)->public();
            $services->alias('test.'.SitemapCache::class, SitemapCache::class)->public();
            $services->alias('test.'.CmsMenuProvider::class, CmsMenuProvider::class)->public();
            $services->alias('test.'.MenuTargetResolver::class, MenuTargetResolver::class)->public();
            $services->alias('test.'.SiteStylesPlaceWriter::class, SiteStylesPlaceWriter::class)->public();
            $services->alias('test.'.MenuCache::class, MenuCache::class)->public();
            $services->alias('test.'.HeaderZone::class, HeaderZone::class)->public();
            $services->alias('test.'.SiteComponentRepository::class, SiteComponentRepository::class)->public();
            $services->alias('test.'.SiteStyles::class, SiteStyles::class)->public();
            $services->alias('test.'.SiteStylesheets::class, SiteStylesheets::class)->public();
            $services->alias('test.'.PlaceWriters::class, PlaceWriters::class)->public();
            $services->alias('test.'.LanguageAlternates::class, LanguageAlternates::class)->public();
            $services->alias('test.'.CmsSettings::class, CmsSettings::class)->public();
            $services->alias('test.'.ProvenanceMarks::class, ProvenanceMarks::class)->public();
            $services->alias('test.'.CmsComponentLibrary::class, CmsComponentLibrary::class)->public();
            $services->alias('test.'.CallCosts::class, CallCosts::class)->public();
            $services->alias('test.'.DbalAiUsageLog::class, DbalAiUsageLog::class)->public();
            $services->alias('test.'.MaintenancePurges::class, MaintenancePurges::class)->public();
            // The bin of the pages (lot 8E1) and the links of the edit button of the site.
            $services->alias('test.'.TrashPurger::class, TrashPurger::class)->public();
            $services->alias('test.'.EditButtonLinks::class, EditButtonLinks::class)->public();
            // The plumbing of a generation the core holds since lot 7B1.
            $services->alias('test.'.KeptPrompts::class, KeptPrompts::class)->public();
            $services->alias('test.'.PublicWebClient::class, PublicWebClient::class)->public();
            $services->alias('test.'.TextGenerator::class, TextGenerator::class)->public();
            $services->alias('test.'.GeneratorTools::class, GeneratorTools::class)->public();
            // The generators of pages and components the core holds since lot 7B2.
            $services->alias('test.'.PageGeneration::class, PageGeneration::class)->public();
            $services->alias('test.'.GenerationRunner::class, GenerationRunner::class)->public();
            $services->alias('test.'.ComponentGenerator::class, ComponentGenerator::class)->public();
            // The words of the host for where its AI is set up, and the records of its shop a sample may name (lot 7D).
            $services->alias('test.'.AiSettingsWording::class, AiSettingsWording::class)->public();
            $services->alias('test.'.CatalogueSamples::class, CatalogueSamples::class)->public();

            if (null !== $this->ai()) {
                // The models of each range, as the host gave them (the variants `demo` and `anthropic` are read from the configuration).
                $services->alias('test.'.AiConfiguration::class, AiConfiguration::class)->public();
                $services->alias('test.'.Gateway::class, Gateway::class)->public();
                // The gateway on the platform, without the judge of joined files the core is given in front of it.
                $services->alias('test.'.PlatformGateway::class, PlatformGateway::class)->public();
            }
        }
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->add(self::SIGN_IN_ROUTE, '/login')->controller(SignInController::class);
        $routes->add('app_logout', '/logout')->methods(['GET']);
        // Every route of the bundle (`SymfonyRoutes::configure()` behind it).
        $routes->import('.', BundleRoutes::TYPE);

        if (self::hasShowcase()) {
            $routes->import('@OpenStudioUxShowcaseBundle/config/routes.php')->prefix('/_showcase');
        }
    }
}

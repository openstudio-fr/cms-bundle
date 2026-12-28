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

namespace OpenStudio\CmsBundle;

use OpenStudio\CmsBundle\ImportExport\Archive\ArchiveLimits;
use OpenStudio\CmsBundle\Settings\SenderRateLimit;
use OpenStudio\CmsBundle\Symfony\Ai\AiConfiguration;
use OpenStudio\CmsBundle\Symfony\Front\PageController;
use OpenStudio\CmsBundle\Symfony\Media\SiteMediaLibraryFill;
use OpenStudio\CmsBundle\Symfony\Settings\SiteConfiguration;
use OpenStudio\CmsBundle\Symfony\SymfonyServices;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

/**
 * The bundle of a Symfony application: registered in `config/bundles.php`, configured under `openstudio_cms:` and its
 * routes imported by the type `openstudio_cms`. It does what a host did from its kernel until step 8: loads `CoreServices` and
 * `SymfonyServices` with the configuration, and sets the parameters `openstudio_cms.*`. `CoreServices::configure()`,
 * `SymfonyServices::configure()` and `SymfonyRoutes::configure()` stay public and work as before for the hosts that still call them.
 *
 * The alias of the extension is `openstudio_cms`, not the `open_studio_cms` Symfony derives from the name of the class.
 * `getPath()` is the root of the repository (the parent of `src/`, where the class sits): the folders `templates/`,
 * `translations/` and `skills/` that the next lots read are found from there.
 */
final class OpenStudioCmsBundle extends AbstractBundle
{
    private const string WRITTEN = '_written';

    protected string $extensionAlias = 'openstudio_cms';

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            // Symfony loads the extension of every registered bundle, with `[]` when the application wrote no key (as for
            // `openstudio_cms: ~`). Each configuration that holds a key is marked `_written`, an empty one is left alone, so
            // that after the merge the mark tells whether any file wrote a key, whatever the order of the files.
            ->beforeNormalization()
                ->ifArray()
                ->then(static fn (array $written): array => [] === $written ? $written : $written + [self::WRITTEN => true])
            ->end()
            ->children()
                ->booleanNode(self::WRITTEN)->defaultFalse()->info('Internal: whether a key is written under `openstudio_cms:`. Leave it out.')->end()
                ->scalarNode('sign_in_route')
                    ->defaultNull()->cannotBeEmpty()
                    ->info('The name of the sign-in route of the application: an anonymous visitor of a screen is sent there, with `_target_path`.')
                ->end()
                ->scalarNode('media_directory')
                    ->defaultNull()->cannotBeEmpty()
                    ->info('The directory that holds the files of the media library and its variants (parameter `openstudio_cms.media_directory`).')
                ->end()
                ->scalarNode('page_controller')
                    ->defaultValue(PageController::class)
                    ->info('The controller a page is served by; null leaves the page to the application.')
                ->end()
                ->scalarNode('page_document_directory')
                    ->defaultNull()->cannotBeEmpty()
                    ->info('The directory of the files attached to pages; `page-documents/` under the media directory when unset.')
                ->end()
                ->scalarNode('font_directory')
                    ->defaultNull()->cannotBeEmpty()
                    ->info('The directory of the font files of the site; `fonts` under the media directory when unset.')
                ->end()
                ->scalarNode('site_icon_file')
                    ->defaultNull()
                    ->info('The file of the icon of the site, an absolute path; no icon when unset.')
                ->end()
                ->variableNode('countries')
                    ->defaultNull()
                    ->info('The countries a form offers, ISO 3166-1 alpha-2 codes; every country of intl when unset.')
                    ->validate()->always(static fn (mixed $codes): mixed => self::listOfStrings($codes, 'openstudio_cms.countries', false))->end()
                ->end()
                ->variableNode('admin_form_themes')
                    ->defaultNull()
                    ->info('The form themes of the screens, a non-empty list of template names; `bootstrap_5_layout.html.twig` when unset.')
                    ->validate()->always(static fn (mixed $themes): mixed => self::listOfStrings($themes, 'openstudio_cms.admin_form_themes', true))->end()
                ->end()
                ->arrayNode('transfer')
                    ->addDefaultsIfNotSet()
                    ->info('The ceilings of an archive read by an import.')
                    ->children()
                        ->integerNode('max_bytes')->defaultNull()->min(1)->info('Bytes of all the files of the archive together, once uncompressed; 1 GB when unset.')->end()
                        ->integerNode('max_files')->defaultNull()->min(1)->info('How many files it may hold; 5,000 when unset.')->end()
                    ->end()
                ->end()
                ->arrayNode('theme')
                    ->addDefaultsIfNotSet()
                    ->info('The front theme of the pages.')
                    ->children()
                        ->variableNode('directories')
                            ->defaultNull()
                            ->info('The folders of the theme, the theme first and then its parents (a list, or one string); the default theme of the bundle when unset.')
                            ->validate()->always(static fn (mixed $directories): mixed => \is_string($directories) && '' !== $directories ? $directories : self::listOfStrings($directories, 'openstudio_cms.theme.directories', true))->end()
                        ->end()
                        ->scalarNode('namespace')
                            ->defaultNull()->cannotBeEmpty()
                            ->info('The Twig namespace of the `components/` folder of each theme directory, without `@`; `OpenStudioTheme` when unset.')
                        ->end()
                        ->booleanNode('heading_looks')
                            ->defaultNull()
                            ->info('Whether the theme ships a look for each heading level, `h1` to `h6`; false when unset.')
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('site')
                    ->addDefaultsIfNotSet()
                    ->info('The values a Thelia shop keeps in its own configuration, and the settings no screen writes.')
                    ->children()
                        ->scalarNode('name')->defaultValue('')->info('The name of the site: title fallback of a page, `og:site_name`, sender name of the form mails.')->end()
                        ->scalarNode('description')->defaultValue('')->info('The description of the site: fallback of a page with no meta description.')->end()
                        ->scalarNode('sender_address')->defaultValue('')->info('The `From` address of the form mails.')->end()
                        ->scalarNode('url')->defaultValue('')->info('The address of the site, for absolute addresses when a language has no domain of its own; the request is used when empty.')->end()
                        ->booleanNode('sender_rate_limit_active')->defaultTrue()->info('Whether the number of messages a sender may post to a form is limited.')->end()
                        ->integerNode('sender_attempts')->defaultValue(SenderRateLimit::DEFAULT_ATTEMPTS)->info('Messages a sender (one form, one IP address) may post in a window.')->end()
                        ->integerNode('sender_minutes')->defaultValue(SenderRateLimit::DEFAULT_MINUTES)->info('Length of that window, in minutes.')->end()
                        ->integerNode('cache_ttl')->defaultValue(3600)->info('Seconds the menus and the sitemap are kept in cache.')->end()
                        ->enumNode('heading_check_mode')->values(['block', 'warn'])->defaultValue('warn')->info('`block` keeps offline a page whose headings are broken, `warn` publishes it with a warning.')->end()
                        ->enumNode('accessibility_check_mode')->values(['block', 'warn'])->defaultValue('warn')->info('The same for an undescribed image or a link that says nothing.')->end()
                        ->booleanNode('footer_menu_hook')->defaultFalse()->info('Whether the footer menu is written in the place `layout.footer.top`.')->end()
                        ->booleanNode('item_content_hook')->defaultTrue()->info('Whether the content of a catalogue item is written in its place of the theme (no effect without a catalogue).')->end()
                        ->scalarNode('typography')->defaultValue('')->info('The typography of the site, in JSON; empty reads none.')->end()
                        ->arrayNode('languages')
                            ->info('The languages of the site in the order it lists them, the first one being its default (it must be offered).')
                            ->requiresAtLeastOneElement()
                            ->defaultValue([['locale' => 'en_US', 'code' => 'en', 'title' => 'English']])
                            ->validate()
                                ->ifTrue(static fn (array $languages): bool => false === ($languages[0]['active'] ?? true))
                                ->thenInvalid('The first language of the site is its default: it must be offered (`active` true).')
                            ->end()
                            ->arrayPrototype()
                                ->children()
                                    ->scalarNode('locale')->isRequired()->cannotBeEmpty()->info('The locale the content is stored under, `fr_FR`.')->end()
                                    ->scalarNode('code')->info('What a page prints in `lang` and `hreflang`; the start of the locale when unset.')->end()
                                    ->scalarNode('title')->info('What a switcher or a screen shows; the locale when unset.')->end()
                                    ->scalarNode('domain')->info('The address the site is served on in this language, when it has a domain of its own.')->end()
                                    ->booleanNode('active')->info('Whether the site offers the language; true when unset.')->end()
                                    ->booleanNode('visible')->info('Whether visitors are shown the language; true when unset.')->end()
                                ->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('ai')
                    ->info('The AI of the generator; absent, the host has no generator.')
                    ->children()
                        ->scalarNode('platform')->isRequired()->cannotBeEmpty()->info('The id of the service that is the `PlatformInterface` of the application.')->end()
                        ->arrayNode('models')->normalizeKeys(false)->useAttributeAsKey('range')->scalarPrototype()->end()->info('The model of each range of usages, by `fast`, `standard` or `advanced`.')->end()
                        ->arrayNode('usages')->normalizeKeys(false)->useAttributeAsKey('usage')->scalarPrototype()->end()->info('The model of one usage, by the id of the usage; it comes before the model of its range.')->end()
                        ->integerNode('prompt_retention_days')->defaultValue(AiConfiguration::DEFAULT_PROMPT_RETENTION_DAYS)->info('How many days the prompt of a call is kept, at least 1.')->end()
                        ->enumNode('effort')->values(AiConfiguration::EFFORTS)->defaultValue(AiConfiguration::EFFORT_NONE)->info('How the effort of a request reaches the platform: `none` drops it, `anthropic` sends it as `output_config.effort`.')->end()
                        ->enumNode('reference_file_judge')->values(AiConfiguration::REFERENCE_FILE_JUDGES)->defaultValue(AiConfiguration::REFERENCE_FILE_JUDGE_BLOCK)->info('`block` judges a joined file before the call, `off` judges none.')->end()
                    ->end()
                    ->validate()->always(static function (array $ai): array {
                        AiConfiguration::fromArray($ai);

                        return $ai;
                    })->end()
                ->end()
            ->end()
            // Both required keys, as soon as a key is written; none and nothing written: the bundle is inert.
            ->validate()->always(static function (array $config): array {
                if (!$config[self::WRITTEN] && null === $config['sign_in_route'] && null === $config['media_directory']) {
                    return $config;
                }

                foreach (['sign_in_route', 'media_directory'] as $required) {
                    if (null === $config[$required]) {
                        throw new InvalidConfigurationException(\sprintf('The child config "%s" under "openstudio_cms" must be configured.', $required));
                    }
                }

                return $config;
            })->end();
    }

    /**
     * @param array<string, mixed> $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        // Registered by Symfony Flex in a host that never configured it (a Thelia shop, which wires its own services): inert.
        if (null === $config['sign_in_route']) {
            return;
        }

        $services = $container->services();
        $services->defaults()->autowire()->autoconfigure();
        CoreServices::configure($services);

        $ai = isset($config['ai']) ? AiConfiguration::fromArray($config['ai']) : null;
        SymfonyServices::configure($services, $config['sign_in_route'], self::site($config['site']), $config['page_controller'], $ai);
        // Public: `boot()` takes it from the container to fill the bridge of the sections with the media library.
        $services->set(SiteMediaLibraryFill::class)->public();

        $parameters = $container->parameters();
        $parameters->set(SymfonyServices::MEDIA_DIRECTORY, $config['media_directory']);

        foreach ([
            SymfonyServices::PAGE_DOCUMENT_DIRECTORY => $config['page_document_directory'],
            SymfonyServices::FONT_DIRECTORY => $config['font_directory'],
            SymfonyServices::SITE_ICON_FILE => $config['site_icon_file'],
            SymfonyServices::COUNTRIES => $config['countries'],
            SymfonyServices::ADMIN_FORM_THEMES => $config['admin_form_themes'],
            SymfonyServices::THEME_DIRECTORIES => $config['theme']['directories'],
            SymfonyServices::THEME_NAMESPACE => $config['theme']['namespace'],
            SymfonyServices::THEME_HEADING_LOOKS => $config['theme']['heading_looks'],
            ArchiveLimits::MAXIMUM_BYTES => $config['transfer']['max_bytes'],
            ArchiveLimits::MAXIMUM_FILES => $config['transfer']['max_files'],
        ] as $name => $value) {
            // A parameter nobody gave is not set: its reader has the default.
            if (null !== $value) {
                $parameters->set($name, $value);
            }
        }
    }

    /**
     * A process that has no request and no command, a Messenger worker for one, has the media library the sections draw their
     * images through: the listeners of the request and of the console come too late for it.
     */
    public function boot(): void
    {
        parent::boot();

        if (true !== $this->container?->has(SiteMediaLibraryFill::class)) {
            return;
        }

        $fill = $this->container->get(SiteMediaLibraryFill::class);
        \assert($fill instanceof SiteMediaLibraryFill);
        $fill();
    }

    /**
     * @param array<string, mixed> $site
     */
    private static function site(array $site): SiteConfiguration
    {
        return new SiteConfiguration(
            siteName: $site['name'],
            siteDescription: $site['description'],
            senderAddress: $site['sender_address'],
            siteUrl: $site['url'],
            senderRateLimitActive: $site['sender_rate_limit_active'],
            senderAttempts: $site['sender_attempts'],
            senderMinutes: $site['sender_minutes'],
            cacheTtl: $site['cache_ttl'],
            headingCheckMode: $site['heading_check_mode'],
            accessibilityCheckMode: $site['accessibility_check_mode'],
            footerMenuHook: $site['footer_menu_hook'],
            itemContentHook: $site['item_content_hook'],
            siteTypography: $site['typography'],
            languages: $site['languages'],
        );
    }

    /**
     * @return list<string>|null
     */
    private static function listOfStrings(mixed $value, string $key, bool $notEmpty): ?array
    {
        if (null === $value) {
            return null;
        }

        if (!\is_array($value) || !array_is_list($value)) {
            throw new \InvalidArgumentException(\sprintf('%s must be a list of strings.', $key));
        }

        if ($notEmpty && [] === $value) {
            throw new \InvalidArgumentException(\sprintf('%s must hold at least one element.', $key));
        }

        foreach ($value as $element) {
            if (!\is_string($element) || ($notEmpty && '' === $element)) {
                throw new \InvalidArgumentException(\sprintf('%s must hold only %sstrings.', $key, $notEmpty ? 'non-empty ' : ''));
            }
        }

        return $value;
    }
}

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

namespace OpenStudio\CmsBundle\Symfony;

use OpenStudio\CmsBundle\Address\PageAddresses;
use OpenStudio\CmsBundle\Address\PageUrls;
use OpenStudio\CmsBundle\Catalogue\CatalogueItemKeys;
use OpenStudio\CmsBundle\Catalogue\CatalogueItemTitles;
use OpenStudio\CmsBundle\Catalogue\CatalogueRecords;
use OpenStudio\CmsBundle\Catalogue\OfferedItemTypes;
use OpenStudio\CmsBundle\Catalogue\Storage\ItemContentRows;
use OpenStudio\CmsBundle\Catalogue\Storage\ItemRevisionRows;
use OpenStudio\CmsBundle\Catalogue\Storage\ItemTemplateRows;
use OpenStudio\CmsBundle\Component\Admin\CmsComponentAdminController;
use OpenStudio\CmsBundle\Component\Admin\CmsComponentScreenController;
use OpenStudio\CmsBundle\Component\Admin\CmsSiteComponentController;
use OpenStudio\CmsBundle\Component\Admin\ComponentToPageController;
use OpenStudio\CmsBundle\Component\Admin\ToolkitAddresses;
use OpenStudio\CmsBundle\Content\Editing\Storage\ContentStepRows;
use OpenStudio\CmsBundle\Content\Site\Storage\ComponentRows;
use OpenStudio\CmsBundle\Form\Countries;
use OpenStudio\CmsBundle\Form\Front\CmsFormSubmitController;
use OpenStudio\CmsBundle\Form\Mail\MailDelivery;
use OpenStudio\CmsBundle\Form\Mail\SubmissionAnnouncer;
use OpenStudio\CmsBundle\Form\Storage\FormRows;
use OpenStudio\CmsBundle\Form\Storage\SubmissionRows;
use OpenStudio\CmsBundle\Form\Storage\ThrottleCounter;
use OpenStudio\CmsBundle\Front\ContentSecurityPolicyReportController;
use OpenStudio\CmsBundle\Front\EditButtonLinks;
use OpenStudio\CmsBundle\Front\EmbedScriptController;
use OpenStudio\CmsBundle\Front\PageDocumentController;
use OpenStudio\CmsBundle\Front\SiteIconController;
use OpenStudio\CmsBundle\Front\SiteStylesController;
use OpenStudio\CmsBundle\Generation\Admin\ContentTargetResolver;
use OpenStudio\CmsBundle\Generation\Admin\PageContentController;
use OpenStudio\CmsBundle\Generation\Admin\PageTargetResolver;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\CallCosts;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\Gateway;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\KeptPrompts;
use OpenStudio\CmsBundle\Generation\AiSettingsWording;
use OpenStudio\CmsBundle\Generation\Component\CatalogueSamples;
use OpenStudio\CmsBundle\Generation\GeneratorAvailability;
use OpenStudio\CmsBundle\Generation\Guardrail\JudgedGateway;
use OpenStudio\CmsBundle\Generation\Guardrail\ReferenceFileJudge;
use OpenStudio\CmsBundle\Generation\Guardrail\ReferenceFileJudging;
use OpenStudio\CmsBundle\Generation\Ledger\GenerationLedger;
use OpenStudio\CmsBundle\Generation\ProvenanceMarks;
use OpenStudio\CmsBundle\Generation\ShopCurrency;
use OpenStudio\CmsBundle\Generation\Tool\PublicWebClient;
use OpenStudio\CmsBundle\Http\Admin\ActivityLog;
use OpenStudio\CmsBundle\Http\Admin\AdminAssets;
use OpenStudio\CmsBundle\ImportExport\Admin\SiteTransferController;
use OpenStudio\CmsBundle\ImportExport\ExportingHost;
use OpenStudio\CmsBundle\ImportExport\Storage\ImportedMediaRows;
use OpenStudio\CmsBundle\Locale\LanguageAlternates;
use OpenStudio\CmsBundle\Locale\Languages;
use OpenStudio\CmsBundle\Media\Admin\CmsMediaWriter;
use OpenStudio\CmsBundle\Media\Admin\IconSourceController;
use OpenStudio\CmsBundle\Media\Admin\ImageUploads;
use OpenStudio\CmsBundle\Media\Icon\IconCacheInvalidator;
use OpenStudio\CmsBundle\Media\Icon\IconNameRows;
use OpenStudio\CmsBundle\Media\Library\MediaLibrary;
use OpenStudio\CmsBundle\Media\Library\MediaTags;
use OpenStudio\CmsBundle\Media\Library\SvgCleaner;
use OpenStudio\CmsBundle\Media\Video\VideoConversionQueue;
use OpenStudio\CmsBundle\Media\Video\VideoConversionRows;
use OpenStudio\CmsBundle\Menu\Admin\CmsMenuAdminController;
use OpenStudio\CmsBundle\Menu\CatalogueMenuTargets;
use OpenStudio\CmsBundle\Menu\Storage\MenuRows;
use OpenStudio\CmsBundle\Notice\NativeContentBanner;
use OpenStudio\CmsBundle\Page\Admin\CmsPageAdminController;
use OpenStudio\CmsBundle\Page\Admin\CmsPageBulkController;
use OpenStudio\CmsBundle\Page\Admin\CmsPageDocumentController;
use OpenStudio\CmsBundle\Page\Admin\CmsTagAdminController;
use OpenStudio\CmsBundle\Page\Admin\LinkedPagesController;
use OpenStudio\CmsBundle\Page\Document\PageDocuments;
use OpenStudio\CmsBundle\Page\Document\PageDocumentStorage;
use OpenStudio\CmsBundle\Page\PageAnnouncer;
use OpenStudio\CmsBundle\Page\Storage\PageContentRows;
use OpenStudio\CmsBundle\Page\Storage\PageListRows;
use OpenStudio\CmsBundle\Page\Storage\PageReportRows;
use OpenStudio\CmsBundle\Page\Storage\PageRevisionRows;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Page\Storage\PageSearchRows;
use OpenStudio\CmsBundle\Page\Storage\PageTagRows;
use OpenStudio\CmsBundle\Page\Storage\PageTypeRows;
use OpenStudio\CmsBundle\Partial\Admin\CmsPartialController;
use OpenStudio\CmsBundle\Partial\Admin\PageSourceController;
use OpenStudio\CmsBundle\Preview\CmsPagePreviewController;
use OpenStudio\CmsBundle\Preview\ComponentPreviewController;
use OpenStudio\CmsBundle\Script\Storage\ScriptRows;
use OpenStudio\CmsBundle\Search\Front\CmsSearchController;
use OpenStudio\CmsBundle\Security\AdministratorAccess;
use OpenStudio\CmsBundle\Security\AdministratorNames;
use OpenStudio\CmsBundle\Settings\Admin\GeneratorSettingsHost;
use OpenStudio\CmsBundle\Settings\Admin\SiteModeHost;
use OpenStudio\CmsBundle\Settings\Admin\SiteStylesScreenController;
use OpenStudio\CmsBundle\Settings\CmsSettings;
use OpenStudio\CmsBundle\Settings\HostValues;
use OpenStudio\CmsBundle\Settings\SettingStore;
use OpenStudio\CmsBundle\Settings\SiteFonts;
use OpenStudio\CmsBundle\Settings\SiteIconSource;
use OpenStudio\CmsBundle\Settings\SiteMode;
use OpenStudio\CmsBundle\Skill\Storage\SkillRows;
use OpenStudio\CmsBundle\Storage\TransactionBoundary;
use OpenStudio\CmsBundle\Symfony\Address\ConfiguredPageUrls;
use OpenStudio\CmsBundle\Symfony\Address\DbalPageAddresses;
use OpenStudio\CmsBundle\Symfony\Address\PageAddressListener;
use OpenStudio\CmsBundle\Symfony\Ai\AiConfiguration;
use OpenStudio\CmsBundle\Symfony\Ai\PlatformGateway;
use OpenStudio\CmsBundle\Symfony\Catalogue\NoCatalogueItemKeys;
use OpenStudio\CmsBundle\Symfony\Catalogue\NoCatalogueItemTitles;
use OpenStudio\CmsBundle\Symfony\Catalogue\NoCatalogueRecords;
use OpenStudio\CmsBundle\Symfony\Catalogue\NoItemContentRows;
use OpenStudio\CmsBundle\Symfony\Catalogue\NoItemRevisionRows;
use OpenStudio\CmsBundle\Symfony\Catalogue\NoItemTemplateRows;
use OpenStudio\CmsBundle\Symfony\Catalogue\NoItemTypes;
use OpenStudio\CmsBundle\Symfony\Component\NoToolkitAddresses;
use OpenStudio\CmsBundle\Symfony\Component\ShowcaseToolkitAddresses;
use OpenStudio\CmsBundle\Symfony\Content\DbalComponentRows;
use OpenStudio\CmsBundle\Symfony\Content\DbalContentStepRows;
use OpenStudio\CmsBundle\Symfony\Form\ConfiguredCountries;
use OpenStudio\CmsBundle\Symfony\Form\DbalFormRows;
use OpenStudio\CmsBundle\Symfony\Form\DbalSubmissionRows;
use OpenStudio\CmsBundle\Symfony\Form\DbalThrottleCounter;
use OpenStudio\CmsBundle\Symfony\Form\EventSubmissionAnnouncer;
use OpenStudio\CmsBundle\Symfony\Form\SymfonyMailDelivery;
use OpenStudio\CmsBundle\Symfony\Front\PageController;
use OpenStudio\CmsBundle\Symfony\Front\SymfonyEditButtonLinks;
use OpenStudio\CmsBundle\Symfony\Generation\AiPromptPurge;
use OpenStudio\CmsBundle\Symfony\Generation\ConfiguredAiSettingsWording;
use OpenStudio\CmsBundle\Symfony\Generation\ConfiguredReferenceFileJudging;
use OpenStudio\CmsBundle\Symfony\Generation\DbalGenerationLedger;
use OpenStudio\CmsBundle\Symfony\Generation\LoggedPrompts;
use OpenStudio\CmsBundle\Symfony\Generation\NoCatalogueSamples;
use OpenStudio\CmsBundle\Symfony\Generation\NoGateway;
use OpenStudio\CmsBundle\Symfony\Generation\NoGeneratorAvailability;
use OpenStudio\CmsBundle\Symfony\Generation\NoShopCurrency;
use OpenStudio\CmsBundle\Symfony\Generation\NullCallCosts;
use OpenStudio\CmsBundle\Symfony\Generation\PlatformGeneratorAvailability;
use OpenStudio\CmsBundle\Symfony\Generation\StoredProvenanceMarks;
use OpenStudio\CmsBundle\Symfony\Generation\SymfonyPublicWebClient;
use OpenStudio\CmsBundle\Symfony\Http\PsrActivityLog;
use OpenStudio\CmsBundle\Symfony\Http\SymfonyAdminAssets;
use OpenStudio\CmsBundle\Symfony\ImportExport\DbalImportedMediaRows;
use OpenStudio\CmsBundle\Symfony\ImportExport\SymfonyExportingHost;
use OpenStudio\CmsBundle\Symfony\Locale\ConfiguredLanguages;
use OpenStudio\CmsBundle\Symfony\Locale\ServedPageAlternates;
use OpenStudio\CmsBundle\Symfony\Media\DbalIconNameRows;
use OpenStudio\CmsBundle\Symfony\Media\DbalMediaLibrary;
use OpenStudio\CmsBundle\Symfony\Media\DbalMediaTags;
use OpenStudio\CmsBundle\Symfony\Media\DbalVideoConversionRows;
use OpenStudio\CmsBundle\Symfony\Media\DomSvgCleaner;
use OpenStudio\CmsBundle\Symfony\Media\RunVideoConversionHandler;
use OpenStudio\CmsBundle\Symfony\Media\SymfonyVideoConversionQueue;
use OpenStudio\CmsBundle\Symfony\Menu\DbalMenuRows;
use OpenStudio\CmsBundle\Symfony\Menu\NoCatalogueMenuTargets;
use OpenStudio\CmsBundle\Symfony\Notice\NoNativeContentBanner;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageContentRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageDocuments;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageListRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageReportRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageRevisionRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageSearchRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageTagRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageTypeRows;
use OpenStudio\CmsBundle\Symfony\Page\EventPageAnnouncer;
use OpenStudio\CmsBundle\Symfony\Routing\BundleRoutes;
use OpenStudio\CmsBundle\Symfony\Routing\GenerationRoutes;
use OpenStudio\CmsBundle\Symfony\Script\DbalScriptRows;
use OpenStudio\CmsBundle\Symfony\Security\SymfonyAdministratorAccess;
use OpenStudio\CmsBundle\Symfony\Security\TableAdministratorNames;
use OpenStudio\CmsBundle\Symfony\Settings\ConfiguredHostValues;
use OpenStudio\CmsBundle\Symfony\Settings\ConfiguredSiteIconSource;
use OpenStudio\CmsBundle\Symfony\Settings\DbalSettingStore;
use OpenStudio\CmsBundle\Symfony\Settings\NoGeneratorSettingsHost;
use OpenStudio\CmsBundle\Symfony\Settings\NoSiteModeHost;
use OpenStudio\CmsBundle\Symfony\Settings\PlatformGeneratorSettingsHost;
use OpenStudio\CmsBundle\Symfony\Settings\SiteConfiguration;
use OpenStudio\CmsBundle\Symfony\Settings\SiteFiles;
use OpenStudio\CmsBundle\Symfony\Skill\DbalSkillRows;
use OpenStudio\CmsBundle\Symfony\Storage\DbalTransactionBoundary;
use OpenStudio\CmsBundle\Symfony\Theme\ThemeLoader;
use OpenStudio\CmsBundle\Symfony\Theme\TwigFrontTheme;
use OpenStudio\CmsBundle\Symfony\Zone\NoCompetingHeaderNotice;
use OpenStudio\CmsBundle\Theme\FrontTheme;
use OpenStudio\CmsBundle\Vitrine\MaintenanceListener;
use OpenStudio\CmsBundle\Zone\Admin\CompetingHeaderNotice;
use OpenStudio\CmsBundle\Zone\Admin\HeaderZoneController;
use OpenStudio\UxShowcaseBundle\Library\ComponentLibraryInterface;
use Symfony\AI\Platform\PlatformInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Loader\Configurator\ServicesConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * The services of the Symfony adapter, loaded by a Symfony application after
 * CoreServices: they answer the ports of the core from Symfony Security and
 * from tables of the bundle. A Thelia host never loads them. The application
 * sets the parameter `openstudio_cms.media_directory`, which has no default; the
 * parameters of the theme (`THEME_*`) have one.
 */
final class SymfonyServices
{
    /** The parameter the host sets: the one directory that holds the files of the media library. */
    public const string MEDIA_DIRECTORY = 'openstudio_cms.media_directory';

    /** The parameter that lists the folders of the front theme, the theme first and then its parents; the default theme of the bundle when unset. */
    public const string THEME_DIRECTORIES = 'openstudio_cms.theme_directories';

    /** The parameter that names the namespace under which the components of the theme are read, without `@`. */
    public const string THEME_NAMESPACE = 'openstudio_cms.theme_namespace';

    /** The parameter that tells whether the theme ships a look for each heading level (`h1` to `h6`); false when unset. */
    public const string THEME_HEADING_LOOKS = 'openstudio_cms.theme_heading_looks';

    /** The parameter that lists the countries a form offers, as ISO 3166-1 alpha-2 codes; every country of intl when unset. */
    public const string COUNTRIES = 'openstudio_cms.countries';

    /** The parameter that gives the directory of the files of the pages; `page-documents/` under the media directory when unset. */
    public const string PAGE_DOCUMENT_DIRECTORY = 'openstudio_cms.page_document_directory';

    /** The parameter that gives the file of the icon of the site, an absolute path; no icon when unset. */
    public const string SITE_ICON_FILE = 'openstudio_cms.site_icon_file';

    /** The parameter that gives the directory of the font files of the site; `fonts` under the media directory when unset. */
    public const string FONT_DIRECTORY = 'openstudio_cms.font_directory';

    /** The parameter that lists the form themes of the screens (template names, a non-empty list of strings); `bootstrap_5_layout.html.twig` when unset. */
    public const string ADMIN_FORM_THEMES = 'openstudio_cms.admin_form_themes';

    /**
     * @param string               $signInRoute    the route of the sign-in screen of the host, told where to send the administrator back
     * @param SiteConfiguration    $site           the values and the languages of the site, and the settings no screen writes
     * @param string|null          $pageController the controller a page is served by, on the address the page answers on; the one of the bundle when unset, null leaves it to the application
     * @param AiConfiguration|null $ai             `openstudio_cms.ai`: the platform and the models of the generator; with it, and `symfony/ai-platform` installed, the host has the AI port, else it has no generator
     */
    public static function configure(ServicesConfigurator $services, string $signInRoute, SiteConfiguration $site = new SiteConfiguration(), ?string $pageController = PageController::class, ?AiConfiguration $ai = null): void
    {
        $services->load(__NAMESPACE__.'\\', __DIR__)
            ->exclude([
                __FILE__,
                // Names, not a service.
                __DIR__.'/Security/CmsAttributes.php',
                __DIR__.'/Media/InvalidVariantRequest.php',
                __DIR__.'/Media/VariantPlan.php',
                __DIR__.'/Media/VariantRequest.php',
                __DIR__.'/Storage/CmsTables.php',
                // The routes, not a service.
                __DIR__.'/SymfonyRoutes.php',
                // Defined below: told whether the host has the AI.
                __DIR__.'/Routing/GenerationRoutes.php',
                // Defined below: the loader of the type `openstudio_cms`, tagged by hand.
                __DIR__.'/Routing/BundleRoutes.php',
                // Set below, from the values the application gives.
                __DIR__.'/Settings/SiteConfiguration.php',
                // Values, not services.
                __DIR__.'/Address/AddressAnswer.php',
                __DIR__.'/Address/AddressAnswerKind.php',
                __DIR__.'/ReadApi/ApiResponse.php',
                // Defined below: a Twig loader that is tagged by hand, with its priority.
                __DIR__.'/Theme/ThemeLoader.php',
                // Defined below, only where the application has Messenger.
                __DIR__.'/Media/RunVideoConversionHandler.php',
                // Defined below, only where the component showcase is installed.
                __DIR__.'/Component/ShowcaseToolkitAddresses.php',
                // Defined below, only where `openstudio_cms.ai` is given and `symfony/ai-platform` is installed (a value and the adapter of the AI port).
                __DIR__.'/Ai',
                __DIR__.'/Generation/PlatformGeneratorAvailability.php',
                __DIR__.'/Settings/PlatformGeneratorSettingsHost.php',
                // Defined below: they take the days the prompts are kept.
                __DIR__.'/Generation/AiPromptPurge.php',
                __DIR__.'/Generation/LoggedPrompts.php',
                // A value, not a service.
                __DIR__.'/Generation/AiUsageEntry.php',
            ])
            ->autowire(true)
            ->autoconfigure(true);

        $services->set(SymfonyAdministratorAccess::class)
            ->autowire(true)
            ->arg('$signInRoute', $signInRoute);

        $services->alias(AdministratorAccess::class, SymfonyAdministratorAccess::class);
        $services->alias(PageAnnouncer::class, EventPageAnnouncer::class);
        $services->alias(AdministratorNames::class, TableAdministratorNames::class);
        // The changes made on a screen go to the PSR-3 logger of the application: no table of the bundle.
        $services->alias(ActivityLog::class, PsrActivityLog::class);
        // The scripts and stylesheets of the screens: a route of the bundle, no AssetMapper required of the host.
        $services->alias(AdminAssets::class, SymfonyAdminAssets::class);

        // Built again in the container from its values, argument by name.
        $values = [];

        foreach (get_object_vars($site) as $name => $value) {
            $values['$'.$name] = $value;
        }

        $services->set(SiteConfiguration::class)->args($values);
        $services->alias(SettingStore::class, DbalSettingStore::class);
        $services->alias(HostValues::class, ConfiguredHostValues::class);
        // No shop: the settings screen offers no site mode.
        $services->alias(SiteModeHost::class, NoSiteModeHost::class);
        self::configureAi($services, $ai);
        // No theme toolkit on a Symfony host: the screens of the components draw no link to one.
        $services->alias(ToolkitAddresses::class, NoToolkitAddresses::class);

        // The component showcase, when it is installed, is the toolkit: the screens link to it where its routes are imported.
        if (interface_exists(ComponentLibraryInterface::class)) {
            $services->set(ShowcaseToolkitAddresses::class)->autowire(true);
            $services->alias(ToolkitAddresses::class, ShowcaseToolkitAddresses::class);
        }

        $services->alias(Languages::class, ConfiguredLanguages::class);
        $services->alias(LanguageAlternates::class, ServedPageAlternates::class);
        $services->alias(ProvenanceMarks::class, StoredProvenanceMarks::class);
        // No shop: a site nobody told is a showcase, whose search page and cart-less header are the ones to serve.
        $services->set(CmsSettings::class)->autowire(true)->autoconfigure(true)->arg('$defaultSiteMode', SiteMode::Showcase);
        // The firewall runs after this listener: it asks who is signed in once the firewall has said (`MaintenanceListener`).
        $services->set(MaintenanceListener::class)->autowire(true)->autoconfigure(true)->arg('$knowsTheAdministratorBeforeRouting', false);
        $services->alias(PageAddresses::class, DbalPageAddresses::class);
        $services->alias(PageUrls::class, ConfiguredPageUrls::class);
        $services->alias(MediaLibrary::class, DbalMediaLibrary::class);
        $services->alias(MediaTags::class, DbalMediaTags::class);
        $services->alias(SvgCleaner::class, DomSvgCleaner::class);
        $services->alias(TransactionBoundary::class, DbalTransactionBoundary::class);
        $services->alias(PageDocuments::class, DbalPageDocuments::class);
        $services->alias(IconNameRows::class, DbalIconNameRows::class);
        $services->alias(ImportedMediaRows::class, DbalImportedMediaRows::class);
        $services->alias(VideoConversionRows::class, DbalVideoConversionRows::class);
        // The videos are converted by the Messenger bus of the application when it has one, else once the response is sent.
        $services->alias(VideoConversionQueue::class, SymfonyVideoConversionQueue::class);

        if (interface_exists(MessageBusInterface::class)) {
            $services->set(RunVideoConversionHandler::class)->autowire(true)->autoconfigure(true);
        }
        $services->alias(GenerationLedger::class, DbalGenerationLedger::class);
        $services->alias(MenuRows::class, DbalMenuRows::class);
        // No shop on a Symfony host: no product, category or folder exists.
        $services->alias(CatalogueRecords::class, NoCatalogueRecords::class);
        $services->alias(ItemContentRows::class, NoItemContentRows::class);
        $services->alias(ItemRevisionRows::class, NoItemRevisionRows::class);
        $services->alias(ItemTemplateRows::class, NoItemTemplateRows::class);
        $services->alias(OfferedItemTypes::class, NoItemTypes::class);
        $services->alias(CatalogueItemKeys::class, NoCatalogueItemKeys::class);
        $services->alias(ExportingHost::class, SymfonyExportingHost::class);
        $services->alias(CatalogueMenuTargets::class, NoCatalogueMenuTargets::class);
        $services->alias(CatalogueItemTitles::class, NoCatalogueItemTitles::class);
        $services->alias(NativeContentBanner::class, NoNativeContentBanner::class);
        // No module draws under the header of a Symfony host.
        $services->alias(CompetingHeaderNotice::class, NoCompetingHeaderNotice::class);
        // The edit button names the edited language by its locale, and has no catalogue item to lead to.
        $services->alias(EditButtonLinks::class, SymfonyEditButtonLinks::class);
        // The media intake is the core's: the page form offers the upload where `admin.cms.media.add` exists, which this host serves.
        $services->alias(ImageUploads::class, CmsMediaWriter::class);
        // The cache of ux-icons is private to it: a host without ux-icons has nothing to empty when an icon is named, renamed or
        // taken away, and an application cache pool must not stand for it.
        $services->set(IconCacheInvalidator::class)
            ->args([new Reference('.ux_icons.cache', ContainerInterface::NULL_ON_INVALID_REFERENCE)]);
        $services->alias(FormRows::class, DbalFormRows::class);
        $services->alias(SubmissionRows::class, DbalSubmissionRows::class);
        $services->alias(ThrottleCounter::class, DbalThrottleCounter::class);
        // The mails of a form: the mailer component when the application has one, else skipped and logged; a kept submission is an event.
        $services->alias(MailDelivery::class, SymfonyMailDelivery::class);
        $services->alias(SubmissionAnnouncer::class, EventSubmissionAnnouncer::class);
        $services->alias(ScriptRows::class, DbalScriptRows::class);
        $services->alias(ComponentRows::class, DbalComponentRows::class);
        $services->alias(SkillRows::class, DbalSkillRows::class);
        $services->alias(PageRevisionRows::class, DbalPageRevisionRows::class);
        $services->alias(ContentStepRows::class, DbalContentStepRows::class);
        $services->alias(PageTypeRows::class, DbalPageTypeRows::class);
        $services->alias(PageTagRows::class, DbalPageTagRows::class);
        $services->alias(PageRows::class, DbalPageRows::class);
        $services->alias(PageContentRows::class, DbalPageContentRows::class);
        $services->alias(PageListRows::class, DbalPageListRows::class);
        $services->alias(PageReportRows::class, DbalPageReportRows::class);
        $services->alias(PageSearchRows::class, DbalPageSearchRows::class);
        $services->alias(FrontTheme::class, TwigFrontTheme::class);
        // The folders of the theme and the templates of the module, below the native loader of Twig (the templates of the application).
        $services->set(ThemeLoader::class)
            ->autowire(true)
            ->autoconfigure(false)
            ->tag('twig.loader', ['priority' => ThemeLoader::PRIORITY]);
        $services->alias(Countries::class, ConfiguredCountries::class);
        $services->alias(SiteIconSource::class, ConfiguredSiteIconSource::class);
        // Directories of the site outside the media library, from parameters.
        $services->set(PageDocumentStorage::class)->factory([new Reference(SiteFiles::class), 'pageDocuments']);
        $services->set(SiteFonts::class)->factory([new Reference(SiteFiles::class), 'fonts']);
        // The controllers of the core that SymfonyRoutes imports: the core loads them as plain services.
        foreach ([SiteStylesController::class, PageDocumentController::class, SiteIconController::class, ContentSecurityPolicyReportController::class, EmbedScriptController::class, CmsSearchController::class, CmsFormSubmitController::class, CmsPagePreviewController::class, ComponentPreviewController::class, CmsTagAdminController::class, CmsPageAdminController::class, CmsPageBulkController::class, CmsPageDocumentController::class, LinkedPagesController::class, PageSourceController::class, CmsPartialController::class, IconSourceController::class, CmsMenuAdminController::class, PageContentController::class, CmsComponentAdminController::class, CmsComponentScreenController::class, CmsSiteComponentController::class, ComponentToPageController::class, HeaderZoneController::class, SiteTransferController::class, SiteStylesScreenController::class, ...GenerationRoutes::CONTROLLERS] as $controller) {
            $services->set($controller)->autowire(true)->tag('controller.service_arguments');
        }

        // The routes of the screens that call the generator: served only where the host has the AI (`SymfonyRoutes` imports them).
        $services->set(GenerationRoutes::class)
            ->args(['$served' => self::hasAi($ai)])
            ->tag('routing.loader');

        // All the routes of the bundle behind one import of the type `openstudio_cms` (`SymfonyRoutes::configure()` stays behind it).
        $services->set(BundleRoutes::class)->tag('routing.loader');

        $services->set(PageAddressListener::class)
            ->autowire(true)
            ->autoconfigure(true)
            ->arg('$pageController', $pageController);
    }

    /**
     * The AI port. The gateway on `symfony/ai-platform`, the availability of the generator and the AI card of the settings
     * are wired when the application gives `openstudio_cms.ai` and the package is installed; otherwise the host has no
     * generator (`NoGeneratorAvailability`, `NoGeneratorSettingsHost`, and `NoGateway`, which refuses every call) and nothing
     * asks for the platform. The cost of a call is unknown either way, the prompts of the usage log are emptied after the days
     * the application keeps them, and the ones of the ledger follow them.
     */
    private static function configureAi(ServicesConfigurator $services, ?AiConfiguration $ai): void
    {
        $services->alias(CallCosts::class, NullCallCosts::class);
        $services->set(AiPromptPurge::class)
            ->autowire(true)
            ->autoconfigure(true)
            ->arg('$retentionDays', $ai->promptRetentionDays ?? AiConfiguration::DEFAULT_PROMPT_RETENTION_DAYS);
        // The ledger of the generator keeps a prompt as long as the usage log keeps its own (PromptPurger of the core).
        $services->set(LoggedPrompts::class)
            ->autowire(true)
            ->arg('$retentionDays', $ai->promptRetentionDays ?? AiConfiguration::DEFAULT_PROMPT_RETENTION_DAYS);
        $services->alias(KeptPrompts::class, LoggedPrompts::class);
        // The pages and pictures the generator reads on the web: the client of the application, guarded.
        $services->alias(PublicWebClient::class, SymfonyPublicWebClient::class);
        // No shop: the model is told of no currency.
        $services->alias(ShopCurrency::class, NoShopCurrency::class);
        // No shop: the sample of a component names no product, category nor folder.
        $services->alias(CatalogueSamples::class, NoCatalogueSamples::class);
        // Whether the judge of joined files runs (`reference_file_judge`, `block` by default): read by JudgedGateway below.
        $services->set(ConfiguredReferenceFileJudging::class)
            ->arg('$mode', $ai->referenceFileJudge ?? AiConfiguration::REFERENCE_FILE_JUDGE_BLOCK);
        $services->alias(ReferenceFileJudging::class, ConfiguredReferenceFileJudging::class);

        // Where an editor is sent to set the AI up: the configuration of the application.
        $services->alias(AiSettingsWording::class, ConfiguredAiSettingsWording::class);
        // The content screen of a host without a catalogue is about a page alone.
        $services->alias(ContentTargetResolver::class, PageTargetResolver::class);

        if (!self::hasAi($ai)) {
            $services->alias(GeneratorSettingsHost::class, NoGeneratorSettingsHost::class);
            $services->alias(GeneratorAvailability::class, NoGeneratorAvailability::class);
            // The services of the core that ask for a gateway exist all the same: every call is refused as a usage turned off.
            $services->alias(Gateway::class, NoGateway::class);

            return;
        }

        $services->set(AiConfiguration::class)->args([
            '$platform' => $ai->platform,
            '$models' => $ai->models,
            '$usages' => $ai->usages,
            '$promptRetentionDays' => $ai->promptRetentionDays,
            '$effort' => $ai->effort,
        ]);
        $services->set(PlatformGateway::class)
            ->autowire(true)
            ->arg('$platform', new Reference($ai->platform));
        // The AI layer of a Symfony application runs no guardrail of the product: the judge of joined files runs in the
        // gateway the core is given, before the call it judges, and calls the platform itself.
        $services->set(ReferenceFileJudge::class)
            ->arg('$gateway', new Reference(PlatformGateway::class));
        $services->set(JudgedGateway::class)
            ->args([
                '$inner' => new Reference(PlatformGateway::class),
                '$judge' => new Reference(ReferenceFileJudge::class),
                '$settings' => new Reference(ReferenceFileJudging::class),
            ]);
        $services->alias(Gateway::class, JudgedGateway::class);
        $services->set(PlatformGeneratorAvailability::class)->autowire(true);
        $services->alias(GeneratorAvailability::class, PlatformGeneratorAvailability::class);
        $services->set(PlatformGeneratorSettingsHost::class)->autowire(true);
        $services->alias(GeneratorSettingsHost::class, PlatformGeneratorSettingsHost::class);
    }

    /**
     * Whether the host has the AI: the application gives `openstudio_cms.ai` and `symfony/ai-platform` is installed.
     *
     * @phpstan-assert-if-true !null $ai
     */
    private static function hasAi(?AiConfiguration $ai): bool
    {
        return null !== $ai && interface_exists(PlatformInterface::class);
    }
}

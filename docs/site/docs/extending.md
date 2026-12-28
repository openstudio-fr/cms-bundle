# Extending

The core reaches its host through interfaces, the ports. `SymfonyServices::configure()` points each of them to an implementation of the Symfony adapter. Your application can replace one, listen to the events of the bundle, and add services to its extension points.

## Replacing a port

Each port is a plain service alias in [`SymfonyServices::configure()`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Symfony/SymfonyServices.php). Set your own alias after that call:

```php
SymfonyServices::configure($services, 'app_login', $site);

$services->set(App\Cms\LdapAdministratorAccess::class);
$services->alias(OpenStudio\CmsBundle\Security\AdministratorAccess::class, App\Cms\LdapAdministratorAccess::class);
```

Your implementation is done when it passes the contract of the port (below).

| Port (interface in `src/`) | Symfony implementation (`src/Symfony/`) | Contract |
|---|---|---|
| `Security\AdministratorAccess`: who is signed in, what they may do, whether a write is genuine, where to sign in | `Security\SymfonyAdministratorAccess` | `Security/AdministratorAccessContract` |
| `Http\Admin\ActivityLog`: where a change made on a screen is written | `Http\PsrActivityLog` | `Http/ActivityLogContract` |
| `Http\Admin\AdminAssets`: the scripts and stylesheets of the screens | `Http\SymfonyAdminAssets` | `Http/AdminAssetsContract` |
| `Settings\SettingStore`: the settings of the product, as strings | `Settings\DbalSettingStore` | `Settings/SettingStoreContract` |
| `Settings\HostValues`: name, description, sender, address of the site, rate limit | `Settings\ConfiguredHostValues` | `Settings/HostValuesContract` |
| `Settings\SiteIconSource`: the icon of the site | `Settings\ConfiguredSiteIconSource` | `Settings/SiteIconContract` |
| `Locale\Languages`: the offered, default, visitor and edited languages | `Locale\ConfiguredLanguages` | `Locale/LanguagesContract` |
| `Locale\LanguageAlternates`: the page in each language, for a switcher | `Locale\ServedPageAlternates` | `Front/HomeAndSwitcherContract` |
| `Address\PageAddresses`: one address per page and language, former addresses | `Address\DbalPageAddresses` | `Address/PageAddressesContract` |
| `Address\PageUrls`: the absolute address of a page, and `path()`, the path a screen links to (the stored address rooted at `/`, empty for a page with no address) | `Address\ConfiguredPageUrls` | `Address/PageUrlsContract` |
| `Media\Library\MediaLibrary`, `MediaTags`, `SvgCleaner` | `Media\DbalMediaLibrary`, `DbalMediaTags`, `DomSvgCleaner` | `Media/MediaLibraryContract`, `MediaIntakeContract`, `MediaServingContract`, `MediaVariantsContract`, `MediaTagsContract`, `SvgCleanerContract` |
| `Theme\FrontTheme`: the folders, templates and component names of the theme, and whether the host serves a view of the theme at an address of its own name (`servesView()`, read by the checker of a generated document) | `Theme\TwigFrontTheme` (`servesView()` is false: no route serves a view by its name) | `Theme/FrontThemeContract` |
| `Form\Countries`: the countries a form offers | `Form\ConfiguredCountries` | `Form/CountriesContract` |
| `Form\Mail\MailDelivery`: how a form mail leaves | `Form\SymfonyMailDelivery` | Within `Form/FormSubmissionContract` |
| `Form\Mail\SubmissionAnnouncer`: how the host learns of a kept answer | `Form\EventSubmissionAnnouncer` | Within `Form/FormSubmissionContract` |
| `Security\AdministratorNames`: what an administrator is called on a screen (the steps of a content, the banner of a draft) | `Security\TableAdministratorNames` (the identifier kept in `cms_administrator`; no display name on a Symfony host) | `Security/AdministratorNamesContract` |
| `Page\PageAnnouncer`: how the host learns that a page went online or offline | `Page\EventPageAnnouncer` (the two events below) | `demo/tests/Page/PageAnnouncementTest` (no contract trait: Thelia tells by webhooks) |
| `Generation\ProvenanceMarks`: the mark of a page written by an AI | `Generation\StoredProvenanceMarks` | `Generation/ProvenanceMarksContract` |
| `Generation\Ai\Gateway\Gateway`: the model, behind one gateway (see below); `CallCosts`: what a call cost | `Ai\PlatformGateway` behind the core's `Generation\Guardrail\JudgedGateway` (only with `symfony/ai-platform` and `openstudio_cms.ai`; otherwise `Generation\NoGateway`, which refuses every call as a usage turned off); `Generation\NullCallCosts` | `Generation/GatewayContract` (`demo/tests/Ai/PlatformGatewayContractTest`, `JudgedGatewayContractTest`) |
| `Generation\Ai\Gateway\KeptPrompts`: which lines of the usage log of the host still keep their prompt, and for how many days the host keeps one (the ledger of the generator follows them) | `Generation\LoggedPrompts` (`cms_ai_usage_log`, `prompt_retention_days`) | `Generation/KeptPromptsContract` |
| `Generation\Tool\PublicWebClient`: the client the generator reads the web with, guarded by the host against the inside of the network | `Generation\SymfonyPublicWebClient` (the `http_client` of the application, or a client of its own, in `NoPrivateNetworkHttpClient`, no redirect followed, 10 and 30 seconds) | `Generation/PublicWebClientContract` |
| `Generation\ShopCurrency`: the code of the currency the model is told of | `Generation\NoShopCurrency` (no shop: empty) | None (one method; Thelia reads the default currency of the shop) |
| `Generation\PageGeneration`: the generator of pages the runner of the generation screens calls | The core's `PageGenerator`, as on Thelia | `Generation/GenerationRunnerContract` (the runner on a scripted generator); `demo/tests/Generation/PageGeneratorTest` |
| `Generation\Guardrail\ReferenceFileJudging`: whether the judge of a file joined to a brief is left out of a usage | `Generation\ConfiguredReferenceFileJudging` (`reference_file_judge` of `openstudio_cms.ai`: `block` judges, `off` leaves it out) | `demo/tests/Generation/ReferenceFileJudgeTest` (Thelia: the setting of its AI screen, `ReferenceFileJudgeSettingTest`) |
| `Generation\Component\CatalogueSamples`: the products, categories and folders of the shop the sample of a generated component may name | `Generation\NoCatalogueSamples` (no shop: none) | `Generation/CatalogueSamplesContract` |
| `Generation\AiSettingsWording`: the sentences that say where the AI of the host is set up (the card of the settings, the refusals of the generator), one for each case of `Generation\AiSettingsSentence`, and the phrases of the help pages (`documentation()`, one for each case of `Generation\AiDocumentationPhrase`), in English, translated in the domain `theliacms` | `Generation\ConfiguredAiSettingsWording` (they name `openstudio_cms.ai`) | `Generation/AiSettingsWordingContract` |
| `Catalogue\Storage\ItemContentRows`: the documents of the catalogue items | `Catalogue\NoItemContentRows` (no shop: every read answers empty, every write is a `LogicException`) | `Catalogue/ItemContentRowsContract` (Thelia and the double) |
| `Catalogue\Storage\ItemTemplateRows`: the page template each catalogue item follows, with the values of its fields | `Catalogue\NoItemTemplateRows` (no shop: every read answers empty, every write is a `LogicException`) | `Catalogue/ItemTemplateRowsContract` (Thelia and the double) |
| `Catalogue\OfferedItemTypes`: the types of catalogue items a page template can be opened to | `Catalogue\NoItemTypes` (no shop: none, and the settings of a template do not ask) | none; `PageTypeScreenTest` of each host |
| `Generation\GeneratorAvailability`: whether the host can serve a generation, per usage (`theliacms.page_generation`, `theliacms.page_translation`, `theliacms.component`, `theliacms.text`); the Twig function `cms_ai_available(usage)` draws its answer | `Generation\PlatformGeneratorAvailability` with the AI (a usage is available when it or its range has a model); `Generation\NoGeneratorAvailability` without (false for every usage, so no button that calls one is drawn) | `Generation/GeneratorAvailabilityContract` |
| `Component\Admin\ToolkitAddresses`: the page where the host shows every component of the theme drawn, and the anchor of one component on it | `Component\NoToolkitAddresses` (no toolkit: both answers are null, the link is not drawn) | `Component/ToolkitAddressesContract` |
| `Catalogue\Storage\ItemRevisionRows`: the saved versions of the documents of the catalogue items (the content editor of a page reads it for the languages a translation is written from) | `Symfony\Catalogue\NoItemRevisionRows` (no shop: every read answers empty, every write is a `LogicException`) | `Catalogue/ItemRevisionRowsContract` |
| `Generation\Admin\ContentTargetResolver`: what the content editor is about, from its address (a page by its id, an item of the catalogue by its type and id) and the language being edited; a 404 when there is none | `Generation\Admin\PageTargetResolver` (pages only: any item type answers 404), aliased by `SymfonyServices` and used directly by `PageContentController` | `Generation/Admin/ContentScreenContract` (the screen contract, played by the demo host and by Thelia) |
| `Notice\NativeContentBanner`: how many contents of the shop the Pages screen speaks of, null for none | `Notice\NoNativeContentBanner` (no shop: always null, no banner) | Within `demo/tests/Admin/PageScreenTest` (Thelia: `NativeContentNoticeTest`) |
| `Front\EditButtonLinks`: where the edit button of the site leads, the content screen of a page in a language (`ofPage()`) and of the catalogue item a page is about (`ofCatalogueItem()`, null for none) | `Symfony\Front\SymfonyEditButtonLinks` (the language by `edit_locale`, no catalogue item) | `Tests/Contract/Front/EditButtonLinksContract`, played by `demo/tests/Front/SymfonyEditButtonLinksTest` (Thelia: `TheliaEditButtonLinksTest`) |
| `Zone\Admin\CompetingHeaderNotice`: the text, already translated, of a module of the host that draws where the header zone draws, shown last on the content screen of the zone; null for none | `Symfony\Zone\NoCompetingHeaderNotice` (no such module: always null) | Within `demo/tests/Admin/HeaderZoneScreenTest` and `Tests/Unit/Zone/ZoneScreenNotesTest` (Thelia: `HeaderHighlightsNotice`, `Zone/HeaderZoneScreenTest`) |
| `Media\Admin\ImageUploads`: the intake of the images sent with the page form | The core's `CmsMediaWriter`, as on Thelia (the media screens are served: the form offers the upload field and the picker) | `Media/ImageUploadsContract` |
| `Catalogue\CatalogueItemKeys`: how an export names an item of the shop, and how an import finds it | `Catalogue\NoCatalogueItemKeys` (no shop) | `Catalogue/CatalogueItemKeysContract` |
| `ImportExport\ExportingHost`: the version an export carries | `ImportExport\SymfonyExportingHost` (the version of the bundle) | none |
| `ImportExport\Storage\ImportedMediaRows`: which image a file received by an import became | `ImportExport\DbalImportedMediaRows` (table `cms_imported_media`) | `ImportExport/ImportedMediaRowsContract` |
| `Catalogue\CatalogueRecords`, `Menu\CatalogueMenuTargets`: the shop records a page or a menu may name | `Catalogue\NoCatalogueRecords`, `Menu\NoCatalogueMenuTargets` (no shop) | `Catalogue/CatalogueRecordsContract` |
| `Media\Video\VideoConversionQueue`: where a video conversion waits until the host runs it | `Media\SymfonyVideoConversionQueue` (the bus of Messenger when the application has one, else the end of the response or of the command) | `Media/VideoConversionQueueContract` |
| `Storage\TransactionBoundary`: transactions on the shared connection | `Storage\DbalTransactionBoundary` | `Storage/TransactionsContract` |
| The storage of each aggregate: `PageRows`, `PageContentRows`, `PageListRows`, `PageReportRows`, `PageSearchRows`, `PageRevisionRows`, `PageTypeRows`, `PageTagRows`, `PageDocuments`, `ContentStepRows`, `ComponentRows`, `MenuRows`, `FormRows`, `SubmissionRows`, `ThrottleCounter`, `ScriptRows`, `SkillRows`, `GenerationLedger`, `IconNameRows`, `VideoConversionRows` | The `Dbal*` class of the same name | The `*Contract` of the same name under `Tests/Contract/` |

The storage ports share the tables and the transaction of the Symfony adapter. They are listed for completeness, not as a place to start.

## The AI gateway

The core owns the way it talks to a model, in `OpenStudio\CmsBundle\Generation\Ai\Gateway\`. On a Symfony host the bundle implements it on `symfony/ai-platform` (`Ai\PlatformGateway` of the Symfony adapter, wired when the application installs the package and gives `openstudio_cms.ai`: see [AI on a Symfony host](ai.md)), and `CallCosts` answers null (`Generation\NullCallCosts`: the log keeps tokens, no price). Without the package or the configuration, the gateway is `Generation\NoGateway`: every call is refused as a usage turned off. The generator of the texts of the core calls the gateway; so do the generators of pages and components. On a Symfony host the gateway the core is given is `Generation\Guardrail\JudgedGateway` in front of the gateway on the platform: it runs the judge of joined files before the call (see [AI on a Symfony host](ai.md#the-file-joined-to-a-brief-is-judged)); Thelia runs the same judge from its own AI layer.

What a host provides:

| Interface | What it is for |
|---|---|
| `Gateway` | `complete(GatewayRequest): GatewayResponse` and `stream(GatewayRequest): iterable`. A stream gives any number of `StreamText`, then exactly one `StreamEnd`, the last, which carries the whole response; an event of the host that is neither text nor the end (a tool call received) is given as a `StreamProgress`, in its place, with nothing in it; a stream cut half way raises while it is iterated, and one that closes without its end raises `GatewayRefusal::endedWithoutItsEnd()`, a provider-down refusal that may be tried again and whose `withoutItsEnd` is true. A refusal or a failure of the AI layer is a `GatewayRefusal` with a `RefusalKind` (budget, rate limit, jurisdiction, usage off, key unreadable, provider down, unknown usage, blocked by a guardrail, failure); its message never holds the text of the provider, and the exception of the host is its `previous`. Any other exception passes. |
| `CallCosts` | `of(int $logId): ?string`: what a call cost as a decimal string, by the id of its line in the usage log of the host; null when the host does not know it or has no such line. |

A request carries the usage id, the messages (at least one), a system text, the untrusted texts (a joined file, a page read on the web, what a visitor typed: they go to the model apart from the messages), an output schema, the tools offered, a cap on the output, an effort (a value of the core: the adapter maps it to the options of its provider), a correlation id and the name of a system actor (null lets the host find the administrator). A response carries the text, the model, why it stopped, four token counts (input, output, cache read, cache write), the cost (null when unknown), the id of its line of log, the provenance mark of a generated content, the tool calls, and an opaque `hostState` the adapter reads back when the response is sent again in a conversation.

`GeneratorUsages::all()` is the catalogue of the five usages (`theliacms.page_generation`, `theliacms.page_translation`, `theliacms.component`, `theliacms.text`, `theliacms.guardrail_reference`): purpose, audience, tier, capabilities, whether the result carries the mark of a generated content, and the guardrails with their mode. A host declares them to its own AI layer from this list.

The contract is `Generation/GatewayContract` (and `Generation/CallCostsContract` for the costs), played by the Thelia adapter, by the in-memory double `ScriptedGateway` and, on the simulated platform of the package, by `demo/tests/Ai/PlatformGatewayContractTest`. A host whose AI layer cannot produce a case says so by overriding a hook of the trait (`hostCanRefuseAs()`, `hostTakesTheEffort()`, `hostTakesTheSystemActor()`, and the assertions on the cost, the log id and the mark): the Symfony adapter has no budget, no jurisdiction and no guardrail, no price, and, with `effort: none`, drops the effort (it sends the actor to its log, not to the provider).

## Contract tests: the definition of done

A port's behaviour is written once, as a PHP trait under [`Tests/Contract/`](https://github.com/openstudio-fr/cms-bundle/tree/main/Tests/Contract). Each adapter has a test class that uses the trait and answers its abstract methods; the Thelia adapter, the Symfony adapter and an in-memory double all pass the same cases.

Example: [`SettingStoreContract`](https://github.com/openstudio-fr/cms-bundle/blob/main/Tests/Contract/Settings/SettingStoreContract.php) is played on Symfony by [`demo/tests/Settings/DbalSettingStoreTest.php`](https://github.com/openstudio-fr/cms-bundle/blob/main/demo/tests/Settings/DbalSettingStoreTest.php), a `KernelTestCase` that does `use SettingStoreContract;` and implements `store()`, `inAnotherLanguage()` and `withNoRequest()`.

To write an adapter of your own:

1. Implement the interface.
2. Write a test class that uses the contract trait of the port and gives it your implementation and the host operations it asks for.
3. Run it until every case passes. Add the cases proper to your adapter in the same class.

The contract traits are in the `OpenStudio\CmsBundle\Tests\Contract\` namespace, and the in-memory doubles and fixtures they share in `OpenStudio\CmsBundle\Tests\Support\`. Both are shipped by the bundle in its `autoload` (not `autoload-dev`, which Composer never reads for a dependency): requiring `openstudio/cms-bundle` is enough to use them from the tests of your adapter, with no mapping to add.

## Calling the page writer

`OpenStudio\CmsBundle\Page\Admin\CmsPageWriter` is a service of the container on a Symfony host: it creates a page, saves its settings and content, publishes it, takes it offline, moves it to the bin and restores it, each gesture in one transaction, with the cache dropped, the activity log written and `PagePublished` / `PageTakenOffline` dispatched once the transaction has committed. It is internal until 1.0: its methods and its constructor may change in any release, and an application should write pages through the screens (when they are served) rather than call it. It is not in the public surface described on this page.

## Events

| Event | Dispatched | Can change the outcome |
|---|---|---|
| [`OpenStudio\CmsBundle\Form\SubmissionCheckEvent`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Form/SubmissionCheckEvent.php) | When a form message is valid, before the rate limit | Yes: `refuse($message)` |
| [`OpenStudio\CmsBundle\Form\FormSubmitted`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Form/FormSubmitted.php) | When an answer is kept, before the mails | No |
| [`OpenStudio\CmsBundle\Page\PagePublished`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Page/PagePublished.php) | When a page goes online in a language, after the commit (`pageId`, `locale`); a listener that fails does not undo the publication | No |
| [`OpenStudio\CmsBundle\Page\PageTakenOffline`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Page/PageTakenOffline.php) | When a page that was online goes offline in a language, after the commit; not dispatched for a page that was not online | No |

Both are dispatched under their class name. Details and examples on [Forms](forms.md#events). The bundle dispatches no other event.

## Extension points

These interfaces carry `#[AutoconfigureTag]`: an autoconfigured service of your application that implements one is picked up with no other configuration.

| Interface | Tag | Use |
|---|---|---|
| [`Theme\Place\PlaceWriter`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Theme/Place/PlaceWriter.php) | `openstudio_cms.place_writer` | Write HTML in a place of the theme. See [Front output](front-output.md#places) |
| [`Maintenance\MaintenancePurge`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Maintenance/MaintenancePurge.php) | `openstudio_cms.maintenance_purge` | Delete data kept for a while; run by `openstudio_cms:maintenance:purge` |
| [`Http\CachePurgerInterface`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Http/CachePurgerInterface.php) | `openstudio_cms.cache_purger` | Tell your reverse proxy (Varnish, Fastly, Cloudflare) which cache tags are stale. The bundle ships none |
| [`Content\SectionDefinitionInterface`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Content/SectionDefinitionInterface.php), [`Content\SectionProviderInterface`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Content/SectionProviderInterface.php) | `openstudio_cms.section`, `openstudio_cms.section_provider` | Add sections to the catalogue |
| [`Partial\PartialDefinitionInterface`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Partial/PartialDefinitionInterface.php) | `openstudio_cms.partial` | Add a dynamic block (a list, a form) |
| [`Content\Kind\ContentKind`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Content/Kind/ContentKind.php) | `openstudio_cms.content_kind` | Declare a kind of content held in hidden pages |

Every tag name of the bundle starts with `openstudio_cms.`. The generator tools (`openstudio_cms.generator_tool`) and the levels of the SVG optimiser (`openstudio_cms.svg_optimization_level`) are tagged the same way by their interfaces, `Generation\Tool\GeneratorToolInterface` and `Media\Svg\Optimization\SvgOptimizationLevel`. Tag a service through the interface rather than by the string.

### A kind of content

A `ContentKind` says where the content screen links back to with `backUrl(int $contentId, string $locale): string`. The locale is the one being edited (`fr_FR`), not a language identifier of the host: build the link with `EditedLocale::PARAMETER` (`edit_locale`), which every screen of the bundle reads.

!!! note "To be written"
    How to write a section, a partial and a content kind for a Symfony host, with a working example each. Sources: the interfaces above, `docs/creating-a-component.md` and `docs/sections.md` (written for Thelia; to check on Symfony before reuse), and the sections of the core under `src/Content/`.

## Component showcase

With `openstudio/ux-showcase-bundle` installed, the bundle registers (`Showcase\ShowcaseServices`, only where the showcase's `ComponentLibraryInterface` exists) a library of the showcase and what it needs:

| Class | Role |
|---|---|
| [`Showcase\CmsComponentLibrary`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Showcase/CmsComponentLibrary.php) | The library `cms`: the catalogue, with its statuses and groups. Autoconfigured by the showcase (`ux_showcase.library`) |
| [`Showcase\CmsExampleProvider`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Showcase/CmsExampleProvider.php) | The one example of each component, handed to the library: not a tagged service, a tagged provider would feed every library |
| `Showcase\ShowcaseTwigExtension`, `Showcase\ShowcaseFrameRuntime` | `cms_component_preview(name)`, the address of the signed preview |
| [`Symfony\Component\ShowcaseToolkitAddresses`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Symfony/Component/ShowcaseToolkitAddresses.php) | The `ToolkitAddresses` of a Symfony host with the showcase installed: the links of the component screens. Null while its bundle is not registered, its routes are not imported or its access rule refuses the request |

### On Thelia: the Flexy theme and its toolkit

The Thelia module (`thelia/cms-module`) gives the showcase two documentation pages, "All sections" and "CMS icons" (slugs `cms-all-sections` and `cms-cms-icons`, group `CMS`), and its three screens that say "See it in the showcase" (the list of the components, a component, the content editor) link to the first. Who lists them and where the links go depend on the Flexy theme:

| Host | Pages | Links of the screens |
|---|---|---|
| Flexy that still has its toolkit (the class `FlexyBundle\Controller\ToolkitController` exists) | Given to the toolkit (`SectionStories`), which hands them to the showcase | The toolkit, where the kernel runs in debug or `THEME_TOOLKIT` opens it: as before |
| Flexy without its toolkit, showcase 0.5 or later (`Example::$library`) | Given by the module to the library `flexy` (`SectionShowcasePages`: same slugs, status ready, "All sections" marked as needing data); `SectionStories` is not registered, the registry of the showcase refuses a slug given twice | The showcase, by its access rule (debug, or a back-office administrator), whatever `THEME_TOOLKIT` says: the general link opens the page `cms-all-sections` with the menu of the showcase, the link of a component opens the bare preview of that page (`/_showcase/flexy/_docs/cms-all-sections/preview#<section>`, in a new tab), since an anchor on the framed page would not scroll |
| Flexy without its toolkit, showcase 0.4 or none | None given by the module (0.4 still reads `SectionStories` from the theme while the theme keeps its deprecated contract) | None, and no error |

One rule decides, at the build of the container (which provider to register) and for the links: `TheliaCMS\Content\Section\FlexyShowcase::givesPagesToShowcase()`. The Symfony adapter is not concerned: `NoToolkitAddresses` and `ShowcaseToolkitAddresses` stand as above.

See [Component showcase](component-showcase.md).

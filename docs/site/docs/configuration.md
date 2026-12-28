# Configuration reference

A Symfony host configures the bundle in two places: the `openstudio_cms:` tree of its configuration, which the bundle class [`OpenStudioCmsBundle`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/OpenStudioCmsBundle.php) reads, and a few settings stored in the `cms_setting` table. Everything below is read from the code of `main`. `php bin/console config:dump-reference openstudio_cms` prints the tree with a comment per key.

Until a key is written under `openstudio_cms:` the bundle is inert: it registers no service and no `openstudio_cms.*` parameter, and does nothing at boot (`openstudio_cms: ~` is no key: Symfony loads the extension of every registered bundle with an empty configuration). As soon as one key is written, `sign_in_route` and `media_directory` are required.

A value that is not valid is refused when the container is built, with the name of its key (`The value "maybe" is not allowed for path "openstudio_cms.site.heading_check_mode"`).

## The keys of `openstudio_cms`

| Key | Type | Default | Effect |
|---|---|---|---|
| `sign_in_route` | string | None: required | The route an anonymous visitor of a screen is sent to, with `_target_path` (the former argument `$signInRoute`) |
| `media_directory` | string (absolute path) | None: required | The directory of the media library, which sets the parameter `openstudio_cms.media_directory` below |
| `page_controller` | string or `null` | `PageController::class` | The controller set on a request whose path is a page address; `null` leaves `_controller` unset for your application to serve the page (the former argument `$pageController`) |
| `page_document_directory` | string (path) | `{media_directory}/page-documents/` | Sets `openstudio_cms.page_document_directory` |
| `font_directory` | string (path) | `{media_directory}/fonts` | Sets `openstudio_cms.font_directory` |
| `site_icon_file` | string (absolute path) | No icon | Sets `openstudio_cms.site_icon_file` |
| `countries` | list of ISO 3166-1 alpha-2 codes | Every country `intl` knows | Sets `openstudio_cms.countries`; an empty list is a value (no country) |
| `admin_form_themes` | non-empty list of template names | `['bootstrap_5_layout.html.twig']` | Sets `openstudio_cms.admin_form_themes` |
| `transfer` | map | See the two keys below | The ceilings of a ZIP read by an import (`openstudio_cms:import`) |
| `transfer.max_bytes` | integer, at least 1 | `1073741824` (1 GB) | Sets `openstudio_cms.transfer_max_bytes` |
| `transfer.max_files` | integer, at least 1 | `5000` | Sets `openstudio_cms.transfer_max_files` |
| `theme` | map | Every key below unset | The front theme of the pages: `directories`, `namespace` and `heading_looks` |
| `theme.directories` | list of strings, or one string | The default theme of the bundle | Sets `openstudio_cms.theme_directories` |
| `theme.namespace` | string, without `@` | `OpenStudioTheme` | Sets `openstudio_cms.theme_namespace` |
| `theme.heading_looks` | bool | `false` | Sets `openstudio_cms.theme_heading_looks` |
| `site` | map | See [`SiteConfiguration`](#siteconfiguration) | The values a Thelia shop keeps in its own configuration (the former [`SiteConfiguration`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Symfony/Settings/SiteConfiguration.php)) |
| `ai` | map | Absent: no generator | `openstudio_cms.ai`, the AI of the generator: see [`openstudio_cms.ai`](#openstudio_cmsai) |

```yaml
openstudio_cms:
    sign_in_route: app_login
    media_directory: '%kernel.project_dir%/var/cms-media'
    theme:
        directories: ['%kernel.project_dir%/templates/site-theme']
    countries: [FR, BE, CH]
```

### Giving a key by an environment variable

The three list keys, `countries`, `admin_form_themes` and `theme.directories`, may be given by an environment variable with the processors of Symfony: `%env(json:NAME)%` for a JSON list, `%env(csv:NAME)%` for a comma separated one.

```yaml
openstudio_cms:
    countries: '%env(json:CMS_COUNTRIES)%'      # CMS_COUNTRIES='["FR","BE"]'
    admin_form_themes: '%env(csv:CMS_FORM_THEMES)%'
    theme:
        directories: '%env(CMS_THEME)%'         # one folder, as a string
```

The value is only known when the application runs, so the tree cannot check it when the container is built: the check moves to the first read of the parameter, which refuses a value that is not valid with the name of the parameter (`The parameter "openstudio_cms.countries" must be a list of strings`, or `could not be read` when the variable is missing or is not JSON). The rules are those of a value written in the file, with one difference: a `theme.directories` list that comes out empty is read as no theme folder (as for a parameter set by hand), where the file refuses `[]`. Held by [`demo/tests/Bundle/ConfigurationEnvTest`](https://github.com/openstudio-fr/cms-bundle/blob/main/demo/tests/Bundle/ConfigurationEnvTest.php).

`ai` is the exception. The AI is wired when the container is built (the platform is a service reference, and the keys decide which services exist), which is before an environment variable is read. So `platform`, `models` and `usages` as a whole, `prompt_retention_days`, `effort` and `reference_file_judge` refuse a `%env()%` with a message naming the key. The name of one model may be a variable: `models.fast: '%env(AI_MODEL_FAST)%'`, `usages.<usage>: '%env(…)%'`.

## Container parameters

The bundle sets these parameters from the keys above, and only the ones a key gave: a reader of a parameter nobody set has the default. Each name is also a constant of [`SymfonyServices`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Symfony/SymfonyServices.php). A host that still calls `SymfonyServices::configure()` by hand sets them itself, before or after the call (see [Upgrading](upgrading.md)).

| Parameter | Constant | Type | Default | Effect |
|---|---|---|---|---|
| `openstudio_cms.media_directory` | `MEDIA_DIRECTORY` | string (absolute path) | None: required | The directory of the media library: the files, under random names, and their variants under `variants/{id}/`. Read by [`DbalMediaLibrary`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Symfony/Media/DbalMediaLibrary.php) and [`VariantStore`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Symfony/Media/VariantStore.php) |
| `openstudio_cms.theme_directories` | `THEME_DIRECTORIES` | list of strings, or one string | The default theme of the bundle, `templates/default-theme` | The folders of the front theme, the theme first, then its parents. See [Front output](front-output.md#theme) |
| `openstudio_cms.theme_namespace` | `THEME_NAMESPACE` | string, without `@` | `OpenStudioTheme` | The Twig namespace under which the `components/` folder of each theme directory is read |
| `openstudio_cms.theme_heading_looks` | `THEME_HEADING_LOOKS` | bool | `false` | Whether the theme ships a look for each heading level, `h1` to `h6` |
| `openstudio_cms.countries` | `COUNTRIES` | list of ISO 3166-1 alpha-2 codes | Every country `intl` knows (empty without the `intl` extension) | The countries a country field of a form offers. A code `intl` cannot name is left out ([`ConfiguredCountries`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Symfony/Form/ConfiguredCountries.php)) |
| `openstudio_cms.page_document_directory` | `PAGE_DOCUMENT_DIRECTORY` | string (path) | `{media_directory}/page-documents/` | The directory of the files attached to pages ([`SiteFiles`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Symfony/Settings/SiteFiles.php)) |
| `openstudio_cms.font_directory` | `FONT_DIRECTORY` | string (path) | `{media_directory}/fonts` | The directory of the font files of the site, served on `/cms/fonts/{file}` |
| `openstudio_cms.site_icon_file` | `SITE_ICON_FILE` | string (absolute path) | No icon | The icon of the site, served on `/site-icon` ([`ConfiguredSiteIconSource`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Symfony/Settings/ConfiguredSiteIconSource.php)) |
| `openstudio_cms.transfer_max_bytes` | [`ArchiveLimits`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/ImportExport/Archive/ArchiveLimits.php)`::MAXIMUM_BYTES` | integer | `1073741824` | The bytes an import reads in a ZIP, all its files together, once uncompressed. Above it, nothing is imported. A Thelia shop sets this parameter in its own configuration |
| `openstudio_cms.transfer_max_files` | `ArchiveLimits::MAXIMUM_FILES` | integer | `5000` | How many files that ZIP may hold |
| `openstudio_cms.admin_form_themes` | `ADMIN_FORM_THEMES` | non-empty list of template names | `['bootstrap_5_layout.html.twig']` | The form themes the screens apply, given to the templates as `cms_admin_form_themes`. Through the configuration, anything else (not a list, an empty list, an element that is not a non-empty string) is refused when the container is built; a host that sets the parameter itself gets an exception naming the parameter at the first render ([`AdminFormThemesExtension`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Symfony/Twig/AdminFormThemesExtension.php)). See [Back office](back-office.md) |

## Signed preview of a draft

The route `cms.page.preview` (`/cms-preview/{id}/{locale}/{expires}/{signature}`) is public and signed. Your application provides two things for it:

1. `framework.secret` set to a value of your own. The signature is derived from it, so rotating the secret revokes every link already shared. A link also expires 72 hours after it was made.
2. A firewall, or an `access_control` rule, that leaves `/cms-preview/` open to anonymous visitors. A host whose firewall closes every path must add it, or the link redirects to the sign-in page.

## Signed preview of a component

The route `cms.component.preview` (`/cms-component-preview/{subject}/{locale}/{expires}/{signature}`) is public and signed, like the page preview, with the same `framework.secret`. A link is valid one hour. Your application provides:

1. `framework.secret` set to a value of your own.
2. A firewall, or an `access_control` rule, that leaves `/cms-component-preview/` open to anonymous visitors: a host whose firewall closes every path must add it, or the frame of a component screen redirects to the sign-in page.
3. The session of the administrator on that path. A GET needs nobody, but a POST (the preview with the props typed in the controls) is refused unless an administrator is signed in, so the firewall that serves the path must read the session (the firewall of the demonstration application is a single `main` firewall with no `access_control`, which does).

## Arguments of `SymfonyServices::configure()`

The bundle calls this method with the tree above. A host that calls it by hand (see [Upgrading](upgrading.md)) gives:

| Argument | Type | Default | Effect |
|---|---|---|---|
| `$signInRoute` | string | Required | The route an anonymous visitor of a screen is sent to, with `_target_path` |
| `$site` | `SiteConfiguration` | `new SiteConfiguration()` | The values below |
| `$pageController` | `?string` | `PageController::class` | The controller set on a request whose path is a page address; `null` leaves `_controller` unset for your application to serve the page |
| `$ai` | `?AiConfiguration` | `null` | `openstudio_cms.ai`, the AI of the generator: see below. With it and `symfony/ai-platform` installed the host has the AI gateway; without, no generator |

## `openstudio_cms.ai`

The `ai` key of the tree, built with `AiConfiguration::fromArray()` (the `$ai` argument of the hand-written call). Absent, the host has no generator. The page [AI on a Symfony host](ai.md) explains each key and gives an example with Anthropic.

| Key | Type | Default | Effect |
|---|---|---|---|
| `platform` | string | None: required | The id of the service that is the `PlatformInterface` of the application |
| `models` | map of `fast`, `standard`, `advanced` to a model name | `[]` | The model of each range of usages; a usage with no model is unavailable |
| `usages` | map of usage id to a model name | `[]` | The model of one usage, before the model of its range |
| `prompt_retention_days` | integer, at least 1 | `30` | The days the prompt of a call stays in the usage log, before `openstudio_cms:maintenance:purge` empties it |
| `effort` | `none` or `anthropic` | `none` | How the effort of a request reaches the platform: `anthropic` sends `output_config.effort`, `none` drops it |
| `reference_file_judge` | `block` or `off` | `block` | Whether a file joined to a brief or to the request of a component is judged before the call: `block` refuses the call when the file reads as instructions or the judge cannot say, `off` judges no file |

## `SiteConfiguration`

The `site` key of the tree: the values a Thelia shop keeps in its own configuration, and six settings of the product that no screen writes. Every key is optional. They are the arguments of [`SiteConfiguration`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Symfony/Settings/SiteConfiguration.php), which a host that calls `SymfonyServices::configure()` by hand builds itself.

| Key | Argument of `SiteConfiguration` | Type | Default | Effect |
|---|---|---|---|---|
| `site.name` | `siteName` | string | `''` | The name of the site: title fallback of a page, `og:site_name`, sender name of the form mails |
| `site.description` | `siteDescription` | string | `''` | The description of the site: fallback of a page with no meta description |
| `site.sender_address` | `senderAddress` | string | `''` | The `From` address of the form mails |
| `site.url` | `siteUrl` | string | `''` | The address of the site, used for absolute addresses (canonical, hreflang, sitemap) when a language has no domain of its own; the request is used when empty |
| `site.sender_rate_limit_active` | `senderRateLimitActive` | bool | `true` | Whether the number of messages a sender may post to a form is limited |
| `site.sender_attempts` | `senderAttempts` | int | `6` | Messages a sender (one form, one IP address) may post in a window |
| `site.sender_minutes` | `senderMinutes` | int | `60` | Length of that window, in minutes; also the wait announced on a 429 |
| `site.cache_ttl` | `cacheTtl` | int | `3600` | Seconds the menus and the sitemap are kept in cache; 0 or less gives 3600 for the sitemap |
| `site.heading_check_mode` | `headingCheckMode` | `block` or `warn` | `warn` | `block` keeps offline a page whose headings are broken; `warn` publishes it with a warning. Read when a page is published, from the page screens or the content editor |
| `site.accessibility_check_mode` | `accessibilityCheckMode` | `block` or `warn` | `warn` | The same for an undescribed image or a link that says nothing |
| `site.footer_menu_hook` | `footerMenuHook` | bool | `false` | Whether the `footer` menu is written in the place `layout.footer.top` |
| `site.item_content_hook` | `itemContentHook` | bool | `true` | Whether the content of a catalogue item is written in `product.content` and `category.bottom`. A Symfony host has no catalogue, so it has no effect there |
| `site.typography` | `siteTypography` | string (JSON) | `''` | The typography of the site, served as `/cms/site-styles.css`. Keys are `h1` to `h6`, `p`, `a`, `button`; each holds `font`, `size`, `weight`, `lineHeight`, `letterSpacing`, `transform`, `color`, `hoverColor`, `underline`, `background` ([`ElementStyle`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Settings/ElementStyle.php)). Empty: no typography |
| `site.languages` | `languages` | list of maps | `[{locale: en_US, code: en, title: English}]` | The languages of the site, in order, the first being the default. See below |

Example of a typography:

```yaml
openstudio_cms:
    site:
        typography: '{"h1":{"size":"2.5rem","weight":"700"}}'
```

From PHP, `json_encode(['h1' => ['size' => '2.5rem', 'weight' => '700']], JSON_THROW_ON_ERROR)` gives the string.

### Languages

Each entry of `site.languages` is a map:

| Key | Type | Default | Meaning |
|---|---|---|---|
| `locale` | string | Required | The locale the content is stored under, `fr_FR` |
| `code` | string | The first two letters of the locale | What a page prints in `lang` and `hreflang` |
| `title` | string | The locale | What a switcher or a screen shows |
| `domain` | `?string` | `null` | The address the site is served on in this language, `https://en.example.com`, when it has a domain of its own |
| `active` | bool | `true` | Whether the site offers the language. One switched off is never listed |
| `visible` | bool | `true` | Whether visitors are shown the language. One offered and not shown is still edited and found, but crawlers are not told of it |

The first language must be given and active: the configuration is refused with the key `openstudio_cms.site.languages` otherwise, and the constructor of `SiteConfiguration` throws `InvalidArgumentException`.

The root `/` answers in the default language, or in the language whose `domain` is the host of the request ([`ConfiguredLanguages::rootServes()`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Symfony/Locale/ConfiguredLanguages.php)). The home page of any other language is served on its own address.

## Settings stored in the database

These settings are read through the `SettingStore` port, from the `cms_setting` table (`name`, `value`), by [`CmsSettings`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Settings/CmsSettings.php). The settings screen that writes them comes with lot 6B2. Until then, write them with the `OpenStudio\CmsBundle\Settings\SettingStore` service (`set(name, value)`) or in the table.

| Name | Value | Default | Effect |
|---|---|---|---|
| `site_mode` | `commerce` or `vitrine` | `vitrine` (showcase) on a Symfony host | Answered by the Twig function `cms_is_showcase()`. On a Symfony host the search page is served in either mode: the route of the core has no condition (only the Thelia adapter adds one, to keep the product search of a shop). The settings screen offers no site mode on a Symfony host ([`NoSiteModeHost`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Symfony/Settings/NoSiteModeHost.php)): it never writes this setting |
| `home_page_id` | page id | None | The page served on `/` |
| `404_page_id` | page id | None | The page served, with status 404, for an address no page answers |
| `maintenance_active` | `1` or `0` | `0` | Closes the site with a 503 |
| `maintenance_allowlist` | IP addresses and CIDR ranges, separated by spaces, commas, semicolons or new lines | Empty | Addresses that still reach a closed site |
| `maintenance_page_id` | page id | None | The page shown on a closed site; a template of the bundle otherwise |
| `trash_retention_days` | integer | `30` (at most 3650; `0` keeps binned pages until deleted by hand) | Days a binned page waits before `openstudio_cms:maintenance:purge` deletes it for good |
| `http_cache_ttl` | seconds | `0` (at most 86400) | Above 0, a page or an API answer with no session and no cookie is `public` with that `s-maxage`. See [Front output](front-output.md#status-codes-and-cache-headers) |

The six names written by `SiteConfiguration` (`cache_ttl`, `heading_check_mode`, `accessibility_check_mode`, `footer_menu_hook`, `item_content_hook`, `site_typography`) are never read from the table, and `SettingStore::set()` refuses them ([`DbalSettingStore`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Symfony/Settings/DbalSettingStore.php)).

The product reads other settings (consent platform, AI, components) that belong to screens not yet served on Symfony. They are not listed here until those screens arrive.

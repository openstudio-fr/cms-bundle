# Configuration reference

A Symfony host configures the bundle in three places: container parameters, the [`SiteConfiguration`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Symfony/Settings/SiteConfiguration.php) given to `SymfonyServices::configure()`, and a few settings stored in the `cms_setting` table. Everything below is read from the code of `main`.

## Container parameters

Each name is also a constant of [`SymfonyServices`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Symfony/SymfonyServices.php). A parameter may be set before or after `SymfonyServices::configure()`.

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
| `openstudio_cms.admin_form_themes` | `ADMIN_FORM_THEMES` | non-empty list of template names | `['bootstrap_5_layout.html.twig']` | The form themes the screens apply, given to the templates as `cms_admin_form_themes`. Anything else (not a list, an empty list, an element that is not a non-empty string) raises an exception naming the parameter at the first render ([`AdminFormThemesExtension`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Symfony/Twig/AdminFormThemesExtension.php)). See [Back office](back-office.md) |

```php
use OpenStudio\CmsBundle\Symfony\SymfonyServices;

$container->parameters()
    ->set(SymfonyServices::MEDIA_DIRECTORY, '%kernel.project_dir%/var/cms-media')
    ->set(SymfonyServices::THEME_DIRECTORIES, ['%kernel.project_dir%/templates/site-theme'])
    ->set(SymfonyServices::COUNTRIES, ['FR', 'BE', 'CH']);
```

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

| Argument | Type | Default | Effect |
|---|---|---|---|
| `$signInRoute` | string | Required | The route an anonymous visitor of a screen is sent to, with `_target_path` |
| `$site` | `SiteConfiguration` | `new SiteConfiguration()` | The values below |
| `$pageController` | `?string` | `PageController::class` | The controller set on a request whose path is a page address; `null` leaves `_controller` unset for your application to serve the page |
| `$ai` | `?AiConfiguration` | `null` | `openstudio_cms.ai`, the AI of the generator: see below. With it and `symfony/ai-platform` installed the host has the AI gateway; without, no generator |

## `openstudio_cms.ai`

Built with `AiConfiguration::fromArray()` and given as the `$ai` argument. The page [AI on a Symfony host](ai.md) explains each key and gives an example with Anthropic.

| Key | Type | Default | Effect |
|---|---|---|---|
| `platform` | string | None: required | The id of the service that is the `PlatformInterface` of the application |
| `models` | map of `fast`, `standard`, `advanced` to a model name | `[]` | The model of each range of usages; a usage with no model is unavailable |
| `usages` | map of usage id to a model name | `[]` | The model of one usage, before the model of its range |
| `prompt_retention_days` | integer, at least 1 | `30` | The days the prompt of a call stays in the usage log, before `openstudio_cms:maintenance:purge` empties it |
| `effort` | `none` or `anthropic` | `none` | How the effort of a request reaches the platform: `anthropic` sends `output_config.effort`, `none` drops it |
| `reference_file_judge` | `block` or `off` | `block` | Whether a file joined to a brief or to the request of a component is judged before the call: `block` refuses the call when the file reads as instructions or the judge cannot say, `off` judges no file |

## `SiteConfiguration`

The values a Thelia shop keeps in its own configuration, and six settings of the product that no screen writes. All constructor arguments are named and optional.

| Argument | Type | Default | Effect |
|---|---|---|---|
| `siteName` | string | `''` | The name of the site: title fallback of a page, `og:site_name`, sender name of the form mails |
| `siteDescription` | string | `''` | The description of the site: fallback of a page with no meta description |
| `senderAddress` | string | `''` | The `From` address of the form mails |
| `siteUrl` | string | `''` | The address of the site, used for absolute addresses (canonical, hreflang, sitemap) when a language has no domain of its own; the request is used when empty |
| `senderRateLimitActive` | bool | `true` | Whether the number of messages a sender may post to a form is limited |
| `senderAttempts` | int | `6` | Messages a sender (one form, one IP address) may post in a window |
| `senderMinutes` | int | `60` | Length of that window, in minutes; also the wait announced on a 429 |
| `cacheTtl` | int | `3600` | Seconds the menus and the sitemap are kept in cache; 0 or less gives 3600 for the sitemap |
| `headingCheckMode` | string | `'warn'` | `block` keeps offline a page whose headings are broken; `warn` publishes it with a warning. Read when a page is published, from the page screens or the content editor |
| `accessibilityCheckMode` | string | `'warn'` | The same for an undescribed image or a link that says nothing |
| `footerMenuHook` | bool | `false` | Whether the `footer` menu is written in the place `layout.footer.top` |
| `itemContentHook` | bool | `true` | Whether the content of a catalogue item is written in `product.content` and `category.bottom`. A Symfony host has no catalogue, so it has no effect there |
| `siteTypography` | string (JSON) | `''` | The typography of the site, served as `/cms/site-styles.css`. Keys are `h1` to `h6`, `p`, `a`, `button`; each holds `font`, `size`, `weight`, `lineHeight`, `letterSpacing`, `transform`, `color`, `hoverColor`, `underline`, `background` ([`ElementStyle`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Settings/ElementStyle.php)). Empty: no typography |
| `languages` | list of arrays | `[['locale' => 'en_US', 'code' => 'en', 'title' => 'English']]` | The languages of the site, in order, the first being the default. See below |

Example of a typography:

```php
siteTypography: json_encode(['h1' => ['size' => '2.5rem', 'weight' => '700']], JSON_THROW_ON_ERROR),
```

### Languages

Each entry of `languages` is an array:

| Key | Type | Default | Meaning |
|---|---|---|---|
| `locale` | string | Required | The locale the content is stored under, `fr_FR` |
| `code` | string | The first two letters of the locale | What a page prints in `lang` and `hreflang` |
| `title` | string | The locale | What a switcher or a screen shows |
| `domain` | `?string` | `null` | The address the site is served on in this language, `https://en.example.com`, when it has a domain of its own |
| `active` | bool | `true` | Whether the site offers the language. One switched off is never listed |
| `visible` | bool | `true` | Whether visitors are shown the language. One offered and not shown is still edited and found, but crawlers are not told of it |

The first language must be given and active: the constructor throws `InvalidArgumentException` otherwise.

The root `/` answers in the default language, or in the language whose `domain` is the host of the request ([`ConfiguredLanguages::rootServes()`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Symfony/Locale/ConfiguredLanguages.php)). The home page of any other language is served on its own address.

## Settings stored in the database

These settings are read through the `SettingStore` port, from the `cms_setting` table (`name`, `value`), by [`CmsSettings`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Settings/CmsSettings.php). The settings screen that writes them comes with lot 6B2. Until then, write them with the `OpenStudio\CmsBundle\Settings\SettingStore` service (`set(name, value)`) or in the table.

| Name | Value | Default | Effect |
|---|---|---|---|
| `site_mode` | `commerce` or `vitrine` | `vitrine` (showcase) on a Symfony host | Answered by the Twig function `cms_is_showcase()`. On a Symfony host the search page is served in either mode: `SymfonyRoutes` clears the route condition that reads it. The settings screen offers no site mode on a Symfony host ([`NoSiteModeHost`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Symfony/Settings/NoSiteModeHost.php)): it never writes this setting |
| `home_page_id` | page id | None | The page served on `/` |
| `404_page_id` | page id | None | The page served, with status 404, for an address no page answers |
| `maintenance_active` | `1` or `0` | `0` | Closes the site with a 503 |
| `maintenance_allowlist` | IP addresses and CIDR ranges, separated by spaces, commas, semicolons or new lines | Empty | Addresses that still reach a closed site |
| `maintenance_page_id` | page id | None | The page shown on a closed site; a template of the bundle otherwise |
| `trash_retention_days` | integer | `30` (at most 3650; `0` keeps binned pages until deleted by hand) | Days a binned page waits before it is purged |
| `http_cache_ttl` | seconds | `0` (at most 86400) | Above 0, a page or an API answer with no session and no cookie is `public` with that `s-maxage`. See [Front output](front-output.md#status-codes-and-cache-headers) |

The six names written by `SiteConfiguration` (`cache_ttl`, `heading_check_mode`, `accessibility_check_mode`, `footer_menu_hook`, `item_content_hook`, `site_typography`) are never read from the table, and `SettingStore::set()` refuses them ([`DbalSettingStore`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Symfony/Settings/DbalSettingStore.php)).

The product reads other settings (consent platform, AI, components) that belong to screens not yet served on Symfony. They are not listed here until those screens arrive.

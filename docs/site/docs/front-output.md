# Front output

On a Symfony host the bundle serves its pages as HTML on their own addresses, with a default theme your application can override, and adds the routes a page needs: stylesheets, fonts, documents, the site icon, the sitemap and the search page.

## How a page is served

Pages have no route. [`PageAddressListener`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Symfony/Address/PageAddressListener.php) listens to `kernel.request` at priority 33, just above the router (32), on main requests that have no `_controller` yet:

- A path that is the address of a page sets the request attributes `_cms_page_id`, `_cms_locale`, `_locale` and `_route` (`openstudio_cms_page`), and `_controller` to the page controller.
- A former address of a page, or an address with a trailing slash, answers 301 to the current one.
- Any other path goes on to the router: your routes, then a 404.

Addresses whose first segment is `admin` or `api` are never page addresses ([`ReservedPaths`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Vitrine/ReservedPaths.php)). The whole segment counts: `/administration` can be a page.

The page controller is [`PageController`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Symfony/Front/PageController.php), which hands the request to the core's [`PageResponder`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Page/PageResponder.php). Pass another controller class as `$pageController` to `SymfonyServices::configure()`, or `null` to leave `_controller` unset and serve the page from `_cms_page_id` and `_cms_locale` yourself; `PageResponder::respond($request, $pageId, $locale)` is a service you can call.

## Theme

The templates are found by [`ThemeLoader`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Symfony/Theme/ThemeLoader.php), a Twig loader of the bundle registered at priority -10, below the native loader of your application (0). It reads, in order:

1. Each folder of `openstudio_cms.theme_directories`, without namespace.
2. The `components/` folder of each of them, under the namespace `openstudio_cms.theme_namespace` (`@OpenStudioTheme` by default).
3. The `templates/` folder of the bundle, under `@OpenStudioCms`. With the bundle registered, TwigBundle gives the same folder the same name (the loader of the bundle adds it too, which a host that registers no bundle relies on), and a template of the same path under `templates/bundles/OpenStudioCmsBundle/` of your application replaces the one of the bundle.
4. The layout of the screens, under `@CmsAdmin` (see [Back-office screens](back-office.md)).

So a template is taken from, first to last:

1. The `templates/` folder of your application, or any Twig path you register.
2. The first theme directory that holds it, then the next ones.
3. The default theme of the bundle, [`templates/default-theme/`](https://github.com/openstudio-fr/cms-bundle/tree/main/templates/default-theme), when `theme_directories` is unset.

You do not need a `twig.paths` entry for the bundle.

### The page template

A page of type `recipe` is drawn by the first template found among ([`PageTemplateResolver`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Page/PageTemplateResolver.php)):

1. `cmspage-recipe.html.twig` of the theme
2. `@OpenStudioCms/front/cmspage-recipe.html.twig`
3. `cmspage.html.twig` of the theme
4. `@OpenStudioCms/front/cmspage.html.twig`

The template receives `cms_page` (the page) and `cms_head` (its head). The template of the bundle, [`templates/front/cmspage.html.twig`](https://github.com/openstudio-fr/cms-bundle/blob/main/templates/front/cmspage.html.twig), extends `base.html.twig`, fills the blocks `title`, `body_class` and `body`, draws the title as the only `h1`, the fields, the documents block and the content, and fires four places with `{page: cms_page}`: `cmspage.top`, `cmspage.content.before`, `cmspage.content.after`, `cmspage.bottom`. A theme that ships its own `cmspage.html.twig` keeps the class `cms-page-content` on the content, which the site typography is scoped to.

### The default layout

[`templates/default-theme/base.html.twig`](https://github.com/openstudio-fr/cms-bundle/blob/main/templates/default-theme/base.html.twig) is the only file of the default theme. It:

- sets `<html lang>` from the head of the page;
- includes the head of the page (below) when `cms_head` is defined, else a `title` block;
- draws a language switcher, `nav.cms-languages`, from `cms_page_alternates()` when the page exists in more than one language;
- offers the blocks `title`, `body_class` and `body`;
- fires the places `layout.head.top`, `layout.head.bottom`, `layout.body.top`, `layout.header.bottom`, `layout.footer.top` and `layout.body.bottom`.

A layout of your own named `base.html.twig`, in your `templates/` or first theme directory, replaces it. Keep the six places if you want what the bundle writes there.

## Places

A place is a named spot of a template, fired with `{{ theme_hook('layout.head.bottom') }}` ([`PlacesExtension`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Symfony/Twig/PlacesExtension.php)). What the bundle writes:

| Place | Written there |
|---|---|
| `layout.head.top` | The consent layer, only when a consent platform is configured |
| `layout.head.bottom` | Scripts placed in the head, then links to `/cms/blocks.css`, `/cms/site-components.css` (when a component has styles) and `/cms/site-styles.css` (when the site changed a colour or a typography) |
| `layout.body.top` | Scripts placed at the start of the body |
| `layout.header.bottom` | The published header zone, in `div.cms-zone--header` |
| `layout.footer.top` | `nav.cms-menu--footer`, when `footerMenuHook` is on and the `footer` menu has entries |
| `layout.body.bottom` | `/cms/embed.js`, then the scripts placed at the end, then the edit button (`a.cms-edit-button`, fixed at the bottom right) for an account that may change pages, on a page the bundle serves; the answer that carries it is `private, no-store`, and the signed preview of a page does not show it |

To write in a place, your application adds a service implementing [`PlaceWriter`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Theme/Place/PlaceWriter.php). The interface carries `#[AutoconfigureTag]`, so an autoconfigured service needs nothing else. The order of the writers of one place is their `#[AsTaggedItem(priority: ...)]`, highest first; the bundle's values are in [`PlaceOrder`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Theme/Place/PlaceOrder.php).

```php
use OpenStudio\CmsBundle\Theme\Place\PlaceWriter;

final class BannerPlaceWriter implements PlaceWriter
{
    public function writes(string $place): bool
    {
        return 'layout.header.bottom' === $place;
    }

    public function write(string $place, array $parameters): string
    {
        return '<p class="banner">Closed on Sunday</p>';
    }
}
```

The demonstration host does the same in [`demo/src/Place/ProbePlaceWriter.php`](https://github.com/openstudio-fr/cms-bundle/blob/main/demo/src/Place/ProbePlaceWriter.php). A writer that throws is logged and skipped, and rethrown in debug.

## What a theme lets the site change

The screen CMS > Site styles offers what your theme declares as CSS variables, and nothing else. Two files are read ([`ThemeSettings`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Settings/Style/ThemeSettings.php)), in the theme first, then in its parents: `assets/styles/variables.css`, then `components/Atoms/Typography/Typography.css`.

| Variable | Offered as |
|---|---|
| `--color-*` | A colour: a hexadecimal code, or `var()` to another one of the list, which it follows until it is set |
| `--font-*`, with a list of fonts | A font |
| `--font-size-h1-d`, `--font-size-h1-m` | The size of a heading, from the tablet up (`d`) and on mobile (`m`) |
| `--line-height-h1-d`, `--line-height-h1-m` | Its line height |
| `--font-weight-h1` | Its weight |
| `--font-size-paragraph-1`, `--line-height-paragraph-1` | A paragraph, by its number |
| `--font-size-indication`, `--font-size-indication-small`, `--font-weight-indication` | The labels |
| `--font-size-button-l`, `--font-size-button-m`, `--font-size-button-s` | The size of the large, medium and small buttons |

A value that is not a plain colour, length, weight or list of fonts once its `var()` are followed is left out. So is the size of a button when the theme has a `components/Molecules/Button/Base.css` that does not read it with `var()`: Flexy declares these three variables in every version, and its buttons read them in 1.5.2 and after 1.6.2. What the site changes is written in a `:root` rule outside any cascade layer, in `/cms/site-styles.css`. Your own stylesheet has to read these variables with `var()`, and to declare them in a layer or before that sheet is linked:

```css
@layer theme {
    :root {
        --color-dark: #ff4822;
        --color-focus: var(--color-dark);
        --font-sans: "Inter", sans-serif;
        --font-size-h1-d: 2.375rem;
    }
}
```

## Twig functions offered to a theme

| Function | Registered in |
|---|---|
| `cms_section`, `cms_catalogue`, `cms_menu`, `cms_page_alternates`, `cms_site_icon`, `cms_is_showcase`, `cms_pages_tagged`, `cms_pages_of_type`, `cms_page_type`, `cms_page_fields`, `cms_page_documents`, `cms_page_documents_block`, `cms_is_home`, `cms_image_attributes` | [`src/Twig/CmsExtension.php`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Twig/CmsExtension.php) |
| `cms_ai_label` | [`src/Twig/AiLabelExtension.php`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Twig/AiLabelExtension.php) |
| `cms_theme_icons`, `cms_library_icons` | [`src/Twig/ThemeIconsExtension.php`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Twig/ThemeIconsExtension.php) |
| `theme_hook` | [`src/Symfony/Twig/PlacesExtension.php`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Symfony/Twig/PlacesExtension.php) |
| `ai_provenance_attributes` | [`src/Symfony/Twig/ProvenanceExtension.php`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Symfony/Twig/ProvenanceExtension.php) |

`cms_item_content` and `cms_item_fields` (the content of a catalogue item, and the fields of its page template) exist on Thelia only. `absolute_url()` and `ux_icon()`, which some Thelia templates call, are not provided by the bundle on Symfony (step 6).

!!! note "To be written"
    The signature and return value of each function, with an example. Source: the methods each `TwigFunction` points to, and the cases of [`demo/tests/Twig/CmsFunctionsTest.php`](https://github.com/openstudio-fr/cms-bundle/blob/main/demo/tests/Twig/CmsFunctionsTest.php).

## The head of a page

The core computes one head per page and language ([`PageHeads`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Page/Head/PageHeads.php)). On Symfony it is printed by [`templates/front/partials/page-head.html.twig`](https://github.com/openstudio-fr/cms-bundle/blob/main/templates/front/partials/page-head.html.twig), which the default layout includes:

- `<title>`: the meta title, else the page title, else `siteName`.
- `meta description`: the meta description, else `siteDescription`; never the summary.
- `meta robots`, only when the page is `noindex` or `nofollow`.
- `link rel="canonical"`: the address of the page in its language, the home page on the root, or the canonical typed in the page.
- `link rel="alternate" hreflang`: one per language the page is advertised in (published, visible, not `noindex`), plus `x-default` for the default language. Languages that share one address count once, for the default language first; when all of them do (the home page of a site with one domain), no `hreflang` and no `x-default` is printed.
- Open Graph and Twitter tags: title, description, image (social image, else the page image), `og:type` `article`, `og:site_name`, `og:locale`, `twitter:card`.
- JSON-LD: `WebPage` and the `BreadcrumbList` of the ancestors.

The same object is served as JSON in the `head` key of the [page API](read-api.md#get-apicmspage).

## Sitemap

`GET /sitemap.xml` ([`SitemapController`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Symfony/Sitemap/SitemapController.php), route `openstudio_cms_sitemap`) lists each page published, visible and indexable in each language, with `lastmod` and `xhtml:link` alternates. Languages of a page that share one address are one entry, with the latest date. It is answered as `application/xml`. The entries are cached for `cacheTtl` seconds per host, or until the next scheduled publication; on Symfony, a page change does not empty that cache yet (see [Status](status.md#front-output)).

## Status codes and cache headers

| Case | Answer |
|---|---|
| A page live in the language of its address | 200 |
| A page not live in that language (draft, unpublished, hidden, binned, outside its publication window) | 404, never another language |
| No page at that address, with `404_page_id` set and published in the visitor's language | 404 with that page and `X-Robots-Tag: noindex`; not on `/admin` and `/api` paths ([`StandInPage`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Page/StandInPage.php)) |
| The home page asked on its own address, where `/` serves its language | 301 to `/`, query dropped |
| A trailing slash (GET and HEAD) | 301 to the address without it, query kept, in one hop |
| A former address after a rename or a move | 301 to the current one |
| Site closed (`maintenance_active`) | 503, `Retry-After: 3600`, `Cache-Control: no-store, private`, a `noindex` meta and no `X-Robots-Tag`. Paths under `/admin`, allow-listed IPs and signed-in administrators pass. On a Symfony host the firewall runs after the listener, so a request that carries a session is decided once the firewall has run: an administrator of the CMS (a user with a read right on at least one section) gets the site as it is, any other request gets the 503. A request without a session is decided at once. For a request with a session that asks an address no route or page answers, the router's 404 comes before the 503. The read API answers the closed site in JSON ([Read API](read-api.md#closed-site)) ([`MaintenanceListener`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Vitrine/MaintenanceListener.php)) |
| A `noindex` page | `X-Robots-Tag: noindex` (with `nofollow` when set); `nofollow` alone sends no header |

Cache headers are written by [`PageCacheListener`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Http/PageCacheListener.php) on `kernel.response`:

- `Cache-Tag` (comma separated) and `Surrogate-Key` (space separated) on every page.
- `public, max-age=0, s-maxage=N` only when `http_cache_ttl` is above 0, the request is a GET or HEAD answered 200, it has no session and the response sets no cookie. `N` is cut at the next scheduled publication change.
- `private, no-store` otherwise, and always for a page that holds a form.

Your reverse proxy purges by tag. The bundle ships no purger: implement `OpenStudio\CmsBundle\Http\CachePurgerInterface` (see [Extending](extending.md)).

## Other routes

Added by `SymfonyRoutes::configure()`:

| Route | Path | Methods | Serves |
|---|---|---|---|
| `cms.block_styles` | `/cms/blocks.css` | GET | The stylesheet of the sections of the bundle |
| `cms.site_component_styles` | `/cms/site-components.css` | GET | The styles of the components of the site |
| `cms.site_styles` | `/cms/site-styles.css` | GET | The colours and the typography of the site |
| `cms.site_font` | `/cms/fonts/{file}` | GET | A `.woff2` file of the font directory |
| `cms.page_document` | `/cms/documents/{id}/{file}` | GET | A document attached to a page |
| `cms.site_icon` | `/site-icon` | GET | The icon of the site |
| `cms.csp_report` | `/cms/csp-report` | POST | Content Security Policy reports |
| `cms.embed_script` | `/cms/embed.js` | GET | The script of the embedded media |
| `cms.search` | `/search` or `/recherche` | GET | The search page, at priority -100: a route of your application on the same path wins |
| `openstudio_cms_sitemap` | `/sitemap.xml` | GET, HEAD | The sitemap |
| `cms.form.submit` | `/cms-form/{code}` | POST | A form posted as HTML: see [Forms](forms.md) |
| `cms.page.preview` | `/cms-preview/{id}/{locale}/{expires}/{signature}` | GET | The draft of a page, for whoever holds the signed link: see below |
| `cms.component.preview` | `/cms-component-preview/{subject}/{locale}/{expires}/{signature}` | GET, POST | A component alone on a page of the theme, for the frame of its screen: see below |

### Signed preview of a draft

`cms.page.preview` shows the draft of one page in one language, as the page will look, to a reader with no account. The link is the whole authorisation: `PreviewLink::urlFor($pageId, $locale)` builds it, with an expiry date 72 hours ahead and a signature (HMAC-SHA256 of the page, the language and the expiry, keyed from `framework.secret`). Nothing is stored. A link that is expired, forged, or for a page or language that has no draft answers 404. `?content=1` draws the sections alone, without the header, footer or title of the page template.

The answer carries `X-Robots-Tag: noindex, nofollow`, `Referrer-Policy: no-referrer` and `Cache-Control: private, no-store, max-age=0`, and the content security policy of the site when it is on. The route is public: a firewall that closes every path must leave `/cms-preview/` open (see [Configuration](configuration.md#signed-preview-of-a-draft)). On a Symfony host the content editor of pages builds it.

### Signed preview of a component

`cms.component.preview` draws one component of the catalogue, or a component the site has just generated (`candidate-{id}`), alone in the page template of the theme, in one language: the frame of the component screens. [`ComponentPreviewLink`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Preview/ComponentPreviewLink.php) builds the address, signed with HMAC-SHA256 from `framework.secret` like the page preview, valid one hour. Nothing is stored. An expired or forged link, or an unknown component, answers 404. A GET draws the sample of the component; `?content=1` leaves out the header, footer and title of the page template.

A POST draws the component with the props typed in the controls of its screen. The signed link is not enough for it: an administrator must be signed in, and the form carries the token of the back office (see [the guard](back-office.md#the-guard)); otherwise the answer is 403. The firewall must therefore see the session on this path. Like the page preview, the answer is `noindex, nofollow`, `Referrer-Policy: no-referrer` and `Cache-Control: private, no-store`, and the route is public: a firewall that closes every path must leave `/cms-component-preview/` open (see [Configuration](configuration.md#signed-preview-of-a-component)).

The media addresses are on [Media library](media-library.md), the API on [Read API](read-api.md), the screens on [Back-office screens](back-office.md).

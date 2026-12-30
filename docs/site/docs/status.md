# Status and roadmap

What a Symfony host gets from `main` today, area by area, and the step that brings what is missing. Steps and lots are the ones of the project plan; a lot name (6B2, 6C) is a planned piece of work, not a release.

!!! info "Keep this page current"
    Every pull request that changes what an integrator sees updates the row it touches here, in the same pull request. One row per behaviour; the "Comes with" column names a step or a lot, never a date.

## Steps

| Step | Content | State |
|---|---|---|
| 0 to 4 | Repository, core boundary, ports, media library, storage | Done |
| 5 | Public output: pages, default theme, head of a page, sitemap, read API, forms | Done |
| 6 | Back-office screens, lot by lot (6A to 6I) | Done |
| 7 | AI: writing a page from a brief on a Symfony host | Done |
| 8 | Split into packages: final package names, translation domain, Twig namespace, bundle class, host guide | Done: the pre-release `1.0.0-alpha.4` is on Packagist; each feature of the annex checked in its host (column `Proof (8E)` of `docs/plans/standalone-bundle-features.md`: 244 seen, 126 in part, 3 by a unit test only, 8 not seen, 32 not in a Symfony host) |
| 9 | `openstudio/cms-bundle` 1.0.0 (stable) on Packagist, then the Thelia module requires it; the pre-releases `1.0.0-alpha.*` and the release candidates `1.0.0-rc.*` come before | Done: the stable `1.0.2` is on Packagist (after `1.0.1`, the release candidate `1.0.0-rc.1`, and `1.0.0`, a GitHub release only), and the Thelia module `thelia/cms-module` `3.0.0`, which requires `^1.0.2`, is the release of TheliaCMS (published from this repository, its fixes for 2.x on the branch `2.x` of TheliaCMS); the Thelia module keeps answering, deprecated until 4.0, to what a TheliaCMS 2.x theme or module names (lot 9A); the module holds what a repository of its own needs and requires `openstudio/cms-bundle` `^1.0`, a script mirrors it over a TheliaCMS checkout (lot 9B) |

## Installing

| Behaviour | Today on `main` | Comes with |
|---|---|---|
| Install with Composer | On Packagist: `composer require openstudio/cms-bundle:^1.0` (stable `1.7.0`; `dev-main` follows the branch). The root `composer.json` is the manifest of the bundle (`openstudio/cms-bundle`); the Thelia module has its own, in `thelia-module/` (`thelia/cms-module`, which requires `thelia/core` and the bundle). To work on the bundle, a Symfony host requires the checkout as a `path` repository, as `demo/composer.json` does | Step 9 (stable 1.0.0) |
| Bundle class | `OpenStudio\CmsBundle\OpenStudioCmsBundle`: registered in `bundles.php`, configured under `openstudio_cms:`, routes imported by the type `openstudio_cms`. `CoreServices::configure()`, `SymfonyServices::configure()` and `SymfonyRoutes::configure()` stay public and work as before until the pre-release. A process with no request and no command (a Messenger worker) has the media library from the boot of the kernel | |
| Doctrine migrations | None shipped. The host generates them with `doctrine:migrations:diff` from the schema listeners of the bundle (37 tables) | Step 8 |
| Translations of the bundle | Served: the domain is `openstudio_cms`, the catalogues are `translations/openstudio_cms.{en_US,fr_FR,de_DE}.php` of the bundle, read by Symfony from the bundle with nothing to configure (override them from `translations/` of the application). `de_DE` holds the three texts of the video facade | |
| Final names | The Twig namespace of the bundle templates is `OpenStudioCms` and the translation domain is `openstudio_cms`. Every service tag starts with `openstudio_cms.` (renamed in lot 9R). On a Thelia shop the old names of TheliaCMS 2.x (`TheliaCMSModule`, `theliacms`, the old tags and five classes) still work, deprecated until 4.0 | Step 9 |

## Front output

| Behaviour | Today on `main` | Comes with |
|---|---|---|
| A page served on its address, in its language, with its head, status codes and cache headers | Yes | |
| Default theme and page template, overridable by the host | Yes | |
| `/sitemap.xml` | Yes | |
| Search page on `/search` and `/recherche` | Yes | |
| Sitemap cache emptied when a page changes | When a tag changes and when a page screen publishes, takes offline, moves, hides, bins or restores a page. A page written from code outside the writer, or a scheduled publication, still waits for `cacheTtl` seconds or the next scheduled publication | 6D to 6F (the other screens that write pages) |
| A page holding a form | Answered `private, no-store`: never shared by a cache. What a host with a CDN or a proxy must know is in [Forms](forms.md#posting-as-html) | |
| `absolute_url()` and `ux_icon()` in a theme page template | Not offered by the default theme | Step 6 |
| Signed preview of the draft of a page | Served (`/cms-preview/…`), public and signed; the content editor of a page builds the link | |
| Signed preview of a component (`/cms-component-preview/…`) | Served, public and signed; a POST with typed props needs a signed-in administrator | |
| Signed preview of an item | Not on Symfony: an item belongs to the catalogue of a shop, and the item editor is Thelia only | |
| The edit button on a page | Served in `layout.body.bottom` for an account that may change pages (`Update` on `admin.cms.page`): on a served page, on the home page and on the page shown at an unknown address. It opens the content screen of the page in the language served (`edit_locale`). The answer that carries it is `private, no-store`; the signed preview of a page does not show it. No catalogue item has a button on Symfony | |
| The configured 404 page and the home page in a list of pages (`Partial:cms-page-list`) | Listed like any other page | To decide |

## Read API

| Behaviour | Today on `main` | Comes with |
|---|---|---|
| `GET /api/cms/page`, `GET /api/cms/menus/{code}`, `POST /api/cms/forms/{code}` | Yes | |
| Closed site (maintenance) | Answered 503 in JSON (`{"status":503}`, `Retry-After`); a signed-in administrator of the CMS sees the site | |
| CORS, authentication, rate limit of the read routes | None in the bundle: the host adds them | Not planned |

## Forms

| Behaviour | Today on `main` | Comes with |
|---|---|---|
| Submission by HTML post and by JSON | Yes | |
| Mails to the recipients and copy to the visitor | Yes with `symfony/mailer` and a transport; without it the mails are skipped and logged | |
| `FormSubmitted` event after an answer is kept | Yes | |
| Answers screen, export | Yes | |

## Back-office screens

| Screen | Today on `main` | Comes with |
|---|---|---|
| Tags | Served | |
| Forms, answers | Served | |
| Page source of the pickers (`admin.cms.partials.sources.pages`) | Served: the page pickers of the settings and forms screens work | |
| Menu, form and icon sources of the pickers, and the render of a block (`admin.cms.partials.sources.{menus,forms,icons}`, `admin.cms.partials.render`) | Served. The folder, product, category and content sources are a shop's: not on Symfony | |
| Skills | Served: the nine skills of the bundle, `catalogue` and `page-structure` without any word of a shop (the Thelia adapter ships its own text for these two) | |
| Documentation | Served | |
| Scripts and consent | Closed: 404 for everybody, on every host | Not planned |
| Settings | Served: 404 page, maintenance, bin retention, shared cache lifetime, content security policy. No site mode (a shop setting). The AI block is drawn when the AI is configured (`openstudio_cms.ai`) | |
| Pages: list and filters, tree, settings, publish, duplicate, move, home page, bin, bulk actions, documents, pages behind a number | Served. The page list and the settings link to the content editor; the image picker and the upload of the page form are offered; the native contents banner and the items of the shop are Thelia only | |
| Page types (page templates) | Served. The model page opens on the content editor | |
| Purge of the binned pages | Served by `openstudio_cms:maintenance:purge` (and `thelia_cms:pages:purge-trash`, with `--dry-run` on both): a page left in the bin longer than `trash_retention_days` is deleted for good, with its addresses, its steps of undo and its documents, whose files go once the deletion is committed. Nothing deletes a binned page unless you schedule the command | |
| Writing a draft or publishing a page from code | The editing layer is in the core: `ContentWriter`, `ContentSteps`, `KindContents` and `PageContentTargets` work on a Symfony host, and a page published or taken offline is announced by the events `PagePublished` and `PageTakenOffline`. There is no catalogue item on Symfony: `ItemContentRows` is answered empty. The reads of the page screens (the list and its filters, the lists of pages behind a number, the reports on pages online) are services of the core too. The page writer (`CmsPageWriter`) is a service of a Symfony host too, internal until 1.0 (it creates, saves, publishes, takes offline, bins and restores a page on the DBAL ports); the page screens call it | |
| Media library and icons | Served: list, upload of images, videos and SVG files (with their preparation screen), descriptions per language, icon names, bulk actions, deletion, picker. The video conversion is queued by Messenger when the application has it, else runs after the response; ffmpeg required, see the media page | |
| Menus | Served: list, creation, a title per language, entries (page, web address, heading) nested three levels deep, moved, hidden, deleted, a language with a menu of its own. A host with no shop offers three kinds of entry (the shop kinds need their picker source) | |
| Content editor of a page | Served: sections added, changed, moved, duplicated, removed and restored, undo and redo, translation of the draft, publication, the fields of the template of the page, the thread of the page (ADR 23) beside the sections and the previous drafts. The forms that ask a generator are drawn where the application gives the AI, with their routes, and the thread says why where its models cannot write a page; the pickers of products, categories and folders are offered only where their source route exists, so a Symfony host has none; the editor of a shop item is Thelia only | |
| Components (the component screens and the add-to-page form) | Served: list, availability to the generator, one component drawn with the controls of its props, components made on the site (open, keep, promote, sample, copy, delete), add to a page. Asking the generator for a component is served where the application gives the AI | |
| Header zone (its entry and its content screen) | Served: the entry makes the zone on a POST (never on a GET) and opens its content screen, which says where it is drawn and in which languages it is online; the zone is a hidden page, outside the list of the pages | |
| Components showcase | The sections of the catalogue are a library of the showcase (`openstudio/ux-showcase-bundle` `^0.4 || ^0.5`, a suggestion), each drawn in the theme by its signed preview; the screens of the CMS link to it. No form to try other values and no table of props for the library; see [Component showcase](component-showcase.md) | |
| Phoenix back-office bridge | Not available | 6H |
| Every screen checked in a browser, with and without the bridge | Not done | 6I |
| Hooks for a host's own layout | Served: the form themes of the screens are the parameter `openstudio_cms.admin_form_themes`, and each entry of `cms_admin_navigation()` carries its `route` | |

## AI

| Behaviour | Today on `main` | Comes with |
|---|---|---|
| Writing a page from a brief, translating, generation screens | Served where the application gives the AI: the brief, the revision, a section, the translation and the prototype of a component on the content editor, a component of the site, a text written from a brief beside the summary and description of a page (nine routes). Without the AI none is served and no screen draws them. The editor of an item of the shop and its generator stay on Thelia | |
| The AI gateway of the core (`Gateway`, `CallCosts`, the catalogue of the five usages) | Present in the core and answered by the Thelia adapter; on a Symfony host without the AI, `NoGateway` refuses every call as a usage turned off | |
| The generators and their plumbing (the generators of pages, components and texts, the ledger writes, the failures of a call, the tools that read the site, the purge of the prompts of the ledger, the runner of the screens) | In the core. On a Symfony host they are wired, refused without the AI, and called by the generation screens with it. The tools of a shop (`search_products`, `search_categories`) stay on Thelia. The prompts of the ledger follow `cms_ai_usage_log` | |
| The AI gateway on `symfony/ai-platform` | Available when the application installs the package and gives `openstudio_cms.ai`: the platform it names, a model for each range, one line of `cms_ai_usage_log` for each call, the prompts kept 30 days by default then emptied by the purge, no cost (tokens only), untrusted texts sent apart. A file joined to a brief or to a component is judged before the call, by the same judge as on Thelia, and the call refused when the file instructs or the judge gives no verdict; `reference_file_judge: off` turns the judge off. The generation screens call it. See [AI on a Symfony host](ai.md) | |
| The generator on the availability port and the settings card | With the AI configured, a usage is available when it or its range has a model, and the settings screen draws the card of the generator; without the configuration, as before: no generator, no card | |
| Cost of a generation | Shown where the host knows it (`CallCosts::known()`: Thelia). A Symfony host keeps tokens and no price: the end message, the thread of the content editor, the candidate of a component and the text written from a brief say no cost, never "0.000 USD" | |
| The help pages of the back office | They name the AI of the host (where it is set up, what stands between the module and the provider): on Symfony `openstudio_cms.ai` and the platform of the application, on Thelia the AI settings and the AI layer of Thelia (`cms_ai_documentation()`) | |
| The demonstration application and the AI | `DEMO_AI=demo` (answers a page from a brief, a section, a text, a component, with no key), `DEMO_AI=anthropic` (the bridge of Anthropic, key in `ANTHROPIC_API_KEY`), `DEMO_AI=mock` (the simulated platform of the tests). A page written from a brief in a browser on the demonstration is the exit criterion of step 7 | |

## Commands and moving content

| Behaviour | Today on `main` | Comes with |
|---|---|---|
| Purges (`openstudio_cms:maintenance:purge`, `thelia_cms:forms:purge`, `thelia_cms:pages:purge-trash`) | Served: answers to forms, pages past their time in the bin, prompts of the AI ledger, throttle rows | |
| Colours and typography of the site (CMS > Site styles, `/admin/cms/styles`) | Served: the colours, the fonts and the sizes of the texts the theme declares, tried on a real page of the site, then published at once, with the version before in one click. Fonts of the site are `.woff2` files. A right of its own. The default theme of the bundle declares no variable, so the screen says it has nothing to offer there: see [What a theme lets the site change](front-output.md#what-a-theme-lets-the-site-change). Not offered: the sizes of the buttons, spacing, rounded corners | |
| Export and import of a site (`openstudio_cms:export`, `openstudio_cms:import`; on Thelia `thelia_cms:export` and `thelia_cms:import` answer too) | Served: one file with the pages, their contents in every language, the page types, the components made in the back office, the menus, the forms, the styles of the site and the settings. A ZIP brings the images, the videos, the fonts of the site and the documents attached to the pages (PHP extension `zip`); a JSON file names the images and holds none. `--dry-run` says what an import would do and changes nothing. The screen `/admin/cms/transfer` does the same from the back office, the check always first, behind a right of its own, with its report in French or in English. A file exported from a Thelia shop comes in on a Symfony host: the contents of shop items are left out and named, and so are the sections made of a component the theme of the host does not have | |
| Pages and menus created at the first activation (home page, legal pages, `main` and `footer` menus) | Thelia only: a Symfony host starts with no page and no menu | After 1.0.0, in a 1.x version |
| Publishing and rendering from the command line (`thelia_cms:publish`, `thelia_cms:render`, `thelia_cms:render-published`) | Thelia only | After 1.0.0, in a 1.x version |
| Other commands (`thelia_cms:generate`, `thelia_cms:translations:follow`, `thelia_cms:components:site-heading`, `thelia_cms:component-bench:run` and `:check`) | Thelia only; `thelia_cms:compare-runs` and `thelia_cms:component-bench:media` are served | After 1.0.0, in a 1.x version |

## Database

| Behaviour | Today on `main` | Comes with |
|---|---|---|
| MySQL and MariaDB | Supported. The storage uses `INSERT ... ON DUPLICATE KEY UPDATE` and `SELECT ... FOR UPDATE` | |
| PostgreSQL, SQLite | Not supported | Not planned |

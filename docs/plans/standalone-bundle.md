# Plan: OpenStudioCMS, TheliaCMS as a Symfony bundle that plugs into Phoenix

Status: accepted 2026-11-16, with the decisions of the same day (see "Decided"). Read on TheliaCMS `main` at `d6c936f` (2.32.0), on the Thelia core at `cbf6c051e`,
and on `openstudio/phoenix-twig` 2.3.2 as installed in a project. Steps 0 to 2 done on 2026-11-20 in
`openstudio-fr/cms-bundle` (pull requests 1 to 8); step 3 next.
Decision records: `docs/adr/bundle/0001-one-product-a-core-and-an-adapter-per-host.md`, `docs/adr/bundle/0002-the-toolkit-of-components-is-a-package-of-its-own.md`.

## In short

TheliaCMS becomes one product, OpenStudioCMS: a core, a Thelia adapter (the module of today) and a Symfony
adapter on Doctrine, with a bridge for the Phoenix back-office. The work happens in a new repository,
`openstudio-fr/cms-bundle`. Meanwhile TheliaCMS takes fixes only, and changes once, at the end. The largest part
is taking Propel out of 150 files. Nine ports are described by 209 behaviours, 41 of them with no test today.
Nothing is estimated here.

## Frozen

- One product. The Thelia module keeps its name, its module code, its tables and `theliacms.yaml`.
- Name: OpenStudioCMS, package `openstudio/cms-bundle`, namespace `OpenStudio\CmsBundle\`, repository
  `openstudio-fr/cms-bundle`, LGPL-3.0-or-later.
- Generic first: the bundle and a demonstration host. No project migration in this plan.
- The TheliaCMS repository is not changed by this work before it is finished. Until then it takes fixes only;
  a new feature is built in the new repository and reaches Thelia sites at the cutover.
- TheliaLibrary stays a Thelia module and is not changed. The Symfony adapter gets a media library written in
  the bundle; no code of TheliaLibrary is copied (it is under GPL-3.0-or-later, the bundle under LGPL).

## Decided

Taken on 2026-11-16. Where a "To settle" list of a contract below names one of these points, the decision
stands.

| Point | Decision |
|---|---|
| Databases of the Symfony adapter | MySQL and MariaDB only |
| Tables in a Symfony host | 27 of the 29 of `TheliaMain.sql` (counted on 2026-11-26; the plan said 20 of 22 when it was written), and 8 tables proper to the Symfony adapter: 35 in all (list in "The migrations of a Symfony host", step 4). `cms_item_content` and `cms_item_revision` hold the content of catalogue items (products, categories, contents, folders, dealers) and stay with the Thelia adapter. The schema comparison in CI leaves these two out |
| AI in a Symfony host, first version | The gateway on `symfony/ai-platform` and a usage log of the bundle. No budget, rate limit or jurisdiction check |
| Read API | Plain JSON controllers of the bundle. No API Platform |
| Rights in a Symfony host | Attributes checked by Symfony Security, and a voter of the bundle that maps them to default roles. A host may replace the voter |
| Author of a change | The columns stay integers. The Symfony adapter keeps a table that gives each user an integer |
| Alternates per language and sitemap | One rule: a language where the page is `noindex` or not visible is left out of both. Fixed in TheliaCMS 2.x first |
| One generation per page | The refusal of a second run is made certain by a fix in TheliaCMS 2.x first. The contract describes the guaranteed refusal |
| Four-byte characters | The Symfony adapter stores them as they are. Only the Thelia adapter writes `&#N;`, and the core never sees that form |
| A language in the core | A locale code everywhere. The Thelia adapter maps it to its integer ids and keeps its addresses |
| Name of the theme | The adapter says under which name the components of the theme are read. No theme name in the core |
| Allowed elements of an SVG | The list is written in the contract tests |
| Six settings no screen writes | Set in the configuration of the bundle, with the defaults of today |
| Phoenix bridge | A package of its own, on the private registry of `phoenix-twig` |
| `openstudio/page-builder-bundle` | Deprecated when OpenStudioCMS 1.0 ships |
| Toolkit of components | Changed on 2026-11-26 (`docs/adr/bundle/0002-the-toolkit-of-components-is-a-package-of-its-own.md`): a package of its own holds the generic part (stories, props, previews at each width, code, the screen), used by the bundle, a Phoenix back-office and the toolkits built from Figma; the bundle plugs its catalogue into it as a provider and runs without it. Settled on 2026-11-26: `openstudio/ux-showcase-bundle`, LGPL-3.0-or-later, on Packagist; compatible with Symfony UX 2.36 (its own reader of the `##` comments of props); live editing of props in its first version, the bundle plugging in the fields of its page of a component. Nothing is copied from Flexy, which is under GPL-3.0-or-later and keeps its own. Was: written in the bundle, on top of the catalogue, shipped with the screens |
| Lists of the media library | Taken on 2026-11-20. Part of the media port at step 3: narrowing a set of records (kind, decorative, text, undescribed in a language) and one page of them in an order. Which images belong to the CMS, and the icons left out of the undescribed ones, stay in the core |
| Animated GIF | Taken on 2026-11-20. Accepted, and a variant of it is a valid image; whether the animation is kept is left out of the contract |
| Allowed variants of a host (`thelia_library.allowed_variants`) | Taken on 2026-11-20. Not part of the port: a policy of the host. The contract tests run with none; the Symfony adapter has none in its first version |
| Title of an image created without one | Taken on 2026-11-20. The name the file was submitted under, in the language of the creation |
| Tables of the storage in a Symfony host | Taken on 2026-11-22. DBAL, declared by schema listeners as at steps 2 and 3; no entity of the ORM |
| Objects of the domain that replace the Propel models | Taken on 2026-11-22. Immutable (`final readonly`), read and written by named gestures of a repository (`publish()`, `moveToBin()`, …); no object saved after being changed |
| Dates of the storage | Taken on 2026-11-22. `DateTimeImmutable` in the ports; each adapter writes and compares them in the time zone of PHP in the host, read from the clock of the core; no `NOW()` of the database; the time zone of the session is left to the host |
| Doctrine migrations of a Symfony host | Taken on 2026-11-22. Generated by the host (`doctrine:migrations:diff`) from the schema listeners; the bundle ships no migration before step 8 |
| Cleaning of an SVG in a Symfony host | Taken on 2026-11-20. The bundle writes its own cleaning, under LGPL-3.0-or-later, from the cases of `SvgCleanerContract` alone (allowed lists included). No GPL package: neither `enshrined/svg-sanitize` (GPL-2.0-or-later) nor TheliaLibrary, whose code is read by no one who writes it |

## Assumed, to confirm

1. A Thelia module can load the services of the core from `vendor/` without registering a bundle. The kernel
   of Thelia reads the bundles from `config/bundles.php` of the project only
   (`core/lib/Thelia/Core/TheliaKernel.php:165-181`): a module has no way to add one. Step 1 proves it.
   **Proved at step 1** (2026-11-20): `TheliaCMS::configureServices()` calls `CoreServices::configure()`; the
   container of a Thelia host holds the services of the core with nothing added to `config/bundles.php`. The
   core is loaded from `src/` of the module until step 8, through a PSR-4 entry the host adds (CI step
   "Map the core of the module in the autoload of Thelia").
2. The pages of TheliaCMS render outside a Flexy theme with the three stylesheets the module serves
   (`/cms/blocks.css`, `/cms/site-components.css`, `/cms/site-styles.css`). Step 5 proves it. The code reads
   that way: seven sections are drawn by the module and `blocks.css` is written for any theme. No test renders
   a page on a theme without components yet.
   **Proved at step 5** (2026-11-27, lot 5H), twice: on Thelia by `Tests/Integration/Front/PageOutsideFlexyTest`
   (a page holding the seven sections through the whole kernel, on a bare Twig theme that is not Flexy and has no
   Flexy on its path, the three stylesheets answering 200 `text/css`); on the demonstration host, which has no
   Thelia, Flexy nor SEOne, by a real browser at 1440 px on a server (`php -S`, `demo/public/index.php`): the page
   with its seven sections, the three stylesheets applied. See "Closing of step 5 (lot 5H)".
3. Enough files can move to the core at step 1. 412 files import no class of a host, but a file may reach one
   through another file of the module. Measured on 2026-11-16, at `964e8bf` (two commits after `d6c936f`, no PHP file changed), by reading the imports (`use`
   lines, fully qualified names, and the classes of the same namespace named in the file): 232 files reach no
   class of a host, even through another file (21 167 lines); 306 name one, and 177 reach one through another
   file. The count is on 715 files: four tooling scripts are left out. Step 1 confirms it by static analysis.
   **Confirmed at step 1** (2026-11-20, TheliaCMS 2.39.0, 766 files): 243 classes moved to `src/`
   (`OpenStudio\CmsBundle\`), plus the three translation files of `I18n/` that stay with the module. The
   reading of the imports missed two kinds of binding, both found after the move and counted since: a class of
   the same namespace named only in a PHPDoc type (`MediaGrid`, `LinkedPages`, `PageResults`, caught by
   PHPStan), and a global constant of Thelia (`THELIA_LOCAL_DIR` in `SiteFonts`, `PageDocumentStorage`, caught
   by the demonstration host). The rule `CoreNamesNoHostClassRule` refuses both under the core.

## Findings verified

### What binds the module to Thelia (PHP files, tests left out)

| Binding | Measure | Where |
|---|---|---|
| None | 412 files of 719 | most of `Content` (77 of 91), `Media` (60 of 82), `Page` (61 of 106), `Preview`, `I18n` |
| Propel | 208 files: `Model/` (58) and 150 others; 351 `Query::create()` in 96 files, 65 of which are not named `…Repository` or `…Writer` (services, listeners, commands); 165 `save()` or `delete()` in 57 files | everywhere |
| Schema | 22 tables, 7 with translations, 29 update files | `Config/schema.xml`, `Config/update/` |
| Access rights | `AccessManager` in 33 files, `SecurityContext` in 22; two seams | `Security/CmsAdminGuard.php`, `Http/Admin/AdminControllerSupport.php` |
| Languages | `Thelia\Model\Lang` in 42 files | everywhere |
| Settings | module configuration read or written in 28 files | `Settings/CmsSettings.php` first |
| Addresses | `RewritingUrl`, `Tools\URL` in 14 files | `Page/CmsUrlService.php` first |
| Hooks and templates of the host | 14 files with a hook, 13 with the template system | `Hook/`, `Front/`, `*ThemeHook.php` |
| Media | TheliaLibrary in 27 files | `Media/`, `Content/ImageSource.php` |
| AI | the layer of the core in 29 files, 21 of them in `Generation` | `Generation/`, `Twig/` |
| Catalogue of the shop | products, categories, folders, contents in 12 files | `Catalogue/`, `Menu/` |
| Screens | 89 templates, 31 of which extend `@BackOfficeDefaultTwig/base.html.twig`; 18 scripts and stylesheets in `assets/` (the 19 first written here was not found again; 25 on main on 2026-11-26) | `templates/backOffice/default-twig/` |
| Tests | 1 221 unit tests, 1 636 integration tests on the `IntegrationTestCase` of the core | `Tests/` |

Already plain Symfony: the 35 controllers (`final readonly`, Twig, form factory, URL generator injected), the 22
form types, the 16 commands. `Content` names no class of `Generation` (ADR 12, checked by a PHPStan rule).

TheliaLibrary, read on its `main` at `f3cc33a` (2.7.1): 67 PHP files and 6 927 lines, 46 files bound to Thelia or
Propel, four tables (`library_image`, `library_item_image`, `library_tag`, `library_image_tag`). Flexy and other
modules require it on their own. Its image variants go through `liip/imagine-bundle` and its SVG cleaning
through `enshrined/svg-sanitize`, two packages a Symfony host can install. 21 files (1 675 lines) are free of any
host: the SVG cleaning, the variant policy, the file naming.

The toolkit of Flexy, read at `7f17e43`: a showcase of components served in debug only, 98 files and about
5 500 lines, 82 of them stories written by hand for the components of Flexy, under GPL-3.0-or-later. A story is
a static template: it declares no component and no prop. TheliaCMS gives it two stories and a link, and works
without it. TheliaCMS already reads the props of a component and serves the signed preview of one component,
which the toolkit does not.

### What a Phoenix back-office gives

- `phoenix-twig` requires `doctrine/orm ^3.5.7`, Symfony `7.4.*`, PHP 8.2 or later, Bootstrap `^5.3.8`. The
  screens of TheliaCMS use Bootstrap classes too (222 `btn btn-`, 163 `bi` icons).
- A screen extends `@PhoenixTwig/base.html.twig` (blocks `content`, `stylesheets`, `javascripts`, `toaster`).
- The side navigation takes items from an event (`SideNavItemsEvent`); toasts go through `ToastService`.
- The CRUD classes (`AbstractCrudController`, `#[AsCrudController]`) and the permission model are not in the
  bundle: each project carries its own. The bridge cannot rely on them.
- `openstudio/ux-datatables` takes any data provider (`DataProviderInterface`), not Doctrine only.
- `phoenix-twig` comes from a private registry, not from Packagist.

### What the name touches

| Item | Measure | At the rename |
|---|---|---|
| Tables, Twig functions, routes | `cms_*`, `cms_*`, `cms.*` and `admin.cms.*` | unchanged |
| Namespace `TheliaCMS\` | 712 files, 431 test files | `OpenStudio\CmsBundle\` for the core |
| Twig namespace `@TheliaCMSModule` | 104 uses in 60 files | renamed for the core, kept by the Thelia adapter |
| Translation domain `theliacms` | 1 157 uses in 55 templates, 210 in 87 PHP files | the core takes its own at step 8; the Thelia adapter keeps `theliacms` |
| `theliacms.yaml` of a theme | named in 22 files | kept: installed themes ship it |

## Target

```mermaid
flowchart TB
    subgraph bundle["openstudio/cms-bundle"]
        core["Core: pages, sections, catalogue, menus, forms, media, generation"]
        ports["Ports: storage, languages, access, settings, addresses, media library, AI, theme, head of a page"]
        symfony["Symfony bundle and Doctrine adapter"]
        core --> ports
        symfony --> ports
    end
    thelia["thelia/cms-module: Thelia adapter<br/>Propel, hooks, Flexy, TheliaLibrary, AI layer of the core, shop catalogue"]
    phoenix["Phoenix bridge (own package)<br/>layout, side navigation, toasts, form theme"]
    thelia --> ports
    phoenix --> symfony
```

One core, asked by two adapters; the Phoenix bridge sits on the Symfony adapter.

A port is a PHP interface of the core. A contract test is a PHPUnit test case written once against that
interface and run with each adapter.

| Port | Replaces | Thelia adapter | Symfony adapter |
|---|---|---|---|
| Access | `AccessManager`, `SecurityContext` | resources and profiles of Thelia | attributes checked by Symfony Security, with a voter of the bundle that maps them to default roles |
| Languages | `Lang`, `LangQuery`, `LangService` | languages of the shop, mapped from locale codes to its ids | locales of the configuration |
| Settings | module configuration | `module_config` | a table of the bundle; six values from its configuration |
| Addresses | `RewritingUrl`, `Tools\URL` | rewriting of Thelia | a route of the bundle on the stored address |
| Storage | Propel queries and models | Propel, same schema | Doctrine, same table and column names for 27 of the 29 tables of `TheliaMain.sql`, on MySQL or MariaDB; authors through a table that gives each user an integer |
| Media library | TheliaLibrary | TheliaLibrary, unchanged | a media library of the bundle (images table, files on disk, variants, tags, SVG cleaning); a host may bring its own storage (CDN) |
| AI | `Thelia\Domain\Ai`, usage log of the core | gateway and log of the core | `symfony/ai-platform` and a usage log of the bundle; a host that configures none has no generation screens |
| Theme | hooks, Flexy components, template resolver | Flexy, read as `@Flexy` | a default theme of the bundle, under the name its adapter gives; a host may bring its components |
| Head of a page | blocks of the Flexy layout, events of SEOne, sitemap hook of the theme | Flexy and SEOne, as today | printed by the default theme, served by the JSON controllers; a sitemap of the bundle |

## While the work lasts

TheliaCMS shipped 42 releases in the 30 days before this plan. During the work it takes fixes only, which keeps
what has to be merged small.

1. The new repository starts from the full history of TheliaCMS, which stays a remote.
2. Each release of TheliaCMS is merged within the week. The suite runs after each merge.
3. Two fixes go to TheliaCMS first, so that the cutover changes nothing for a site: the one rule for alternates
   and sitemap, and the certain refusal of a second generation on a page.
4. The core has its own directory and namespace from step 1. A file moves there when it reaches no class of a
   host, and stays under `TheliaCMS\` otherwise. A PHPStan rule refuses a host class named under the core.
5. `Config/schema.xml`, `Config/TheliaMain.sql` and `Config/update/` stay identical to TheliaCMS; the CI
   compares them.
6. A new feature is written on the core, in the new repository.

## Steps

Each step ends on a criterion a reviewer can check.

**0. Repository and safety net.** Repository created from the history, CI of TheliaCMS running unchanged in a
Thelia host, a job that merges and reports the gap with TheliaCMS.
Exit: the 1 221 unit tests and the 1 636 integration tests of `d6c936f` green on the cores the CI of TheliaCMS
covers (Thelia `main` and 3.3.0); a first release of TheliaCMS merged.

**1. Boundary and name.** The core gets its directory and its namespace, `OpenStudio\CmsBundle\`. The files
that reach no class of a host move there in one scripted commit; the others stay under `TheliaCMS\`, which is
the Thelia adapter from then on. A PHPStan rule refuses a host class named under the core. A demonstration host
(Symfony 7.4, Doctrine, no Thelia) boots the core. Proof of assumptions 1 and 3.
Exit: the suite is green after the move; the demonstration host boots in CI; the rule fails on a planted
violation.

**2. Ports without storage.** Access, languages, settings, addresses, host events. The two seams of the access
rights make it the place to start. The host events are not a port: they are listed under "Host events".
Exit: no file of the core names `AccessManager`, `SecurityContext`, `Lang`, `ConfigQuery`, `RewritingUrl`; the
behaviours listed under "Contract of the access port" pass the same tests on both adapters.
Done on 2026-11-20 (pull requests 3 to 8). No file of the core names those classes, nor `TheliaEvents`. Six
contract traits (access, settings store, values of the host, languages, addresses, absolute addresses) run on
the Thelia adapter, on the demonstration host and on a double in memory, each case seen red under a sabotage of
each adapter; the purges run from one core interface on both hosts. Left in the Thelia adapter, by design and
listed under each contract: `AccessManager` in 2 files and `SecurityContext` in 2 (from 33 and 22), `Lang` in 26
(42), the configuration of the module in 11 (28), the rewriting of Thelia in 12 (14, the two adapters of the
port included). Suites at the end of the step: 2 439 unit tests, 1 969 integration tests, 130 tests of the
demonstration host; twelve files moved to the core once the ports freed them (eleven with the settings,
`Locale/ShopLanguages` with the languages), the others still read a Propel model (step 4).

**3. Media library.** A port in front of TheliaLibrary: the image record, its file, its variants, its tags, the
cleaning of an SVG. The Thelia adapter hands over to TheliaLibrary. The Symfony adapter gets its own library,
written from the behaviour the contract tests describe: a table of images, files on disk, variants through
`liip/imagine-bundle`, an SVG cleaning of its own (see "Decided").
Exit: the behaviours listed under "Contract of the media library" pass the same tests on both adapters; no file
of the bundle comes from TheliaLibrary.
Done on 2026-11-22 (pull requests 12 to 17). Six contract traits of the media port (records and lists 29 cases,
tags 12, intake 16, cleaning of an SVG 35, variants 21, serving 18) run on the Thelia adapter and on the
Symfony adapter, the records and the tags also on the double in memory. Each case was seen red under a
sabotage of each adapter; on Thelia, the variants and the serving under a sabotage of the environment of the
test, the library seen from outside. Two mutations of the Symfony variants change nothing a test can see: a
turn of 360 degrees kept as such, a variant written in place rather than renamed. No file of the bundle
comes from TheliaLibrary (2.7.1): none is identical to one of its files, and the lines a file shares with it
are the names of the port (the reasons of a refusal and the kinds of change of an SVG, which the Thelia
adapter maps by value) or common calls of `DOMDocument` and libxml, 13 lines out of 114 at most
(`DomSvgCleaner`). `TheliaLibrary\` is named by the three files of the Thelia adapter
(`Media/Library/Thelia*`) and, for their fixtures, by the integration tests of the Thelia host. Left out of
the contract, as Thelia differs from IIIF: one side alone (`100,` gives 100 x 100 from a 200 x 100 source),
`jp2`, the MIME type of a QuickTime or WebM video. Suites at the end of the step: 2 932 unit tests, 2 213
integration tests, 835 tests of the demonstration host.

**4. Storage.** Aggregate by aggregate. Page documents and the media of the module (icons and videos) come
first: the conventions are set on them, translations and transactions included. Then the generation ledger,
menus, scripts with components and skills; then forms and answers, versions and undo, page types and tags;
then the editing code that pages and catalogue items share; then the page and its content (41 files). The
order follows the files that two aggregates share: 24 files name several, nearly all of them with the page,
which is why it comes last. The content of catalogue items stays with the Thelia adapter, with its two
tables (`cms_item_content`, `cms_item_revision`): the core reaches it through an interface that only the Thelia
adapter implements. For each: objects of the domain, a repository interface, the Propel implementation
behind it, the Doctrine one on the same tables, contract tests on both. The guarantees that cut across the
aggregates (translations, dates, transactions, deletion, search) are under "Contract of the storage port".
Six files are done last, once every aggregate has its repository. Five read several aggregates at once:
`ImportExport/SiteExporter.php`, `Generation/DocumentChecker.php`, `Media/Admin/MediaUsageFinder.php`,
`Media/Icon/IconCitations.php`, `Generation/Component/SampleRecords.php`. The sixth,
`ImportExport/SiteImporter.php`, opens the transaction around the import of all of them.
Exit, per aggregate: the core names no class of `Propel\` or of `TheliaCMS\Model\` for its tables, outside
those six files. Exit of the step: no file of the core names one, and Doctrine migrations create the 35
tables of a Symfony host (the 27 of `TheliaMain.sql` that it holds, and 8 of its own) with the columns of `TheliaMain.sql`.
Done on 2026-11-26 (pull requests 19 to 26, 29 to 48, 52 to 54, lots A to L): no file of the core names `Propel\`
nor `TheliaCMS\Model\` (`git grep` of both over `src/` is empty, and hits a file of the adapter as a control); the 35 tables of a
Symfony host are created by Doctrine migrations from nothing, the second diff empty (`MigrationsFromNothingTest`,
lot L1); the files that reach no host moved to the core, 35 of them in lot L2. Left in the adapter and reaching
no host: the three translation files of `I18n/` (not classes), and `Media/Library/SiteMediaLibrary.php` with
`Content/VideoSource.php` (the bridge of the media library, until the sections receive it by injection; both moved to the core in lot 5C, with the sections).

**5. Public output.** Pages served by a default theme of the bundle, and a read API (rendered HTML and CSS of
a page, menus, form submission) by plain JSON controllers, for a host whose front is a separate application. Proof of assumption 2.
It comes before the screens, whose preview draws the page.
The head of a page comes with it. Today the title, the description, the canonical, the alternates per
language, the share tags and the structured data are printed by Flexy and by SEOne, from values and rules the
module holds. The core computes them once (one object per page and language); the Thelia adapter hands it to
Flexy and SEOne as today, the Symfony adapter prints it in the default theme and serves it in the read API,
with the status code, the robots header and the sitemap entries.
Exit: a page stored in the demonstration host is read both ways; the behaviours listed under "Contract of the
head of a page" hold in both hosts, and in the Symfony host with no other package installed.
Split into lots 5P and 5A to 5H on 2026-11-26: see "Public output, lot by lot (step 5)".
Done on 2026-11-27 (lots 5P and 5A to 5H). Exit criterion, line by line (proofs in "Closing of step 5 (lot 5H)"):
a page stored in the demonstration host is read both ways, as HTML at its address and as JSON by
`GET /api/cms/page?path=` (same sections, same text, same three stylesheets, checked in a browser and by
`ReadApiTest`); each behaviour of "Contract of the head of a page" holds on both hosts, or the reason it does not
is written row by row there (the exceptions: the sitemap cache is not emptied on a page change on Symfony, the
shared-cache half of the cache headers is not played through the Thelia kernel, the signed previews are step 6);
in the Symfony host with no other package installed, `demo/vendor` holds no package of Thelia, Flexy nor SEOne
(`composer.lock` of the demonstration host names none; the packages added by the step are `symfony/mailer` and
its `egulias/email-validator`). The items left open are listed in "Left open at the end of step 5".

**6. Screens.** The 31 screens extend a layout the adapter provides; scripts and stylesheets served through
AssetMapper in a Symfony host. The screens are counted as the page templates that extend `@BackOfficeDefaultTwig/base.html.twig` (31 at `d6c936f` and on
main on 2026-11-26; the page of a component replaced the page of a site component). The scripts and stylesheets were 18 at
`d6c936f` and are 25 on main on 2026-11-26 (2 463 lines more: `section-form.js`, `record-picker.js` and `.css`,
`component-preview.js`, `page-drag.js`, `preview-choices.js`, `toasts.js`); none holds an address of `/admin` or an
`import`, the addresses come from `data-*` attributes, so they load through AssetMapper as they are. Phoenix bridge: layout, side navigation, toasts, form theme.
One screen is new, the toolkit of components: the catalogue as an integrator browses it, with for each
component its examples, the table of its props, the preview at each width and its code. Since 2026-11-26 (ADR
bundle 0002) its generic part is a package of its own, written first and proved on a library of components with
no CMS; the bundle then plugs into it as a provider (the catalogue, the signed preview of one component, the
components switched off) and runs without it. Stories are written by hand through an interface of the package.
In a Thelia host the adapter keeps giving its two stories to the toolkit of Flexy until Flexy retires it, one version
after its adapter to the showcase ships; `thelia/thelia` declares the package. The package's first version is
published before this step, which only plugs the catalogue in. Settled on 2026-11-26 (ADR
bundle 0002): `openstudio/ux-showcase-bundle`, LGPL-3.0-or-later, on Packagist, on Symfony UX 2.36 or later; live
editing of props in its first version (a generic form in the package, the fields of the page of a component of the
bundle plugged in); no existing package does it; the reader of props of TheliaCMS is split, its generic part going
to the package.
Exit: every screen opens in the demonstration host, checked in a browser, with and without the bridge; the
toolkit shows every component of the catalogue of that host.

**7. AI.** A gateway interface owned by the product; the Thelia adapter hands over to the core, the Symfony
one to `symfony/ai-platform` (the Thelia core already builds on it, `^0.15`). The port is wider than the
gateway: the module also reads the usage log of the core (the cost of a call, whether a prompt is still kept)
and one usage setting, by query. The port asks these as questions; the Symfony adapter answers from a log of
its own, with no budget, rate limit or jurisdiction check.
The skills travel with the generator: nine files under `skills/`, sown into `cms_skill` at the first read,
edited on a screen that takes the settings right, read by the three prompts and by the `read_skill` tool. Six
name no host and go to the core as they are. `catalogue` is about a shop and goes to the Thelia adapter;
`page-structure` and `translation` are reread for what they say of a shop (7 and 2 mentions). A theme may ship
skills of its own, and one that bears the code of a shipped skill replaces it: an adapter uses the same rule.
The folders of the theme are asked of the theme port; today `Skill/SkillFiles.php` asks the template system of
Thelia.
Exit: a page written from a brief in the demonstration host; generation screens hidden without an adapter.

**8. Split into packages.** The core, the Symfony adapter and their tests become the package
`openstudio/cms-bundle`. What is left under `TheliaCMS\` becomes the content of the module. The translation
domain and the Twig namespace of the core take their final names.
Exit: a tagged pre-release of the bundle installs alone in the demonstration host; the module installs on top of
it in a Thelia host; both suites green; each feature the annex marks `same` has been seen working in the
demonstration host, and each one marked for the Thelia adapter in a Thelia host.

**9. Cutover.** `openstudio/cms-bundle` 1.0.0 on Packagist, then the only change to the TheliaCMS repository:
a major release that requires the bundle and holds the Thelia adapter.
Exit: every line of "Proof for installed Thelia sites, before the cutover".

**10. Content converters (optional, added on 2026-11-26).** A site that runs another tool is brought in by a command,
`openstudio_cms:convert`. The core gets a source interface: pages with a source id, texts and address per locale, a
tree of blocks, menus and media files. A converter writes nothing itself: it produces the export format and the
importer writes, so a converted page is validated, filtered and addressed like an imported one. Each block goes to a
component of the catalogue through a mapper; the core maps to its own sections, a host adds mappers for the components
of its theme. A block with no mapper becomes a free text section, filtered as a publication, and is named in the
report. Media are copied into the library once; a page keeps its address, and an address that cannot be kept answers
301. A table keeps the source id of each page, so a second run changes nothing; `--dry-run` writes nothing and lists
what converts, what falls back and what is left out. Sources: Thelia (TheliaBlocks, contents and folders, the Page
module, read by SQL) in the Thelia adapter; WordPress (a WXR file: core Gutenberg blocks, classic HTML, menus, media,
Yoast and Rank Math, Polylang) and Sylius (its CMS plugins) each in a package of its own, with no GPL code (the block
parser of WordPress is written from its grammar). Lots: the common core, Thelia, WordPress, WordPress extras (ACF,
WPML, page builders as rendered HTML), Sylius. Needs step 4 (the importer through the ports); WordPress and Sylius also
need step 5, and step 8 for their packages; the Thelia lot can start after step 4. Study of 2026-11-26 (read only, no
real data read): 11 to 15.5 pilot days for the five lots, 30 % contingency on the whole.
Exit: a fixture site of each source converted twice in CI with the same report; every former address answers 200 or
301; no file of a converter names a storage class.

## Features of TheliaCMS

The annex `standalone-bundle-features.md` lists every feature of TheliaCMS, one per line, 413 in all, with
where it lands, the ports it needs and whether a Symfony host has it. It was checked against the code: every
command, table, Twig function, section of the README, folder, public route and group of screens has its line.

| Domain | Features | Core | Core, with a Thelia part | Thelia adapter | Not in a Symfony host |
|---|---|---|---|---|---|
| Page tree and list | 25 | 24 | 1 | 0 | 0 |
| Editing and publishing a page | 39 | 34 | 3 | 2 | 4 |
| Versions, undo and bin | 11 | 10 | 0 | 1 | 1 |
| Addresses | 15 | 10 | 5 | 0 | 0 |
| Page types, templates, fields and tags | 32 | 28 | 2 | 2 | 3 |
| Documents of a page | 16 | 16 | 0 | 0 | 0 |
| Previews | 7 | 5 | 1 | 1 | 2 |
| Site modes: showcase, maintenance, 404 | 11 | 5 | 0 | 6 | 6 |
| Dashboard, documentation and notices | 12 | 5 | 3 | 4 | 6 |
| Moving content between sites | 14 | 10 | 3 | 1 | 1 |
| Install, update and commands | 26 | 15 | 0 | 11 | 11 |
| Document and sections of a page | 12 | 11 | 1 | 0 | 0 |
| Content editor | 9 | 8 | 0 | 1 | 1 |
| Checks before publishing | 7 | 7 | 0 | 0 | 0 |
| Components of the site | 9 | 9 | 0 | 0 | 0 |
| Catalogue of components and partials | 12 | 7 | 2 | 3 | 3 |
| Content of a catalogue item | 8 | 0 | 0 | 8 | 8 |
| Writing from a brief | 13 | 9 | 3 | 1 | 1 |
| Text of one field, translation, reference file, web | 8 | 7 | 1 | 0 | 1 |
| Mark of generated content and prompts | 4 | 3 | 1 | 0 | 0 |
| Skills | 3 | 2 | 0 | 1 | 1 |
| Header zone, edit button, scripts, consent, site icon | 8 | 3 | 4 | 1 | 1 |
| Twig functions and theme integration | 12 | 8 | 2 | 2 | 2 |
| Evaluation bench | 3 | 3 | 0 | 0 | 0 |
| Media library | 11 | 8 | 2 | 1 | 1 |
| Images in a page | 4 | 2 | 2 | 0 | 0 |
| Videos | 5 | 4 | 1 | 0 | 0 |
| Icons and SVG | 6 | 5 | 1 | 0 | 0 |
| Menus | 12 | 6 | 3 | 3 | 3 |
| Forms | 12 | 9 | 1 | 2 | 2 |
| Answers to a form | 7 | 6 | 1 | 0 | 0 |
| Search | 4 | 3 | 0 | 1 | 1 |
| Sitemap and SEO fields | 7 | 2 | 4 | 1 | 4 |
| Cache | 4 | 3 | 0 | 1 | 1 |
| Security headers and consent | 5 | 3 | 2 | 0 | 0 |
| Settings of the site | 13 | 8 | 2 | 3 | 3 |
| Rights | 4 | 1 | 1 | 2 | 2 |
| **All** | **410** | **299** | **52** | **59** | **69** |

- 299 features go to the core, 52 to the core with a part left in the Thelia adapter, 59 stay in the Thelia
  adapter.
- 341 are the same in a Symfony host. 69 are not: the content of a catalogue item, the menu entries and the
  search tools that point to a shop (26), what needs another Thelia module (13), the install and the updates
  of the module (about ten). About twenty more need an equivalent written in the bundle: a default theme,
  roles, a log, a cache.
- The toolkit of components is not among them: it is a new feature, written at step 6 in a package of its own that the bundle plugs into (ADR bundle 0002).
- The lines that say where a feature lands follow the decisions of this plan. They are a proposal to review
  domain by domain, not a reading of the code.

## Contracts of the ports

Nine sections follow, one per port. Each lists what the contract tests fix and the test that covers it today.
A behaviour marked "none" gets its test on the Thelia adapter first, in the new repository.

## Contract of the access port (step 2)

What the contract tests of the access port fix, read on TheliaCMS `main` at `d6c936f`. The core asks four
things of a host: who is signed in, whether that administrator may do this (a right and a level), whether a
write is genuine (the token of the request), and where to send a visitor who is not signed in. Today the
answers come from `SecurityContext` (22 files), `AccessManager` (33 files) and `TokenProvider`, mostly through
`Security/CmsAdminGuard.php` and `Http/Admin/AdminControllerSupport.php`.

The right column names the test of TheliaCMS (under `Tests/Integration/` unless said otherwise) that covers
the behaviour today.

### Rights and sections

| Behaviour | Test today |
|---|---|
| Nine rights: pages, menus, forms, answers of a form, export of the answers, media, settings, custom code, generation (ten since publishing was split off the pages). Four levels: view, create, update, delete | `Tests/Contract/Security/AdministratorAccessContract` (each right, level by level) |
| Each section of the back-office answers to one right. Pages, catalogue, tags, zones, documentation: pages. Skills and components: settings. Scripts: custom code. The others bear the name of their right | `Tests/Unit/Security/CmsAdminGuardTest` |
| The answers of a form answer to their own right, apart from building the forms; exporting them takes a third | `Form/SubmissionRightsTest` |
| The pages linked to an element answer to the right of that element: settings for a component or a page type, pages for a tag, media for a media | `Tests/Unit/Security/CmsAdminGuardTest` |

### Every request to a screen

| Behaviour | Test today |
|---|---|
| The path is compared once decoded: `/admin/c%6Ds/forms` is guarded as `/admin/cms/forms` | `Security/EncodedPathTest` |
| A hidden screen (`/admin/cms/scripts`) answers 404 to everybody, signed in or not | `BackOffice/HiddenScreensTest`, `Security/LoginRedirectTest` |
| Not signed in, a browser that opens a screen (GET or HEAD, asking for HTML, not a script) is sent to the login screen, with the address to come back to | `Security/LoginRedirectTest` |
| Not signed in, a script or a write is refused (403) and never redirected | `Security/LoginRedirectTest` |
| Signed in without the view level on the right of the section: 403 | `Security/LoginRedirectTest` |
| A write (any method that is not safe) needs the token of the request, in every section | `Security/WriteNeedsTheTokenTest`, `Security/WriteRoutesTest` |
| View opens the screen. A write takes create, update or delete on the same right, checked by the action | `Security/WritePermissionTest`, `Security/ContentRightsTest` |

### Rights that meet on one screen

| Behaviour | Test today |
|---|---|
| Asking the generator takes the generation right, changing by hand takes the pages right. Each is refused alone; the screen opens with view | `Security/ContentRightsTest`, `Security/WritePermissionTest` |
| Free HTML in a page takes custom code on top of pages | `Security/FreeHtmlRightTest` |
| Making a component of the site takes settings and custom code; asking the generator for it takes generation as well | partly: `Content/SiteComponentScreenTest`, `Generation/ComponentPrototypeScreenTest` |
| Uploading from the content editor takes media, at the create level; replacing takes update | `Security/ImageUploadPermissionTest`, `Security/IconWritePermissionTest` |

### What is shown, who is granted, who did it

| Behaviour | Test today |
|---|---|
| The navigation shows an entry per right the administrator may view | partly: `BackOffice/HiddenScreensTest`, `BackOffice/FolderNavigationTest` |
| The edit button on the site shows to whoever may update the pages | `Front/EditButtonTest`, `Front/EditButtonItemTest` |
| The dashboard block and the documentation link show with the view level on pages | `Tests/Unit/Hook/CmsDocumentationLinkHookTest` |
| A host can grant each right, level by level, to a group of administrators. A group starts with no access | `Module/AdminResourcesUpdateTest`, `Tests/Contract/Security/AdministratorAccessContract` |
| A right split off an older one gives each group the access it had on the older: the answers and their export come from forms | `Module/AdminResourcesUpdateTest` |
| An "Editor" group holds every right but settings and custom code | `Tests/Contract/Security/AdministratorAccessContract` |
| The identifier of the signed-in administrator is recorded on what is created or changed (16 places). With nobody signed in, as in a command, none is recorded | `Page/PageAuthorshipTest` |
| That identifier is a positive integer, and the same administrator keeps it from one session to the next | `Tests/Contract/Security/AdministratorAccessContract` |
| The token the port hands to the screens makes a write genuine, in the body or in the header; a token handed earlier in the session still does | `Tests/Contract/Security/AdministratorAccessContract` |

### Settled with the tests (step 2)

- **Attributes.** A Symfony host checks `cms.<right>.<level>`: the right without its `admin.cms.` prefix, then
  the level (`cms.page.update`, `cms.form.answers.export.view`). The bundle ships a voter,
  `Symfony/Security/CmsRoleVoter`, that grants them from roles, through the role hierarchy of the host:
  `ROLE_CMS_ADMIN` holds every right, `ROLE_CMS_EDITOR` every right but settings and custom code, and one role
  per attribute grants that attribute alone (`ROLE_CMS_PAGE_UPDATE`). It abstains on any other attribute; a
  host adds its own voters, or removes this one.
- **Token of a write.** The port hands it out (`writeToken()`): the token provider of the back office in
  Thelia, the CSRF token of the session in Symfony (`openstudio_cms`). The screens send it in the `_token`
  field or the `X-CSRF-Token` header, which both adapters read. Symfony masks the value anew at each hand-out:
  the contract fixes that a token handed earlier in the session stays genuine, not that the value repeats.
- **Identifier of an administrator.** An integer on both sides, recorded in `created_by` and `updated_by`. A
  Symfony host knows its users by a string: the table `cms_administrator` (`id`, unique `user_identifier`)
  gives each one a number at the first ask, and keeps it. The table joins the schema Doctrine generates through
  a listener, so `doctrine:schema:update` and the migrations of the host see it.
- **`admin.folder`.** The two templates that ask it (the side navigation and the notice on native content)
  link to the folders of Thelia: they stay with the Thelia adapter.
- **Where it runs.** The Symfony adapter lives in `src/Symfony/`, loaded by `SymfonyServices::configure()`
  after `CoreServices`, never by a Thelia host. The contract runs on it in the demonstration host
  (`demo/phpunit.dist.xml`, MariaDB in the `demo` job of the CI). `CmsAdminGuard` is in the core.

## Contract of the languages port (step 2)

What the contract tests of the languages port fix, read on TheliaCMS `main` at `d6c936f`. The core asks of a host: the list of active languages in shop order, the default language, the language of the visitor's request (as a locale code), the language being edited in administration (an integer id), and, for each language, its code, title and optional own domain.

### Which languages, in which form

| Behaviour | Test today |
|---|---|
| Only active languages are listed, in shop position order, for alternates, the sitemap and the edit switcher | `Tests/Contract/Locale/LanguagesContract`, `Sitemap/SitemapThemeHookTest` |
| A locale sent by a browser is checked: "exists, even off" and "exists and active" are two questions (`Locale/ShopLanguages.php:28,36`) | `Tests/Contract/Locale/LanguagesContract` (`find()`, `active`) |
| The visitor's language is a locale code like `fr_FR`; when the request has none, the default language is used (`Page/CmsPageViewListener.php:76`) | `Tests/Contract/Locale/LanguagesContract` (`visitor()`) |
| The edited language is an integer id in the `edit_language_id` query parameter, kept in the admin session (`Page/Admin/EditLanguage.php:33,39,44`) | `Tests/Contract/Locale/LanguagesContract` (`edited()`), `BackOffice/LocaleMenuScreenTest` |
| An edited language switched off since, or an unknown id, falls to the first active language, else the default (`EditLanguage.php:51,60`) | `Tests/Contract/Locale/LanguagesContract` |
| Locale codes are stored in i18n tables and in `translated_from` (5 characters); the integer id only travels in admin URLs and view models (`Config/schema.xml:177,255`) | none |

### Content missing in the requested language

| Behaviour | Test today |
|---|---|
| A page not published in the visitor's language answers 404, never another language (`Page/CmsPageViewListener.php:79`) | none |
| An unreachable home page leaves the host's own home page in place (`Page/CmsHomeViewListener.php:64`) | `Page/ReachabilityCostTest` (partly: cost only) |
| Product, category or content text missing in the language prints an empty string (`Twig/ItemContentExtension.php:79`) | none |
| A page file has no fallback: its title is the file name (`Page/Document/PageDocument.php:21`) | `Front/PageDocumentDownloadTest` |
| A menu entry to a page unpublished in the language has no link and is flagged offline (`Menu/MenuTargetResolver.php:76`) | `Page/ModelPageOfflineTest` (partly) |
| A catalogue menu entry without label takes the item title; an item without title in the language is reported | `Menu/CatalogueMenuTargetTest` |
| Admin page list: a page without title shows a title from another language, flagged to translate (`Page/Admin/CmsPageAdminRepository.php:738`) | `Page/PageListTranslationTest` |

### Addresses, menus and translation

| Behaviour | Test today |
|---|---|
| Alternates list active languages where the page is reachable, with the current one flagged (`Locale/AlternateUrls.php:50,237`) | `Page/ReachabilityCostTest` (partly: cost only) |
| A page missing in a language has no alternate and its hreflang is emptied (`Seo/CmsPageHreflangListener.php:50`) | none |
| A non-rewritten URL gets `lang=` added, or moves to the other domain when multi domain is on (`AlternateUrls.php:154,160`) | none |
| A language with no own menu reads the shared menu; an emptied own menu stays empty (`Model/CmsMenuQuery.php:55`, `Menu/CmsMenuProvider.php:97`) | `Menu/LocaleMenuTest` |
| Only an active language can get its own menu; an import for an unknown language is left out (`Menu/Admin/CmsMenuWriter.php:134`, `ImportExport/Step/MenusStep.php:66`) | `Menu/LocaleMenuTest` |
| A translation records its source locale; it turns stale when the source words change (`Page/Admin/PageContentRow.php:114`) | `Generation/StaleTranslationTest` |
| The offered sources are the other active languages holding a non-empty draft (`Generation/Admin/TranslationSources.php:111`) | `Generation/StaleTranslationTest` (partly) |
| Admin text uses the host translator's locale, domain `theliacms`, catalogues `en_US`, `fr_FR`, `de_DE` (`Http/Admin/AdminControllerSupport.php:57`) | `BackOffice/FrenchFormMessagesTest` (partly) |

### Settled with the tests (step 2)

- **One interface, keyed by locale.** `Locale/Languages` gives `active()` (in the order of the site),
  `default()`, `find(locale)` (a language switched off is found and says so, an unknown locale gives null),
  `visitor()` and `edited(Request)`. A `Language` holds the locale, the code, the title, its own domain or null,
  and whether it is offered. The id of a Thelia language stays in the Thelia adapter.
- **Order.** Thelia lists by position, then by id: a fresh shop leaves every position empty, and the order was
  the engine's. A Symfony host lists its languages in the order it configures them, the first one being the
  default (`SiteConfiguration::$languages`; a first language switched off is refused).
- **The visitor.** Thelia: the language Thelia keeps in the session of the main request (`LangService`), the
  default one without a session (a command, a message handler). Symfony: the locale of the main request, as a
  locale (`fr_FR`) or a code (`fr`); a language the site does not offer reads the default.
- **The edited language.** Thelia: `Page/Admin/EditLanguage` as before, `edit_language_id` and the edition
  language of the back office session, shared with the screens of products and folders; the screens keep that
  id and the `Lang` it resolves until step 6, which reviews their addresses. Symfony: the `edit_locale` parameter
  and the session key `openstudio_cms.edit_locale`. On both, a language switched off or unknown is never
  edited; a kept language switched off since gives way to the first one offered.
- **Own domain.** On Thelia a language has one only while the shop serves one domain per language
  (`one_domain_foreach_lang`): `AlternateUrls::baseUrl()` reads it from the port. Whether a non-rewritten address
  takes `?lang=` still reads that flag, with the addresses port.
- **A language switched off.** Its content stays stored and is never listed, edited or offered as a source of
  translation; no code reads it on purpose.
- **A language added after activation.** Out of the port: the titles of the admin rights are still written on
  activation and update by the Thelia adapter (`TheliaCMS.php`); a Symfony host has roles, not titled rights.
- **Where it runs.** `TheliaCMS::configureServices()` aliases the port to `Locale/TheliaLanguages`;
  `SymfonyServices::configure()` to `Symfony/Locale/ConfiguredLanguages`. Thirty-four readers outside the screens
  go through it: the language of the visitor (thirteen listeners, controllers, hooks and Twig extensions), the
  default language (commands, the video handler, the media library, imports), the active languages (sitemap,
  alternates, sources of translation, menus, zones, copies of a page) and the checks of a locale
  (`ShopLanguages`, the menu writer, the menus of an import). `DefaultFirst` orders the languages of an import.
- **Still on `Lang`, by design.** The screens and what feeds them an id: `EditLanguage` and its twenty-four callers,
  `MediaCatalog` and `CmsMenuRepository` (an id or a `Lang` for the switcher), `ItemContentTabHook`,
  `EditButtonThemeHook`, `ShowcaseStats`, `FoundPageNamer`, `TheliaCMS.php`. The four seeders run on activation,
  with no container (`HomePageSeeder`, `LegalPagesSeeder`, `MenuSeeder`, `EditorProfileSeeder`).
  `Seo/CmsPageSeoElement` takes the `LangService` of SEOne (step 5).
- **Moved to the core.** `Locale/ShopLanguages`, the only reader the port frees on its own: the others still
  read a Propel model (step 4) or another port of this step.

## Contract of the settings port (step 2)

What the contract tests of the settings port fix, read on TheliaCMS `main` at `d6c936f`. The core asks two things of a host: read and write the 29 settings of the module by name (strings, scoped to the module), and read 12 values of the global configuration of the host (shop name, shop address, mail sender and a few paths). Paths below are from the root of the module, tests from `Tests/Integration/`.

### Settings of the product

| Setting | Read as, default | Test today |
|---|---|---|
| `site_mode` | enum `commerce` or `vitrine`; absent, empty or unknown reads `commerce` (`Settings/SiteMode.php:30`) | `Unit/Settings/SiteModeTest` |
| `home_page_id`, `404_page_id`, `maintenance_page_id` | integer; absent, empty or 0 or less reads "no page" (`Settings/CmsSettings.php:163-167`); `home_page_id` is also written by the page list, the seeder and the import | partly: `Vitrine/NotFoundPageTest` (404 only) |
| `maintenance_active`, `maintenance_allowlist` | `'1'` is on, anything else off (`CmsSettings.php:125`); list split on spaces, commas, semicolons, default empty (`:136-142`) | partly: `Http/PageCacheHeadersTest` (cache effect only), `Unit/Settings/IpAllowlistTest` (matching only) |
| `trash_retention_days` | integer; absent or empty reads 30, `'0'` reads "keep", capped at 3650 (`CmsSettings.php:83-91`, `Page/TrashRetention.php:47-53`) | partly: `Unit/Page/TrashRetentionTest` (not the read) |
| `http_cache_ttl`, `cache_ttl` | integer; `http_cache_ttl` default 0, clamped 0 to 86400 (`Http/PageCachePolicy.php:55-57`); `cache_ttl` default 3600 when absent or 0 or less (`Menu/MenuCache.php:88-90`, `Sitemap/SitemapCache.php:83-85`), no code writes it | partly: `Http/PageCacheHeadersTest` (in range only); `cache_ttl` none |
| `csp_mode`, `csp_hosts` | mode `off`, `report-only`, `enforce`, trimmed, lowercase; absent or unknown reads `off` (`Http/ContentSecurityPolicyMode.php:33`); hosts: row absent reads a computed default, row saved empty reads empty (`ContentSecurityPolicySettings.php:57-59`) | `Http/ContentSecurityPolicyListenerTest` |
| `axeptio_client_id`, `axeptio_cookies_version`, `axeptio_consent_map` | text trimmed, empty reads "none" (`Consent/ConsentSettings.php:49-58`); map is JSON, broken or empty reads the default map (`:89-114`) | partly: `Unit/Consent/ConsentMapTest` (map only) |
| `heading_check_mode`, `accessibility_check_mode`, `footer_menu_hook`, `item_content_hook` | check modes: only `block` blocks, default `warn` (`CmsSettings.php:109,120`); hooks via boolean filter, `footer_menu_hook` default off (`Menu/FooterMenuThemeHook.php:52`), `item_content_hook` default on (`Catalogue/ItemContentThemeHook.php:60`); no screen writes these four | `Page/PublishWarningsTest`, `Page/PublishAccessibilityTest`, `Menu/FooterMenuThemeHookTest`, `Catalogue/ItemContentThemeHookTest` |
| `generator_effort`, `generator_text_effort`, `generator_max_tokens`, `generator_text_max_tokens` | effort in low, medium, high, xhigh, max, else default `high` or `low`; tokens below 1024 or 256 read 48000 or 2000 (`Generation/GeneratorSettings.php:68-123`) | `Settings/GeneratorSettingsScreenTest`, `Module/OutputLimitMigrationTest` |
| `generator_web_fetch`, `generator_component_making`, `generator_ai_label` | `'1'` is on, default off (`GeneratorSettings.php:88,98,103`) | partly: `Settings/GeneratorSettingsScreenTest` (first two), `Generation/ProvenanceTest` |
| `disabled_sections`, `site_typography` | JSON; absent or broken reads empty list or empty typography (`Content/SectionAvailability.php:42-44`, `Settings/SiteStyles.php:35-37`); nothing writes `site_typography` on main | partly: `Generation/SectionEditScreenTest` (write only) |
| `is_initialized`, `native_content_notice_dismissed` | `'1'` is set, absent is unset (`TheliaCMS.php:112`, `Notice/NativeContentNotice.php:43`) | `Module/SchemaInstallTest`, `Notice/NativeContentNoticeTest` |

### How a value is stored and read

| Behaviour | Test today |
|---|---|
| A value is a string: flags are `'1'` or `'0'`, numbers are decimal strings, lists are JSON or newline text; the module casts on every read (`CmsSettings.php:154-160`) | partly: `Settings/GeneratorSettingsScreenTest` |
| A key never saved differs from a key saved empty (`CmsSettings.php:85-88`, `ContentSecurityPolicySettings.php:59`) | `Tests/Contract/Settings/SettingStoreContract`, `Http/ContentSecurityPolicyListenerTest` |
| Saving `null` stores an empty string, not "never saved"; the host must offer a way to delete a key (`docs/developing.md:143-148`) | `Tests/Contract/Settings/SettingStoreContract` (`delete()`) |
| A read with a default returns it for a missing key; a read without one returns `null` (`ContentSecurityPolicySettings.php:57`) | `Tests/Contract/Settings/SettingStoreContract` (`null`; the default is the reader's) |
| Out of range values are bounded on read: TTL 0 to 86400, token floors, trash days 3650; an unknown enumeration reads its default (see above) | `Tests/Unit/Settings/CmsSettingsTest`, `Settings/GeneratorSettingsScreenTest` |
| A write is visible at once in the same request; no setting class keeps its own copy (no `ResetInterface` under `Settings/`) | `Tests/Contract/Settings/SettingStoreContract`, `Security/WriteNeedsTheTokenTest` |
| A value is stored per locale by Thelia (`Config/update/2.10.0.sql:29-35`); the module never passes a locale, so one value serves every language | `Tests/Contract/Settings/SettingStoreContract` |
| A setting read in a console command gives the same value as on the web (`Page/TrashPurger.php:47`); no message handler reads a setting | `Tests/Contract/Settings/SettingStoreContract` |

### What the core reads from the host

| Value of the host | Used for | Test today |
|---|---|---|
| `store_name`, `store_description` | fallback title, H1 and description of a page (`Seo/CmsPageSeoElement.php:75-93`, empty falls to the next value); context of the generator (`Generation/ShopContext.php:39-40`) | partly: `Evaluation/ComponentBenchReplayTest` (name only) |
| `store_email` (and `store_name` as sender name) | From of form mails; empty: the send fails, is logged, the visitor is still told it worked (`Form/SubmissionMailer.php:130-141`) | partly: `Form/FormSubmissionTest` (set only) |
| shop address (`url_site`), `one_domain_foreach_lang` | absolute links and fake console request; empty address: no request made up, clear error (`Http/ConsoleRequest.php:66-78`); alternate links fall back to the request host (`Locale/AlternateUrls.php:232-234`); multi domain off means `?lang=` (`:160,224`) | `Http/ConsoleRequestTest`, `Evaluation/BenchShopRequestTest`, `Page/PageListAddressLinkTest` |
| `rewriting_enable` | module refuses to activate unless `'1'` (`TheliaCMS.php:101`) | none |
| `form_firewall_active`, `form_firewall_attempts`, `form_firewall_time_to_wait` | sender rate limit; defaults on, 6, 60; counts floored at 1 (`Form/SubmissionRateLimiter.php:96-106`) | `Tests/Contract/Settings/HostValuesContract`, `Form/SenderBurstTest` |
| `favicon_file`, `images_library_path`, `asset_dir_from_web_root` | icon file name and library folder, empty reads the default folder (`Settings/SiteIcon.php:55-92`); asset folder default `assets` (`Twig/BackOfficeAssetExtension.php:110`) | partly: `Front/SiteIconControllerTest`, `Zone/HeaderHighlightsImportTest`; asset folder none |

### Settled with the tests (step 2)

- **Two interfaces.** `Settings/SettingStore` keeps the settings of the product: `get()` gives `null` for a
  name never saved and `''` for one saved empty, `set()` is read at once, `delete()` goes back to never saved.
  `Settings/HostValues` gives the values of the host: name and description of the site, sender of the mails,
  address of the site, rate limit of the forms (`SenderRateLimit`, on, 6 and 60 by default, counts floored at 1).
  Defaults, casts and bounds stay in the classes that read (`CmsSettings`, `GeneratorSettings`, ...).
- **Strings, one value for every language.** Both adapters store strings; a Symfony host stores no typed
  value, so one contract holds and the casts stay in the core. Thelia keeps a value per locale and the module
  names none: the value of the default locale of the row serves every language, in a request or in a command.
- **Sale units of Thelia.** On Thelia `main` a sale unit may give a module setting a value of its own, read
  instead of the national one while that unit is in scope (`ModuleConfigQuery::getConfigValue()`). The module
  writes the national value. The contract holds for a site that gives no unit a value of its own.
- **The six keys no screen writes.** In a Symfony host they come from the configuration
  (`Symfony/Settings/SiteConfiguration`, defaults of today: `cache_ttl` 3600, check modes `warn`,
  `footer_menu_hook` off, `item_content_hook` on, `site_typography` empty); the store reads them from it and
  refuses a write. In a Thelia host they stay in `module_config`, as today.
- **Values of the host left to other ports.** `one_domain_foreach_lang` with the addresses (`AlternateUrls`,
  `PublicAddress`); `favicon_file` and `images_library_path` with the media library (step 3);
  `asset_dir_from_web_root` with the theme (step 6); `rewriting_enable` and the price display of a showcase
  site (`ShowcasePriceDisplay`, called by the two savers of the site mode) stay with the Thelia adapter.
- **Shared cache of the Thelia core.** `Http/SharedCache/CoreSharedCache.php` reads the mode of a cache of the
  Thelia core, which a Symfony host does not have: it stays with the Thelia adapter, out of the port.
- **Where it runs.** `TheliaCMS::configureServices()` aliases the port to `Settings/ModuleConfigSettingStore`
  and `Settings/TheliaHostValues`. `SymfonyServices::configure()` takes a `SiteConfiguration` and aliases
  `Symfony/Settings/DbalSettingStore` (table `cms_setting`, `name` and `value`, joined to the schema by a
  listener) and `Symfony/Settings/ConfiguredHostValues`.
- **Moved to the core.** Eleven files. Eight reach no host once their settings go through the port: `CmsSettings`
  (which now holds the bounds of the page cache TTL), `GeneratorSettings`, `ConsentSettings`,
  `ContentSecurityPolicySettings` and its listener, `MenuCache`, `SitemapCache`, `BenchPreviews`; and three the
  access port had freed, `SiteComponentPermission`, `PageBulkAction`, `SubmissionBulkAction`.

## Contract of the addresses port (step 2)

What the contract tests of the addresses port fix, read on TheliaCMS `main` at `d6c936f`. The core asks five things of a host: a store of addresses (one per page and language, unique, with a 301 target), a check that no other object holds an address, a router that maps an incoming path to a page before the other routes, the base URL for absolute addresses (in and out of a web request), and a 301 for every former address.

### Building an address, and keeping it unique

| Behaviour | Test today |
|---|---|
| The last segment comes from the slug, else from the title; the slug wins. Both empty gives `page-<id>` | `Page/PageAddressTest`; `page-<id>`: none |
| A segment loses accents, is lowercased, each run of other characters becomes one hyphen, trimmed at both ends | `Unit/Page/PageSlugSourceTest` |
| A path over 255 bytes is cut on a character boundary and never ends on `-` or `/` | `Unit/Page/PageSlugSourceTest` |
| The address is the parent's current address plus the segment, per language, to any depth; a parent with no address yet lends its stored slug, then its title | `Page/PageAddressTest` |
| Saving again with the slug the screen shows does not move the page; a rebuild reuses the stored slug, never the title | `Page/PageAddressTest`, `Module/ModuleLifecycleTest` |
| An address taken by another page, another language of the page, or any other object gets `-2`, `-3`; the suffix is not stored as the slug | partly: `Page/PageAddressTest` (pages and languages only) |
| A reserved first segment (`admin`, `api`, `assets`, `cache`, `media`, `sitemap`, `robots.txt`, `site-icon`, `recherche`, `search`, debug paths) is refused as a slug, raw or normalised; a segment that only contains one is fine | `Unit/Page/CmsUrlServiceTest` |
| A fixed address is kept as typed (`.html`, accents, case) but for outer slashes, with no parent prefix; its children are addressed from its slug under its ancestors; clearing it brings the built address back and the fixed one answers 301 | `Page/PageAddressTest`, `Unit/Page/CmsUrlServiceTest` |
| A fixed address is refused with a space, `?`, `#`, a backslash, an empty segment, over 255 bytes, a reserved first segment, or when another object holds it; a 301 row or an obsolete row goes to the page | partly: `Unit/Page/CmsUrlServiceTest`, `Page/PageAddressTest` (page owner, 301 row) |

### When a page moves, goes or comes back

| Behaviour | Test today |
|---|---|
| Home page: `/` serves it when reachable; its own address answers 301 to `/`; the sitemap lists it on the site root | partly: `Page/ReachabilityCostTest`, `Sitemap/SitemapThemeHookTest`; the 301: none |
| After a rename or a move, the old address answers 301 to the new one | partly: `Page/PageAddressTest` (descendants only) |
| A move or rename re-addresses every descendant, parents first, in each language it already has, keeping each slug, in the save transaction; no language gets a new address; a looping tree ends; a first address in a language moves the children already translated under it | `Page/PageAddressTest` |
| Unpublished, hidden, outside its dates, or not published in the asked language: the address row stays and the request is 404, never another language | none |
| Binned: the addresses of the page and its descendants, 301 rows included, are deleted. Restored: rebuilt from stored slugs; a child under a binned parent stays binned. Purged: deleted again | partly: `Page/PageTrashTest` (bin only) |
| Module off: all addresses of the module are deleted (404, not 500); on again: rebuilt from stored slugs; 301 rows are not restored | `Module/ModuleLifecycleTest` |

### Resolving, trailing slash and absolute addresses

| Behaviour | Test today |
|---|---|
| A GET or HEAD on `/x/` answers 301 to `/x` when `/x` is a reachable page; host and query string (as received) are kept; `//` collapses in one hop; no loop; decided before any route can claim it | `Vitrine/TrailingSlashRedirectTest` |
| No slash redirect for a POST, `/`, a first segment `admin` or `api` (`/administration` is not one), another object's address, an unknown or unreachable page, or a row holding the slash; encoded accents are read decoded | `Vitrine/TrailingSlashRedirectTest` |
| An incoming path is matched byte for byte to one stored address, the page id reaches the page handler; an unknown id or a page not live is 404 | none |
| A 404 shows the configured CMS page with status 404 and `noindex`; with none, or not published in the language, or a render failure (logged), the host 404 stays; `admin` and `api` keep their own | `Vitrine/NotFoundPageTest`; render failure: none |
| The absolute address of a page comes from the host by page and language, keeping the domain of the language; no host service gives null | partly: `Sitemap/SitemapThemeHookTest`, `Unit/Http/CoreUrlsTest` |
| Outside a request, work runs as a visit to a given URL or the configured shop URL, then context is restored; with neither, no host is made up and the error names the setting | `Http/ConsoleRequestTest` |

### Left out of the contract

- Product, category, folder, content and brand addresses (`Catalogue/CatalogueItemKeys.php:55`); the `/{_view}` catch-all; showcase mode closing `/cart`, `/order`, `/checkout` (`Vitrine/ShopRoutesListener.php:39`); the 503 page.

### Settled with the tests (step 2)

- **Two interfaces.** `Address/PageAddresses` is the store, keyed by page id and locale: `write()` (the address
  the page had answers 301 to the new one; a former or obsolete address is taken over; writing the current one
  again changes nothing; an address held by another object, or by the page in another language, is refused with
  `AddressTakenException`), `current()`, `currentOf()` (a batch), `locales()`, `holder()` (nobody, a page in a
  locale, a former address, another object) and `removeOfPages()` / `removeOfAllPages()` (the former addresses
  of a page and every 301 to them go with it). `Address/PageUrls` gives the absolute address of a page in a
  language, one or a batch. The rules that build an address (slug, ancestors, fixed address, reserved first
  segments, `-2` suffix) stay with the core (`CmsUrlService`, `PageSlugSource`): a host stores what it is given.
- **One form everywhere.** No leading slash, lowercase (the core lowercases a fixed address; accents, dots and
  `.html` are kept), at most 255 bytes, compared byte for byte: `Address/AddressForm`, checked by both adapters
  before anything is stored, and `PageSlugSource::MAX_URL_BYTES` is the cap of the port. On Thelia, the sanitizer
  of the core (`RewritingUrl::preInsert()`) folds accents, drops characters and prefixes the id of the page on a
  collision: the adapter puts the row back on the bytes it was given. Symfony stores the address in a VARBINARY,
  out of reach of the case-insensitive collation of the database. A former address in capitals (a takeover)
  still answers through the router of Thelia; it can no longer be typed as a fixed address.
- **Former addresses.** Thelia: a row with `redirected` set, the router answering 301 to the current row of the
  page. Symfony: rows of `cms_address` not flagged current, the current one read by page and locale. One hop on
  both, which is what the contract fixes.
- **Resolving.** `Address/PageAddressResolver` (core) decodes the path once and matches it byte for byte,
  trailing slash included; a former address gives the current one to redirect to. Thelia keeps its rewriting
  router. Symfony runs `Symfony/Address/PageAddressListener` on `kernel.request` at priority 33, above the
  RouterListener: it puts `_cms_page_id`, `_cms_locale` and `_locale` on the request and the controller given to
  `SymfonyServices::configure()` (rendering is step 5), or answers 301; any other path goes on to the router.
- **Reserved first segments and other objects.** The core refuses reserved first segments before writing
  (`CmsUrlService::RESERVED_PREFIXES`). On Symfony the other objects are the routes of the application: `holder()`
  matches the address against them, a route made of one variable (`/{slug}`) left out, on a write or a check
  only; the listener reads the table alone (`DbalPageAddresses::rowsOnly()`).
- **Absolute addresses.** On the domain of the language when it has one; else, Thelia: the address the shop is
  browsed on, through the URL service of the core, and none outside a request; Symfony: `SiteConfiguration::$siteUrl`,
  in a request or not, and none when it is empty. A page with no address in the language has none.
  `Address/PublicPageUrls` (core) links the home page on the root of the site: menus, sitemap, search results,
  canonical link, privacy page of a form.
- **Where it runs.** `TheliaCMS::configureServices()` aliases the ports to `Address/TheliaPageAddresses`
  (written through the rewriting trait of the core, removed by `PageAddressRemover`) and `Address/TheliaPageUrls`;
  `SymfonyServices::configure()` to `Symfony/Address/DbalPageAddresses` (table `cms_address`, added to the schema
  by `AddressTableListener`) and `ConfiguredPageUrls`. Through the port: `CmsUrlService`, the four writers that
  remove addresses (`CmsPageWriter`, `TrashPurger`, `PageTypeWriter`, `KindContents`) and the deactivation of the
  module, `RewrittenAddressReachability`, the import and the export of a site, the list of pages,
  `DocumentChecker`, `PageHeaderTranslator`, `PageContentTarget`, the page cards (`PublishedPageRepository`),
  `FormCatalog`, `CmsSearchController`, `CmsPageSeoElement`, `MenuTargetResolver`, `SitemapThemeHook`.
- **Still on the host, by design.** The addresses of the catalogue (`CatalogueItemKeys`, the catalogue targets
  of `MenuTargetResolver`), `AlternateUrls` (base address by language, `?lang=`), `PagePayload` and
  `PublicAddress` (an API resource built without the container), the guard of the sitemap outside a request,
  `ConsoleRequest`, the preview link of the edit screen (step 6), and the router and 301 of Thelia.
- **Moved to the core.** None: every reader the port reaches still reads a Propel model (step 4) or another
  class of the Thelia adapter.
- **Seen red.** `PageAddressesContract` and `PageUrlsContract` run on both adapters and on the doubles in memory
  (`Tests/Support/InMemoryPageAddresses`, `InMemoryPageUrls`); every case went red under a sabotage of each
  adapter (Thelia: 26 cases, 20 mutations; Symfony: 33 cases, 24 mutations). Two mutations stay green, being
  equivalent through the port: a store that counts former addresses among the locales of a page (a locale never
  keeps a former address without a current one), and, on Symfony, a read of the current address that lets former
  rows through (the index on page, locale and flag returns the current row last).

## Contract of the media library (step 3)

What the contract tests of the media port fix, read on TheliaLibrary `main` at `f3cc33a` (2.7.1). TheliaCMS asks
seven things of it: create, update and delete an image, the address of an image, the address of a video, tag an
image, clean an SVG. It also reads the record (id, file name, dimensions, weight, decorative, video or not;
title, alternative text and caption per language) and the directory of the files.

The right column names the test of TheliaLibrary that covers the behaviour today. "none" means the Thelia side
gets its test first, so that the contract describes what runs and not what is assumed.

### Intake

| Behaviour | Test today |
|---|---|
| The type is read from the content. The submitted name and extension are ignored | `LibraryImageFileNamerTest` |
| Accepted: BMP, GIF, JPEG, PNG, WebP, SVG; videos MP4, QuickTime, WebM. Stored extension: `bmp`, `gif`, `jpg`, `png`, `webp`, `svg`, `mp4`, `mov`, `webm` | `LibraryImageFileNamerTest` |
| Any other type is refused with an error that names it | `LibraryImageFileNamerTest` |
| A raster that does not decode, or decodes as another type than the one detected, is refused | `LibraryImageFileNamerTest` |
| A video is not decoded; a text file named as a video is refused | `LibraryImageFileNamerTest` |
| A refusal writes nothing and leaves an existing image as it was | `Integration/SvgStorageTest` |
| Width, height, weight and MIME type are read from the file | `Integration/SvgDeliveryTest` |
| A video keeps no dimensions | none |
| No ceiling on the weight or the dimensions of a raster or a video: the CMS applies its own before the port | none |

### Name, place, record

| Behaviour | Test today |
|---|---|
| Stored name: 20 random hexadecimal characters, a dot, the extension read from the content | `LibraryImageFileNamerTest` |
| One directory holds every file; the adapter says where | none |
| That directory runs no script, and serves `.svg` with `nosniff` and a sandbox policy | `MediaServingContract::testADrawingIsSentUnderASandboxPolicy`, `testAPictureIsSentUnderItsOwnTypeAndNotSniffed`, `testServingADrawingStoresNoVariant` |
| Fields: file name, MIME type, width, height, weight, decorative (false by default); title, alternative text and caption per language | none |
| A record whose MIME type is a video type is a video | `Integration/VideoRouteTest` |
| Updating an image that does not exist is an error | none |

### Address and variants

| Behaviour | Test today |
|---|---|
| Image: `/image-library/{id}/{region}/{size}/{rotation}/{quality}.{format}`. Video: `/video-library/{id}.mp4`. An image with no file has no address | `MediaServingContract::testADrawingIsServedAsStoredUnderSvg`, `testAVideoIsServedAsStoredUnderItsAddress`, `testARecordWithNoFileIsNotFoundAsAnImageAndAsAVideo`; `Integration/SvgDeliveryTest`, `Integration/VideoRouteTest` |
| Region: `full`, `square`, `x,y,w,h` in pixels, `pct:x,y,w,h`. Refused: negative value, zero width or height, leading zero, more than 5 digits, a start at 100 % or more, an extent above 100 % | `MediaVariantsContract::testARegionIsReadFromTheRequest`, `testARegionThatIsNotValidIsRefusedAndWritesNothing`, `testASquareRegionIsTakenFromTheMiddleOfTheLongerSide`; `ImageVariantRequestTest` |
| Size: `max`, `pct:n`, `w,h`, `w,`, `,h`, with `^` (enlarge), `!` (keep the ratio), `*` (margins); one side alone (`w,`, `,h`) is accepted, its result left out of the contract (Thelia gives a square, IIIF keeps the ratio; the CMS always asks both sides or `w,!`). Refused: zero, leading zero, a modifier twice, `*` with one side, with `max` or with `pct` | `MediaVariantsContract::testASizeIsReadFromTheRequest`, `testASizeThatIsNotValidIsRefusedAndWritesNothing`; `ImageVariantRequestTest` |
| Rotation: 0 to 360, two decimals at most, `!` in front mirrors | `MediaVariantsContract::testARotationIsReadFromTheRequest`, `testARotationThatIsNotValidIsRefusedAndWritesNothing`, `testARotationTurnsClockwiseAndABangMirrorsLeftToRight`; `ImageVariantRequestTest` |
| Quality: `default`, `color`, `gray`, `bitonal`; only `gray` changes the image. Format: `jpg`, `jpeg`, `png`, `gif`, `jp2`, `webp`; `jp2` is left out of the contract (Thelia answers 500 with GD) | `MediaVariantsContract::testOnlyTheGrayQualityChangesTheColours`, `testAQualityThatIsNotKnownIsRefusedAndWritesNothing`, `testAFormatIsReadFromTheRequest`, `testAFormatThatIsNotServedIsRefusedAndWritesNothing`; `ImageVariantRequestTest` |
| Without `^`, a size larger than the source is refused. With `^`, the longest side stops at the larger of twice the source and 2 000 px | `MediaVariantsContract::testWithoutTheEnlargeModifierASizeAboveTheSourceIsRefusedAndWithItTheCeilingIs2000Pixels`, `testTheCeilingOfAnEnlargementIsTwiceTheSourceWhenThatIsMoreThan2000Pixels`; `ImageServiceFormattedImageTest` |
| A region that starts outside the image is refused; one that overflows is cut at the edge | `MediaVariantsContract::testARegionIsReadFromTheRequest` (overflowing cases), `testARegionThatIsNotValidIsRefusedAndWritesNothing` (starts outside); `ImageServiceFormattedImageTest` |
| A variant is stored at its first request and served from the store afterwards. At most 100 are stored per image; the next ones are served and not kept | `MediaVariantsContract::testAVariantIsStoredAtItsFirstRequestAndNotAgain`, `testASecondRequestIsServedFromTheStoreAndNotMadeAgain`, `testTheVariantsOfAnImageAreKeptUpToAHundredAndTheNextOnesAreServedAndNotKept`, `testTheCeilingOfAHundredVariantsIsPerImage`; `ImageServiceFormattedImageTest` |
| A refused request (400) writes nothing | `MediaVariantsContract::testARefusedRequestLeavesTheStoredVariantsAsTheyWere` and the `…IsRefusedAndWritesNothing` cases; `ImageServiceFormattedImageTest` |
| Unknown id, image with no file, video asked as an image: 404 | `MediaServingContract::testAnUnknownImageIsNotFound`, `testAnUnknownVideoIsNotFound`, `testARecordWithNoFileIsNotFoundAsAnImageAndAsAVideo`, `testAVideoAskedAsAnImageIsNotFound`, `testAnImageAskedAsAVideoIsNotFound`; `ImageServiceFormattedImageTest`, `Integration/VideoRouteTest` |
| An SVG is served as stored, under `.svg` only, with a sandbox policy. An SVG asked in another format, or a raster asked as `.svg`: 400 | `MediaServingContract::testADrawingIsServedAsStoredUnderSvg`, `testADrawingAskedInAnotherFormatIsRefused`, `testARasterAskedAsSvgIsRefused`, `testADrawingIsSentUnderASandboxPolicy`; `Integration/SvgDeliveryTest` |

### Replacement, deletion, tags

| Behaviour | Test today |
|---|---|
| Replacing keeps the id, the tags and the title when none is given; the file gets a new name and the metadata are read again | `Integration/SvgStorageTest` |
| Replacing removes the old file and the stored variants | `MediaVariantsContract::testReplacingTheFileRemovesTheOldFileAndTheStoredVariants` |
| Deleting removes the file, the stored variants, the record and its tag links; an unknown id answers false | `MediaVariantsContract::testDeletingTheRecordRemovesItsFileAndItsStoredVariants` (file and variants; record and tag links: `MediaLibraryContract`) |
| Deleting does not check that the image is in use | none |
| A tag has a title per language and a colour; two tags may bear the same title | none |
| Tagging an image does not check that the pair exists already | none |

### Cleaning of an SVG

| Behaviour | Test today |
|---|---|
| Refused, each with its reason (seven): internal DOCTYPE subset, `ENTITY` declaration, not UTF-8, malformed XML, a root that is not `svg`, more than 5 MB or 50 000 elements, no usable dimension | `SvgSanitizerTest` |
| Removed and reported: elements and attributes outside the allowed list, the seven animation elements, remote references, remote references in styles (`style` and presentation attributes with a `url()` outside the document, `@import`, `image-set()`, a CSS escape: the attribute alone, a `<style>` as a whole), comments, processing instructions, child elements of `title` and `desc` | `SvgSanitizerTest` |
| Added and reported: the SVG namespace when it is missing; a `viewBox` computed from an absolute `width` and `height` | `SvgSanitizerTest` |
| Six kinds of change, each with what it concerns: the comments first, then the namespace added, the others in the order of the document, then the remote styles in the order of the document, the `viewBox` added last | `SvgSanitizerTest` |
| A document that needs no change keeps its exact bytes; the cleaned document replaces the upload only when it differs | `SvgSanitizerTest`, `Integration/SvgStorageTest` |
| Dimensions: the `viewBox`, else `width` and `height` in absolute units turned into pixels; stored rounded, 1 at least. Percentages alone are refused | `SvgSanitizerTest`, `Integration/SvgDeliveryTest` |

### Lists

Asked by the screens of the library, which sort, narrow and page what the CMS holds. The port answers on a set
of ids the core gives (the images of the CMS, the icons left out), so that no other table of the CMS is joined
to the tables of the library.

| Behaviour | Test today |
|---|---|
| Narrowing keeps the order of the ids given and leaves out an id the library does not hold | none |
| By kind: the videos or the images | `MediaListScreenTest::testTheTypeNarrowsTheListAndCombinesWithTheTagTheSearchAndThePages` |
| Decorative or not | none |
| A text found in a title, an alternative text or a caption, in any language, whatever the case | `MediaListScreenTest::testTheSearchReadsTheDescriptionAndTheCaption` (one language, one case) |
| Undescribed in a language: not decorative, no alternative text there that is not blank, not a video | `MediaListScreenTest::testToDescribeListsWhatSaysNothingInTheLanguageEdited` |
| One page by newest, oldest, weight (heaviest first, then newest) or title (in the language, then the fallback one, blank counting as missing, then the stored file name; equal titles by ascending id) | `MediaListScreenTest::testTheListIsOrderedAsAsked` (the fallback language, a blank title and equal titles: none) |

### Settled on 2026-11-20

- The allowed elements and attributes of an SVG are written in the contract tests (see "Decided").
- An animated GIF is accepted, and a variant of it is a valid image; the animation is left out.
- The title of an image created without one is the name its file was submitted under.
- The allowed variants of a host are not part of the port.
- The addresses of a record are built by the core (`MediaAddresses`): the contents of pages keep them, so no
  adapter serves others.
- The Symfony adapter cleans an SVG with code of its own, written from the contract tests: `enshrined/svg-sanitize`
  is under GPL-2.0-or-later and the bundle under LGPL-3.0-or-later (see "Decided").

- 2026-11-21: the references to a remote resource in a style are taken out and reported as external references. The
  removal is written once in the core (`RemoteStyleReferences::cleanWith()`) and both adapters go through it: the
  document is cleaned, its styles are read as it came, and a document that holds a remote style is cleaned again
  without it (TheliaLibrary rewrites some of these styles on its own terms).
- 2026-11-21: the variants and the serving have their contracts (`MediaVariantsContract`, `MediaServingContract`),
  written against Thelia seen from outside. Left out, as Thelia differs from IIIF or from the plan: the result of one
  side alone, `jp2`, the MIME type of a QuickTime or WebM video (Thelia serves `video/mp4` for all three).
- 2026-11-21: the Symfony adapter makes its variants with `liip/imagine-bundle`, filters built from each request, and
  keeps them under `variants/{id}/` of the media directory. Where the contract is silent it follows IIIF: one side
  alone keeps the ratio, `jp2` is served only when the driver writes it (a 400 otherwise), and a QuickTime or WebM
  video is served with its own MIME type. The host registers the bundle and calls `SymfonyRoutes::configure()`.

Left out of the contract: the links between an image and an item of the shop (`library_item_image`), the API
resources and the back-office endpoints of TheliaLibrary, its Twig functions, the IIIF description
(`info.json`), the columns kept for Thelia 2.

## Contract of the storage port (step 4)

What the contract tests of the storage port fix, read on TheliaCMS `main` at `d6c936f`. The module keeps 22 tables (29 with the 7 translation
tables, which follow their parent) on the Propel connection shared with the core. A port must give the same rows and the same guarantees.

### Aggregates, smallest first

| Aggregate | Tables | Written through | Files that query it directly |
|---|---|---|---|
| Page documents | `cms_page_document` | `Page/Document/PageDocumentWriter` | 2 |
| Module media | `cms_icon`, `cms_video_conversion` | `Media/Icon/IconNames` (raw SQL), `Media/Video/VideoConversions` | 3, and 2 with raw SQL on `cms_icon` |
| Generation ledger | `cms_page_generation` | `Generation/GenerationLog` | 4 |
| Versions and undo | `cms_page_revision`, `cms_item_revision`, `cms_content_step` | `PageRevisionStore`, `ItemRevisionStore`, `Content/Editing/ContentSteps` | 5 |
| Page types and tags | `cms_page_type`, `cms_tag` | `Page/PageTypeWriter`, `Page/PageTagWriter` | 5 |
| Menus | `cms_menu`, `cms_menu_item` | `Menu/Admin/CmsMenuWriter` | 6 |
| Scripts, components, skills | `cms_script`, `cms_component`, `cms_skill` | `CmsScriptAdminController`, `SiteComponentRepository`, `SkillRepository` | 6 |
| Catalogue item content | `cms_item_content` | `Catalogue/Admin/ItemContentRow`, through `ContentWriter` | 8 |
| Forms and answers | `cms_form`, `cms_form_field`, `cms_form_submission`, `cms_form_throttle` | `CmsFormWriter`, `SubmissionStore`, `Form/Throttle` (raw SQL) | 10, and 1 with raw SQL on the throttle |
| Page and its content | `cms_page`, `cms_page_content`, `cms_page_search` | `Page/Admin/CmsPageWriter`, `PageContentRow`, `PageContentTarget` | 41 |

The table is sorted by size. The order of the work is the one of step 4.

The two files with raw SQL on `cms_icon` are `Media/Icon/IconNames.php` and `Media/CmsMediaLibrary.php`. The
second holds one sub-query on that table (line 472) and otherwise reads TheliaLibrary only: it is handled at
step 3, behind the media port, and only that sub-query is left to this step.

### Translations and dates

| Behaviour | Test today |
|---|---|
| Translated text is read by setting the locale on the parent object, then calling the plain getter. A missing translation row reads as empty text, with no fallback (`Page/PublishedPageRepository.php:67-72`). A page with no published content row in the locale answers 404 (`Page/CmsPageViewListener.php:79-84`) | partly: `Page/PublishedPageCostTest` (empty title); the 404: none |
| The locales a page exists in are its `cms_page_content` rows, not its translation rows. Saving the settings creates the content row (`Page/Admin/CmsPageWriter.php:107-114`) | none |
| `created_at` and `updated_at` come from the Propel timestampable behaviour, to the second (TIMESTAMP columns). Publishing writes `published_at` and `updated_at` from one clock reading. A re-render and a translation follow keep `updated_at` (`Page/Admin/PageContentRow.php:94-100,109,132`). "Modified since publication" is `updated_at > published_at`, in SQL and in PHP (`Page/Admin/PageStatusCriteria.php:108`) | `Page/PageStatusCriteriaTest`, `Catalogue/ContentWriterTest`; partly: `Page/RenderPublishedCommandTest` (re-render only) |
| Dates are written and compared as PHP strings in the shop time zone (`Page/Admin/CmsPageAdminRepository.php:530-541`, `Search/PageSearch.php:48`). Two writers use another clock: `cms_icon` the database `NOW()` (`Media/Icon/IconNames.php:169`), the ledger `date()` (`Generation/GenerationLog.php:235`) | none |

### Transactions and concurrency

| Behaviour | Test today |
|---|---|
| These are atomic on the shared connection: settings save with the addresses of the page and its subtree (`CmsPageWriter.php:80-131`), publish (`Content/Editing/ContentWriter.php:191-212`), bin, restore, copy, purge, import (`ImportExport/SiteImporter.php:88-108`). 14 sites in 9 files open one. The bin deletes core `rewriting_url` rows in the same transaction (`CmsPageWriter.php:438-443`) | partly: `Page/PublishPipelineTest` (a refused publish leaves no trace) |
| Cache purge, activity log and deletion of document files happen after the commit, never inside (`ContentWriter.php:215`, `Page/TrashPurger.php:101`). Each integration test is already in a transaction, so "after the commit" is read as a depth equal to its value before the call | partly: `Content/ContentSideEffectsTest` (page and item publish only) |
| No row lock, no version column, no `FOR UPDATE` (none of FOR UPDATE, GET_LOCK, LOCK TABLES found). An undo step plays only if the stored draft equals the one it left (`Content/Editing/ContentSteps.php:132`). One generation per target and locale: read a `running` row, then insert, with no unique index, so two starts can both pass. A row silent for 1800 s becomes `interrupted` (`Generation/PageGenerator.php:144,217`, `GenerationLog.php:47,245-256,475-490`) | partly: `Generation/ContentUndoTest`, `Generation/GenerationRunTrackingTest`; no race test |
| The form rate limit is one `INSERT ... ON DUPLICATE KEY UPDATE`, then `LAST_INSERT_ID` read on the same connection (`Form/Throttle.php:58-76`). A unique violation is read from SQLSTATE 23000 (`Menu/Admin/UniqueViolation.php:28`, `Media/Icon/IconNames.php:178`) | partly: `Form/SenderBurstTest`, `Menu/LocaleMenuTest`, `Media/IconNamesTest`; window renewal after expiry: none |

### Deletion, structured columns, search

| Behaviour | Test today |
|---|---|
| A page goes to the bin with its subtree by setting `deleted_at`, and its addresses go at once (`CmsPageWriter.php:423-446`). The purge after the retention deletes it in code (`Page/TrashPurger.php:53-101`). A binned form keeps its unique code, and its answers still age out (`Form/Admin/CmsFormWriter.php:85-87`, `Form/SubmissionPurger.php:41`) | `Page/PageTrashTest` (bin), `Form/FormPurgeTest`; purge of pages: partly `Generation/ContentUndoTest` (steps only) |
| The database cascades: page contents, revisions, search, documents, form fields and answers, menu items, all translation rows. `SET NULL` for the tag of a page (`Config/schema.xml:147,180,202,225,379,474,514,778`). The code cascades where no key exists: undo steps, item contents on core delete events (`Catalogue/ItemDeletionListener.php:36-58`), files. Parent ids, menu targets and page type codes may dangle (`Menu/MenuTargetResolver.php:60-68`) | `Page/PageTagTest` (tag), `Generation/ContentUndoTest` (steps); database cascades and the listener: none |
| JSON sits in LONGTEXT columns and only PHP checks it: the document (`Content/Document.php:228`, depth 64), page fields (`Page/Field/PageFields.php:135`, depth 4), answers. The sanitizer reads at most 1,000,000 bytes of markup (`Content/Pipeline/PublishedContentSanitizer.php:94`) | none on the columns (unit tests of `Document` exist, not read) |
| The site connection is `utf8mb3`, so 19 models write four-byte characters as `&#N;` and read them back (`Storage/SupplementaryCharacters.php:20-26`, `Storage/EncodesSupplementaryCharacters.php:45-104`). The 10 other tables (item content and revision, steps, tag, component, skill, ledger, video, icon, throttle) have no guard | `Storage/EmojiRoundTripTest` (page, draft, revision, title); other tables: none |
| One `cms_page_search` row per page and locale is written in the publish transaction, from the title and the plain text (`Page/Admin/PageContentTarget.php:133-146`). Unpublishing keeps it; the query filters bin, visibility, window, publication and `noindex` in SQL (`Search/PageSearch.php:53-68`). InnoDB shows a FULLTEXT row only after the commit | `Search/PageSearchTest` (commits, `:35-40`) |

### What the code assumes of the ORM and of the engine

| Behaviour | Test today |
|---|---|
| MySQL or MariaDB only: activation refuses other drivers and servers under 5.6 or 10.0.5 (`TheliaCMS.php:584-598`). The FULLTEXT index is made at activation, not in `Config/TheliaMain.sql` (`TheliaCMS.php:612-626`). Raw SQL uses `MATCH AGAINST`, `ON DUPLICATE KEY`, `LAST_INSERT_ID`, `NOW()`, backticks. Update files use `information_schema` and `PREPARE`, and avoid `ADD COLUMN IF NOT EXISTS`, which MySQL lacks (`Config/update/2.2.1.sql`). MySQL 8 rounds a fractional second, MariaDB cuts it (`docs/developing.md:167`) | partly: `Search/PageSearchTest`, `Module/*MigrationTest`; the index creation alone: none |
| The instance pool shares objects: code sets the locale on a pooled object (`PublishedPageRepository.php:152`), calls `reload()` after writes (`Media/Admin/CmsMediaWriter.php:245`), clears the pool once in production (`Form/Admin/SubmissionRepository.php:120`). Tests clear it 83 times in 39 files. Statement counts come from the Propel connection wrapper in 10 test files (`Tests/Integration/CountsStatements.php:61-104`) and must stay flat as data grows | `Page/PageListingCostTest` and 9 others; a Doctrine counter: none |
| Writes go through Propel into tables the module does not own, in the same transaction: `rewriting_url` (10 files), the core settings (`getConfigValue`, 70 lines), reads of `library_image`, `ai_usage_log`, `lang`, `admin`, `category`, `product`. No key points to them (comments in `Config/schema.xml`). A port shares the one connection or loses the atomicity | none |

### To settle when the tests are written

- The stored form of four-byte text: settled by "Four-byte characters" under "Decided". The Thelia adapter keeps writing `&#N;`
  through its models; the Symfony adapter stores the characters; the core reads them as they were written.
- The time zone: settled by "Dates of the storage" under "Decided".

### Settled with the tests (step 4)

The conventions, set on the page documents (lot A, 2026-11-22):

- One unit of work per host, `Storage/Transactions` of the core, on a `TransactionBoundary` per adapter: the Propel
  connection of Thelia, the DBAL connection of the application. The storage of every aggregate and the addresses of
  the pages write through it. A run inside a run joins it; a failure rolls the whole unit back and goes on up. An
  effect asked with `afterCommit()` (cache purge, activity log, deletion of a file) runs once the outermost run has
  committed, in the order asked, at once outside any unit, never after a rollback. "Outermost" counts the units of
  `Transactions`: a transaction an adapter opens on its connection by itself is not seen. A failure inside a nested
  run that the outer work catches is left out: Propel then fails the outer commit, DBAL (savepoints) commits the
  outer work alone. `TransactionsContract`, on both adapters, outside the transaction of the suite: a commit is
  seen from another connection.
- A repository of the core gives immutable objects. Texts by locale (`PageDocumentText`): a language with no row
  reads as nulls, never as another language. Writing a language replaces what was written in it, and no text is
  stored without its parent. Dates from `StoredTime` (clock of the core, to the second, time zone of PHP), so a
  test that fixes the clock fixes what is stored; on Thelia the adapter sets them itself rather than leaving them
  to the timestampable behaviour. `PageDocumentsContract`, on both adapters.
- The tables of a Symfony host are those of `Config/TheliaMain.sql`: the demonstration host plays the file into a
  database of reference on the same server and compares columns, indexes, keys and options, table by table
  (`demo/tests/Storage/StorageSchemaTest`). Each lot adds its tables to the list compared. Two differences are
  allowed, by name: DBAL adds an index behind a key on its columns alone, even where the primary key starts with
  them (`cms_page_document_i18n`); a key to a table the adapter does not hold yet comes with that table
  (`cms_page_document` to `cms_page`, with the page). DBAL has no TIMESTAMP type: the column is a DATETIME to
  Doctrine, created as TIMESTAMP by its definition, which the comparison of schemas leaves out.
- Whether the page exists or is in the bin is read on the page, by the code of the documents, until the page has
  its repository (lot J).
- Each case was seen red under a sabotage of each adapter (73 mutations, the core played on both). On Thelia, the
  unique stored name under a sabotage of the environment of the test (index dropped, then put back): the schema of
  a Thelia site is the one of `TheliaMain.sql`, no code of the adapter makes it. One mutation of the Symfony
  adapter changes nothing a test can see: a text written without its document, which the key refuses anyway.

The media of the module (lot B, 2026-11-22):

- `Media/Icon/IconNameRows` holds `cms_icon`: one name per image, one image per name. A name another image holds is
  refused with `IconNameTakenException`, by the unique index, also when another request took it a moment before;
  the adapters turn the unique violation into it (SQLSTATE 23000 on Propel, `UniqueConstraintViolationException`
  on DBAL), so `IconNames` reads no SQLSTATE any more. Naming an image again with its name changes nothing, its
  dates included. `NOW()` is gone: the dates come from `StoredTime`. Whether the image is still in the library
  stays the business of `IconNames`, which asks the library.
- `Media/Video/VideoConversionRows` holds `cms_video_conversion`: one conversion per video, `VideoConversion`
  read through `VideoConversion::stored()` (a status no version writes reads as failed, an unknown reason as
  none). Queueing a video again starts its conversion again under the same id, without reason nor detail; its
  poster stays until the next one is taken. `VideoPoster` reads through this port (an instance service
  since lot 5C; it was static, on the Propel adapter).
- The sub-query on `cms_icon` that `Media/CmsMediaLibrary.php` held is gone since step 3: no file of the module
  queries `cms_icon` or `cms_video_conversion` outside the two `Propel*` adapters.
- The text of a failed conversion (`detail`) is not guarded for four-byte characters on Thelia, as before: the
  model of `cms_video_conversion` is one of the ten without the guard (see above).
- Each case was seen red under a sabotage of each adapter (43 mutations on Symfony, 29 on Thelia) and the reading
  of a stored row under a sabotage of `VideoConversion::stored()` (3).

The ledger of the calls (lot C, 2026-11-22):

- `Generation/Ledger/GenerationLedger` holds `cms_page_generation`: `LedgerValues` (every column but the id and the
  dates; the JSON columns and the DECIMAL cost as the strings the table holds), read back as `LedgerEntry`. The
  columns of each value are written once, in `LedgerColumns`, for both adapters. The newest first means by
  creation date, then by id. A write stamps the dates from `StoredTime`; the interruption of a call silent for
  `GenerationLog::STALE_AFTER` keeps them, as the update by query of Propel did. `touch()` and the interruption
  read the clock of the core, no longer `date()` nor `time()`.
- `GenerationLog` keeps what is not storage: the JSON of a brief, the provenance, the name of the starter (the
  administrators of Thelia, until the access port answers it). `interruptStale()` is a method of the service, no
  longer static; `ComponentCandidates` and `TranslationBackfill` read the ledger through the port.
- One running call per target and language is not made certain here (decided on 2026-11-22): the code that starts
  a call reads `latestRunning()` and then adds a row, as TheliaCMS does today. The certain refusal is a lot of its
  own, a fix of TheliaCMS first, then merged here. It is made certain by the merge of TheliaCMS 2.42.3: see the
  block "The certain refusal of a second generation", below.
- `Generation/PromptPurger.php` keeps its SQL on `cms_page_generation`: it joins `ai_usage_log` of the core, which
  the AI port reads at step 7. It is the only file outside `PropelGenerationLedger` that names the table.
- Each case was seen red under a sabotage of each adapter (39 mutations on Symfony, 22 on Thelia and the core),
  but the keys of the comparison of schemas: the table has none.

The menus (lot D, 2026-11-23):

- `Menu/Storage/MenuRows` holds `cms_menu`, `cms_menu_i18n`, `cms_menu_item` and `cms_menu_item_i18n`: 24 named
  gestures, `StoredMenu` and `StoredMenuEntry` read back (texts `array<locale, ?string>` from every row, dates
  `?DateTimeImmutable`), `MenuEntryValues` written. A menu is told apart by its code and the language that reads it
  alone, the shared menu having none (`StoredMenu::SHARED`, `''`, in the core). Served is the menu detached for the
  language, else the shared one. The target of an entry (type as a string, id, address) and its parent are stored as
  given and never checked: `MenuTargetType` and `MenuTargetResolver` stay in the Thelia adapter, the resolver takes a
  `StoredMenuEntry` and still reads pages and the catalogue (page aggregate: lot J). A language with no row reads as
  null, no fallback. A write stamps both dates of what it adds and `updated_at` of what it changes; `labelEntry()`
  and `setPositions()` for an entry whose position stays leave the dates.
- A code holds one menu per language: a second one is refused with `MenuLocaleTakenException`, built by each adapter
  from the unique index (`UniqueViolation` of the core on Propel, `UniqueConstraintViolationException` on DBAL), also
  when another request took the code a moment before. `CmsMenuWriter` maps it to its `\DomainException`
  messages; `UniqueViolation` stays, used by the Propel adapter.
- What stays in the services, on top of the port: shared and detached menus, depth by `MenuTree`, the copy of the
  entries with their parents remapped (`CmsMenuWriter::copyEntries()`, from `entries()`, `addEntry()`, `fileUnder()`),
  the next position, cache, HTTP purge, activity log. Writes that were in a Propel transaction run in
  `Transactions::run()`; cache, purge and log go through `afterCommit()`. `MenusStep` (import) and `KindContents`
  (adoption of a page) call the port inside the transaction they already open on the shared connection.
  `MenuSeeder`, played at activation without a container, builds `PropelMenuRows` itself and still reads
  `LangQuery`. `CmsMenuRepository` and `CmsMenuProvider` read through the port; `SampleRecords` and
  `CmsPartialController` read `sharedMenus()` and so take a `StoredMenu`.
- Left on the models until lot K: `Generation/DocumentChecker.php` (ids of the menus), `ImportExport/SiteExporter.php`
  (export of menus and entries) and the 19 guarded models, which Propel still needs; only `PropelMenuRows` writes
  through them, so four-byte texts keep their `&#N;` form there, and DBAL stores them as they are.
- The Symfony tables are those of `TheliaMain.sql` (`DbalMenuRows::withTables()`, `CmsTables::flag()` for the
  TINYINT(4) columns). The comparison of schemas leaves out, by name, the indexes DBAL adds behind a key on its
  columns alone: on `cms_menu_i18n` and `cms_menu_item_i18n` (primary key `id, locale`) and on `cms_menu_item`
  (`menu_id`, which the composite index starts with).
- `MenuRowsContract` (42 cases) is played by `PropelMenuRowsTest`, `DbalMenuRowsTest` and the double
  `InMemoryMenuRows`. After a refusal a case only reads: on Thelia the failed write marks the transaction of the
  test. Texts are compared with `assertSame`: `assertEquals` reads a null as an empty text.
- Each case was seen red under a sabotage of each adapter (92 mutations on Symfony, 64 on Thelia, the core played on
  both): `var/measure/sabotage-storage-4d.py`. Two mutations first stayed green, a null title and a null label
  read as empty, because the case compared with `assertEquals`; the cases were tightened. The double is not
  sabotaged.

The scripts, components and skills (lot E, 2026-11-23):

- Three ports, one per aggregate, each with `final readonly` objects read back (`Stored*`) and written (`*Values`):
  `Script/Storage/ScriptRows` (`cms_script`: `all()`, `activeIn(placement)`, `find()`, `add()`, `change()`, `remove()`),
  `Content/Site/Storage/ComponentRows` (`cms_component`: by code, by status, by id, `add()`, `rewrite()`,
  `setStatus()`, `remove()`) and `Skill/Storage/SkillRows` (`cms_skill`: `all()`, `find()`, `add()`, `write()`,
  `setBody()`, `moveTo()`, `reship()`). None has a translation table. The JSON columns (`props`, `sample`,
  `provenance`) and the long texts are the strings given, never decoded by the port; the author columns are the
  integers given (`null` stays `null`); a write stamps the dates from `StoredTime`, `updated_at` on every change,
  `created_at` and the creator never again. A change of an unknown row changes nothing.
- The unique `code` of a component and of a skill: a second one is refused with `ComponentCodeTakenException` or
  `SkillCodeTakenException`, built by each adapter from the unique violation (`UniqueViolation` on Propel,
  `UniqueConstraintViolationException` on DBAL), also when another request took the code a moment before.
  `SiteComponentRepository` maps it to the `InvalidSiteComponentException` message it always gave. On Propel the
  exception is raised only when the code is then found in the table: the key of `generation_id` refuses with the
  same SQLSTATE (23000), and a mark of a call the ledger does not hold must not read as a code taken
  (`ComponentRowsContract::testAMarkOfACallTheLedgerDoesNotHoldIsRefusedButNotAsATakenCode`).
- `generation_id` is stored as given and never checked by the adapter; the database sets it null when the row of the
  ledger goes (`ON DELETE SET NULL`, kept in the Symfony table, compared by `StorageSchemaTest`), and the contract
  plays that on both adapters (`testTheMarkOfACallGoesWhenTheRowOfTheLedgerGoesAndOnlyThen`). A component that
  saves again without a mark leaves the mark it has: that rule stays in `SiteComponentRepository`, which reads the
  row first.
- What stays in the services: the sowing of the shipped skills from `skills/` at the first read, the template
  folders and the reading of the files (`SkillRepository`, `SkillFiles`: step 7); the choice of `draft` or `ready`,
  the checks of a component, the rule that a code never changes (`SiteComponentRepository`); the consent gate and
  the placement of a snippet (`ScriptRenderer`, `CmsScriptAdminController`). A snippet keeps its place as the string
  stored: mapping it to `ScriptPlacement` is the business of the code that reads it. No write of these three
  aggregates ran in a Propel transaction, so none runs in `Transactions::run()` yet.
- Left on the models until lot K: `Media/Admin/MediaUsageFinder.php` and `Media/Icon/IconCitations.php` (raw SQL on
  `cms_component`); `Generation/Component/SampleRecords.php`, `Generation/DocumentChecker.php`,
  `ImportExport/SiteExporter.php` and `ImportExport/SiteImporter.php` name none of the three models. The import step
  `ComponentsStep` writes through `SiteComponentRepository` and so through the port.
- Four-byte characters are left out of the three contracts, as is the case of a code (the engine compares the codes
  without regard to it, as the unique index does; the double in memory does not claim to). The three tables are among
  the ten without the `&#N;` guard on Thelia (see "What the code assumes"): the Thelia adapter writes through the
  models as before, no guard added, and the Symfony adapter stores what it is given. What the `utf8mb3` connection of
  a Thelia site does with such a character in these tables is not measured here.
- The Symfony tables are those of `TheliaMain.sql` (`DbalScriptRows`, `DbalComponentRows`, `DbalSkillRows`,
  `withTable()`, `CmsTables::flag()` for the TINYINT(4) columns; the component table is added after the ledger, whose
  key it holds). `StorageSchemaTest` compares the three tables, the key of `cms_component` to `cms_page_generation`
  included, with no exception to list.
- `ScriptRowsContract` (11 cases), `ComponentRowsContract` (13) and `SkillRowsContract` (11) are played by
  `PropelScriptRowsTest`, `PropelComponentRowsTest`, `PropelSkillRowsTest` (Thelia), `DbalScriptRowsTest`,
  `DbalComponentRowsTest`, `DbalSkillRowsTest` (Symfony) and the doubles `InMemoryScriptRows`,
  `InMemoryComponentRows` (which refuses a mark of a call it does not hold, as the key does) and `InMemorySkillRows`.
  After a refusal a case only reads. Texts are compared with `assertSame`.
- Each case was seen red under a sabotage of each adapter (143 mutations on Symfony, 115 on Thelia, the
  core played on both): `var/measure/sabotage-storage-4e.py`. Three mutations of the Symfony adapter first stayed green (a status set to `ready` whatever it is given, and a
  body or a rank written into every skill instead of the one named, with an unknown code), because the cases only
  looked at the row asked for; the cases were tightened. On Thelia the schema is the one of the site, no code of the
  adapter makes it: the long text of a snippet, the two unique indexes and the key of `generation_id` were seen red
  under a change of the test database (column narrowed, indexes made plain, key dropped, then put back). The mutation
  of `UniqueViolation` of the core only shows on Thelia. The doubles are not sabotaged.

The forms and their fields (lot F1, 2026-11-23):

- `Form/Storage/FormRows` holds `cms_form`, `cms_form_i18n`, `cms_form_field` and `cms_form_field_i18n`: 21 named gestures,
  `StoredForm` and `StoredFormField` read back (texts by locale, `FormTexts` for the seven translated columns of a form,
  `FieldTexts` for the four of a field, a column written as null read as null, dates `?DateTimeImmutable`),
  `FormValues` and `FieldValues` written. A form is read by id or by code, `liveForm*` leaving the bin out and
  `form()`/`formByCode()` reading it; the fields come by position, then by id. A form in the bin keeps its code
  (`deleted_at`): `binForm()` stamps the deletion and the update, `restoreForm()` clears the one and stamps the other,
  `changeForm()` leaves the bin as it is. The recipients, the options of a field and its choices are the strings given,
  never decoded; `created_by` and `updated_by` are not read, no code writes them. A language with no row reads as
  null, no fallback; writing a language replaces what was written in it, the languages not named keep theirs.
  A write stamps both dates of what it adds and `updated_at` of what it changes, also when only a text changes
  (Propel stamped the parent only when one of its own columns changed); `arrangeFields()` leaves the fields whose
  position stays, dates included.
- Two refusals, built by each adapter from the unique index: `FormCodeTakenException` (the code, a form in the bin
  included) and `FieldNameTakenException` (one name per form). On Propel the second is raised only when the name is
  then found in the table: the key of `form_id` refuses with the same SQLSTATE (23000), and a form that does not exist
  must not read as a name taken (`FormRowsContract::testAFieldOfAFormThatDoesNotExistIsRefusedButNotAsANameTaken`).
  `CmsFormWriter` maps both to the `\DomainException` messages it always gave and no longer checks first: the index
  answers, also when another request took the code a moment before.
- What stays in the services: the retention and the settings the form screen normalises, the type and the choices of a
  field (`CmsFormWriter`), the definition a page shows (`FormCatalog`), the mail (`SubmissionMailer`), the next position
  of a new field (asked of the port). `CmsFormWriter` writes in `Transactions::run()`; cache purge and activity log
  go through `afterCommit()`. `CmsFormRepository`, `FormCatalog`, `SubmissionPurger` (every form, the bin included, so
  that a deleted form keeps ageing out its answers), `KindContents` (a page a form links to cannot be adopted),
  `FormsStep` (import), `SampleRecords`, `SearchFormsTool`, `CmsPartialController` and the answer screens read through
  the port; the admin screens now take a `StoredForm`, and the templates read the title in the language of the
  screen (`cms_form_title`, `FormRow::title()`, `FieldRow::label`), proved by `FormScreensTest`.
- Left on the models until lot K: `Generation/DocumentChecker.php` (ids of the forms) and `ImportExport/SiteExporter.php`
  (export of forms and fields). `Webhook/SubmissionPayload.php` reads the code of the form through `PropelFormRows` (a
  payload built by the core of Thelia, with no container); it names no form model. Everything about the answers
  (`CmsFormSubmission*`, `Throttle`) stays on the models for lot F2.
- The four models are among the nineteen guarded ones, and `PropelFormRows` writes through them. The connection of the
  test host carries four-byte characters on its own (`EmojiRoundTripTest` skips its premise), so a round trip of such
  characters passes with or without the guard: the contract plays it (titles, labels, choices, recipients, options)
  and the removal of the guard from each of the four models stays green, by name, as an equivalent mutation here.
- The Symfony tables are those of `TheliaMain.sql` (`DbalFormRows::withTables()`, `CmsTables::flag()` for the TINYINT(4)
  columns, `CmsTables::timestamp()` for `deleted_at`). `StorageSchemaTest` compares the four tables with no key to list;
  the indexes DBAL adds behind a key on its columns alone are named: `cms_form_field` (`form_id`, which the composite
  indexes start with), `cms_form_i18n` and `cms_form_field_i18n` (primary key `id, locale`).
- `FormRowsContract` (40 cases) is played by `PropelFormRowsTest`, `DbalFormRowsTest` and the double `InMemoryFormRows`
  (which refuses a field of a form it does not hold, as the key does). After a refusal a case only reads. Texts are
  compared with `assertSame` over the properties of the text (`assertEquals` reads a null as an empty text).
- Each case was seen red under a sabotage of each adapter (166 mutations on Symfony, 124 on Thelia, the core played on
  both): `var/measure/sabotage-storage-4f1.py`. Ten mutations of the Symfony adapter, one of the core and two of the Thelia
  adapter first stayed green (a text null read as empty, a restore of every form, a text of a field read from another
  language, a change of an unknown form or field that adds a row), because the cases compared with `assertEquals` or
  never held a second form in the bin or counted the rows; the cases were tightened. On Thelia the cases that the
  schema alone holds were seen red under a change of the test database (unique code and unique name made plain, then the
  three cascades dropped, then put back; `SHOW CREATE TABLE` of the four tables identical but for the counters). The
  mutation of `UniqueViolation` of the core only shows on Thelia, the four removals of the guard are the equivalent
  ones above. The double is not sabotaged.

The answers and the rate limit (lot F2, 2026-11-23):

- Two ports in `Form/Storage/`. `SubmissionRows` holds `cms_form_submission`: 14 named gestures, every one naming
  the form (an answer of another form is never reached): `add()` (stored as `new`, dates from `StoredTime`),
  `find()`, `selected()` (by id), `page()` (newest first by creation date, then id), `count()`, `each()` (the export:
  the ids first, then the rows a batch of `SubmissionRows::BATCH`, 500, at a time, so an answer arriving meanwhile
  neither shifts nor doubles one), `countsByDay()`, `dataOf()` (the JSON as stored, by id, a batch at a time: the port
  never decodes it), `changeStatus()`, `remove()`, `countCreatedBefore()` and `removeCreatedBefore()` (retention, the
  date itself left out), `countAll()` and `countSince()` (the dashboard, every form, the bin included). Filters and
  order are in the port, as the media port did at step 3: `SubmissionCriteria` (statuses as stored, a part of the
  email, first and last day both included whatever the time of the dates given, ids; an empty list of statuses or ids
  keeps none), read back as `StoredSubmission` (the status is the string stored; reading it as a status of the
  product stays with `SubmissionRepository`), written as `SubmissionValues`. `email`, `data` and `ip_hash` are the
  strings given. A status change touches only the answers that have another status and stamps their `updated_at`;
  the others keep their dates. An answer of a form that does not exist is refused by the key of `form_id`, with
  the error of the storage (no exception of the port: nothing maps it).
- `ThrottleCounter` holds `cms_form_throttle`: `hit(scope, subject, now, windowSeconds)` gives the count of the
  window the hit falls in, `countClosed()` and `removeClosed()` the purge (`expires_at <= now`). A hit is ONE
  statement on each adapter, `INSERT ... ON DUPLICATE KEY UPDATE`, serialised by the primary key `(scope, subject)`,
  and the count is read back on the same connection (`LAST_INSERT_ID(expr)`, then `SELECT LAST_INSERT_ID()`): Propel
  on its write connection, DBAL by `executeStatement()` then `fetchOne()` on the one `Connection`. A hit at or after
  the closing opens a new window at one, closing `windowSeconds` after the date given; a hit inside the window keeps
  the closing it found. The dates are those of `StoredTime` (strings in the time zone of PHP, the date given by the
  caller, never `NOW()`). `Form/Throttle` stays the service of the Thelia adapter (keyed hash of the subject, the
  limit, the minimum window of one second) and calls the port; it passes the clock of the core instead of
  `new \DateTimeImmutable()`.
- Behaviour that changes: the window renewal after expiry, which the plan said had no test, is now held by the
  contract (`testAHitAtTheClosingOfTheWindowOpensANewOne`, `testAHitLongAfterTheClosingOpensANewWindowAtOne`). The
  dates of an answer come from the clock of the core and not from the timestampable behaviour (the same instant, to
  the second; a test that fixes the clock fixes them). A bulk deletion of answers is one `DELETE` instead of one per
  model. The webhook of an answer kept reads the model back by its id (`Webhook/SubmissionWebhook`: the payload of the
  core is built from a Propel model, the port hands out ids only). `LIKE` on the email keeps the `%` and `_` of the
  engine, as before.
- Writes that ran in no Propel transaction (an answer, a status, a deletion, a hit) still run in none:
  `Transactions::run()` is not used here, nothing was atomic across two of them. Mail, webhook and activity log stay
  where they were (after the write of the answer; the log in the controllers).
- Left on the models until lot K: nothing of this lot (`DocumentChecker`, `SiteExporter` and `SampleRecords` name
  neither table). `Webhook/SubmissionPayload.php` and `Webhook/SubmissionWebhook.php` name `CmsFormSubmission`: the
  payload of the webhooks of the core is bound to a Propel model, so both stay in the Thelia adapter.
  `Throttle`, `SubmissionPurger` and `SubmissionRepository` now name no model and no connection; they were not moved
  to the core in this lot: a move of files left open for the end of step 4.
- Four-byte characters: `CmsFormSubmission` is one of the nineteen guarded models and `PropelSubmissionRows` writes
  through it as before, so such characters keep their `&#N;` form on Thelia and DBAL stores them as they are.
  `dataOf()` on Propel reads the column past the model, as `SubmissionRepository` did, and now decodes the
  references itself (fixed in this lot): until then the list, the search and the export of the answers showed
  `&#128512;` where `find()` showed the emoji. `PropelSubmissionRowsTest` proves it on a row stored as a Thelia site
  stores it; the contract leaves four-byte text out. `cms_form_throttle` has no guard (the subject is a hash). The
  connection of the test host carries four-byte characters on its own, so the removal of the guard stays green, by
  name, as an equivalent mutation.
- The Symfony tables are those of `TheliaMain.sql` (`DbalSubmissionRows::withTable()`, after the forms whose key it
  holds; `DbalThrottleCounter::withTable()`; `CmsTables::timestamp()` for the dates of an answer, `DATETIME` for
  `expires_at`, `CHAR(64)` for the subject). `StorageSchemaTest` compares both tables; the one index DBAL adds is
  named: `cms_form_submission` (`form_id`, which the composite index starts with). The throttle table has none.
- `SubmissionRowsContract` (23 cases) is played by `PropelSubmissionRowsTest`, `DbalSubmissionRowsTest` and the double
  `InMemorySubmissionRows` (which refuses an answer of a form it does not know, as the key does); `ThrottleCounterContract`
  (7 cases) by `PropelThrottleCounterTest`, `DbalThrottleCounterTest` and `InMemoryThrottleCounter`. After a refusal a
  case only reads. The race is proved apart, with twenty processes on one fresh counter, each on its own connection,
  the counts they get back being exactly 1 to 20: `SenderBurstTest` (through the rate limiter, what gets through)
  and the new `Integration/Form/ThrottleRaceTest` on Thelia, `demo/tests/Form/ThrottleRaceTest` on Symfony (pcntl
  in the DDEV container; each test skips without it).
- Each case was seen red under a sabotage of each adapter (92 mutations on Symfony, 75 on Thelia, 9 on the core and
  the service, 8 of them red): `var/measure/sabotage-storage-4f2.py`. Two mutations that read the count by another
  route than the statement itself (a count read before the write, a `SELECT hits` after it) are in the list on both
  adapters and are red only under the processes: `SenderBurstTest` alone let the second through on Thelia (its
  assertion is a ceiling, and twenty quick processes seldom interleave), hence `ThrottleRaceTest`. Two mutations
  first stayed green on Thelia (the creation and the update date of a read answer swapped) because the case that read
  an answer back held two equal dates; the case of a status change now reads both. On Thelia the two cases that the
  schema alone holds (the refusal of an answer of an unknown form, the cascade) and the primary key of the counters
  were seen red under a change of the test database (key of `form_id` dropped, then the primary key of
  `cms_form_throttle`, then put back; `SHOW CREATE TABLE` of both tables identical but for the counter). Two mutations
  of the Symfony adapter first stayed green or broken (a status change without its guard, written with a quote the
  script ate; the options and the declaration of the table, which `StorageSchemaTest` holds) and were rewritten. The
  mutation of the scope left out of the key of the hash in `Throttle` is equivalent: the scope is part of the key of
  the row, so two scopes never meet. The guard removal above is the other one. The doubles are not sabotaged.

The versions and the undo steps (lot G, 2026-11-23):

- Two ports. `Page/Storage/PageRevisionRows` holds `cms_page_revision`: `add()`, `revisions()` (page, language and label; the
  latest first by creation date, then id; an offset and a limit, none meaning all), `find()` and `remove()`, every gesture
  naming the page and the language. The label null selects the publications and a label the drafts a generation replaced
  (`draft`), told apart exactly. The document, the HTML and the provenance are the strings given, never decoded; a revision is
  read back as the `Revision` of the core. `Content/Editing/Storage/ContentStepRows` holds `cms_content_step`: `add()`
  (`StepValues`, stored not undone), `latestDone()` (the step Undo plays: the highest id not undone, whatever the dates),
  `firstUndone()` (Redo: the lowest id undone), `markUndone()` and `markRedone()` (they rewrite the draft the step holds from
  before, or after, and stamp `updated_at`), `removeUndone()`, `keepLatest()` and `removeOfContent()` (kind and id, every
  language), read back as `StoredStep`. The stack is the kind as a string, the id and the language; pages and catalogue
  items share the table, the port stores the kind as given.
- The rule stays where it was: a step plays only if the stored draft equals the one it left (`ContentSteps::undo()` and
  `redo()` compare the draft read from the page with the document the port returns); no SQL carries it, so it did not move
  into the port. The pruning stays what the code did, now two gestures: `ContentVersions` lists beyond what is kept and
  removes one by one (20 publications, 5 drafts), `ContentSteps` asks `keepLatest()` for the last 30.
- What stays in the services: reading the draft a page holds (`PageRevisionStore::draftOf()`, the page aggregate: lot J), the
  section cut to 120 characters, the name of the author of a step (`StepView`, from the administrators of Thelia). The
  `RevisionStore` interface keeps the Propel connection it passes for `ItemRevisionStore`; `PageRevisionStore` leaves it
  aside, the port writes on the shared connection, which is the one of the transaction of the publication.
  `ContentSteps::write()` (undo and redo: the draft and the mark of the step in one unit) and `TrashPurger::purge()` now run
  in `Transactions::run()`; the deletion of the document files goes through `afterCommit()`, and the steps of the page are
  deleted by `removeOfContent()` in the same transaction, before the page, as before.
  `ItemContentRepository::forget()` routes its `CmsContentStep` use through the port (a constructor argument); its other
  two models stay for lot I.
- Four-byte characters: `CmsPageRevision` is one of the nineteen guarded models and `PropelPageRevisionRows` reads and writes
  through it, so the guard applies on every read (no read past the model, nothing to decode by hand); the contract plays a
  round trip, `PropelPageRevisionRowsTest` the spelled-out form in the table and a stored reference read back.
  `cms_content_step` has no guard on Thelia, as before; DBAL stores both as they are. A label with such characters is not
  found on Thelia (the filter is not spelled out); labels are the fixed `draft` or none.
- The Symfony tables are those of `TheliaMain.sql` (`DbalPageRevisionRows::withTable()`, `DbalContentStepRows::withTable()`,
  `CmsTables::flag()` for `undone`, `CmsTables::timestamp()` for the dates). `StorageSchemaTest` compares both tables; the key
  of `cms_page_revision` to `cms_page` comes with the table of the pages (allowed by name, as `cms_page_document`); no
  extra index on either table.
- `PageRevisionRowsContract` (12 cases) and `ContentStepRowsContract` (16) are played by `PropelPageRevisionRowsTest` and
  `PropelContentStepRowsTest` (Thelia), `DbalPageRevisionRowsTest` and `DbalContentStepRowsTest` (Symfony) and the doubles
  `InMemoryPageRevisionRows` and `InMemoryContentStepRows`. That the revisions go with their page is a key of the table and is
  played on Thelia only (`testTheRevisionsGoWithTheirPage`). Texts are compared with `assertSame`.
- Behaviour that changes: dates of a revision and of a step come from the clock of the core and not from the timestampable
  behaviour (the same instant, to the second); marking a step undone or redone stamps `updated_at` from the same clock. A
  revision's date is read as a `DateTimeImmutable` in the time zone of PHP. The purge of the bin and the undo of a draft no
  longer open a Propel transaction by hand.
- Left on the models: nothing outside the two Propel adapters names `CmsPageRevision` or `CmsContentStep`. `cms_item_revision`
  stays with lot I (`ItemRevisionStore`), as the decision of 2026-11-16 says.
- Each case was seen red under a sabotage of each adapter (122 mutations on Symfony, 110 on Thelia, 21 of them on the
  services that moved onto the ports), `var/measure/sabotage-storage-4g.py`. Twelve mutations of the Symfony adapter and
  ten of the services first stayed green (the lists of other stacks and other kinds held no step of a lower id, the first
  undone step was never told from a later one by its date, a list with no limit never held more than ten, a label compared by
  its start, a section never cut, a refused undo never read back, the steps of an item with the same id as a purged page
  never held); the cases were tightened and `ContentUndoTest` gained seven. Two mutations are equivalent: a `keepLatest()`
  that does not stop when the stack holds fewer steps than asked (the lowest id is then the one it keeps, nothing is below
  it), and the files of a purged page deleted before the commit instead of after it (only a rollback shows it, which no case
  provokes). On Thelia the cascade of the revisions was seen red under a change of the test database (key dropped, then put
  back; `SHOW CREATE TABLE` identical but for the counter). The double is not sabotaged.

The page types and the tags (lot H, 2026-11-23):

- Two ports. `Page/Storage/PageTypeRows` holds `cms_page_type` and `cms_page_type_i18n`: `codes()`, `has()`, `type()` and
  `types()` (read back as `StoredPageType`, texts per language), `fieldsOf()` (the serving path reads the fields alone),
  `add()` (the id, or null when the column takes the code for a held one), `describe()` (the values of the type, from
  `PageTypeDescription`, and the title and description of one language, the type created when the code is not held;
  null fields keep the ones the type has), `writeFields()` and `delete()`. `Page/Storage/PageTagRows` holds `cms_tag`:
  `all()`, `find()`, `findByName()`, `add()`, `rename()`, `recolor()` and `delete()`, read back as `StoredTag`; a name
  already taken is `PageTagExistsException`. A code and a name are compared as the column compares them (case and accents
  ignored: `utf8mb4_general_ci`), whatever characters they hold; both are unique, and the unique index is what refuses on
  Thelia (the write is tried; a refusal is read again before it is called a name already taken, as the pitfall of the
  foreign keys asks, though neither table has one).
- What stays in the services: whether a string is a code (`PageTypeCode::isValid()`, the default type that has no row,
  codes read from the table filtered again), the names normalized (`PageTagName`), the blank texts of a type left out, the
  activity log, the cache purges. `PageTypeWriter::delete()` runs in `Transactions::run()` (the models of the type, their
  addresses, the type), the document files and the log going through `afterCommit()`. `PageTagWriter::recolor()` reads the
  tag again by id, so a copy handed over before a rename no longer decides what changed. The `Propel` connection the
  callers hand over stays in the signatures, as in lot G: the rows write on the shared connection.
- What reads `cms_page` stays on `CmsPageQuery` in the services, for lot J (page aggregate): `PageTypeRepository`
  (`countPagesOfType()`, `pagesOfType()`, `pageCountsByType()`, `modelOf()`, `modelIds()`), `PageTagRepository` (`pagesOf()`,
  `countPagesOf()`, `pageCountsByTag()`), the models of a deleted type in `PageTypeWriter::delete()`, the detachment of the
  pages of a deleted tag and the purge of their caches. The detachment itself is held by the key `fk_cms_page_tag ... ON
  DELETE SET NULL`, which comes with the table of the pages on Symfony (`KEYS_TO_COME` is unchanged: no key leaves `cms_tag`).
  `PublishedPageRepository::withTag()` finds the tag by name through the port and reads the pages with `CmsPageQuery`.
  No service moves into `src/` in this lot: each still names a Propel connection or `CmsPage`.
- Four-byte characters: `CmsPageTypeDefinition` and `CmsPageTypeDefinitionI18n` are guarded models; `CmsTag` is not. The
  type adapter reads through the models, but `codes()` and `fieldsOf()` read with `select()` and decode by
  `SupplementaryCharacters::fromNumericReferences()`; `PropelPageTypeRowsTest` writes the stored form by `UPDATE` and reads
  it back through the port (every column, the code and the fields alone). `CmsTag` needs nothing: the connection of the
  test database carries four bytes, so the case on tags is a plain round trip, seen red when the adapter spells them out.
- The Symfony tables are those of `TheliaMain.sql`: `DbalPageTypeRows::withTables()` (with the key of the texts, cascading),
  `DbalPageTagRows::withTable()`, `unq_cms_page_type_code` and `unq_cms_tag_name`, declared by `StorageTableListener`;
  `StorageSchemaTest` compares the three tables, the index DBAL adds behind the key of the texts is listed with the others.
- `PageTypeRowsContract` (23 cases) and `PageTagRowsContract` (20) are played by `PropelPageTypeRowsTest` (+5 cases of
  its own: the spelled-out form, a stored reference, a code stored as a reference, the index, a code too long) and
  `PropelPageTagRowsTest` (+4: four bytes, the detachment of the pages by the key, the index, a name too long) on Thelia,
  `DbalPageTypeRowsTest` and `DbalPageTagRowsTest` (+1 each) on Symfony, and the doubles `InMemoryPageTypeRows` and
  `InMemoryPageTagRows` (they fold case and accents as the column does, `Tests/Support/GeneralCollation`). A refusal is
  told by a null (`PageTypeRows::add()`) or by the exception of the port; after one a case only reads. `PageTaxonomyServicesTest`
  (20 cases, Thelia) holds what the services do around the rows. Texts are compared with `assertSame`.
- Behaviour that changes: the dates of a type and of a tag come from the clock of the core (not from the timestampable
  behaviour), to the second; describing a type or writing its fields now always stamps `updated_at` (Propel left a save that
  changed nothing alone); `PageTypeWriter::add()` and `PageTagWriter::add()` return the id of the type / a `StoredTag` and no
  model; `PageTagWriter::rename()` no longer reads the name first: the unique index refuses, and the port tells it. The
  callers of the tag (`CmsTagAdminController`, `CmsPageBulkController`, `PageListPresenter`, `LinkedPagesFinder`,
  `PageTaxonomy`) read `StoredTag` properties. Propel 2 does not take a `%` or a `*` of a code or a name for a pattern
  (verified by the contract, which would turn red); no workaround was needed.
- Left on the models: `ImportExport/SiteExporter.php` (the tag of a page through `getCmsTag()`, the types by
  `CmsPageTypeDefinitionQuery`) until lot K; `PublishedPageRepository::tagOf()` and `tagColorOf()` (`$page->getCmsTag()`,
  a read through the page) until lot J. Nothing else outside the two Propel adapters names `CmsPageTypeDefinition*` or
  `CmsTag*`; the integration tests keep the models for their fixtures.
- Fixed on the way, in the Propel adapters of lots D, F1 and H: a write refused by the unique index left the instance pool
  holding the refused values, so a read later in the same request (the pool is on in a site) gave the code, the name or the
  titles that were never stored. `PropelPageTagRows`, `PropelFormRows` and `PropelMenuRows` now drop the pooled rows of the
  gesture when a save fails. The contracts run with the pool off, so the refusals are played again with it on
  (`PropelPageTagRowsTest`, `PropelFormRowsTest`, `PropelMenuRowsTest`), each seen red before the fix.
- Each case was seen red under a sabotage of each adapter and of the services (111 mutations on Symfony, 149 on Thelia, 69 of them on the services, and 25 on the doubles), `var/measure/sabotage-storage-4h.py`. Of the first run, three Symfony
  mutations and more of Thelia stayed green and the cases were tightened (a fields read by pattern, the creation
  date read for the update date, a code or name compared as a pattern, the order of the codes and the names told from a
  byte order, the services' defaults and normalizations, the log, the files of a deleted model, the stale tag, the
  instance of a detached page, the cards of an unknown tag; a failure other than the index told as a code held). Four
  mutations are equivalent: the instance pool of the texts not cleared after a deletion (the tests run without the pool),
  `allDetails()` that keeps the codes that are not codes (it reads them back through `codes()`, which filters them), the
  empty name that `findByName()` no longer short-cuts (no tag has an empty name), and the files of a deleted model removed
  before the commit instead of after it (only a rollback shows it). The index cases hold on the schema alone: with
  `unq_cms_tag_name` and `unq_cms_page_type_code` dropped from the `test` database, five cases turned red; the indexes were
  put back (`SHOW CREATE TABLE` identical but for the counters). The doubles' unit mode is run too (25 mutations, all red).

The content and the versions of catalogue items (lot I, 2026-11-23):

- Thelia only, as decided on 2026-11-16: `cms_item_content` and `cms_item_revision` stay with the Thelia adapter. Two interfaces
  in the core (`Catalogue/Storage/`), one Propel implementation each (`PropelItemContentRows`, `PropelItemRevisionRows`), no DBAL
  adapter, no table on the Symfony side, nothing in `StorageSchemaTest`; the aliases are in `TheliaCMS::configureServices()` and
  `SymfonyServices` is untouched.
- `ItemRevisionRows` holds `cms_item_revision`, the pattern of `PageRevisionRows` keyed by `ContentKey` (family, id, language):
  `add()`, `revisions()` (label null selects the publications, a label the drafts a generation replaced; latest first by date,
  then id; offset and limit), `find()`, `remove()`, `removeOfItem()`. `ItemContentRows` holds `cms_item_content`, one row per
  family, id and language, read back as `StoredItemContent` (every column, dates as `DateTimeImmutable`): `find()`,
  `draftsByLocale()`, `held()`, then the reads of the services that scan it (`documents()`, `documentsHolding()`,
  `withPublishedDocument()`, each ordered by family, id, language), then one named gesture per write: `saveDraft()` (version
  given by the writer, null mark leaves the mark, creates the row at the first draft), `replaceDraftProvenance()`, `publish()`
  (`published_at` and `updated_at` from one reading of the clock, the draft untouched), `rewritePublishedHtml()` and
  `followSource()` (neither moves `updated_at`), `takeOffline()`, `overwrite()` (the import: a row held moves its draft version
  by one and keeps the author of the draft and the language followed, a new row starts at 0) and `removeOfItem()`. Gestures
  other than `saveDraft()`, `publish()` and `overwrite()` write nothing on a key that holds no row. `documentsHolding()` takes
  the text to look for, and a `%`, a `_` or a `\` in it is the character.
- What stays in the services: `ItemContentRow` (still `ContentRow`, whose interface and `ContentTarget` are unchanged for the
  pages, lot J) is the key plus the `StoredItemContent` read, and each write is one gesture; `claimDraft()` keeps calling
  `DraftLock::claim()` with the id of the row read (the `FOR UPDATE` SQL is untouched, `DraftRaceTest` is green). The row read is
  not updated by a write; the writer asks the target for a new one each time, as it already did. `ContentWriter` still opens its
  Propel transaction by hand (shared with the pages, lot J); the rows write on the shared connection, the one of that transaction,
  so the connections `ContentRow` and `RevisionStore` still pass are not used by the item adapters. `ItemContentTarget` and
  `ContentTargets` take `ItemContentRows` (the target no longer takes the repository). `ItemContentRepository::find()` now gives
  a `StoredItemContent`, as does `ItemContentStatus::resolve()`; the callers (`ItemContentExtension`, `ItemPreviewController`,
  `ItemScreenTarget`) read its properties.
- Readers on the port, each by the gesture its query needs: `SectionUsageFinder` (`documents()`), `SiteComponentUsage`
  (`documentsHolding()`, the needle being the component name as JSON; the service still reads the sections itself, so the
  narrowing is an optimisation and a wider answer gives the same breakages), `RenderPublishedCommand`
  (`withPublishedDocument()`, which now also orders by language), `CatalogueContentsStep` (`held()` and `overwrite()`).
- Four-byte characters: `CmsItemContent` and `CmsItemRevision` carry no `EncodesSupplementaryCharacters` guard (no mention in
  `Model/CmsItemContent.php` nor `Model/CmsItemRevision.php`), so nothing is decoded; the contracts play one round trip each and
  `PropelItemContentRowsTest` and `PropelItemRevisionRowsTest` read the raw column.
- The unique index `unq_cms_item_content_item_locale` is what keeps one row per language: the code reads the row before it
  creates one (the first draft creates it, a second draft writes the same row, `testAnotherDraftWritesTheSameRowAndMovesTheUpdateDateOnly`), and
  `PropelItemContentRowsTest::testASecondRowOfTheSameKeyIsRefusedByTheIndex` holds the schema. A write that fails (a language
  longer than the column in strict mode, say) drops the pooled instance of the row, as in lot H, and
  `testARefusedWriteLeavesTheInstancePoolAsTheTableIs` plays it with the pool on.
- Contracts: `ItemContentRowsContract` (27 cases) and `ItemRevisionRowsContract` (14), played by `PropelItemContentRowsTest`
  (+3 cases of its own: the index, four-byte characters stored as they are, the pool) and `PropelItemRevisionRowsTest` (+1: four
  bytes) on Thelia, and by `InMemoryItemContentRows` and `InMemoryItemRevisionRows` in the unit suite. No Symfony test. The
  services have their own cases: `ItemContentRowTest` (9), `ItemRevisionStoreTest` (5), `ItemContentStatusTest` (4),
  `ItemContentRepositoryTest` (5), all over the doubles; `CatalogueContentsImportTest` (5), `ItemContentReadersTest` (2) and one
  case added to `RenderPublishedCommandTest` on Thelia. Texts are compared with `assertSame`. The ids of the contract are far above
  the shop's and the lists are cut to them.
- Behaviour that changes: the dates of a row and of a revision come from the clock of the core (to the second), not from the
  timestampable behaviour (`keepUpdateDateUnchanged()` is called on every write so that behaviour never stamps one of its own);
  `updated_at` still moves only when something changed for `replaceDraftProvenance()` and `takeOffline()`. A gesture on a key
  with no row no longer creates one, except the three above (`followSource()` on a row never saved is not reached: the caller
  checks `isNew()`); `publish()` on a key with no row creates it. The import takes its default update date from the clock of the
  core (`Clock::get()`), where it read `new \DateTimeImmutable()`. `RenderPublishedCommand` lists the items by language too.
- Left on the models until lot K: `Media/Admin/MediaUsageFinder.php` (`CmsItemContentQuery` in `itemContents()`, `Media/Icon/IconCitations.php`
  reads `cms_item_content` by raw SQL, table name only) and `ImportExport/SiteExporter.php` (`CmsItemContentQuery`). Nothing else
  outside the two Propel adapters names `CmsItemContent*` or `CmsItemRevision*`; the integration tests keep the models for their
  fixtures. No service moves into `src/` in this lot: `ItemContentStatus` and `ItemContentRepository` name no class of the host
  themselves, but reach `Content/Document`, which reaches `TheliaCMS\TheliaCMS` through `Locale/TranslatableText`; the others
  still name a Propel connection (`ItemContentRow`, `ItemRevisionStore`, `CatalogueContentsStep`) or the pages
  (`SectionUsageFinder`, `SiteComponentUsage`, `RenderPublishedCommand`).
- Sabotage, `var/measure/sabotage-storage-4i.py`, final journals `sabotage-storage-4i-thelia.third.out` (247 mutations: 110 on
  `PropelItemContentRows`, 41 on `PropelItemRevisionRows`, 96 on the services that moved onto the ports; 243 red, 4 equivalent)
  and `sabotage-storage-4i-unit.out` (36 on the doubles, all red). The first run (`sabotage-storage-4i-thelia.out`, 248
  mutations) left 39 unseen (6 green, and 33 the script read as broken, a run that ended "OK, but some tests were skipped"; the
  script now reads that as green): the update date of a row read as its creation date, the first of several languages asked,
  the services over the port (author, mark, version and html of a draft, the online test, the status of a modified item, a
  blank rendering served, the languages given to the command, the dates of an import, a family held under the same id), none of
  which a screen test had pinned. The contracts were tightened and the unit and integration cases above added; the unseen ones
  replayed by name (`sabotage-storage-4i-thelia.replay.out`, `.replay2.out`, 36 and 1), then the whole list again (`.second.out`,
  246 mutations, then `.third.out`). Four mutations are equivalent: the instance pool not cleared after a removal (the code
  reads by criteria, never by primary key, so a stale instance is never handed out), a label null compared with `EQUAL` on
  revisions (Propel turns the null into `IS NULL`), and the two services that look for a component without the quotes of its
  name or read every document (a wider answer: the service filters the sections itself). The case held by the schema alone
  (`testASecondRowOfTheSameKeyIsRefusedByTheIndex`) stays green under every code mutation and is seen red with the unique
  index dropped from the `test` database (`sabotage-storage-4i-schema.out`; `SHOW CREATE TABLE` before and after identical but
  for the counter, `schema-4i-before.txt` and `schema-4i-after.txt`).

Cartography of lot J (the page aggregate, 2026-11-23):

Measured with the command of the brief (`grep -rlE 'Model\\(CmsPage|CmsPageContent|CmsPageSearch)(Query|I18n|I18nQuery)?\b|Map\\CmsPage(Content|Search)?TableMap'`
over the module, `Model/`, `vendor/` and `Tests/` left out): 72 files, not 74. Seven more files read the tables by raw SQL and
name no model (found by `grep -rn 'cms_page\b\|cms_page_i18n\|cms_page_content\|cms_page_search'`): `Search/PageSearch.php`,
`Search/Tnt/CmsPageIndex.php`, `Sitemap/SitemapThemeHook.php`, `Page/ScheduledChanges.php`, `Page/PublishedAccessibilityFinder.php`,
`Page/StalePages.php`, `Media/Icon/IconCitations.php`; the two other files of lot K that the brief names (`SampleRecords`,
`SiteImporter`) name nothing of the aggregate. 81 files in all. `Content/Editing/DraftLock.php` takes `cms_page_content` as a
parameter of its own `FOR UPDATE` SQL: it follows `PageContentRow` (J2). The files that call `PublishedPageRepository` and name no
model (`CmsPageViewListener`, `CmsHomeViewListener`, `Vitrine/*`, `Locale/AlternateUrls`, `Twig/CmsExtension`, `Form/FormCatalog`,
`Partial/Definition/PageListPartial`, `Preview/CmsPagePreviewController`) are not in the table: they do not change while the
repository keeps its signatures.

Criterion: J1 is what a visitor or a theme reaches without being signed in (the page, its published content, its header, its
address, the menus resolved, the search of the site, the sitemap, the zone, the SEO, a webhook that reads, a generation tool that
only reads); J2 is anything that writes, or a screen, command or seeder that writes, and the files that carry a `CmsPage` as a
parameter only for such a path; J3 is the lists, filters, counters and reports of the back-office; K is the six transverse files.
A file that does both is put where its heavier half is, and says so.

Count: J1 12, J2 46, J3 17, K 6 (81). The first pass said J1 14, J2 44: `Generation/PageHeader.php` and `Zone/HeaderZone.php` have only J2 or J3 callers and moved when J1a was coded. The four classifications left open at the first pass are settled: `Page/CmsUrlService.php` J2 (every caller writes: writer, header translator, seeders, import steps), `Page/Document/PageDocumentRepository.php` J1 (done in J1a), `Page/Admin/PageStatus.php` J3 (callers: the admin repository and the linked pages list), `Page/FoundPageNamer.php` J3 (callers: the two report finders).

| File | Lot | Why |
|---|---|---|
| `Catalogue/Admin/ContentTargets.php` | J2c1 (done): `forPage(int, locale)` | builds the page `ContentTarget` from a `CmsPage` |
| `Component/Admin/CmsSiteComponentController.php` | J2c1 (done): no page look-up before the draft is drawn again | `findPk` of the page of a draft, in a screen that writes |
| `Content/Admin/SectionUsageFinder.php` | J3e (done): reads `PageReportRows::documents()`, no model | where a section is used: content joined to page (report screen) |
| `Content/Kind/ContentKind.php` | J2b2 (done): `backUrl()`, `notes()`, `cacheTags()` take the id of the content |
| `Content/Kind/ContentKinds.php` | J2b2 (done): `of()`, `isOrphan()` take a `CmsPage` or a `StoredPage`. J3b (done): the union is gone, `StoredPage` only |
| `Content/Site/SiteComponentUsage.php` | J3e (done): `PageReportRows::documentsHolding()` and `PageRows::titlesIn()` (one read per language, not one per breakage), no model | where a component is used (back-office report) |
| `Dashboard/ShowcaseStats.php` | J3d (done, counters only): `countLive()` through `PageListRows`. J3e (done): the five last pages and the published counts through `PageReportRows` (`lastChanged()`, `publishedPageCount()`, `publishedCountsByLocale()`: one read for all the languages), no model | counters of the dashboard |
| `Generation/Admin/CmsPageComponentController.php` | J2c2 (done): `forPage((int) id)`; `livePageOrFail()` and the typed `CmsPage` stay (J3). J3b (done): `livePageOrFail()` gives a `StoredPage`, no model left. | generation screen, `livePageOrFail()` |
| `Generation/Admin/ContentTargetResolver.php` | J3b (done): the page `findLive()` hands over is a `StoredPage`, no `instanceof` | `instanceof CmsPage` of the generation target |
| `Generation/Admin/PageScreenTarget.php` | J2c2 (done): `forPage((int) id)`; the screen-side `CmsPage` of `findLive()` stays (J3): `subject()`, `online()`, `draftDocument()`, `saveAlongside()`. J3a (done): `saveFields()`/`saveSeo()` get `(int) $this->page->getId()`; the carrier stays for the reads (J3b). J3b (done): holds a `StoredPage`, reads through the repository (`statusOf()`, `statusOfContent()`, `draftDocument()`, `addressOf()`); no carrier left. | target holding a `CmsPage` |
| `Generation/Admin/TranslationSources.php` | J2c2 (done): `PageContentRows::locales()/find()`, `PageRows::textsIn()` | reads content and header of the source language to translate (feeds a write) |
| `Generation/Component/SampleRecords.php` | K | names no model, no table of the aggregate (grep `CmsPage`, `cms_page`): nothing to port; kept in the list because the brief names it |
| `Generation/DocumentChecker.php` | K1 (done): existence by `PageRows::idsOutOfTheBin()`, `MenuRows::existingIds()`, `FormRows::liveFormIds()` and the new port `CatalogueRecords`; names no model, stays in the Thelia adapter (router, parser, theme, `TheliaCMS\Content\Document`) | existence of the pages a document links to |
| `Generation/GenerateCommand.php` | J2c2 (done): names no model; the carrier of `saveFields()`/`saveSeo()` comes from `CmsPageAdminRepository::findLive()` (J3). J3a (done): `saveFields()`/`saveSeo()` get `$pageId`; the carrier is gone, a `findOutOfTheBin()` check stays before the first write J3b (checked, unchanged): `findOutOfTheBin()` now gives a `StoredPage`, the command only tests it for null. | command that generates and publishes |
| `Generation/GenerationTarget.php` | J2c2 (done): `page(StoredPage, StoredPageTexts, ...)`, the language comes from the texts | `GenerationTarget::page(CmsPage ...)` |
| `Generation/GenerationTargets.php` | J2c2 (done): `forPage(int, locale)` over `PageRows`, `PageContentRows`, `PageFields::valuesFrom()`; the model by `PageTypeRepository::modelIds()` (J3) | reads the model document of a type to generate from |
| `Generation/PageHeader.php` | J2c2 (done): `of(StoredPageTexts)` | `PageHeader::of(CmsPageI18n)`, the header held: every caller is a J2 or J3 path (`TranslationSources`, `PageContentRow`, `CmsPageWriter`, `StalePages`), none serves a visitor; classified J1 in the first pass, moved to J2 when J1a was coded |
| `Generation/Tool/SearchPagesTool.php` | J1 | J1b (done): the generation tool that looks pages up by title (read only); reads `PageRows::publishedListing()` (title filter) and `PageUrls` |
| `Generation/TranslationBackfill.php` | J2c2 (done): `PageRows::find()` | command that translates and writes |
| `ImportExport/SiteExporter.php` | K2 (done): pages by `PageRows::inTreeOrder()`, texts by `textsOfPages()`, contents by `PageReportRows::contentsOutOfTheBin()`, items by `ItemContentRows::all()`, tags, types, menus (`allMenus()`, `entries()`), forms; no model; stays in the Thelia adapter (`ModuleQuery`, `ExportFormat`, `PageFields`, `ContentKinds`, `ItemContentRows` Thelia only) | export of pages, contents, tags |
| `ImportExport/SiteImporter.php` | K | names no model itself (grep): its page work is in `Step/PagesStep`, `Step/PageAddresses`, `Step/PageTaxonomy` (J2) |
| `ImportExport/Step/PageAddresses.php` | J2b2 (done): `existing()` through `PageRows`, `refresh()` by `refreshPage()` |
| `ImportExport/Step/PageTaxonomy.php` | J2b2 (done): takes the id of the existing page. J3b (done): the model of a type is a `StoredPage` (`->id`) |
| `ImportExport/Step/PagesStep.php` | J2b2 (done): `create()`/`overwrite()`, `writeTexts()`, `PageContentRows::overwrite()`, `PageSearchRows::index()` in the unit of the importer |
| `Install/HomePageSeeder.php` | J2a (done): `PageRows::create()` + `writeTexts()` in a unit of work, `CmsUrlService::refreshPage()`; returns the id of the page. J2b1 (done): the content row is `PageContentRows::create()` then `publish()` in a unit of its own (the draft and its publication), names no model any more | seeder |
| `Install/LegalPagesSeeder.php` | J2a (done): the same. J2b1 (done): the draft is `PageContentRows::create()`, names no model any more | seeder |
| `Media/Admin/MediaUsageFinder.php` | K2 (done): contents by `PageReportRows::contentsOutOfTheBin()`, items by `ItemContentRows::all()`, page images by `PageRows::showing()`, templates by `ComponentRows::all()`; `pagesUsing()` gives page id, title in a language and locales, no model; stays in the Thelia adapter (`CatalogueItemType`, `IconNames`) | where a media is used |
| `Media/Icon/IconCitations.php` | K1 (done): `PageReportRows::documentsHolding()`, `ItemContentRows::documentsHolding()`, `ComponentRows::all()`; no SQL, no connection; stays in the Thelia adapter (`ItemContentRows` is Thelia only) | raw SQL on `cms_page_content` and `cms_page`, table names only |
| `Menu/MenuTargetResolver.php` | J1 | J1a (done): resolves a menu target to a page: exists, not in the bin, title in the language |
| `Page/Admin/CmsPageAdminController.php` | J2a (done, left on the model): the screen builds and reads a `CmsPage` fed by `CmsPageAdminRepository` (J3); one line changed, `PagePlacement::parentUnder()` takes ids. J3a (done): `save()` builds a `PageForm` and a `PageDraft` from `$form->getData()`, no longer fills the `CmsPage`, which stays the carrier the form is built from (J3b); the page of a publication after a save is read again. J3b (done): opened pages are `StoredPage`, the form of the settings is built from a `StoredPage` and its `StoredPageTexts` (a page not created yet is an unsaved `StoredPage` of id 0 built by `unsaved()`), the writer is called with ids, the list and the publication message read the page again after a write; the two templates read `page_id`. J3c (done): the `use` of the moved `PageStatus` only. J3d (checked, unchanged): the bin screen reads what `trash()` gives | settings screen: create, save, publish, hide |
| `Page/Admin/CmsPageAdminRepository.php` | J3b (done): `findLive()`, `findOutOfTheBin()`, `findOrdinary()`, `findDeleted()` give `StoredPage`; `selected()` is one read of `StoredPage` (`PageRows::findMany($ids, $locale)`, ordered in SQL); `titles()`, `section()`, `ancestorsOf()`, `statusOf()`, `statusOfContent()`, `lastChange()`, `isAiMarked()`, `draftDocument()`, `draftHtml()`, `onlineIn()` (`PageContentRows::publishedAmong()`) read through `PageRows` and `PageContentRows`; new `addressOf()`. J3c (done): `branch()` reads `PageListRows::tree()` and `results()` reads `matching()` and `countMatching()`; the rows, the titles in another language and the pages above are built from `StoredPage` (no model, `PageListRow` holds stored objects); the trash, the counters, the filters of the authors and `childCounts()` stay on the models (J3d) J3d (done): names no model: `trash()` gives `AdminListedPage`, the counters, `statusCounts()`, `authors()`, `childCounts()` read through `PageListRows`, `descendantIds()` over `PageRows::childrenOf()` | lists, trash, counters, branch, filters (65 mentions); also `findLive()`/`findOrdinary()`, which J2 screens call |
| `Page/Admin/CmsPageBulkController.php` | J3b (done): carries the `StoredPage` of `selected()`, the writer takes ids, the names come from `PageRows::titlesIn()` in one read | bulk actions (bin, tag, type) |
| `Page/Admin/CmsPageDocumentController.php` | J3b (done): `livePageOrFail()` gives a `StoredPage` | `livePageOrFail()` of the document screen |
| `Page/Admin/CmsPageWriter.php` | J2a (done): every write of `cms_page` and `cms_page_i18n` goes through `PageRows` in `Transactions::run()`; keeps `CmsPage` as carrier and `CmsPageContent` for the five content places (J2b). J2b1 (done): the five places go through `PageContentRows` (`ensure()`, `claimDraft()` + `rewriteDraftHtml()`, `claimDraft()` + `removeProvenance()`, `locales()` + `find()` + `create()` for a copy), in `Transactions::run()`; names no content model any more. J3a (done): `saveDraft(?int, locale, PageDraft, ?PageForm): int`, `saveFields(int, ...)`, `saveSeo(int, ...)`, `createModel(...): int`; `presenceChanges()` compares the form with `PageRows::find()/textsIn()`; `duplicate()`/`startFromModel()` still take a `CmsPage` (J3b). J3b (done): `toggleVisibility()`, `setVisibility()`, `setTag()`, `move()`, `place()`, `duplicate()` (gives the id), `startFromModel()` (gives the id) take ids and read what they need in the unit; no `CmsPage` left. | every write of `cms_page` and `cms_page_i18n` (72 mentions) |
| `Page/Admin/KindContentTarget.php` | J2b1 (done, unchanged) | `ContentTarget` of a hidden page of a kind: names `CmsPage` as the carrier of the cache tags of its kind only, no table; delegates the row to `PageContentTarget` |
| `Page/Admin/LinkedPagesFinder.php` | J3c (done): the rows of a drawer read their pages by `PageRows::findMany()` and their contents by `PageListRows::contentsOf()` (two statements, as before), `PageStatus::resolve()` on stored objects; the pages of a tag and of a type still come from `PageTagRepository`/`PageTypeRepository` as models (J3d), 3 mentions of `CmsPage` left J3d (done): the pages of a tag or of a type are ids (`pageIdsOf()`, `pageIdsOfType()`), no model left | pages of a tag, of a type, with their status (list) |
| `Page/Admin/PageContentRow.php` | J2b1 (done) | `ContentRow` over `StoredPageContent` and the gestures of `PageContentRows`: a snapshot read once, like `ItemContentRow`; the connection the writer hands in is not used |
| `Page/Admin/PageContentTarget.php` | J2b1 (done) | `ContentTarget`: the row through `PageContentRows`, the search row through `PageSearchRows::index()` inside the unit of the publication; keeps `CmsPage` as the carrier (title, webhook) |
| `src/Page/Admin/PageDate.php` | J3c (done): moved to the core, `sql()` names `PageStatusSql::PAGE` and its content alias, no model | raw SQL fragment on `cms_page` for date filters |
| `Page/Admin/PageHeaderTranslator.php` | J2c1 (done): `PageRows::find()/textsIn()/writeTexts()` in a unit | writes a translated header |
| `Page/Admin/PageListPresenter.php` | J3b (done) for `listShowing(StoredPage, ...)` and the ancestors it reads. J3c (done): the rows read `$row->page` (`StoredPage`) and `$row->texts->title`; the templates still read the arrays it builds, none changed J3d (checked, unchanged): the repository keeps the names it calls | the list screen |
| `Page/Admin/PageListRow.php` | J3c (done): holds a `StoredPage` and its `StoredPageTexts` (the title), `id()` reads the id of the row | row of the list, holds a `CmsPage` |
| `Page/Admin/PageOnlineMessage.php` | J3b (done): `say(StoredPage, locale)`. J3c (done): the `use` of the moved `PageStatus` | message after a publish (reads the status of the page just written) |
| `Page/Admin/PagePlacement.php` | J2a (done): `parentUnder(int $targetId, int $targetParent)`, names no model | parent of a page moved under a target |
| `Page/Admin/PageRevisionStore.php` | J2b1 (done) | `draftOf()` reads `PageContentRows::find()` |
| `src/Page/Admin/PageStatus.php` | J3b (done): `resolve()` and `resolveContent()` take the models or the stored rows (union kept until J3c, tested on both arms). J3c (done): moved to the core, the model arm removed (the last caller of it, `LinkedPagesFinder`, reads stored objects; no J3d or J3e caller needs it) | status of a page from `CmsPage` and `CmsPageContent` (lists and badges; J2 screens read it too) |
| `src/Page/Admin/PageStatusSql.php` | J3c (done): `PageStatusCriteria` renamed and moved to the core: the conditions and the content join as SQL text (`joinContent()`, `restrictTo()`, `sqlFor()`), the instant by `StoredTime`; the Propel join for `statusCounts()` is `PropelPageListRows::joinContent()` (J3d) | joins and criteria of the status filter (SQL on both tables) |
| `Page/CmsUrlService.php` | J2a (done): the parent, the ancestors and the children are read through `PageRows`, the segment is written by `writeSlug()`; `refresh(CmsPage)` and `rebuild(CmsPage)` keep the carrier (J2c moves them to ids), `refreshPage()` and `rebuildStored()` take an id | builds and writes addresses; reads the parent and the children (`descendantsOf()`, `parent`) to rebuild a subtree |
| `Page/Document/PageDocumentRepository.php` | J1 | J1a (done): `pageIsLive()`, the check of the public document download |
| `Page/Document/PageDocumentWriter.php` | J2a (done): `PageRows::find()`, names no model | `findPk` to refuse a document on a missing page |
| `Page/Field/PageFields.php` | J1. J3b (done): `valuesOf(CmsPage)` and `definitionsOf(CmsPage)` are gone; the screens use `valuesFrom()` and `definitionsOfStored()`. | J1a (done): `valuesFrom()` over the stored rows next to `valuesOf(CmsPage)`; `write()` is J2. J3a (done): `write(CmsPage, ...)` becomes `merged(type, fields, translatedFields, locale, values): WrittenFields`; `valuesOf(CmsPage)` stays for the screens (J3b) | takes a `CmsPage` |
| `Page/FoundPageNamer.php` | J3e (done): the titles by `PageRows::titlesIn()` (one read per language), the languages stay `LangQuery` (a table of the host) | names the pages found by a report |
| `Page/Kind/KindContents.php` | J2b2 (done): rows and ids, one unit per gesture, effects after commit |
| `Page/PageAuthorship.php` | J2a (done): `sign()` through `PageRows::signAs()`; `stamp(CmsPage)` stays on the model for the J2b and J2c files that save a `CmsPage` | stamps `updated_by` |
| `Page/PageTagRepository.php` | J3d (done): `pageIdsOf()`, `countPagesOf()`, `pageCountsByTag()` through `PageListRows`, no model | pages of a tag, counts by tag (left for J by lot H) |
| `Page/PageTagWriter.php` | J2a (done, left on the model): the `CmsPage` is a typed parameter of a purge, nothing is written; J3b (checked, unchanged): its pages come from `PageTagRepository::pagesOf()`, which is J3d J3d (done): the pages of a tag are ids, no model | typed `CmsPage` for the cache purge of a tag |
| `Page/PageTypeRepository.php` | J3b (done): `modelOf()` gives a `StoredPage` (`PageRows::modelsOf()` then `findMany()`); the counts, the pages of a type and `modelIds()` are J3d J3d (done): `pageIdsOfType()`, the counts and `modelIds()` through `PageListRows`, no model | pages of a type, counts by type, `modelOf()`, `modelIds()` (left for J by lot H) |
| `Page/PageTypeWriter.php` | J2a (done): `PageRows::modelsOf()` and `purge()`, names no model | models of a deleted type |
| `Page/PublishPagesCommand.php` | J2b1 (done) | command that publishes: the languages with a draft through `PageContentRows::localesWithDraft()` |
| `Page/PublishedAccessibilityFinder.php` | J3e (done): `PageReportRows::publishedHtmlWithImagesOrLinks()`, the chunks of a hundred kept | raw SQL: scan of published HTML for the accessibility report |
| `Page/PublishedPageRepository.php` | J1 | J1a: `find`, `draft`, `isReachable`, `publishedLocales`, `isLive` (done); J1b (done): `withTag`, `ofType`, `under` and their helpers, over `PageRows::publishedListing()` and `childrenOf()`; names no model any more (`isLive(CmsPage)` is gone: its one caller, `KindContents` of J2, calls `StoredPage::liveAt()`). The one front read path |
| `Page/RenderPagesCommand.php` | J2b1 (done) | command that renders drafts: `localesWithDraft()` |
| `Page/RenderPublishedCommand.php` | J2b1 (done) | command that re-renders the published pages: `localesWithPublishedDocument()` |
| `Page/SampleTextPageFinder.php` | J3e (done): `PageReportRows::publishedHtmlHolding()`, no model | scan of the published HTML for sample text, for the list |
| `Page/ScheduledChanges.php` | J1 | J1b (done): next scheduled publication and removal (sitemap cache), through `PageRows::nextScheduledDates()` |
| `Page/StalePages.php` | J3e (done): `PageReportRows::translatedWithSource()`, the comparison stays in PHP | raw SQL: translations older than their source, for the list and the dashboard |
| `Page/TrashPurger.php` | J2a (done): `PageRows::binnedBefore()` and `purge()`, `due()` gives `StoredPage`; names no model | purge of the bin |
| `Partial/Catalogue/PickablePages.php` | J3e (done): `PageReportRows::pickable()`, `countPickable()`, `pickablePage()`; the SQL of `TreeOrder` takes the default language as a bound parameter on Symfony (no `lang` table there) | raw SQL, the page picker of the editors |
| `Search/PageSearch.php` | J1 | J1b (done): the words, the slice and the excerpt; the query is `PageSearchRows::search()` (`MATCH ... AGAINST` over `cms_page_search` joined to page, content, i18n, in each adapter) |
| `Search/Tnt/CmsPageIndex.php` | J1 | J1b (done, left as it is): SQL text handed to TntSearch; no model, not run by the module. Stays SQL (a third party runs it) |
| `Seo/CmsPageSeoElement.php` | J1 | J1a (done): head of a page: page and texts by id, ancestors, breadcrumb |
| `Sitemap/SitemapThemeHook.php` | J1 | J1b (done): published pages of the active languages, with `noindex`, through `PageRows::indexableLocales()` and `StoredPage::liveAt()` |
| `TheliaCMS.php` | J2a (done): the guard "no page yet" is `TheliaCMS::seedWhenNoPage()` over `PropelPageRows::count()`, called by `postActivation()` and tested; `regenerateRewrittenUrls()` stays on `CmsPageQuery` for the list of the pages (J2b2/J3). J2b1 (done): the content languages are `PageContentRows::locales()`. J3c (done): `PageListRows` aliased to `PropelPageListRows` | activation: `count()` of pages, locales of the seeded pages; the FULLTEXT index (`:697-713`) |
| `Webhook/PagePayload.php` | J1 | J1a (done, partly): `published_at` of the content through the port; the class is a Propel API resource and keeps `CmsPage` and `CmsPageTableMap` by design |
| `Webhook/PageWebhooks.php` | J2b1 (done, unchanged, left on the model): fired with the `CmsPage` of `PageContentTarget`, after the commit of the outermost unit (`ContentWriter` asks `afterCommit()`); the payload class is a Propel API resource and keeps `CmsPage` by design | fired by publish and unpublish with the `CmsPage` written |
| `Zone/Admin/HeaderZoneController.php` | J2b2 (done) |
| `Zone/Admin/ZoneScreenNotes.php` | J2b2 (done): takes the id |
| `Zone/HeaderHighlightsImporter.php` | J2b2 (done): the draft through `PageContentRows::find()`; keeps `CmsPageQuery` for the carrier of the writer (J2c) |
| `Zone/HeaderZone.php` | J2b2 (done): `StoredPage`, `ofKind()`, `create()` in a unit |
| `Zone/HeaderZoneKind.php` | J2b2 (done) |
| `Zone/HeaderZoneReader.php` | J1 | J1a (done): published HTML of the header zone (what the theme reads) |

Split of J2 (2026-11-24, measured on the files, nothing coded). The first proposal (J2a the page and its texts, J2b the content and the search
row, J2c generation and the screens) is not kept: J2b comes to about 31 production files (19 of the table, 6 changed adapter or port files of
`PageContentRows` and `PageSearchRows`, about 5 new objects for the draft, the publication, the claim and the search entry, the content half of
`CmsPageWriter`, the wiring), over the limit of 25. Two facts read in the code decide the cut:

- `Page/Admin/CmsPageWriter.php` (1109 lines) straddles the two tables. Ten of its public methods are content gestures that already go through
  `ContentWriter` and `ContentTargets::forPage()` (`saveContent`, `keepDraft`, `previousDrafts`, `restoreDraft`, `renderPublishedAgain`, `publish`,
  `assertPublishable`, `unpublish`, plus the two below); five places name `CmsPageContent` directly: `renderDraftAgain()` (`:296-336`, with
  `DraftLock::claim()`), `removeProvenance()` (`:419-455`), `copyOf()` (`:661-682`, the contents of the copy), `contentFor()` (`:1090`, the row
  created by `saveDraft()`) and `publishedLocalesOf()` (`:829`). Those five are J2b: the writer cannot name no model after J2a alone.
- The model is the screen's data carrier, not only a parameter: `CmsPageAdminController::applyTo()` (`:646-682`) sets the columns on a `CmsPage`
  the form was built from, then calls `saveDraft($page, ...)`; the pages reach it from `CmsPageAdminRepository::findLive()/findOrdinary()` (J3).
  `CmsPageAdminController`, `CmsPageBulkController` and `PageOnlineMessage` stay typed `CmsPage` until J3 moves the repository.

Proposed split, four sub-lots in this order (each fed by the previous one; the count is files of the table that really change, new objects
estimated, wiring included; tests not counted):

| Sub-lot | Content | Files |
|---|---|---|
| J2a, the page and its texts | `cms_page` and `cms_page_i18n` written through gestures on `PageRows` (`create`, `saveSettings`, `writeTexts`, `moveToBin`, `restore`, `copy`, `purge`, `setVisibility`, `setTag`, `place`/`move` of the positions, the author stamp). Files that change (10): `Page/Admin/CmsPageWriter.php` (page half), `Page/CmsUrlService.php`, `Page/Admin/PagePlacement.php`, `Page/PageAuthorship.php`, `Page/TrashPurger.php`, `Page/PageTypeWriter.php`, `Page/Document/PageDocumentWriter.php`, `Install/HomePageSeeder.php`, `Install/LegalPagesSeeder.php`, `TheliaCMS.php`. Left on the model, carriers: `CmsPageAdminController`, `CmsPageBulkController`, `PageOnlineMessage` (J3 repository), `PageTagWriter` (typed parameter only), `PageWebhooks` (fed by `PageContentTarget`, J2b1). The writer keeps `CmsPageContent` for its five places above | 18, coded (block "The page, its writes (lot J2a)"): 3 new (`NewPage`, `PageSettings`, `PagePlace`) and 15 changed (`PageRows`, `PropelPageRows`, `DbalPageRows`, the 10 files above, and two forced by a signature: `CmsPageAdminController`, `PurgeTrashCommand`); no wiring changed |
| J2b1, the content row and the search row | gestures on `PageContentRows` (create the row, `saveDraft` with the claimed version, `keepDraft`, `restoreDraft`, render the draft, `publish`, `unpublish`, render the published HTML, `removeProvenance`, copy the contents) and on `PageSearchRows` (the index row written at publication, deleted at unpublication): `Page/Admin/PageContentRow.php`, `Content/Editing/DraftLock.php`, `Page/Admin/PageContentTarget.php`, `Page/Admin/KindContentTarget.php`, `Page/Admin/PageRevisionStore.php`, `Webhook/PageWebhooks.php`, the content half of `CmsPageWriter`, the three commands `PublishPagesCommand`, `RenderPagesCommand`, `RenderPublishedCommand` | about 23: 10 + 6 port and adapter files + about 5 objects + `TheliaCMS.php`, `SymfonyServices.php` | 19, coded (block "The page, its content row and its search row (lot J2b1)"): 1 new (`NewPageContent`) and 18 changed (the two ports, the two Propel and the two DBAL adapters, `PageContentRow`, `PageContentTarget`, `PageRevisionStore`, `CmsPageWriter`, the three commands, the two seeders, `TheliaCMS.php`, and two a signature forced: `ContentWriter` for the unit of work, `ContentTargets` for the constructor of the target); `KindContentTarget`, `PageWebhooks` and `DraftLock` unchanged (reasons in the block); no wiring changed |
| J2b2, the kinds, the zone, the import | `Content/Kind/ContentKind.php`, `Content/Kind/ContentKinds.php`, `Page/Kind/KindContents.php`, `Zone/HeaderZone.php`, `Zone/HeaderZoneKind.php`, `Zone/HeaderHighlightsImporter.php`, `Zone/Admin/HeaderZoneController.php`, `Zone/Admin/ZoneScreenNotes.php`, `ImportExport/Step/{PagesStep,PageAddresses,PageTaxonomy}.php`; the gestures of J2a and J2b1 are reused, a few added | 23, coded (block "The kinds of content, the header zone and the import of pages (lot J2b2)"): 1 new (`ImportedPageContent`) and 22 changed (the three ports, the Propel and DBAL adapters, the 11 files above, and two forced by a signature: `PageScreenTarget`, `KindContentTarget`); the three commands stay on the model (carrier of the writer, J2c) |
| J2c1, the writer on ids, the services, the commands | `CmsPageWriter` (the ten gestures that read only the id of the page, plus `moveToTrash`, `restore`, `isRestorable`, `setAsHome`, `branchesOf`, `saveTranslatedHeader`, take an `int`), `Page/CmsUrlService.php` (`refresh`, `rebuild`, `rebuildSubtree`, `rebuildDescendants`, `slugOf`, `fixedAddressOf` take an id), `Page/PageAuthorship.php` (`stamp()` removed), `Webhook/PageWebhooks.php`, `Catalogue/Admin/ContentTargets.php` (`forPage(int $id, locale)`), `Page/Admin/PageContentTarget.php`, `Page/Admin/KindContentTarget.php`, `Content/Kind/ContentKinds.php` (the union goes), `Page/Admin/PageHeaderTranslator.php` (reads `PageRows::find()/textsIn()`, writes `writeTexts()`: no new gesture, the header write keeps moving `updated_at` as the save did), the three commands, `Zone/HeaderHighlightsImporter.php`, `TheliaCMS.php`, `Component/Admin/CmsSiteComponentController.php`, a read `PageRows::liveIds()` (the commands and `regenerateRewrittenUrls()` list pages by `CmsPageQuery`) on the port, the two Propel and DBAL adapters (3 files: the port, `PropelPageRows`, `DbalPageRows`), and the callers that pass an id: `CmsPageAdminController`, `CmsPageBulkController`, `CmsPageComponentController`, `PageScreenTarget`, `GenerateCommand` | 23, coded (block "The writer on ids, the services that took a `CmsPage`, the commands (lot J2c1)"): 0 new and 23 changed (the port and the two adapters, 19 files of the row, and `TranslationBackfill`, forced by the signature of `ContentTargets::forPage()`); `ContentKinds` and `PagePlacement` unchanged (reasons in the block) |
| J2c2, the reads of generation and the translation sources | `Generation/GenerationTarget.php` (`page()` takes `StoredPage` and the texts of the language), `Generation/GenerationTargets.php` (`forPage(int $id, locale)`, the model document by `PageContentRows::find()`), `Generation/PageHeader.php` (`of(StoredPageTexts)`), `Generation/TranslationBackfill.php`, `Generation/Admin/TranslationSources.php`, `Generation/GenerateCommand.php` (again, the `CmsPageQuery` and `CmsPageContentQuery` reads), `Generation/Admin/PageScreenTarget.php` and `Generation/Admin/CmsPageComponentController.php` (again, the call of `GenerationTargets::forPage`) | 8, coded (block "The reads of generation and the translation sources (lot J2c2)"): 0 new production file and 8 changed (`GenerationTarget`, `GenerationTargets`, `PageHeader`, `TranslationBackfill`, `TranslationSources`, `GenerateCommand`, `PageScreenTarget`, `CmsPageComponentController`); no port gesture added; 50 test call sites moved to `Tests/Integration/Generation/TargetOfPage.php` |

Why J2c is split (2026-11-24, measured on the files, nothing coded). The 13 files of its first row, the four services, and what J2b1 and J2b2 handed over
(the three commands, `HeaderHighlightsImporter`, `ContentKinds`, `PageContentTarget`, `KindContentTarget`, `TheliaCMS.php`, `CmsPageWriter`, with the controllers that call
it) come to 31 production files with the `liveIds()` read and its adapters, over the limit of 25. Facts read in the code that decide the cut:

- The writer can move to ids now, for what reads only the id: `saveContent`, `keepDraft`, `previousDrafts`, `restoreDraft`, `renderDraftAgain`, `renderPublishedAgain`, `publish`,
  `assertPublishable`, `unpublish`, `removeProvenance`, `setAsHome`, `restore`, `moveToTrash` (reads the model flag through `PageRows::find()`), `isRestorable`, `branchesOf`,
  `saveTranslatedHeader`. The callers (`CmsPageAdminController`, `CmsPageBulkController`, `CmsPageComponentController`, `PageScreenTarget`, `GenerateCommand`, the commands) pass `(int) $page->getId()`:
  that is a change of argument, not of reading, so those controllers do not wait for J3.
- It cannot move for `saveDraft()` (and `createModel`, `startFromModel`, `duplicate`, `toggleVisibility`, `setVisibility`, `setTag`, `move`, `place`, `saveSeo`, `saveFields`): the model is the carrier
  of what the screen set. `saveDraft()` takes `isNew()`, `presenceChanges()` (Propel's modified-column flags on the page and on its translation: what the form changed against what the page held) and
  `PageFields::write(CmsPage …)` from the object `CmsPageAdminController::applyTo()` filled; an id needs a value object for the whole form (`PageForm`: parent, type, tag, image, band, window,
  fields, the texts of the language) and a controller that builds the form from a `StoredPage` instead of `CmsPageAdminRepository::findLive()/findOrdinary()`. That is lot J3 (the repository),
  where the carrier, the screens (`CmsPageAdminController`, `CmsPageBulkController` lists, `PageOnlineMessage`, `ContentTargetResolver`, `PageScreenTarget`, `CmsPageDocumentController`, which hold the page only
  as the repository hands it) and `PageFields::valuesOf/write(CmsPage)` go together. So `ContentTargetResolver`, `CmsPageDocumentController` and `PageOnlineMessage` of the first row are not freed by J2c: they read
  nothing off the model but what `findLive()` gives them.
- `PageAuthorship::stamp(CmsPage)` has one caller left, `PageHeaderTranslator`, which saves a `CmsPage` inside its own Propel transaction: it moves to `PageRows::writeTexts()` in `Transactions::run()`, and `stamp()` goes.
- Tests: `GenerationTarget::page($page, …)` has 50 call sites in the integration suite, which is why it is the second sub-lot and not mixed with the signatures of the first.

`CmsPage` stays the currency between files until J2c: a sub-lot leaves a file on the model for the next one and says so in its block. Nothing here
changes a behaviour; the "Behaviour that changes" of each sub-lot lists what it does. J2a is coded (second block after the J1b one): 18 production
files, 3 created (`src/Page/Storage/NewPage.php`, `PagePlace.php`, `PageSettings.php`) and 15 changed (`src/Page/Storage/PageRows.php`, `Page/PropelPageRows.php`,
`src/Symfony/Page/DbalPageRows.php`, `Page/Admin/CmsPageWriter.php`, `Page/CmsUrlService.php`, `Page/Admin/PagePlacement.php`, `Page/PageAuthorship.php`,
`Page/TrashPurger.php`, `Page/PageTypeWriter.php`, `Page/Document/PageDocumentWriter.php`, `Install/HomePageSeeder.php`, `Install/LegalPagesSeeder.php`,
`TheliaCMS.php`, and the two a signature forced: `Page/Admin/CmsPageAdminController.php` for `PagePlacement::parentUnder()`, `Page/PurgeTrashCommand.php` for
`TrashPurger::due()`); `SymfonyServices.php`, `StorageTableListener.php`, `StorageSchemaTest` and the demo kernel are unchanged (the two tables were declared by J1a).

Split of J3 (2026-11-25, measured on the files; J3a is coded since, its block is after the one of J2c2). J3 as briefed is about 29 files that name a page model (the cartography above), plus the
new objects they need, over the limit of 25. Facts read in the code that decide the cut:

- The carrier is two things, not one. (1) The form: `CmsPageAdminController::applyTo()` (`:646-682`) sets the columns on the `CmsPage` the form was built from,
  then `CmsPageWriter::saveDraft()` reads `isNew()`, `presenceChanges()` (Propel's modified-column flags: visible, the two dates, the title) and
  `PageFields::write(CmsPage)` from it; `saveFields()` and `saveSeo()` read the same object. That needs a value object of the whole form and a writer that compares
  it with what the table holds. (2) The page opened by id (`findLive()`, `findOrdinary()`, `findDeleted()`, `selected()`, `ancestorsOf()`), handed to nine files that
  read only its id and a flag (`toggleVisibility`, `setVisibility`, `setTag`, `move`, `place`, `duplicate`, `startFromModel`, `statusOf`, `kinds->of()`). The two are
  separable: the controller can build its form from a `CmsPage` the repository still hands over, as long as nothing it saves is that object.
- `PageStatus`, `PageDate` and `PageStatusCriteria` are SQL (the status filter and the sort) over `cms_page` and `cms_page_content`: a DBAL adapter of the list has
  to run the same conditions, so the three move to `src/Page/Admin/` before any list goes behind a port, which is why the lists do not come first.
- The cost tests (`PageListingCostTest`, `StaleTranslationCostTest`, `PublishedAccessibilityFinderTest`, `KindContentsTest`, all on `CountsStatements`) count statements:
  every list gesture is a batch read (one statement for the ids of a page of results, never one per row), as `publishedListing()` is.
- `descendantIds()` (`PageInvalidator`, `PageParentCheck`, `CatalogueSourceController`) keeps its name and its callers: it is re-based on `PageRows::childrenOf()`
  (one statement per level, as now), so those three files do not change.

Proposed split, five sub-lots in this order (count = production files that change or are created, wiring included; tests not counted):

| Sub-lot | Content | Files |
|---|---|---|
| J3a, the form of the settings | `CmsPageWriter::saveDraft(?int $pageId, string $locale, PageDraft $draft, ?PageForm $form)` returns the id: a new `PageForm` holds the columns the form sets (parent, type, tag, image, visibility, band, window, the texts of the language except title and slug); null keeps what the table holds. `presenceChanges()` becomes a comparison of the form with `PageRows::find()` and `textsIn()` (the four triggers); `PageFields::write()` becomes `PageFields::merged()` returning a `WrittenFields` (the two JSON strings). `saveFields()`, `saveSeo()`, `createModel()` take and give ids. `CmsPageAdminController` builds `PageForm` from `$form->getData()` and stops filling the `CmsPage`, which stays a read-only carrier of the screen (J3b). No gesture on a port, no wiring | 8, coded (block "The form of the settings (lot J3a)"): 2 new (`Page/Admin/PageForm.php`, `Page/Field/WrittenFields.php`) and 6 changed (`CmsPageWriter`, `CmsPageAdminController`, `PageFields`, `PageScreenTarget`, `GenerateCommand` for the id they pass, `Settings/Admin/PageTypeAdminController` for the id `createModel()` gives); as designed, `duplicate()` and `startFromModel()` stay on the model (J3b); 44 test files (41 changed, 3 new) |
| J3b, the page opened by id, on `StoredPage` | `findLive()`, `findOutOfTheBin()`, `findOrdinary()`, `findDeleted()` give `StoredPage`; `selected()` gives `StoredPage` rows; `ancestorsOf()`, `statusOf()`, `statusOfContent()`, `lastChange()`, `isAiMarked()`, `draftDocument()`, `draftHtml()`, `section()`, `titles()`, `onlineIn()` read through `PageRows` and `PageContentRows`; the writer's `toggleVisibility`, `setVisibility`, `setTag`, `move`, `place`, `duplicate`, `startFromModel` take ids (the page in hand no longer follows the table: the controller reads again where it needs it); the screens build their form from `StoredPage` and `StoredPageTexts` (`PageFields::valuesOf(CmsPage)` goes); `ContentKinds` loses its union; `PageStatus::resolve()` takes the stored objects next to the models (union, until J3c); `PageTypeRepository::modelOf()` gives `StoredPage`. Two gestures on `PageRows`: `findMany(list<int>)` and `titlesIn(list<int>, locale)` | 24, coded (block "The page opened by id, on `StoredPage` (lot J3b)"): 0 new and 24 changed: the 21 above but `GenerateCommand` and `PageTagWriter` (checked, unchanged; their pages come from J3d), plus `PageTaxonomy` and `PageTypeAdminController` (the id of `modelOf()`), the port `PageContentRows` with `PropelPageContentRows` and `DbalPageContentRows` (`publishedAmong()`, one read for `onlineIn()`), the two templates `pages/edit.html.twig` and `pages/_documents.html.twig`, and `CmsPageComponentController`; 39 test files (38 changed, 1 new: `PageOpenedByIdTest`) |
| J3c, the tree and the results | the list screen behind a new port `Page/Storage/PageListRows` (`tree()`, `matching()` with the total, the content rows of the ids shown, the title of another language, the titles of the ancestors): `PageStatus`, `PageDate` and the SQL of `PageStatusCriteria` (renamed `PageStatusSql`) move to `src/Page/Admin/`; a `PageListCriteria` built from `PageFilters`; `PageListRow` holds `StoredPage` and `StoredPageTexts`; the Propel and the DBAL adapters, the double, the contract trait | 20, coded (block "The tree and the results of the list (lot J3c)"): 7 new (`PageListRows`, `PageListCriteria`, `AdminListedPage`, `PageListSql`, `PageStatusSql`, `PropelPageListRows`, `DbalPageListRows`), 2 moved to `src/Page/Admin/` (`PageStatus`, `PageDate`) and 11 changed (`CmsPageAdminRepository`, `PageListRow`, `PageListPresenter`, `PageFilters`, `PageFilterPresenter`, `LinkedPage`, `LinkedPagesFinder`, `CmsPageAdminController`, `PageOnlineMessage`, `TheliaCMS.php`, `SymfonyServices.php`); `PageStatusCriteria` is the renamed `PageStatusSql`, `PageScreenTarget` is unchanged (it names no status class), no template changed (they read the arrays of the presenter); also `demo/src/Kernel.php` for the test alias of the port; 15 test files (8 changed, 1 renamed, 6 new) |
| J3d, the counters, the bin, the authors, the pages of a tag or a type | on `PageListRows`: `statusCounts()`, `childCounts()`, `countLive()`, `countInTrash()`, `binned()`, `authors()`, `idsOfTag()`, `idsOfType()`, `countsByTag()`, `countsByType()`; `CmsPageAdminRepository` names no model any more; the trash screen and its template read `StoredPage` | about 14: the port, the two adapters, `CmsPageAdminRepository`, `CmsPageAdminController`, `PageListPresenter`, `pages/trash.html.twig`, `PageTypeRepository`, `PageTagRepository`, `PageTagWriter`, `LinkedPagesFinder`, `ShowcaseStats`, `PageTypeAdminController`/`CmsTagAdminController` only if a signature forces them; coded (block "The counters, the bin, the authors and the pages of a tag or a type (lot J3d)"): 12 production files, 0 new: the port, `PageListSql`, `PropelPageListRows`, `DbalPageListRows`, `CmsPageAdminRepository`, `PageTypeRepository`, `PageTagRepository`, `PageTagWriter`, `LinkedPagesFinder`, `ShowcaseStats`, `pages/trash.html.twig`, and `PropelPageTagRows` for the pool of the pages a tag deletion detaches; `CmsPageAdminController` and `PageListPresenter` unchanged (the repository keeps its names); 11 test files changed or new |
| J3e, the reports over the content | on `PageContentRows`: the rows whose draft or published text holds a string, the translated rows with the draft of their source, the published HTML of the pages of a language; the raw SQL files go behind them: `SiteComponentUsage`, `SectionUsageFinder`, `SampleTextPageFinder`, `FoundPageNamer`, `PickablePages`, `StalePages`, `PublishedAccessibilityFinder`, `ShowcaseStats` | about 14: the port and the two adapters, the 8 files, `LinkedPagesFinder` (content read), `PageStatus` (union removed), and wiring if a class becomes a service; coded (block "The reports over the content (lot J3e)"): 21 production files, 8 new (the port `PageReportRows`, `PageReportSql`, `PropelPageReportRows`, `DbalPageReportRows`, four objects) and 13 changed (the 8 files above, `TheliaCMS.php`, `SymfonyServices.php`, `demo/src/Kernel.php` for the alias, `TreeOrder` and `TranslatedTitle` for the default language of a host with no `lang` table); a new port rather than `PageContentRows` (the reads join the pages and their texts, the picker reads no content); `LinkedPagesFinder` and `PageStatus` had nothing left to change (J3c, J3d); 14 test files changed or new |

Order and why: J3a first because the form is the only thing that cannot be done after the finders move (it needs `CmsPage` to read from) and the finders cannot move
before it (a controller cannot hold a `StoredPage` and fill a `CmsPage`); it is also the smallest, so it proves the comparison of `presenceChanges()` alone. J3b then
removes the model from every screen that opens one page. J3c before J3d because the row of the list is the shape the counters and the bin reuse. J3e last: it is
independent of the others (raw SQL on `cms_page_content`), and K (`SiteExporter`, `MediaUsageFinder`, `DocumentChecker`) follows it. After J3e and K, no file outside the
Propel adapters names a page model but `Webhook/PagePayload.php` and `PageWebhooks.php`. Ruling for J3c to J3e (2026-11-25): the list ports get a DBAL adapter and an in-memory double like every port, the back-office being Thelia-only today notwithstanding: the screens
must open in the demonstration host at step 6 (plan, "Steps"). The counts of the three sub-lots above include those files.

Split of K (2026-11-26, measured on the files; the four files of the lot that name a model or a table: `DocumentChecker`, `SiteExporter`, `MediaUsageFinder`, `IconCitations`; `SampleRecords` and `SiteImporter` name no model of the module, grep `TheliaCMS\Model`, `Query::`, `cms_*`: nothing to port; the four webhook files stay by decision). K as briefed is about 26 production files, over the limit of 25. Facts read in the code that decide the cut:

- The ports already hold most of what the four files read: `PageRows::idsOutOfTheBin($only)` (pages out of the bin), `PageReportRows::documentsHolding()` and `ItemContentRows::documentsHolding()` (the documents holding a string), `ComponentRows::all()`. What misses for `DocumentChecker` is the existence of a menu, of a live form and of a record of the shop.
- `MediaUsageFinder` and `SiteExporter` read the four columns of the content (draft and published, document and HTML) of every page and every item, and `SiteExporter` the pages in the order of the tree, the menus (all of them, the detached ones too) and their entries: new gestures (`PageReportRows`, `ItemContentRows`, `PageRows`, `MenuRows`). `MediaUsageFinder::pagesUsing()` hands `CmsPage` models to two callers and to `media/edit.html.twig`, which reads the title through the model.
- The export is a round trip (`SiteRoundTripTest`): the order of the records written is a contract, to diff before and after.

| Sub-lot | Content | Files |
|---|---|---|
| K1, the checker and the citations of an icon | `CatalogueRecords` (core), `TheliaCatalogueRecords`, `NoCatalogueRecords`; `MenuRows::existingIds()`, `FormRows::liveFormIds()` with their adapters; `DocumentChecker` and `IconCitations` on the ports | 13, coded (block "The checker of a document and the citations of an icon (lot K1)") |
| K2, the usage of a media and the export | `PageReportRows`, `ItemContentRows`, `PageRows` and `MenuRows` gestures for the whole content, the pages in the order of the tree and the menus; `MediaUsageFinder`, `CmsMediaAdminController`, `LinkedPagesFinder`, `media/edit.html.twig`, `SiteExporter` | 17, coded (block "The usage of a media and the export (lot K2)") |

Order and why: K1 first because it adds nothing to the export and its two files read the ports as they are; K2 then reuses the gestures of the same adapters, and carries the byte diff of the export and the statement counts of the export and of the usage of a media, which are measured on main at its start.

Why J1 is split (measured, nothing coded): J1 as briefed needs three interfaces, about four value objects, three Propel and three DBAL
adapters, the wiring (`TheliaCMS.php`, `SymfonyServices.php`, `StorageTableListener.php`, `Kernel.php` of the demo), the 13 J1 files
(`CmsPageIndex` stays SQL) and the callers of `PageFields` (below): about 30 production files, over the limit of 25 (J1a came to 22). Two facts make
it worse than the count. `PageFields::valuesOf(CmsPage ...)` is called by J1 (`PublishedPageRepository`) and by four J2 files
(`CmsPageAdminController`, `PageContentTarget`, `GenerationTargets`, `ContentTargets`), and `PublishedPageRepository::isLive(CmsPage)` by
`KindContents` (J2): the model is the currency between the sub-lots. And `PageSearch`, `SitemapThemeHook`, `ScheduledChanges`
are raw SQL that a DBAL adapter has to answer too (`MATCH ... AGAINST`, the FULLTEXT index, commits in the contract).

Proposed ports (names to settle with the dev): `Page/Storage/PageRows` for `cms_page` and `cms_page_i18n` (read back as a
`StoredPage` with the columns of the page and `StoredPageTexts` of one language, nulls when the language has no row, no fallback),
`Page/Storage/PageContentRows` for `cms_page_content` (`StoredPageContent`: draft and published columns, dates as
`DateTimeImmutable` by `StoredTime`), `Page/Storage/PageSearchRows` for `cms_page_search` (the search of the site and, in J2, the one
row written at publication). Three ports because the three have different keys (page id, page id + locale, page id + locale with a
FULLTEXT index) and because the search alone needs the commit-visible contract and the index in the Symfony schema.

Proposed split (each PR under 25 production files):

- J1a, single-page reads: `PageRows::find()`, `texts()`, `PageContentRows::find()`, `publishedLocales()`, `isReachable()`; the three
  tables of `cms_page`, `cms_page_i18n`, `cms_page_content` on Symfony with `fk_cms_page_document_page`, `fk_cms_page_revision_page`,
  `fk_cms_page_tag` (out of `KEYS_TO_COME`). Callers: `PublishedPageRepository::find()`, `draft()`, `isReachable()`,
  `publishedLocales()`, `isLive()` (over `StoredPage`), `PageFields` (a `valuesFrom()` over the two stored JSON strings next to the
  `CmsPage` form, which J2 removes), `PageDocumentRepository`, `MenuTargetResolver`, `CmsPageSeoElement`, `PagePayload`, `PageHeader`,
  `HeaderZone`, `HeaderZoneReader`. About 21 files.
- J1b, public lists and search: the listing gestures of `withTag()`, `ofType()`, `under()` (batch reads: the cost tests stay flat),
  `PageSearchRows::search()` and the FULLTEXT index `ft_cms_page_search_content` in the listener and `StorageSchemaTest` with its
  reason, `SitemapThemeHook`, `ScheduledChanges`, `SearchPagesTool`. The four-byte cases of the guarded models (`CmsPage`,
  `CmsPageI18n`, `CmsPageContent`, `CmsPageSearch` carry `EncodesSupplementaryCharacters`; checked in `Model/`) are split by
  adapter: J1a for the three tables, J1b for the search row. About 12 files.
- J2 and J3 as the table above, J2 taking the writes and the `CmsPage` parameter of `PageFields::write()`, `ContentKind`, `PageStatus`.

J1a is coded (block below, 22 production files: 9 new, 12 changed, the demo kernel); J1b is coded after it (second block below).

The page, its public reading (lot J1a, 2026-11-23):

- Two ports of the core, `Page/Storage/` (`PageRows`, `PageContentRows`), read only. `PageRows` holds `cms_page` and `cms_page_i18n`: `find()` (a
  `StoredPage`, every column, dates as `DateTimeImmutable` in the time zone of PHP, a page in the bin read like any other) and `textsIn()` (a
  `StoredPageTexts`: a language without a row, and a page that does not exist, read as nulls with both robots flags at 0, no other language
  answers). `PageContentRows` holds `cms_page_content`: `find()` (a `StoredPageContent`, every column), `isPublished()` (a date and a HTML, the
  HTML unread: what `isReachable()` asks), `publishedLocales()` (a date, ordered by language) and `publishedHtmlOfKind()` (the header zone: the
  published HTML of the page of a model and a kind, the first by id, bin and unpublished ones skipped). Choice of the split: three keys (page id,
  page id + language, and for the next lot the search row with its index), so `PageRows` takes the two tables read together by the site and
  `PageContentRows` the one the editor writes; `PageSearchRows` is J1b. Only the gestures the J1a files read were written: no writer, no list.
- The rule of what is online is one function (`StoredPage::liveAt()`, `isLive()` on a row): visible, out of the bin, an ordinary page (`model = 0`),
  inside its window (a publication date reached counts, a removal date reached does not). `PublishedPageRepository::isLive(CmsPage)` keeps its
  signature for `KindContents` (lot J2) and calls the same function.
- What stays in the services: the repository builds `PublishedPage` (blank texts read as none, the card of a share known or none, the tag read through
  `PageTagRows::find()`, the image through the library), `PageFields::valuesFrom()` reads the two JSON columns through the definitions of the type
  (next to `valuesOf(CmsPage)`, which lot J2 removes with `write()`). `PublishedPageRepository` now takes both ports; `MenuTargetResolver`,
  `PageDocumentRepository` and `CmsPageSeoElement` take `PageRows`; `HeaderZoneReader` takes `PageContentRows`. `PagePayload` reads the publication
  date through `PropelPageContentRows`: it is a Propel API resource and keeps `CmsPage` and `CmsPageTableMap` by design (Thelia only).
- Pool: the Propel adapters read by `select()` (arrays), never an object of the instance pool, so an object modified in memory and never saved
  (a refused write leaves one) is not read back; `testAPageModifiedInMemoryAndNeverSavedIsReadAsTheTableHoldsIt` and the twin on contents play it with
  the pool on. The immutable rows end the code that set the language on a pooled page in `find()` and `draft()`; `withTag()` and `listed()` (J1b)
  still do it on their own models, and no caller of `find()`/`draft()` read the language back from a page (checked: the callers read the `PublishedPage`).
- Four-byte characters: `CmsPage`, `CmsPageI18n`, `CmsPageContent` and `CmsPageSearch` carry `EncodesSupplementaryCharacters` (checked in `Model/`; the
  search row is J1b). The two Propel adapters read with `select()`, so each text column is decoded by `SupplementaryCharacters::fromNumericReferences()`;
  `PropelPageRowsTest::testFourByteCharactersStoredAsReferencesAreReadAsCharacters` and the one of the content write `&#128512;` by `UPDATE` on every
  text column and read it back through the port (also through `publishedHtmlOfKind()`); `Storage/EmojiRoundTripTest` is unchanged and green. Symfony stores
  the characters as they are (`DbalPageRowsTest`, `DbalPageContentRowsTest`).
- Symfony tables: `cms_page`, `cms_page_i18n`, `cms_page_content` (`DbalPageRows::withTables()`, `DbalPageContentRows::withTable()`, declared by
  `StorageTableListener`), identical to `TheliaMain.sql`, with `fk_cms_page_tag`, `cms_page_i18n_fk_058391` and `fk_cms_page_content_page`; the keys
  `fk_cms_page_document_page` and `fk_cms_page_revision_page` are created now (`DbalPageDocuments`, `DbalPageRevisionRows`), `KEYS_TO_COME` is empty,
  the three tables are in `COMPARED`. The index DBAL adds behind each key to the pages is listed in `KEY_INDEXES_OF_DBAL` (`cms_page_content`,
  `cms_page_document`, `cms_page_i18n`, `cms_page_revision`), as for the other tables. `cms_page_search` and its FULLTEXT index
  `ft_cms_page_search_content` are NOT created here: they come with J1b (the index is made by Thelia at activation, `TheliaCMS.php`, and absent
  from `TheliaMain.sql`; J1b declares it in the listener and allows it by name in `StorageSchemaTest`, with its reason). The key of `cms_page_search`
  to `cms_page` comes with that table. DBAL accepts a key to a table declared later (tried: moving the pages after the documents in the listener
  changes nothing), the order of the listener is for the reader. With the table of the pages the Symfony tests of the documents, the versions and the unit
  of work insert a page before attaching a row to it (`aPage()`).
- Contracts: `PageRowsContract` (16 cases) and `PageContentRowsContract` (18), played by `PropelPageRowsTest` (+2 cases of its own: four bytes, the pool)
  and `PropelPageContentRowsTest` (+2) on Thelia, `DbalPageRowsTest` (+1: four bytes) and `DbalPageContentRowsTest` (+2: four bytes, one row per
  page and language held by the index) on Symfony, and `InMemoryPageRows` / `InMemoryPageContentRows` (the second over the first, to tell the zone).
  The rows are put in by an abstract set-up of each test (`storePage()`, `storeTexts()`, `storeContent()`, `aTag()`): models on Thelia, SQL on
  Symfony, arrays in memory; the writes of J2 will replace them where they can. Services: `PublishedPageReadTest` (14 cases, Thelia: the published
  snapshot, the flags, the tag, what is out of the rules, the languages, the draft, the fields, the menu entry, the zone, the head of a page),
  `PageFieldsStoredValuesTest` (7, unit), one case added to `PageImageTest` (the image of a draft) and one to `PagePayloadTest` (the publication date).
  The cost tests (`PublishedPageCostTest`, `ReachabilityCostTest`, `PageListingCostTest`) are unchanged and green: `find()` is four statements as before
  (page, content, texts, tag), `isReachable()` two. Texts are compared with `assertSame`.
- Behaviour that changes: `publishedLocales()` and `HeaderZoneReader` now order their answer (by language, by page id; they did not order);
  `PagePayload::$publishedAt` is a `DateTimeImmutable` (the format of the payload is the same); `isLive()` of a row is read from the table, not from a
  pooled object; the dates read by the new ports are `DateTimeImmutable`.
- Left on the models: for the page (`CmsPage*` named outside the Propel adapters), the J1b files `PublishedPageRepository` (lists), `SearchPagesTool`,
  the raw SQL of `PageSearch`, `SitemapThemeHook`, `ScheduledChanges`; all the J2 and J3 files and the K files of the cartography, `PagePayload` by design.
  The integration tests keep the models for their fixtures.
- Classifications settled when coding (table above): `PageHeader` and `HeaderZone` moved to J2, `CmsUrlService` J2, `PageDocumentRepository` J1 (done),
  `PageStatus` J3, `FoundPageNamer` J3.
- Sabotage, `var/measure/sabotage-storage-4j1a.py` (`demo|thelia|unit`, `--check` at "not applying: 0" for the three: 101, 172 and 39 mutations).
  Final journals: `sabotage-storage-4j1a-demo.fourth.out` (101 mutations on the DBAL adapters, the declaration of the tables and the keys, the
  alias: 100 red, 1 equivalent; 77 of 77 cases seen red), `sabotage-storage-4j1a-thelia.second.out` (171, on the two Propel adapters, the live rule, `StoredPageContent` and the services over the ports; 167 red, 4 equivalent; one more played by name afterwards, red) and `sabotage-storage-4j1a-unit.out` (38 on the doubles, `StoredPage`, `StoredPageContent` and `PageFields`: all red; one more played by name afterwards, red).
  The first runs are kept: `sabotage-storage-4j1a-demo.out` (81 mutations, 6 unseen: two flags read for each other, the id of a content read
  as its page, an empty published HTML, an empty zone HTML, and a mutation that did not parse), `sabotage-storage-4j1a-demo.second.out` (101; two schema mutations that
  could not build, the one SET NULL on a NOT NULL column), `sabotage-storage-4j1a-demo.third.out` (their replay), `sabotage-storage-4j1a-thelia.out` (177: 136 red, 41
  green, the services read through the ports had no case: the published snapshot, the draft, the flags, the menu, the zone, the head) with
  `.replay.out` and `.replay2.out`, then the second run. Cases added or tightened from those runs: the flags of a page and of a language each in their
  own column, the id of a content, an empty zone HTML, `PublishedPageReadTest` (14), `PageFieldsStoredValuesTest` (7), the image of a draft, the
  publication date of the payload. One mutation (`published on the date alone`) came back green in the replay and red when replayed alone (`.replay2.out`) and
  in the second run; the cause of that one green is not established (the first service run of the replay), the case that kills it exists.
  Equivalent mutations, each tried: the published languages and the zone read without `ORDER BY` / without `LIMIT 1` on Thelia
  (the unique index of the language and the scan by page id give the order, and the first element of the array is taken: the doubles' and DBAL's order
  mutations are red); `CmsPageSeoElement` asked for the page 0 (`find(0)` is null, as the guard); the pages declared after the documents in
  `StorageTableListener` (DBAL accepts a key to a later table). Two cases stayed green in these journals and were seen red by a mutation added afterwards, played by name:
  `PropelPageContentRowsTest::testAZoneWithADateButNoHtmlReadsNull` (a null HTML read as empty), `PageFieldsStoredValuesTest::testAPageWhoseTypeHasNoFieldsHasNoValues`
  (the stored values given for a type without fields). The one case held by the schema alone on Symfony (`DbalPageContentRowsTest::testOnePerPageAndLanguageIsKeptByTheIndex`)
  is red when the declaration of the unique index is dropped from `DbalPageContentRows`; the test database of the demo is rebuilt by each run, so it
  cannot be sabotaged by `DROP INDEX`. No case of J1a is held by the schema alone on Thelia (the contract only reads).

The page, its public lists and the search (lot J1b, 2026-11-23):

- Where the gestures went. The lists stay on `PageRows` (the port already holds `cms_page` and `cms_page_i18n`, and a list is a page with its texts in
  one language, plus the publication date of its content): `publishedListing(locale, PageListingFilter)` gives `ListedPage` rows (the `StoredPage`, the
  `StoredPageTexts` of the language, the publication date) of the pages out of the bin, visible, ordinary (`model` 0) and published in the language,
  by page id; the filter takes a type, a tag, a list of ids (an empty list reads none), a part of the title and a page to leave out. `childrenOf(parents)`
  gives the ids of the children of a whole level, the bin included (one read per level, as the repository read one per level before). `indexableLocales(locales)`
  gives the sitemap its rows (`IndexablePageLocale`: page, language, publication date, the two dates of the page; `isOnline($now)`) and
  `nextScheduledDates($after)` the next publication and removal (`NextScheduledDates`). The search is a port of its own, `PageSearchRows::search()`
  (`PageSearchHits` of `PageSearchHit`): it has a key of its own (page + language over a FULLTEXT index), its own table, and a contract that plays outside the
  transaction of the suite. The write of the index row (publication) stays with J2: the contract writes the row by fixture.
- What is online, once. The lists and the sitemap do not copy the rule in SQL: the port leaves out what no date brings back (bin, hidden, model, no
  published content) and the service applies `StoredPage::isLive()` / `IndexablePageLocale::isOnline()` at the instant it chooses, so a test can give
  `$now`. The search has to filter in SQL (the slice and the total must agree), so it repeats the window; `PageSearchRowsContract::testTheWindowOfPublicationIsTheRuleOfWhatIsOnline`
  puts a date on each edge (publication reached, removal reached, one second either side) and compares the answer with `StoredPage::liveAt()` itself.
- What stays in the services: `PublishedPageRepository` builds the cards (tag read once per tag, image through the library, addresses by batch of 500, fields
  by `PageFields::valuesFrom()`), filters by `isLive()`, sorts (`withTag`: most recent first, then page id) and cuts; `PageSearch` makes the expression, the slice and
  the excerpt; `SearchPagesTool` takes the first 20 pages online (the title filter is the port's) and their addresses from `PageUrls`; `SitemapThemeHook`
  gives the active languages (`Languages`) instead of joining `lang`; `ScheduledChanges` keeps its cache and reads the dates through the port. After J1b none of these
  files names a model of the page, a table or a `Query`: `Page/PublishedPageRepository.php`, `Search/PageSearch.php`, `Sitemap/SitemapThemeHook.php`,
  `Page/ScheduledChanges.php`, `Generation/Tool/SearchPagesTool.php`. `Search/Tnt/CmsPageIndex.php` stays SQL, as the cartography said.
- One SQL statement per gesture and per adapter: raw in `PropelPageRows` / `PropelPageSearchRows` (no model holds a score or a MIN over two columns; by
  PDO, no pooled object), written again in `DbalPageRows` / `DbalPageSearchRows`.
- Four-byte characters: the search row (`CmsPageSearch`) is guarded like the three others. `PropelPageRows` decodes every text of a list (`self::text()`),
  `PropelPageSearchRows` decodes the title and the text, and writes the expression the way the column stores it (`toNumericReferences()`: an expression with an emoji
  on the `utf8mb3` connection of Thelia is refused by the engine otherwise); the title filter of a list is encoded the same way (a title with an emoji is found: it was not
  before, `filterByTitle()` of the tool took the character as it was). Symfony stores and reads the characters.
- Symfony: `cms_page_search` is declared by `StorageTableListener` (`DbalPageSearchRows::withTable()`), identical to `TheliaMain.sql` with the key
  `fk_cms_page_search_page`, and `StorageSchemaTest` compares it (`COMPARED`; the index DBAL adds behind the key is in `KEY_INDEXES_OF_DBAL`). The FULLTEXT index
  `ft_cms_page_search_content` is declared in the listener too and allowed by name in `StorageSchemaTest::INDEXES_OF_ACTIVATION`: Thelia makes it at activation
  (`TheliaCMS::createSearchIndex()`), the file `TheliaMain.sql` does not hold it, so the comparison with the file would see one index more; the test asks for it by
  name, on `content`, of the FULLTEXT type. `KEYS_TO_COME` stays empty.
- The search after the commit: `PageSearchRowsContract` plays outside the transaction of the suite (`PropelPageSearchRowsTest` with `$useTransaction = false`, the
  pages deleted at `tearDown()` and the rows of the index, the texts and the contents going with them by their keys; the Symfony connection commits each
  statement and the test starts by emptying `cms_page`), as `TransactionsContract` does. The words of the cases are made up (`zorglubix`, `exclusix`...) and no
  case rests on what MySQL 8 and MariaDB differ on (words under three letters, stop words, the 50 % threshold of the natural mode): the one case on the score
  puts six occurrences against one.
- Contracts: `PageListingContract` (20 cases: what a list takes, every column read back, the filters, the title taken literally and with an emoji, the window left to the rule,
  the children, the indexable languages and their window, the next dates), played by `PropelPageRowsTest`, `DbalPageRowsTest` and `InMemoryPageRowsTest` (the double reads the
  contents through `InMemoryPageContentRows`, which is built over it); `PageSearchRowsContract` (14 cases), played by `PropelPageSearchRowsTest` (+2 of its own: the
  expression with an emoji, the references of the columns) and `DbalPageSearchRowsTest` (+2: the key to the page, the characters as they are); no double for the search (a FULLTEXT
  index is not worth a copy; `PageSearch` is tried against a fake of the port, `Tests/Unit/Search/PageSearchTest`, 3 cases). Services: `PublishedPageListsTest` (6: the tie
  by page id, the recency order, the instant given, the tag and the other columns of each card, the fields) and `SearchPagesToolTest` (6), both on Thelia. Texts are compared with `assertSame`.
- Behaviour that changes: a list of the pages of a tag orders the pages published at the same second by page id (they were in the order the engine gave); the search orders equal
  scores and titles by page id; the tool `search_pages` gives `""` as the address of a page that has none (it gave the core's `?view=` fallback, which the module never serves) and a page that has a
  published content but no row of texts in the language is listed with an empty title when the query is empty (the inner join on the texts is gone); the sitemap reads the active languages
  from `Languages` (`lang.active`, as before) and the lists and the tool apply the window at one instant per call; `PublishedPageRepository::isLive(CmsPage)` is removed, `KindContents::adopt()` (J2) calls
  `StoredPage::liveAt()` itself and no longer takes the repository; `ScheduledChanges` takes `PageRows`.
- Left on the models for the page (`CmsPage*` named outside the Propel adapters): all the J2 and J3 files and the K files of the cartography, `PagePayload` by design, `Search/Tnt/CmsPageIndex.php` (SQL for TntSearch);
  nothing of J1 remains. `PageSearch`, `SitemapThemeHook`, `ScheduledChanges` and `PublishedPageRepository` could now move to the core on their own account once their other dependencies do.
- Sabotage, `var/measure/sabotage-storage-4j1b.py` (`demo|thelia|unit`; `--check` at "not applying: 0": 134, 187 and 55 mutations). Final journals: `sabotage-storage-4j1b-demo.second.out`
  (134 mutations on the DBAL adapters, the declaration of the two tables and of the FULLTEXT index, the alias: 130 red, 4 equivalent) and `sabotage-storage-4j1b-unit.second.out` (55 on the double,
  `StoredPage`, `IndexablePageLocale` and `PageSearch`: 54 red, 1 equivalent). The first runs are kept: `sabotage-storage-4j1b-demo.out` (134: 20 listing columns and two search windows unseen, two mutations that
  did not parse because of a quote in a PHP string; the cases added after it: every column of a list, a published HTML without a date for the sitemap and for the search) and `sabotage-storage-4j1b-unit.first.out`.
  Equivalent mutations, each tried: a list read without `ORDER BY p.id` (InnoDB reads `cms_page` by its primary key), the children and the indexable languages read for an empty list
  (DBAL writes an empty `IN` as `IN (NULL)`: nothing is read either way; the guard is for Propel, where an empty `IN ()` is a syntax error), the search without the page id as last sort key (ties come in the
  index order, which is the id on this engine; the case that asks for it stays), the moment of `nextScheduledDates()` not cut to the second in the double (the dates are whole seconds).
- Thelia side: integration suite `integration-4j1b-final.out` (2736 tests, 15326 assertions, 7 skipped, 1 incomplete: the same skips and the incomplete of J1a; the first run, `integration-4j1b-first.out`, was green too at 2731). The `testAnExpressionWithAFourByteCharacterIsWrittenAsTheTextIsStored` case is green on MariaDB: the stored reference `&#128512;` is indexed as the word `128512`, and `+&#128512;` finds it. Sabotage on Thelia: 187 mutations (the `--check` count), final journals `sabotage-storage-4j1b-thelia.third.out` (180: 176 red, 4 green) and `sabotage-storage-4j1b-thelia.fourth.out` (the 7 added since and the one green that a new case killed: all 8 red), i.e. 184 red and 3 equivalent. The first runs are kept: `sabotage-storage-4j1b-thelia.out` (179: 17 green, the services had no case on the fields, images, blank texts, dates and positions of a card, the order of a tag list, the one-tag-per-card memo, and the publication-only change), `sabotage-storage-4j1b-thelia.second.out` (their replay by name, with a mutation of mine that numbered the wrong occurrence of a line: the image of `find()` for the image of a list). Cases added from those runs: `PublishedPageListsTest` (6), `SearchPagesToolTest::testAnEmptyQuery…` (6 in all), `ScheduledChangesTest::testAPublicationAloneIsTheNextChange…`. Equivalent mutations, each tried: a list or the indexable languages read without `ORDER BY` and the search without the page id as last key (MariaDB gives the primary key or index order on these joins; the cases that ask for the order stay, and the `ORDER BY` mutations that reverse it are red). The alias of `PageSearchRows` to a wrong class is not a mutation the script can play (the compiled container is kept): played by hand with `cache:clear` before and after, `PageSearchTest` and `ZonePageOfflineTest` red on the `TypeError` (`alias-4j1b-mutated.out`), file put back, green again. The FULLTEXT index is the one thing on Thelia only the schema holds: `ALTER TABLE cms_page_search DROP INDEX ft_cms_page_search_content` on the test database turns all 16 cases of `PropelPageSearchRowsTest` red (`schema-4j1b-fulltext-dropped.out`), the index added back, `SHOW CREATE TABLE` before and after identical but for `AUTO_INCREMENT` (`schema-4j1b-search-before.txt`, `…-after.txt`). The unit, demo and Thelia journals end at `--check` « not applying: 0 » (55, 134, 187).

The page, its writes (lot J2a, 2026-11-24):

- Where the gestures went. On `PageRows` (the port already holds `cms_page` and `cms_page_i18n`, and a write needs the same two keys), named for what they do, none
  saves an object that was changed: `create(NewPage)`, `saveSettings(id, PageSettings)`, `writeFields(id, fields, author)`, `writeTexts(id, StoredPageTexts, author)` (replaces what the
  language held, adds the row when there is none), `writeSlug(id, locale, slug)` (the segment of the address and nothing else), `arrange(list<PagePlace>, author)` (parent and position),
  `setVisibility`, `setTag`, `moveToBin`, `restore`, `purge`, `signAs` (the author alone, no date). Reads added for the writers: `count()`, `ordinaryChildrenOf(parent)` (the tree order),
  `modelsOf(type)`, `binnedBefore(moment)`, and a flag on `childrenOf(parents, inBin)`. The objects are `final readonly` (`NewPage`, `PageSettings`, `PagePlace`; the texts are the `StoredPageTexts` of
  J1a). No `copy()` gesture: a copy is `create()` and one `writeTexts()` per language, composed by `CmsPageWriter::copyOf()` (the rule of what a copy keeps is the writer's: the address, the
  fixed address and the canonical point at the exact page and are not copied). A gesture on a page that does not exist writes nothing, and no text is stored without its page (the texts are written
  by `INSERT ... SELECT ... FROM cms_page WHERE id = ?`).
- Transactions. A gesture opens no unit of its own (`PageRows` says so, as `MenuRows`); the services open it with `Storage/Transactions::run()`. Inside one: `saveDraft()` (page, texts, content row, address of the
  language and of the subtree), `saveSeo()`, `saveFields()`, `moveToTrash()` (the pages of the branch go to the bin and `PageAddresses::removeOfPages()` takes their addresses in the same unit),
  `restore()` (the pages, then the address of each in every language of its contents and in the language of the editor), `toggleVisibility()`, `setVisibility()`, `setTag()`, `move()`, `place()` (positions, then
  `rebuildSubtree()`), `copyOf()` (page, texts, contents, addresses, and the copy of the document files last), `TrashPurger::purge()`, `PageTypeWriter::delete()`, the two seeders (page and texts). Through
  `afterCommit()`: the purge of the cache (`PageInvalidator`), the activity log, the deletion of the files of a purged page. Proof: `PageWriterUnitOfWorkTest` (outside the transaction of the suite, a trigger of the test
  database refuses the deletion of an address): the bin takes the addresses out in the same unit and the purge sees the connection back at its depth from before the call; a refused removal leaves the parent and the
  child out of the bin, both addresses there and nothing purged; a failed purge of the bin keeps the file of a document, and so does a purge that joined an outer `Transactions::run()` which throws after it returned (the files are deleted after the outermost commit, never after a rollback); `PageWriterEffectsTest` reads the log of the back office and the tags purged for the bin, the restore, the toggle, the bulk, the tag, the move, the SEO, the fields and the creation.
- Dates. `created_at` and `updated_at` are written by the adapters from `StoredTime::now()`, never by the timestampable behaviour of the models nor `NOW()`: the Propel adapter writes by one SQL statement per gesture,
  the DBAL one by `insert()`/`update()`. `PageWritesContract` fixes the clock (`ClockSensitiveTrait::mockTime()`) on both adapters and the double: a creation stamps both dates and the author twice, a settings write moves
  `updated_at` and keeps `created_at`, the bin, the restore, the visibility, the tag and the arrangement move `updated_at` of the pages given only, `signAs()` and `writeSlug()` move no date, the bin stamps all its pages at one instant,
  and `binnedBefore()` cuts its moment to the second.
- Propel pool. The Propel adapter builds no model: a write is one SQL statement (the key of the tag, `fk_cms_page_tag`, refuses it whole), so a refused write leaves nothing in the instance pool, and each write empties the pool of
  `CmsPage` and `CmsPageI18n` (a model read before holds the values of before). Both are played with the pool ON in `PropelPageRowsTest`: `testATagThatDoesNotExistIsRefusedAndLeavesNothingInThePool` replays the three refusals
  (`create`, `saveSettings`, `setTag` with a tag that does not exist) after two pages were read by `CmsPageQuery::findPk()`, and finds the tag, the type and the author as they were, by the model and by the port; `testAModelReadBeforeAWriteOfThePortIsReadAsTheTableHoldsItAfter`
  warms the pool of the page and of its texts, writes by the port (`saveSettings`, `arrange`, `writeTexts`, `moveToBin`) and reads the model: the new values. The contract itself runs with the pool off, as the others.
- Four-byte characters. `CmsPage` and `CmsPageI18n` carry `EncodesSupplementaryCharacters` and the adapter writes by SQL: each text column goes through `SupplementaryCharacters::toNumericReferences()` (`content_kind`, `fields`, the twelve
  texts of a language, the slug). `PropelPageRowsTest::testFourByteCharactersAreWrittenAsReferencesAndReadBackAsCharacters` reads the RAW table after `create`, `saveSettings`, `writeFields`, `writeTexts` and `writeSlug` (`&#128512;`) and the port
  decodes it; the test connection carries utf8mb4, so only the raw read proves the encoding. Symfony stores the characters as they are (`DbalPageRowsTest`).
- What stays in the services. `CmsPageWriter` keeps the rules (what a copy keeps, the model of a type is binned with its type only, a bin takes the branch and the restore refuses a parent in the bin, the walk of a branch stops on a page it
  has seen, one purge of the cache and one entry of the log per gesture, the positions written for the pages whose place changed) and reads the page through `PageRows`; `CmsUrlService` reads the parent, the ancestors and the children through
  the port (the walk of the children stops on a page it has seen) and stores the segment through `writeSlug()`; `PageAuthorship::sign()` is `signAs()`; `TrashPurger` takes the pages from `binnedBefore()`; `PageTypeWriter` the models from
  `modelsOf()`; `PageDocumentWriter` asks `find()`; the seeders create the page and its texts by the port in a unit of their own (`new PropelPageRows()` and `new Transactions(new PropelTransactionBoundary())` as defaults: they run at activation with no container).
  `PagePlacement::parentUnder(int $targetId, int $targetParent)` takes ids. The page in hand follows the table after a write (`followWrite()`: no longer new, texts of the language no longer new, columns reloaded; the slug, the visibility and the parent are set on it).
- Symfony. No table, key or index changed: J1a declared `cms_page` and `cms_page_i18n` and `StorageSchemaTest` compares them. `DbalPageRows` writes with `insert()`, `update()` and one `INSERT ... SELECT ... ON DUPLICATE KEY UPDATE` for the texts; the
  tag refusal is `ForeignKeyConstraintViolationException` (`DbalPageRowsTest::testATagThatDoesNotExistIsRefusedAndNoPageChanges`: held by `fk_cms_page_tag`). The writer, the services and the seeders are Thelia only for now (root folders): the DBAL adapter is proved by
  the contract. `SymfonyServices.php`, `StorageTableListener.php` and the kernel of the demo are unchanged.
- Contracts and counts. `PageWritesContract` (24 cases: creation and defaults, settings and what is not a setting, nulls, a missing page, the texts in a language with every column, replaced and the others kept, the slug alone, the fields alone, the arrangement,
  visibility, tag, the bin and the restore at one instant, the purge with the texts, the author alone, the count, the tree order of the children, the children with and without the bin, the models of a type, the pages binned before a moment) played with `PageRowsContract`
  by `PropelPageRowsTest` (+3 of its own: four bytes, the pool after a write, the refusals with the pool on), `DbalPageRowsTest` (+2: four bytes, the refusals) and `InMemoryPageRowsTest` (the double, `InMemoryPageRows`: the tag key is not played by it, a double does not know the tags).
  Services, on Thelia: `PageWriterUnitOfWorkTest` (6), `PageWriterEffectsTest` (23: the bin of a branch and what was binned before, the restore with its addresses in every language, under a parent in the bin and with a parent gone, the toggle, the bulk and the
  tag, the move and the place and their purge, a copy, a page started from a model, one model per type, a fixed address and its segment, a binned child not re-addressed, a reorder under the same parent that rewrites no address and logs no move, a stored page addressed from its title, a document on a missing page, the SEO, the fields, the creation not purged),
  `PageSeedersTest` (4: the two seeders, and `TheliaCMS::seedWhenNoPage()` on a site that holds a page and on one that holds none), and cases added to `PageAuthorshipTest` (the SEO, the fields, the bulk visibility and the tag sign the pages). Suites: unit 3320 (`unit-4j2a-final.out`, 3296 at J1b), integration 2797 with 7 skipped and 1 incomplete
  (`integration-4j2a-final2.out`; `integration-4j2a-final.out` is the run before the last three cases, 2793; 2736 at J1b; the first run, `integration-4j2a-1.out`, had 11 failures: the page in hand kept its texts of the language as new and the next `save()` of it wrote nothing, fixed by `followWrite()`), demo 1210 (`demo-4j2a-final.out`, 1184 at J1b), `composer stan`
  and `composer cs` clean, `lint:container` clean. Texts are compared with `assertSame`.
- Behaviour that changes. A write of the texts replaces every column of the language from the page in hand (Propel wrote the modified columns). `updated_at` and `updated_by` move on every gesture that changes the page (a save with the same author used to leave
  `updated_at` where it was when no column of the page row changed). The purge of the cache and the log of the writer run after the commit and a failure of theirs no longer rolls back a committed write (they ran inside the `try` that rolled back). The bin stamps its pages from
  the clock of the core (it read `new \DateTimeImmutable()`). A restore writes every page of the branch, then rebuilds the addresses (it did both page by page), and rebuilds them from the table, not from the page in hand. A copy is read from the table, not from the page in hand.
  `CmsUrlService` stores the segment alone (a `save()` of the page in hand wrote with it whatever else the page in hand had changed). The children of a page are read in the order of the tree (`position`, `id`), and a branch by id. Signatures: `PageAuthorship::sign()` loses its connection, `TrashPurger::due()` gives
  `list<StoredPage>`, `PagePlacement::parentUnder()` takes two ids, `HomePageSeeder::seed()` returns the id of the page, `CmsPageWriter`, `PageAuthorship`, `TrashPurger`, `PageTypeWriter` and `PageDocumentWriter` take `PageRows` (autowired).
- Left on the models, for the page (`CmsPage*` named outside the Propel adapter), with the reason: `CmsPageWriter` (the `CmsPage` of its signatures is the carrier of what a screen set, fed by `CmsPageAdminRepository` of J3; `CmsPageContent*` for `renderDraftAgain()`, `removeProvenance()`, `contentFor()`, the contents of a copy and
  `localesOfContents()`: J2b; `CmsPageTableMap`/`CmsPageI18nTableMap` for `presenceChanges()`, which reads what the carrier changed; `CmsPageQuery` to give back the page copied: J2c); `CmsUrlService` (`refresh()`, `rebuild()`, `slugOf()`, `fixedAddressOf()` read the page in hand, which five J2b and J2c files hold: J2c moves them to ids);
  `PageAuthorship::stamp()` (the J2b and J2c files that save a `CmsPage`); `CmsPageAdminController`, `CmsPageBulkController`, `PageOnlineMessage` (the screen holds the model that the J3 repository gives), `PageTagWriter` (a typed parameter of a purge), `PageWebhooks` (fed by `PageContentTarget`, J2b1); the two seeders and `TheliaCMS.php`
  keep `CmsPageContent*` and `CmsPageQuery` (`regenerateRewrittenUrls()` lists the pages and the languages of their contents: J2b). Names no model any more: `PagePlacement`, `TrashPurger`, `PageTypeWriter`, `PageDocumentWriter`, `PurgeTrashCommand`.
  `PageFields::write(CmsPage)` is not in the cartography of J2a and stays on the model (the writer calls it before it reads the carrier).
- Sabotage, `var/measure/sabotage-storage-4j2a.py` (`demo|thelia|unit`; `--check` at "not applying: 0": 132, 296 and 99 mutations: the adapters, the objects `NewPage`, the double and the services). Journals kept. Unit: `sabotage-storage-4j2a-unit.out` (88: 78 red, 10 green: the bin not kept by `saveSettings`, five columns of
  the slug, the author and the date of `setTag`, the order of `binnedBefore()`, its moment not cut), `-unit.second.out` (88, all red after the cases were tightened), `-unit.third.out` (99, all red: the defaults of `NewPage` and the ids of the double added). Demo: `-demo.out` (130: 126 red, 3 green, 1 that did not parse),
  `-demo.second.out` (130: 129 red, 1 equivalent), `-demo.third.out` (the 2 added since, four-byte characters spelled out by the adapter: red): 131 red, 1 equivalent. Thelia: `-thelia.first.out` (147 played, 139 red, 8 green; stopped by me to fix the cases), `-thelia.second-aborted.out` (a mutation that loops for ever hung the run: the script now cuts a run
  after four minutes and counts it red), `-thelia.second.out` (49: 36 red, 13 green), `-thelia.third.out` (100: 61 red, 39 green), `-thelia.fourth.out` (the 60 green ones replayed after the cases added: 51 red, 9 green), `-thelia.fifth.out` (3 more tightened: red), `-thelia.sixth.out` (3 more: the reorder under the same parent that must rewrite no address, the purge joined to an outer unit that rolls back, and the guard of `TheliaCMS::seedWhenNoPage()` moved out of `postActivation()` to be tested: all red): 293 red, 3 not red (equivalent), i.e. 296. The service mutations run the tests that name the writer first and are
  replayed on the wide set (`Integration\Page\`, `Kind`, `Zone`, the import, the seeders) when they stay green. Cases added from those runs: `PageWriterEffectsTest` (23), `PageSeedersTest` (4), the purge cases of `PageWriterUnitOfWorkTest`, the author cases of `PageAuthorshipTest`, the raw read after `create()`, and in the contract the bin kept by `saveSettings()`, every column of the slug, the
  author and the date of `setTag()`, the order and the moment of `binnedBefore()`, the two robots flags. Two mutations are red because the run was cut after four minutes (a walk of the children without its guard against a cycle, `service: branch: a page walked twice` and `service: address: a descendant walked twice`): a test of the suite hangs on them, which would fail a CI run too, but no case names the cycle by an assertion.
- Equivalent mutations, each tried (the three of Thelia: the ids over 0, the segment written again, the binned descendants; the DBAL one first): `purge([])` on DBAL read as `DELETE ... IN (NULL)` (an empty `IN` is written `IN (NULL)` by DBAL: nothing deleted either way; the guard is for Propel); `PageAuthorship::sign()` without filtering the ids over 0 (a page 0 does not exist: nothing is written either way); the segment written again when it is the stored one
  (`CmsUrlService::remember()`: the same value goes in); the children of a binned page read with the bin in `descendantsOf()` (a binned page has no address, so no language to rebuild).
- Nothing is left unverified. The two that were (`activation: the count of the pages ignored`, `purge: the files deleted before the commit`) are tested now: the guard of `postActivation()` is `TheliaCMS::seedWhenNoPage()` (static, called by `postActivation()`), played on a database that holds a page (nothing seeded, no second home page) and, in the transaction of the test, on one emptied of its pages (home and legal pages seeded, the first page of the tree is the home page); the files are checked by a purge that joins an outer unit made to fail.
- Schema-held cases on Thelia: the refusal of a tag that does not exist (`PropelPageRowsTest::testATagThatDoesNotExistIsRefusedAndLeavesNothingInThePool`) is held by `fk_cms_page_tag`: `ALTER TABLE cms_page DROP FOREIGN KEY fk_cms_page_tag` on the `test` database turns it red (`schema-4j2a-tag-key-dropped.out`), the key added back; the cascade of the texts and
  the purge of the page with them (`testPurgedPagesAreGoneWithTheirTextsAndTheOthersStay`) is held by `cms_page_i18n_fk_058391`: dropped, it is red (`schema-4j2a-i18n-key-dropped.out`), added back. `SHOW CREATE TABLE cms_page` and `cms_page_i18n` before and after are identical but for `AUTO_INCREMENT`
  (`schema-4j2a-page-before.txt`, `schema-4j2a-page-after.txt`). On Symfony the key of the tag is declared in `DbalPageRows::withTables()`: its sabotage (`schema: the key of the tag dropped`, `not setting null`, the cascade of the texts) is in the demo journals, red.

The page, its content row and its search row (lot J2b1, 2026-11-24):

- Where the gestures went. On `PageContentRows` (the port of the reads of J1a), named for what they do, none saves an object that was changed: `ensure(page, locale)` (the row the settings save creates, empty, left as it is when held), `create(NewPageContent)` (a seeder, a copy: refused when the page or the key is
  missing), `claimDraft(page, locale, readVersion)` (the lock, below), `saveDraft(...)` with the claimed version plus one (creates the row), `rewriteDraftHtml`, `replaceDraftProvenance`, `removeProvenance`, `publish(page, locale, ContentSnapshot)` (creates the row), `rewritePublishedHtml`, `followSource`, `takeOffline`;
  reads for the writer and the commands: `locales(page)`, `localesWithDraft(page, wanted)`, `localesWithPublishedDocument(page, wanted)`, all in the order the rows were created. On `PageSearchRows`: `index(page, locale, text)` (one row per page and language, replaced when it exists) and `textOf()`. No gesture removes
  the row of the search: the code keeps it when a page is unpublished (the query leaves a page that is not published out, plan l.857-866 says so), `PageContentUnitOfWorkTest::testUnpublishingKeepsTheRowOfTheSearchAndPublishingAgainReplacesIt` pins it. The object is `NewPageContent` (final readonly); the double is `InMemoryPageContentRows`.
  The Thelia adapter writes through the model, as `PropelItemContentRows` does (the dates are set from `StoredTime`, `keepUpdateDateUnchanged()` shuts the timestampable behaviour off); the DBAL one by `INSERT ... ON DUPLICATE KEY UPDATE` and `UPDATE`.
- The claim. `claimDraft()` finds the row by its key without a lock, then locks it by its id (`SELECT ... FOR UPDATE`) and compares the version: a row never saved is at version 0 and takes no lock (a lock on the missing row of a unique index blocks the writers that create it). Thelia calls `DraftLock::claim()` (unchanged: the items still use it), DBAL has its own SQL. A stale version throws
  `StaleDraftException` with the version, the author and the date of the draft. `PageContentRow::claimDraft()` ignores the connection the writer hands in: the port writes on the connection of the unit in progress. `DraftRaceTest` is green; the DBAL lock is proved by two connections of one process (`DbalPageContentRowsTest::testTheClaimLocksTheRowForAnotherConnection`: the second claim waits, then gives up with `LockWaitTimeoutException`; free once the first unit ended).
- Transactions. `ContentWriter` opens `Storage/Transactions::run()` (it opened a Propel transaction by hand): `saveContent()`, `restoreDraft()` (the claim, the draft kept, the new draft and the mark put back in one unit), `publish()` (claim, content row, search row through `duringPublication()`, revision, and the address of the language when the page lacks one),
  `unpublish()`; `CmsPageWriter::renderDraftAgain()` (claim then `rewriteDraftHtml()`), `removeProvenance()` (claim then `removeProvenance()`), `copyOf()` (already in J2a's unit, the contents now through `create()`), the home seeder (the draft and its publication). Through `afterCommit()`, asked inside the unit: `afterSaved()` (the log), `afterPublished()` (the purge, the log, the webhook),
  `afterUnpublished()`. A publication that fails after the content row and the search row leave the two as they were. Proof: `PageContentUnitOfWorkTest` (outside the suite transaction, a trigger of the test database refuses the insert of the revision, the last write, or of the search row: the content row is unpublished again, no search row, no revision, no purge, no webhook; an outer
  `Transactions::run()` that throws after `publish()` leaves no purge, no webhook, the row unpublished, and one that returns sees the purge at the depth of before the call and the webhook once; the log of a save comes at the outermost commit and never for a save rolled back), and `PublishPipelineTest`, `ContentSideEffectsTest`, `PageWebhooksTest`, `DraftVersionTest`, `DraftRaceTest` (unchanged, green).
- Dates. `created_at` and `updated_at` come from `StoredTime::now()` in the adapters. `publish()` writes `published_at` and `updated_at` from ONE reading; `rewritePublishedHtml()` and `followSource()` leave `updated_at`; `rewriteDraftHtml()` moves it (as before: the timestampable behaviour moved it); `replaceDraftProvenance()`, `removeProvenance()` and `takeOffline()` move it only when something changes.
  Fixed clock (`ClockSensitiveTrait::mockTime()`) on the three sides (`PageContentWritesContract`); at service level `PageContentUnitOfWorkTest::testAPageIsModifiedSincePublicationOnlyByAnEditAfterIt` (published, rendered again, edited at three instants).
- Propel pool. Each write goes through the model of the row found in the pool, so a model read before holds the values of after; a refused write (unique key, key of the page) removes the instance from the pool. `PropelPageContentRowsTest::testAModelReadBeforeAWriteOfThePortIsReadAsTheTableHoldsItAfter` and `testRefusedWritesLeaveNothingInThePool` play the pool ON. The contract runs with the pool off, as the others.
- Four-byte characters. The models carry `EncodesSupplementaryCharacters`: `PropelPageContentRowsTest::testFourByteCharactersAreWrittenAsReferences` reads the RAW table after every gesture (`&#128512;`); the reads decode (J1a); `PropelPageSearchRowsTest::testTheTextOfARowIsReadAsCharacters` writes the reference by `UPDATE` and reads through `textOf()`, and the existing search cases now write by `index()`, which proves the encoding of the index on the raw table. Symfony stores the characters as they are (`DbalPageContentRowsTest`, `DbalPageSearchRowsTest`).
- What stays in the services. `PageContentRow` is a snapshot of the row read once (as `ItemContentRow`), `PageContentTarget` builds it and writes the search row (the title of the page in hand, in the language, then the plain text), `PageRevisionStore::draftOf()` reads through `find()`, `CmsPageWriter` keeps the rules (the copy takes the draft or, with none, what is online, with its mark; the author of a copy is the one who copies; a translation stays a translation of the copy of its source, with the header of the copy;
  nothing of a copy is online), the commands pass the languages asked for. `ContentTargets` (J2c) takes the two ports and the page port to build the target: forced by the constructor of `PageContentTarget`. The two seeders and `regenerateRewrittenUrls()` default to `PropelPageContentRows` (they run at activation with no container).
- Symfony. No table, key or index changed (J1a declared the tables). The writer and the services are Thelia only for now: the adapters are proved by the contracts.
- Contracts and counts. `PageContentWritesContract` (21 cases: the first draft, nulls, the same row for the same language, one row per page and language, strings as given, four-byte characters, `ensure`, `create`, a second row and a missing page refused, the claim and a stale version, the HTML of the draft alone, the mark replaced and removed, publishing at one instant, publishing creates the row, a rendering done again and a followed source keep the date,
  taking offline whatever column was left, every gesture on its language only, the order of the languages) played with `PageContentRowsContract` by `PropelPageContentRowsTest` (+3 of its own), `DbalPageContentRowsTest` (+3) and `InMemoryPageContentRowsTest`; three cases added to `PageSearchRowsContract` (`index`, replace, a missing page) and its fixtures now written by `index()`; services: `PageContentUnitOfWorkTest` (6), `PageContentServicesTest` (5), `PageContentCopyTest` (3),
  `PageContentLanguagesCommandTest` (3), `PageContentRowTest` (4), the contents asserted in `PageSeedersTest`, `ComponentSaveTest` (the two cases above). Suites: unit 3341 (`unit-4j2b1-final.out`, 3320 at J2a), integration 2847 with 7 skipped and 1 incomplete (`integration-4j2b1-final2.out`; `integration-4j2b1-final.out` is the run before the window case, 2846; `integration-4j2b1-final2-polluted.out` is a run on a test database that the killed sabotage runs had left rows in (10 content rows in `xx_XX`, 3 failures in `SiteRoundTripTest`), reset by `php bin/test-prepare`; the first run, `integration-4j2b1-1.out`, had 1 failure, below), demo 1237 (`demo-4j2b1-final.out`, 1210 at J2a), `composer stan`, `composer cs` and `lint:container` clean. Texts are compared with `assertSame`.
- Behaviour that changes. The effects of a save, a publication and an unpublication (log, purge, webhook) wait for the outermost commit; a failure of theirs no longer rolls back a committed write; a save made inside an outer unit that fails is not logged. The dates come from the clock of the core, not from the timestampable behaviour. The version of the draft the screen reads (`PageContentRow::draftVersion()`) is read from the table, never from an instance kept by the pool:
  `ComponentSaveTest::testASaveLandedDuringTheAdditionRefusesIt` could be stale only through the pool, so it is replaced by two cases: `testASaveLandedBeforeTheReadIsTheDraftTheSectionIsAddedTo` (a save before the read is the draft the section goes into) and `testASaveLandingBetweenTheReadAndTheWriteRefusesTheAddition`, which keeps the guarantee deterministic without the pool: the container cannot take a replacement of the port (measured: `set()` of `PageContentRows` and of `PropelPageContentRows` answers "already initialized, you cannot replace it"), so a PSR logger on the Propel connection (`useDebug(true)`) bumps `draft_version` in the table when the claim has found the row and is about to lock it; the add is refused (302 back to the page of the component, "nothing was added", one section). Sabotage `service: add component: no version passed` is red by it. The home page seeded takes its draft and its publication in one unit: `created_at` can differ by a second from `published_at`, `updated_at` equals it as before.
  The languages of a page come from the rows in the order they were created (as before), without `array_unique` (the key makes them unique). A refused `create()` of a content (key, unique index) is an exception of the adapter, as for the tags.
- Left on the models, with the reason. `CmsPageContent*` is named outside the Propel adapters by the files of the other lots: `PageStatus`, `CmsPageAdminRepository`, `LinkedPagesFinder` (J3), `KindContents`, `HeaderZone`, `HeaderHighlightsImporter`, `PagesStep` (J2b2), `GenerationTargets`, `TranslationSources`, `GenerateCommand`, `PageWebhooks`/`PagePayload` (J2c, API resource), `SiteExporter`, `SampleTextPageFinder`, `ShowcaseStats`,
  `SectionUsageFinder`, `SiteComponentUsage`, `MediaUsageFinder`. `KindContentTarget`, `PageWebhooks` and `DraftLock` are unchanged: `KindContentTarget` names no table (it carries the `CmsPage` of its kind and delegates the row), `PageWebhooks` takes the `CmsPage` the payload resource reads, `DraftLock` still serves the items and the Thelia adapter. `Page/Admin/CmsPageWriter.php`, `PageContentTarget`, `PageContentRow`, `PageRevisionStore`, the three commands, the two seeders and `TheliaCMS.php` name no content model any more, but several still name the PAGE model, each freed by the lot that moves the page carrier: `Page/PublishPagesCommand.php` (`CmsPage` and `CmsPageQuery` to list the pages, `:33-34,162-187`), `Page/RenderPagesCommand.php` (the same), `Page/RenderPublishedCommand.php` (`CmsPage`, `CmsPageQuery`, `:32-33,170-193`; also `ContentKinds::isOrphan(CmsPage)`), `TheliaCMS.php` (`CmsPageQuery` in `regenerateRewrittenUrls()`, `:100,359`), `Page/Admin/PageContentTarget.php` (`CmsPage` carrier: the title for the index, the page handed to `PageWebhooks`, `:33,49`). The three commands and `isOrphan(CmsPage)` go with `ContentKinds` (J2b2: the listing by id of the pages); `PageContentTarget`, `ContentTargets::forPage(CmsPage)` and `PageWebhooks` go when the carrier becomes an id (J2c); `regenerateRewrittenUrls()` follows `CmsUrlService::rebuild(CmsPage, …)` (J2c).
  The read contract keeps its set-up by `storeContent()` (a row with a date and no HTML, a column to a given value: no gesture writes that).
- Sabotage, `var/measure/sabotage-storage-4j2b1.py` (`demo|thelia|unit`; `--check` at "not applying: 0": 98, 219 and 60 mutations). Unit: `sabotage-storage-4j2b1-unit.out` (60: 54 red, 6 green: taking offline only for a row with a date, five defaults of `NewPageContent`), `-unit.second.out` (the 6, all red after the cases of a row left half online and of the defaults): 60 red. Demo: `-demo.out` (92: 89 red, 3 green),
  `-demo.second.out` (2 replayed after the case of every gesture on its language only: red), `-demo.third.out` (4 added: the same case, red), `-demo.fourth.out` (2 added, the key of the page and the unique index dropped from the declaration: red): 97 red, 1 equivalent. Thelia: `-thelia.out` (218: 178 red, 40 green), `-thelia.second.out` (the 40 and `service: remove mark: of another language` replayed after the cases added: 38 red, 3 green),
  `-thelia.third.out` (1 more case, red), `-thelia.fourth.out` (`service: add component: no version passed`, added when the window case came back: red): 217 red, 2 equivalent. Replayed: an outside `--check` restored the file during `service: remove mark: refused for the draft mark only` in the first journal, so its verdict there is not kept; it is the one of the second journal (red, `PageContentServicesTest::testRemovingTheMarkOfAPageOnlineTellsTheCacheAndOfAnotherDoesNot`). The service mutations run the tests that name the writer first and are replayed on the wide set when they stay green.
  Cases added from those runs: the four-byte read of `textOf()`, the empty and half-online rows, the defaults of `NewPageContent`, the isolation of a language, the commands' languages, the contents seeded, the copy of contents, the title and the markup of the index, the draft kept with its mark, the mark removed from a page online, the `isNew`/`followedSource` of the row, the log of a save at the outermost commit.
- Equivalent mutations, each tried. Thelia: `service: search: the title in another language` (the `setLocale()` of `duringPublication()` is repeated by `addressIfMissing()`, called on the line before and setting the locale first: removing the one leaves the other); `service: writer: always taken offline` (`ContentWriter::unpublish()` calls `takeOffline()` for a row that does not exist: the gesture writes nothing for a missing row, in both adapters and the double).
  Demo: `dbal: mark: written when the row is missing` (`replaceDraftProvenance()` without the guard on the missing row runs an `UPDATE` that matches no row). Two readings of a fixed clock are not distinguishable by the contract (`published_at` and `updated_at` from two readings): the one reading is in the code (`PropelPageContentRows::publish()`, `DbalPageContentRows::publish()`), the contract proves that both columns are equal and that an edit after is later.
- Schema-held cases on Thelia: a row for a page that does not exist is refused by `fk_cms_page_content_page` (`ALTER TABLE cms_page_content DROP FOREIGN KEY ...` turns `PropelPageContentRowsTest` red, 2 cases, `schema-4j2b1-content-key-dropped.out`), a second row for a page and language by `unq_cms_page_content_page_locale` (dropped, with a plain index put in its place for the key: 1 case red, `schema-4j2b1-content-unique-dropped.out`), an index for a page that does not exist by `fk_cms_page_search_page` (1 case red, `schema-4j2b1-search-key-dropped.out`);
  the unique index of the search is held by nothing on Thelia (`index()` reads the row before it writes it): dropped, the 20 cases stay green (`schema-4j2b1-search-unique-dropped.out`), it only guards a race. Each time added back, `SHOW CREATE TABLE` before and after identical but for `AUTO_INCREMENT` (`schema-4j2b1-content-before.txt`, `-content-after.txt`, `-search-before.txt`, `-search-after.txt`). On Symfony the same declarations are dropped from `withTable()` (`dbal: schema: the key of the page dropped`: 4 cases red, `the unique index of the language dropped`: 14 red).

The kinds of content, the header zone and the import of pages (lot J2b2, 2026-11-24):

- Where the gestures went. `PageRows`: `ofKind(kind, inBin)` (the hidden pages of a kind: by id, or in the bin the latest binned first) and `overwrite(id, NewPage, changedBy)` (every column the values carry, author and `updated_at`; the bin, the creation and the texts untouched): what an import does to a page it replaces and what turns a page into a content of a kind. `PageContentRows::overwrite(page, locale, ImportedPageContent)` (new object, the shape of `ImportedItemContent`: a new row at version 0 created now, a held row moves its version by one and keeps the author of the draft and the language followed, `updated_at` is the date given). `PageSearchRows::remove(page)` (the rows of every language). Create, bin, restore and the texts of a kind content reuse `create()`, `writeTexts()`, `moveToBin()`, `restore()`; the home of the adoption reads `childrenOf()` and `publishedLocales()`.
- Transactions. `KindContents::create()`, `moveToBin()`, `restore()`, `adopt()` and `HeaderZone::ensure()` run in `Transactions::run()`; the purge of the cache, the presence of the page, the menus and the activity log wait for the outermost commit (`afterCommit()`). The import writes on the Propel connection of the unit `SiteImporter` opens (lot K): `PagesStep` opens none. Proof: `KindContentsUnitOfWorkTest` (purge at the depth of before the call, an outer unit that fails changes nothing and purges nothing, the log comes at the outermost commit and never for a failed unit, a creation or a zone that fails on its second language leaves no page, by a trigger of the test database), `ImportUnitOfWorkTest` (a file whose second page has its search row refused leaves no page, text, content, search row nor address; the same file without the refusal commits all), `AdoptRollbackTest`.
- Dates. Kind contents and zone: `StoredTime` (timestampable no longer); the bin stamps with the clock of the core. The import keeps what it did: pages stamped now, content `updated_at` = the date the file carries, else the publication date, else now (`Clock`).
- Pool and four-byte characters. `PropelPageRowsTest::testAnOverwriteWritesFourByteCharactersAsReferencesAndEmptiesThePool`, `PropelPageContentRowsTest::testAnImportWritesFourByteCharactersAsReferencesAndEmptiesThePool` (raw table read, model read before), the refusals with the pool on (overwrite of a missing tag and of a missing page). Symfony stores the characters as they are.
- What stays in the services. `KindContents` (rules: kind, model and bin of `contentOf()`, refusals of `adopt()`, what an adoption keeps of the page: type, band, fields, image, tag), `ContentKinds` (`of()` and `isOrphan()` take `CmsPage|StoredPage`: the union goes with the carrier in J2c), `HeaderZone` (`find()` = first zone of the kind out of the bin, `ensure()` makes one; one zone per kind is held by this code alone: `idx_cms_page_content_kind` is not unique), `PagesStep` (identity by address, tag, type, model, zone rules, filtering of the markup), `PageAddresses` (`refreshPage()`; a refused address takes the fixed address off and rebuilds from the title).
- Symfony. No table, key or index changed; the adapters are proved by the contracts and the demo suite. Services stay Thelia only.
- Contracts and counts. `PageWritesContract` +3 (ofKind, overwrite, overwrite leaves the others alone and writes nothing for a missing page), `PageContentWritesContract` +3 (import creates, import over a held row, import language and missing page), `PageSearchRowsContract` +1; services: `KindContentsUnitOfWorkTest` (5), `ImportUnitOfWorkTest` (2), `PageImportColumnsTest` (8: a held page keeps its hand-chosen segment when the file finds it by a fixed address and gives no slug; a refused address takes the address and segment of the title; every column of a page, its texts, content, search row and address; kept page and ids; model of a type; second zone; page in the bin and content of a kind never replaced; a refused address), cases added to `KindContentsTest`, `AdoptPageTest`, `AdoptRedirectedAddressTest`, `PageAuthorshipTest`, the adapter tests. Suites: unit 3347 (`unit-4j2b2-final.out`, 3341 at J2b1), integration 2879 with 7 skipped and 1 incomplete (`integration-4j2b2-final2.out`; `integration-4j2b2-final.out` is the run before the two segment cases, 2877; `integration-4j2b2-1.out` 2862 is the first run), demo 1244 (`demo-4j2b2-final.out`, 1237 at J2b1), `composer stan`, `composer cs`, `lint:container` clean (`stan-4j2b2-final.out`).
- Behaviour that changes. `KindContents` hands over and takes rows (`create`, `find`, `all`, `binned`, `restore` give `StoredPage`; `adopt(int $id, code)`); `all($code, $locale)` loses its locale argument (the titles are read by `PageRows::textsIn()`, no longer joined in one query). `ContentKind::backUrl()`, `notes()`, `cacheTags()` take the id of the content (forced: `PageScreenTarget`, `KindContentTarget`, test kind `GuideKind`). `HeaderZone::find()/ensure()` give `StoredPage`, `find()` loses its connection, `publishedLocales(int)`, `ZoneScreenNotes::for(int)`. `adopt()` of a page that does not exist is an `\InvalidArgumentException`. The effects of the kinds wait for the outermost commit. A replaced page of an import always moves `updated_at` (the timestampable behaviour moved it only when a column changed).
- Left on the models, with the reason. `Page/PublishPagesCommand.php`, `Page/RenderPagesCommand.php`, `Page/RenderPublishedCommand.php` are unchanged: they pass the `CmsPage` they list to `CmsPageWriter::publish()`/`renderDraftAgain()`, the carrier of J2c (the plan said J2b2 frees them: only `isOrphan()` is, through the union). `Zone/HeaderHighlightsImporter.php` loads the zone as a `CmsPage` (`CmsPageQuery::findPk`) for the same writer; `ContentKinds` names `CmsPage` in the union; `PageTypeRepository::modelOf()` (J3) still returns a `CmsPage`, which `PageTaxonomy` only reads the id of. Tests use `ReadsTheHeaderZone` for the carrier of the zone.
- Sabotage, `var/measure/sabotage-storage-4j2b2.py` (`--check` "not applying: 0": 42 demo, 229 Thelia, 34 unit). Unit: `-unit.out` (34: 30 red, 4 green), `-unit.second.out` (3 tightened: red), `-unit.third.out` (final: 33 red, 1 equivalent). Demo: `-demo.out` (40 red), `-demo.third.out` (the 2 schema declarations dropped: red), `-demo.second.out` (final, 42 red). Thelia: `-thelia.first-polluted.out` (229 played on a test database that the run itself polluted: not kept), `-thelia.part1.out` (63, then stopped to add a cleanup of the leftover rows), `-thelia.part2-aborted.out`, `-thelia.part3.out` (188 without the wide replay: 131 red, 57 green), `-thelia.part4.out` (the 57 replayed after the cases added: 53 red, 4 green), `-thelia.part5.out` (the two segment mutations replayed after the two cases of a held page: `import: the segment of the address lost` red, `address: the slug lost` green): 226 red, 3 equivalent. Cases added from these runs: the columns of the import, the kept ids, the model rule, the second zone, the bin and kind never replaced, the refused address, the author of created contents and pages, the log at the outermost commit, what an adoption keeps, the cache tags of a published content, a blank published document.
- Equivalent mutations, each read in the code: `propel: remove: the pool not emptied` (`Query::delete()` calls `removeInstanceFromPool($criteria)`, which empties the whole pool when the criteria names no key: `InstancePoolTrait.php:73-83`, `QueryBuilder.php:2032`); `service: import: the author of the replacement lost` (`writeTexts()` after it stamps the author again, and a page without a translation is skipped before any write); `service: address: the slug lost` (the fallback of `PageAddresses::refresh()`: `PageImportColumnsTest::testAHeldPageWhoseNewAddressIsRefusedTakesTheAddressAndTheSegmentOfItsTitle` reads back, with a held page whose stored segment is `segment-choisi-a-la-main`, the segment and the address `qui-sommes-nous` after the fallback with or without the stored segment: `refreshPage()` derives the address from the title, `remember()` `Page/CmsUrlService.php:359-368` rewrites the segment, so the stored one is gone either way); `double: overwrite: the date of a held row of the clock` (`change()` takes the columns before its `$now`).
- Schema-held cases on Thelia: a content row for a page that does not exist is refused by `fk_cms_page_content_page` (dropped: 3 cases red, `schema-4j2b2-content-key-dropped.out`), a tag that does not exist on an overwrite by `fk_cms_page_tag` (dropped: 1 case red, `schema-4j2b2-tag-key-dropped.out`); `SHOW CREATE TABLE` before and after identical but for `AUTO_INCREMENT` (`schema-4j2b2-{content,page}-{before,after}.txt`). On Symfony the two declarations dropped: red (`-demo.third.out`).
- Not verified. The case "overwrite of a page that does not exist writes nothing" is held by the nature of an `UPDATE`; the media mapping of `og_image_id` is proved by one image; the import of the DBAL side has no service (Thelia only).

The writer on ids, the services that took a `CmsPage`, the commands (lot J2c1, 2026-11-24):

- Where the gestures went. One read on `PageRows`: `idsOutOfTheBin(only, model, exceptModel)`, the ids of the pages out of the bin by id (the models of a type and the hidden contents of a kind included unless a filter leaves them out). The three commands
  and `TheliaCMS::regenerateRewrittenUrls()` list pages with it, each as it filtered before: `thelia_cms:publish` the pages named (any model) or `model: 0` for `--all`, `thelia_cms:render` the pages named or every page out of the bin
  (the models and the contents of a kind with them), `thelia_cms:render-published` the same and then, for `--all` only, the orphans of a kind left out through `ContentKinds::isOrphan(find())`, the regeneration `exceptModel: ContentKinds::MODEL`. No other gesture: the header
  of a translation reads `find()` and `textsIn()` and writes `writeTexts()`. Contract case `PageWritesContract::testTheIdsOutOfTheBinAreFilteredByTheModelTheWayTheCommandsAndTheRegenerationAskForThem` on Propel, DBAL and the double.
- The writer on ids, and the boundary with J3 (ruled by the dev). Take an id: `saveContent`, `keepDraft`, `previousDrafts`, `restoreDraft`, `renderDraftAgain`, `renderPublishedAgain`, `publish`, `assertPublishable`, `unpublish`, `removeProvenance`,
  `saveTranslatedHeader`, `moveToTrash` (the flag of the model read by `PageRows::find()`), `restore`, `isRestorable`, `setAsHome`, `branchesOf(list<int>)`, and `ContentTargets::forPage(int, locale)`. Stay on the `CmsPage` carrier until J3 (the screen set the values on it, `CmsPageAdminRepository`
  hands it over): `saveDraft` (`isNew()`, `presenceChanges()` read off the modified-column flags of the page and its translation, `PageFields::write(CmsPage)`), `saveSeo`, `saveFields`, `createModel`, `startFromModel`, `duplicate`, `toggleVisibility`, `setVisibility`, `setTag`, `move`, `place`.
  The controllers pass `(int) $page->getId()` for the first group and keep the carrier for the second.
- `CmsUrlService` on ids: `refresh`, `rebuild`, `rebuildSubtree`, `rebuildDescendants`, `slugOf`, `fixedAddressOf` read the table (`textsIn()`, `find()`), never a model in hand; a caller writes the texts first, as `saveDraft()` always did. `refreshPage()` and `rebuildStored()`
  stay as thin names for the seeders and the import (renaming them touches three files of J2a and J2b2). The page in hand follows the table: after the address `saveDraft()` sets the segment on the carrier and clears its modified flag (`PageWriterEffectsTest::testAFixedAddressKeepsTheSegmentTypedForTheDayItIsCleared`,
  `HomePageAddressScreenTest::testSavingTheHomePageKeepsItsAddressAndFixedAddress`: a later `save()` of the carrier must not write a stale segment over the one the port wrote). `PageAuthorship::stamp()` is gone (its only caller was the header translation).
- Transactions. `PageHeaderTranslator` runs in `Transactions::run()` (it opened a Propel transaction of its own and saved the model); its cache purge and its log wait for the outermost commit (`afterCommit()`). Proof: `TranslatedHeaderTest::testTheEffectsOfAHeaderWaitForTheOutermostUnitOfWork`
  (an outer unit that throws after the gesture: no purge, no log line). The other gestures kept their unit (J2a, J2b1).
- Dates and author. The header write goes through `writeTexts(id, texts, author)`: `updated_at` and `updated_by` of the page move as the save of the model moved them (`PageAuthorshipTest::testATranslatedHeaderSignsThePageWithTheAdministratorWhoWroteIt`); the other columns of the language are written back as read at the start of the unit
  (`TranslatedHeaderTest::testTheOtherColumnsOfTheLanguageAreKeptAndTheAuthorIsSigned`: meta, card, canonical, robots, share image, translated fields). A re-render and a translation follow keep `updated_at` (untouched).
- Pool and four-byte characters. `PageWebhooks` is the one file that still reads a model: the payload is a Propel API resource of the host, so it reads `CmsPageQuery::findPk()` after the commit and puts the model back at the locale it had (the instance pool is off in the suite, on in a site:
  `PageWebhooksTest::testTheCallerGetsItsPageBackAtTheLocaleItHad` turns it on). The header texts go through `writeTexts()`, which encodes and empties the pool.
- Symfony. Only `DbalPageRows::idsOutOfTheBin()`; the services are Thelia only for now.
- Behaviour that changes. `PageContentTarget` reads the page from the table at publication (model, type, fields, title of the search line) instead of the carrier in hand; `ContentTargets::forPage()`, `moveToTrash()` and `isRestorable()` of a page that does not exist
  throw `\InvalidArgumentException` (or read no parent) instead of working on a model in hand. The header translation: its effects wait for the outermost commit, and it writes the language row whole (the columns it did not change as read). `CmsSiteComponentController` no longer looks the page up before drawing its draft again
  (a content row has a key to its page). `PageWebhooks::published()/unpublished()` take an id and send nothing for a page that is gone.
- Left on the models, with the reason. `ContentKinds` keeps the union `CmsPage|StoredPage` of `of()` and `isOrphan()`: `CmsPageAdminController`, `CmsPageAdminRepository::findLive()` and `PageScreenTarget` call it with the carrier, which only J3 replaces (dropping the union would have added the repository to this lot).
  `ContentTargetResolver`, `CmsPageDocumentController` and `PageOnlineMessage` of the first row of J2c are not freed: they read nothing off the page but what `findLive()` gives them (J3). `GenerateCommand`, `GenerationTarget`, `GenerationTargets`, `PageHeader`, `TranslationBackfill`, `TranslationSources`: J2c2
  (`TranslationBackfill` changed only for the signature of `ContentTargets::forPage()`, the one forced file of that lot). `PagePlacement` is unchanged (no `CmsPage` in it). `SiteExporter`, `MediaUsageFinder`, `SectionUsageFinder`, `SiteComponentUsage`, `ShowcaseStats`, `DocumentChecker`: K.
  `PagePayload` and `PageWebhooks`: by design (Propel API resource). PHPStan does not see an old call that holds a Propel model (`findPk()` is `mixed`): the integration suite found `TranslationBackfill`, `DeclaresTestKinds`, `KindGuardsTest` and `AdoptPageTest` (row added to the pitfalls of `.claude/CLAUDE.md`).
- Sabotage, `var/measure/sabotage-storage-4j2c1.py` (`--check` at "not applying: 0": 8 double, 8 demo, 117 thelia). Unit `sabotage-storage-4j2c1-unit.out`: 8 red; demo `-demo.out`: 8 red; thelia `-thelia.first.out` (37 red, cut by hand to fix the filters of the narrow runs: DraftRaceTest and DraftVersionTest added), `-second.out` (the run of the
  45 not yet red: 35 red, 10 green), `-third.out` (the 45 again with the cases added from the greens: 42 red, 3 green), `-fourth.out` (2 red after the webhook case ran with the pool on), `-fifth.out` (one replay of `branches`): 115 of 117 red, two equivalent (below; `branches` counted once red by noise, its replay green). The first `second` journal was overwritten by an error of mine and the mutations it held were played again in `third`.
  Cases added from the greens: `PageAddressTest` (a segment never stored read from the address and kept by a rebuild, the count of `rebuildDescendants`), `TranslatedHeaderTest` (columns kept, author, address held without a segment, log line, a title or an address written drops the pages under it), `PageAuthorshipTest` (the header signs),
  `PageTemplateTest` (a required translated field), `PublishPagesCommandTest`, `RenderPagesCommandTest` and `RenderPublishedCommandTest` (only the named pages; the models in `--all`), `KindGuardsTest` (a named orphan fails), `PageContentServicesTest` (a page that is gone has no target), `PageWebhooksTest` (the locale kept). A run of `branches` was red once by `DraftRaceTest`, a race test of two processes: noise, the replay `-fifth.out` is green.
- Equivalent mutations, each read in the code: `service: webhook: a missing page published` (`afterPublished()` and `afterUnpublished()` run after the content row of the same unit was written, and that row holds `fk_cms_page_content_page`: the page is there, the `return` is never taken); `service: writer: branches: a page counted twice`
  (`branchesOf()` keys its result by id, so walking a branch a second time assigns the same keys in the same order: the guard saves a walk).
- Schema-held cases: none; no table, key or index changed.

The reads of generation and the translation sources (lot J2c2, 2026-11-25):

- Where the gestures went. No gesture, no port, no adapter, no double: the lot is reads, and `PageRows::find()/textsIn()` and `PageContentRows::find()/locales()` were enough. A generation target identifies a page by id: `GenerationTargets::forPage(int, locale)` reads the page, its texts in the language, the fields (`PageFields::valuesFrom()`) and the draft of the model of the type (`PageTypeRepository::modelIds()` then `PageContentRows::find()`); `GenerationTarget::page(StoredPage, StoredPageTexts, ...)` takes the language from the texts; `PageHeader::of(StoredPageTexts)`; `TranslationSources` reads the drafts by `locales()` and `find()` (one statement per language the page holds a row in, where it was one), the header by `textsIn()`; `TranslationBackfill` reads `PageRows::find()`; `GenerateCommand` checks the page by `PageRows::find()` (bin included), reads the draft to revise by `PageContentRows::find()`, and gets the carrier of `saveFields()`/`saveSeo()` from a small method added to `CmsPageAdminRepository`, `findOutOfTheBin(int)` (the page out of the bin whatever its kind, as `findPk()` gave it; `findLive()` now calls it and adds the orphan filter), read only when the answer holds fields or search texts and BEFORE the first write.
- Transactions, dates, pool, four-byte characters. Nothing is written by this lot: the ledger (`GenerationLog`), `ContentWriter` and the unit of J2b1 are untouched. The texts come back through `textsIn()`, which decodes the four-byte characters (`GenerationTargetsTest::testFourByteCharactersOfTheTitleComeBackAsWritten`). A translation follow keeps `updated_at` (untouched, `TranslationsFollowCommandTest`).
- What stays in the services. The rules (summary stripped of its tags and null when empty, a model follows no model, a content of a kind follows none, an empty draft of the model is not followed, no fallback between languages) stay in `GenerationTarget`/`GenerationTargets`/`TranslationSources`.
- Symfony. Nothing: the generation services are Thelia only for now.
- Contracts and counts. No contract case (no port changed). Tests added: `GenerationTargetsTest` (13), `TranslationSourcesTest` (4), `GenerateCommandTest` +5 (bin and missing page, revision, fields of a typed page, an orphan content of a kind refused with nothing written, a page binned while the model writes fails with nothing written), `TranslationsFollowCommandTest` (a page purged), `ComponentPrototypeScreenTest` (the ledger line of a kept component). Test helper `Tests/Integration/Generation/TargetOfPage.php` replaces `GenerationTarget::page($model, locale)` at its 50 call sites (it reads the table by id); 6 call sites of `GenerationTargets::forPage($page, ...)` in `TypedPageGenerationTest` pass the id. Suites (integration re-run after the carrier change: `integration-4j2c2-final2.out`): unit 3348 (`unit-4j2c2-final.out`), integration 2918 (`integration-4j2c2-final.out`), demo 1245 (`demo-4j2c2-final.out`), stan and cs clean (`stan-4j2c2-final.out`, `cs-4j2c2-final.out`), `lint:container` clean (`lint-4j2c2-final.out`).
- Behaviour that changes. `GenerationTargets::forPage()` of a page that does not exist throws `\InvalidArgumentException`. The sources of a translation cost one statement per language the page holds a row in, where it was one. `GenerateCommand` takes `PageRows`, `PageContentRows` and `CmsPageAdminRepository`, `GenerationTargets` and `TranslationSources` take the two ports, `TranslationBackfill` takes `PageRows` (autowired). An orphan content of a kind is refused before any write, as it was (`ContentTargets::forPage()` throws `UnknownContentKindException`, `Catalogue/Admin/ContentTargets.php:79-81`, before `keepDraft`).
- Left on the models, with the reason (command of the brief; files naming `CmsPage*` outside the Propel adapters, count of mentions). J3: `Page/Admin/CmsPageAdminRepository.php` 65, `CmsPageAdminController.php` 15, `CmsPageBulkController.php` 11, `LinkedPagesFinder.php` 10, `PageTagRepository.php` 10, `PageTypeRepository.php` 15 (`modelOf()`, `modelIds()`), `PageStatusCriteria.php` 8, `ShowcaseStats.php` 7, `SiteComponentUsage.php` 6, `Page/Field/PageFields.php` 5 (`valuesOf/write(CmsPage)`), `PageStatus.php` 4, `ContentKinds.php` 3 (the union), `PageListPresenter.php` 3, `PageTagWriter.php` 3, `PickablePages.php` 3, `SampleTextPageFinder.php` 3, `PageDate.php` 2, `PageListRow.php` 2, `PageOnlineMessage.php` 2, `FoundPageNamer.php` 2, `CmsPageDocumentController.php` 2, `SectionUsageFinder.php` 2, `Generation/Admin/ContentTargetResolver.php` 2 (`instanceof CmsPage` of the screen), `Generation/Admin/PageScreenTarget.php` 2 and `Generation/Admin/CmsPageComponentController.php` 3 (the screen-side `CmsPage` fed by `findLive()`: `subject()`, `online()`, `draftDocument()`, `saveAlongside()` through `saveFields($page)`/`saveSeo($page)`, `livePageOrFail()`; the generation reads of both went to ids). K: `ImportExport/SiteExporter.php` 8, `Media/Admin/MediaUsageFinder.php` 7, `Generation/DocumentChecker.php` 2. By design (Propel API resource): `Webhook/PagePayload.php` 6, `Webhook/PageWebhooks.php` 2. `CmsPageWriter.php` 33: the carrier of `saveDraft` and the gestures of the first J2c1 list that stay for J3 (J3). The Propel adapters (`Page/PropelPage*Rows.php`) are the only ones allowed.
- Sabotage, `var/measure/sabotage-storage-4j2c2.py` (`--check` at "not applying: 0": 61 thelia, 0 double, 0 demo: no port or adapter changed, so the two other sides have nothing to try). Thelia `-thelia.first.out` (58 mutations: 50 red, 8 green) then `-thelia.second.out` (the 8 played again with the cases added: 6 red, 2 equivalent below); then `-thelia.third.out` (the 4 carrier mutations rewritten for `findOutOfTheBin` and 3 new: 5 red, 2 green) and `-thelia.fourth.out` (the 2 greens replayed with the case of a page binned while the model writes: 2 red). 59 of 61 red, two equivalent. Cases added from the greens: `GenerationTargetsTest` (translated fields by language, an empty draft of the model, a content of a kind), `TranslationsFollowCommandTest` (a page purged: the backfill reads it as gone), `GenerateCommandTest` (the fields of a typed page), `ComponentPrototypeScreenTest` (the history line of a kept component names its page and language).
- Equivalent mutations, each read in the code: `service: command: the header of the source given to an item` (the item branch has `$pageId` 0, `textsIn(0, ...)` reads no row, so the header is empty and `pageHeader()` answers null as the guard does); `service: component: the target in another language` (`GenerationLog::recordManual()` reads `$target->type` and `$target->id` only, the language comes from its own argument).
- Schema-held cases: none; no table, key or index changed.

The form of the settings (lot J3a, 2026-11-25):

- Where the gestures went. No gesture, no port, no adapter, no double: the lot moves what the writer is given, and `PageRows::find()/textsIn()/create()/saveSettings()/writeFields()/writeTexts()` were enough. `CmsPageWriter::saveDraft(?int $pageId, string $locale, PageDraft $draft, ?PageForm $form = null): int` creates the page when no id is given and gives the id; `saveFields(int, ...)`, `saveSeo(int, ...)` and `createModel(...): int` take and give ids. `Page/Admin/PageForm.php` (new, `TheliaCMS\Page\Admin`) holds what the form sets: parent, type, visibility, band, image, tag, window, the model flag (used by a page that is created: `createModel()` is the only setter), the fixed address, the texts of the language but the title and the slug (which stay in `PageDraft`); its defaults are those of `NewPage` (`src/Page/Storage/NewPage.php:23-37`). A `null` in the form is "none" (no tag, no image); "keep what the table holds" is no form at all (`saveDraft($id, $locale, $draft)`), and a new page with no form starts from the defaults of `NewPage`. `PageFields::write(CmsPage)` became `merged(type, fields, translatedFields, locale, values): WrittenFields` (new `Page/Field/WrittenFields.php`: the two JSON strings), pure. `CmsPageAdminController::save()` (was `applyTo()`) builds the form and the draft from `$form->getData()` and fills nothing: the `CmsPage` it holds is the carrier the form is built from and the one `PageOnlineMessage` and the template read (J3b). `PageScreenTarget`, `GenerateCommand` pass the id; `PageTypeAdminController::createModel()` takes the id (`modelOf()?->getId() ?? createModel()`).
- `presenceChanges()` (`Page/Admin/CmsPageWriter.php`, `presenceChanges()` and `datesDiffer()`) compares the form with `PageRows::find()` and `textsIn()` the way the modified flags of the model compared a value set with the one loaded: visibility, start and end of the window (`Y-m-d H:i:s.u` of both sides, a date set over none and a date removed count), the title (`!==` on the nullable stored title: a title written in a language the page has no row for counts, whatever it holds, the empty string included). No form compares the title only. A new page is never a presence change (nothing was served). Cases: `PageFormSaveTest` (one per trigger, the second of a window, the same window saved again, a language with no row and the same words, the empty title in such a language, no form). Not run against the code before the lot (no stash allowed): `PageInvalidationTest`, `PageWriterEffectsTest` and `TranslatedHeaderTest` pin the purge of a menu and of the pages under a page and were green on both.
- Transactions, dates, pool, four-byte characters. Every save stays in one `Transactions::run()` and the cache purge and the activity log run in `afterCommit()` (J2a, `PageWriterUnitOfWorkTest`); `saveDraft` of a new page creates page, texts, content row and address in that one unit: an address refused by a trigger leaves no row in the three tables (`PageWriterUnitOfWorkTest::testANewPageRefusedAtItsAddressLeavesNoRowAnywhere`, outside the suite transaction like its siblings), the purge after the commit by `testTheSettingsOfAPageArePurgedOnceTheyAreCommitted`. The reads `find()`, `textsIn()` and `current()` of the address are inside the unit, before the first write (what says whether the page moved). The date, the pool and the four-byte characters are the ones of J2a: the stamps are written by the adapter, the pool is emptied by the port, `textsIn()` decodes (`EmojiRoundTripTest`, J2a, goes through `SavedDraft` now and stays green).
- What stays in the services. The filter of the summary and of the description (`PublishedContentSanitizer`, with the right to custom code of whoever saves: `FreeHtmlRightTest` now checks both columns), the fields merge (`PageFields::merged()`), the sole model of a type (`assertSoleModel()`), the address and the rebuild of the subtree, the purge chosen by what moved (`$moved`, `$presenceChanged`), the "search text written only where blank" rule of `saveSeo()` (blanks count as none).
- Symfony. Nothing: the writer is a Thelia service for now (J3c to J3e bring the list ports).
- Contracts and counts. No contract case (no port changed). Tests added: `PageFormSaveTest` (25: the four triggers and the rule of a language with no row, no form keeps every column, a full form writes every column, a new page from the defaults and from a form, a missing page, partial values of the fields, a second model, the search texts, the label of a refused value in the language of the save), `PageSettingsScreenTest` (4, the form posted as a browser does, for a page and for the page it creates and opens, the images the CMS does not hold, a page of a type with no model started from the list), `PageTemplateScreenTest` +1 (a model made once, named after its type), `PageWriterUnitOfWorkTest` +1 (a new page refused at its address leaves nothing), `ModelPageSettingsScreenTest` and `FreeHtmlRightTest` extended. Test helper `Tests/Integration/Page/SavedDraft.php` (`of()`, `model()`) replaces `saveDraft($model, ...)` (58 call sites in 41 files) and `createModel()` (17): it builds the `PageForm` of the model in hand, saves by id and reads the model again (the model in hand is the carrier of the test, it holds the translation the test put in it: it reads the table afterwards); `saveFields()`/`saveSeo()` callers (14) pass `(int) $page->getId()`. The sample-site seed (`Tests/Browser/sample-site/seed.php`) passed the model `createModel()` gave to an `int` parameter: fixed. Suites: unit 3348 (`unit-4j3a-final.out`), integration 2949 (`integration-4j3a-final2.out`, +31 over `integration-4j2c2-final2.out`, 7 skipped and 1 incomplete as before), demo 1245 (`demo-4j3a-final.out`), stan and cs clean (`stan-4j3a-final.out`, `cs-4j3a-final.out`), `lint:container` OK (`lint-4j3a-final.out`).
- Behaviour that changes. The page in hand no longer follows the table after a save: the screens read again where they need the page (the message after "save and publish" reads `findLive()` again, `CmsPageAdminController::handleForm()`); after a refused save (address, fields) the screen shows the page as the table holds it, where the old code had put the unsaved title and texts on the model before the refusal (the form shows what was posted, as before). `saveDraft()` and `saveFields()` of an id that does not exist throw `\InvalidArgumentException` (the old code could not be given one). `createModel()` gives an id. The dates of the window compare like the model did (to the microsecond, in the zone of PHP), so a form that posts a window to the minute against a stored one to the second differs only when the values differ.
- Left on the models, with the reason (command of the brief; mentions of `CmsPage*` outside the Propel adapters). `CmsPageWriter.php` 16 (`duplicate()`, `startFromModel()`, `copyOf()`, `toggleVisibility()`, `setVisibility()`, `setTag()`, `move()`, `place()` take or return the page in hand: J3b), `CmsPageAdminController.php` 14 (the carrier the form is built from, `livePageOrFail()`, `ordinaryPageOrFail()`: J3b), `PageFields.php` 4 (`valuesOf()`/`definitionsOf(CmsPage)`: J3b), `PageScreenTarget.php` 2 (J3b); `GenerateCommand.php` and `PageTypeAdminController.php` name none (`modelOf()` still gives a `CmsPage`, J3b: `?->getId()` only).
- Sabotage, `var/measure/sabotage-storage-4j3a.py` (`--check` at "not applying: 0": 160 thelia, 0 double, 0 demo: no port or adapter changed). Thelia side in five journals: `-thelia.aborted.out` (20 mutations, cut by me when I changed a test file during the run: a run is not played while a test file moves), `-thelia.cut.out` (72, same reason), `-thelia.first.out` (110 red, 16 green, cut after 126 mutations to add the cases below), `-thelia.second.out` (the 49 left or green: 34 red, 15 green) `-thelia.third.out` (the 11 greens with a case added: 11 red) and `-thelia.fourth.out` (`save: no unit of work`, added with the rollback case: red). Total 156 of 160 red, 4 equivalent below. Each mutation first runs the cases of the lot (`PageFormSaveTest`, seconds), then the narrow set of its group, then the whole of the pages, generation, settings, security, content, import-export, webhook and storage tests when the narrow set is green (the script says "replayed wide"). Greens that gave a case: the create path of the writer (image, tag, end of window, fields, `PageFormSaveTest::testANewPageIsCreatedWithTheValuesOfTheForm`), the parent of a save with no form, the summary filter (`FreeHtmlRightTest`), a second model on an existing model page, the fields of the page and of the language kept on a partial write, a missing page refused by `saveFields()`, the blank and the empty search texts, the label of a refused value in the language of the save, and every value of the form on the screen (`PageSettingsScreenTest`: the window, the fixed address normalized, the two images and the ownership of the sharing image, the type, the opening of the new page, "save and publish" on a new page, the blank page of a type with no model and the cut of its title, the model made once and named after its type).
- Equivalent mutations, each read in the code: `service: model: a second model accepted` (`createModel()` refuses a second model before the unit, `saveDraft()` refuses it again through `assertSoleModel()` with the same exception and message: removing the first check leaves the second); `service: screen: a model made visible` and `service: screen: the type of a disabled field lost` (the visibility and the type are disabled on a model, a disabled field posts nothing and Symfony keeps its initial data, which `buildForm()` sets to 0 and to the model's type: `$data['visible']` is 0 and `$data['pageType']` is never null, so neither fallback is reached from a screen); `service: screen: the model flag lost` (`PageForm::$model` is read for a new page only, and the screen creates no model: `new CmsPage()` holds 0; for an existing page the writer reads the stored flag).
- Schema-held cases: none; no table, key or index changed.

The page opened by id, on `StoredPage` (lot J3b, 2026-11-25):

- Where the gestures went. Three gestures on the ports, none on a new object: `PageRows::findMany(list<int> $ids, ?string $orderedByTitleIn = null): array<int, StoredPage>` (one read, by id ascending, or by the title in that language as the column collates it, then by id, for the selection of the list), `PageRows::titlesIn(list<int> $ids, string $locale): array<int, ?string>` (one read; null for a page with no row of texts or a null title, an id the table does not hold is left out) and `PageContentRows::publishedAmong(list<int> $pageIds, string $locale): list<int>` (one read; the pages with a publication date, the HTML not asked). Propel: `PropelPageRows` (the ordered read is SQL with a join, like the list of the site; the other two by the models' column selection, `titlesIn()` decodes four-byte characters by `fromNumericReferences()`), `PropelPageContentRows`; DBAL: `DbalPageRows`, `DbalPageContentRows`; double: `InMemoryPageRows` (the order of `utf8mb4_general_ci`: no case, no accent, no trailing space, the pages with no title first), `InMemoryPageContentRows`. `CmsPageAdminRepository` reads through them: `findLive()`, `findOutOfTheBin()`, `findOrdinary()`, `findDeleted()`, `selected()` give `StoredPage`; `titles()`, `section()`, `onlineIn()`, `ancestorsOf(StoredPage)` (the bin is part of the chain, a cycle ends the walk), `statusOf()`, `statusOfContent()`, `lastChange()`, `isAiMarked()`, `draftDocument()`, `draftHtml()` take a `StoredPage`; new `addressOf()` (the address the core gives, `URL::retrieve()`, what the model gave by `getUrl()`). The writer's `toggleVisibility()`, `setVisibility()`, `setTag()`, `move()`, `place()`, `duplicate()`, `startFromModel()` take ids (`duplicate()` and `startFromModel()` give the id of the copy). The screens build their form from a `StoredPage` and its `StoredPageTexts`; a page not created yet is an unsaved `StoredPage` of id 0 (`CmsPageAdminController::unsaved()`), and the two templates read `page_id` (`pages/edit.html.twig`, `pages/_documents.html.twig`: Twig is not checked by PHPStan, each `page.id` was found by grep and is proved by `PageSettingsScreenTest`, `PageActionsScreenTest`, `ModelPageSettingsScreenTest`, `PageTemplateScreenTest`, the documents tab by `PageSettingsScreenTest::testTheScreenOfAPageShowsItsStateItsPreviewItsDocumentsAndItsMarks`; `page-type-edit.html.twig` reads `model.id` of a `StoredPage`, `PageTemplateScreenTest`; the bulk confirmation receives strings only, `PageBulkTest`). `PageFields::valuesOf(CmsPage)` and `definitionsOf(CmsPage)` are gone, `ContentKinds` lost its union, `PageStatus::resolve()` and `resolveContent()` take the models or the stored rows (the list still passes models until J3c; both arms tested, `PageStatusCriteriaTest::testTheStoredRowsGiveTheStateTheModelsGive`), `PageTypeRepository::modelOf()` gives a `StoredPage` (two reads, `modelsOf()` then `findMany()`, the lowest id out of the bin; called once per screen or gesture, and once per imported page flagged as a model by `PageTaxonomy::isModel()`, never over a list).
- Transactions, dates, pool, four-byte characters. No new write. The id gestures of the writer read what they need inside their own unit, before the first write (`toggleVisibility()`, `place()`, `copyOf()`); the purge and the log stay in `afterCommit()`: proved for the toggle and for the placing by an outer `Transactions::run()` that throws after the gesture (`PageWriterUnitOfWorkTest::testTheVisibilityIsPurgedOnceTheOutermostUnitHasCommittedNeverBefore`, `testAPageMovedUnderAnotherIsRolledBackWithItsAddressesAndPurgesNothingWhenTheUnitFails`). `toggleVisibility()` is one statement: a unit around it changes nothing observable (equivalent below). No date is written by the lot. The reads select columns, as arrays, so they never give back an object the pool holds (the ordered read passes the models by SQL and builds the same `StoredPage`); `PropelPageRowsTest::testTheReferencesOfTheManyAreReadAsCharacters` reads `content_kind`, `fields` and the title stored as `&#N;`.
- What stays in the services. The rules: a model is never put online (`toggleVisibility()`, `setVisibility()`, `setTag()` skip it), the state of a content of a kind read from its content alone (`statusOfContent()`), the orphan guard of `findLive()`, the refusal of a drop under a page of its own branch (`PageParentCheck`), the sort of `titles()` by name.
- Symfony. The three gestures on `DbalPageRows` and `DbalPageContentRows`, played by the same contract traits; the writer and the screens are Thelia services for now.
- Contracts and counts. `PageRowsContract` +6 (many by id and order, ids not held, the bin and an id twice, the titles by language, a null title not read empty, the title order of the column against a byte order with `École`/`ecole`/`zèbre`/`alpha`/`Beta`/`Fable `/`fable` and the pages with no title first), `PageContentRowsContract` +1 (`publishedAmong()`); each played by Propel, DBAL and the double. Statement counts on Thelia (`CountsStatements`): `findMany()` of 5 ids 1 (ordered too), `titlesIn()` 1, `publishedAmong()` 1, `onlineIn()` 1 (`PageOpenedByIdTest`), `selected()` of 2 and of 8 pages 1 (`PageListingCostTest`, red in the first run before the ordered read was moved to SQL). New `Tests/Integration/Page/PageOpenedByIdTest.php` (finders, orphan, bin and model, selection order and filters, titles, ancestors, AI mark, last change, drafts, status, section, preview address, `modelOf()`, the refusals of a missing id, a set written once, a placed page under the parent of its target, the log of a copy and of a start from a model, the list drawn where a moved page is, the target of the content screen), cases added to `PageSettingsScreenTest` (the screen opens with every value the table holds, a new page from the type and the parent asked, state, preview, documents, marks, home page), `PageActionsScreenTest` (a copy opens the copy, the content screen of a hidden page), `ModelPageSettingsScreenTest` (save and publish on a model), `PagePlaceTest` (a drop beside a page of its own branch, the list lands where the page went), `PageBulkTest` (a page selected with its parent is binned and logged once, the confirmation names the pages in the order of the list), `PageAuthorshipTest` (a placed page is signed), `PageWriterUnitOfWorkTest` +2, `PageStatusCriteriaTest` +1. Old call forms replaced in 28 test files (the ones PHPStan saw by type, the ones behind `findPk()` by the whole suite and by grep). Suites: unit 3356 (`unit-4j3b-final.out`), integration 2998 (`integration-4j3b-4.out`, 7 skipped, 1 incomplete as before), demo 1253 (`demo-4j3b-final.out`), stan, cs and `lint:container` green.
- Behaviour that changes. The page in hand no longer follows the table after `toggleVisibility()` and `place()` (`PageWriterEffectsTest` says so); `place` answers the list read again, and the publication message after "save and publish" reads the page again. `duplicate()` and `startFromModel()` give the id. `toggleVisibility()`, `move()`, `place()` and `duplicate()` of an id that does not exist throw `\InvalidArgumentException`, `startFromModel()` of an id that is not a model `\LogicException` (the old code could not be given one); `setVisibility()` and `setTag()` leave an unknown id out. The preview address of the settings and content screens comes from `addressOf()` (the same `URL::retrieve()` as the model's `getUrl()`). The form of a new page is an unsaved page of id 0, with the defaults of the table. Nothing else: the order of `selected()` is still the title as the column collates it, `onlineIn()` and `selected()` still one read each.
- Left on the models, with the reason (command of the brief; mentions of `CmsPage*` outside the Propel adapters, in the files of the lot). `CmsPageAdminRepository.php` 16 (the list, the tree, the trash, the counters, the filters, `contentsFor()`: J3c and J3d), `PageStatus.php` 3 (the union for the list: J3c), `PageTypeRepository.php` 4 (`pagesOfType()` and the counts: J3d), `PageTagWriter.php` 3 (the pages of a tag come from `PageTagRepository::pagesOf()`: J3d); the other files of the lot name none.
- Sabotage, `var/measure/sabotage-storage-4j3b.py` (`--check` at "not applying: 0": 234 thelia, 16 demo, 18 unit). Journals: `sabotage-storage-4j3b-unit.out` (18 mutations, 4 green) and `-unit.replay.out` (3 replayed by name after the case with `Fable ` and `fable` was added and a mutation that did not flip the order was rewritten: red), `-demo.out` (16 mutations, 3 green, all equivalent), `-thelia.out` (234 mutations, 62 green, 172 red; one cut by the script after four minutes, counted red: `ancestorsOf: the cycle not stopped`) and `-thelia.replay.out` (47 of the 62 replayed by name once cases were added: 46 red, 1 equivalent below). Narrow set per group then the whole of the pages, kinds, zone, sitemap, generation, settings, security, content, import-export, webhook and storage tests. Total 218 of 234 red on Thelia, 13 of 16 on DBAL and 16 of 18 on the double, the rest equivalent. Cases added by the greens: the toggle both ways, a set given an id twice, a missing page or target of a drop, the parent of a placed page, the signature of a placed page, the unit of the toggle and of the drop, the log of a copy and of a start from a model, a start from a page that is no model, a whitespace title, the address in a language, the trail of a section, the state of a content as a model, the list drawn where a page went, the content screen of a hidden page, every value of the form reopened, the type and the parent of a new page, the documents count, a save and publish of a model, a drop beside a page of its own branch, a page selected with its parent, the confirmation order and its page with no title.
- Equivalent mutations, each read in the code: `findMany: the ids not made unique`, `titlesIn: the ids not made unique` (Propel, DBAL and double: the result is keyed by id, a repeated id in the `IN` list changes no row); `findMany: the title tie not settled by the id` (Propel, DBAL: the primary key is scanned first, the order of equal titles is the id order; the double sorts by id first and PHP sorts stably; the tie-break stays as the guarantee); `toggle: no unit of work` (one statement; the effects registered outside a unit run at once, as after the commit of a unit of one statement); `findOrdinary: an orphan opened` (an orphan is a hidden content, `model` 2, and `findOrdinary()` asks for `model` 0 after it); `selected: the ids of the list not cleaned` and `selected: no id gives all` (an id of 0 or below, or none, finds no row in `findMany()`); `screen: the texts of a new page read`, `screen: the slug of a new page asked`, `screen: the status of a new page read`, `screen: the last change of a new page read` (an unsaved page has id 0: no row of texts, of address or of content answers for it, so the same nulls and the draft state come out); `screen: the new page is the home page` (`homePageId()` is null or a real id, never 0); `screen: an unknown type of a new page kept` (the select offers the types the site has and selects the first when the value is none of them, `default`: a type the site lacks cannot be posted either way); and the three of J3a that this lot carries over unchanged, `screen: the type of a disabled field lost`, `screen: a model made visible`, `screen: the model flag lost` (a disabled field posts nothing, the form's initial data holds 0 and the model's type; the flag is read for a new page only).
- Schema-held cases: none; no table, key or index changed.

The tree and the results of the list (lot J3c, 2026-11-25):

- Where the gestures went. A new port `Page/Storage/PageListRows`, six gestures, each one read whatever the number of pages it names: `tree(locale, list<int> $parents): array<int, list<AdminListedPage>>` (the live pages, out of the bin and no model, under each parent, by parent, position, then id; the title of the language in the texts, nothing else of them), `matching(locale, PageListCriteria, offset, limit): list<AdminListedPage>` and `countMatching(locale, PageListCriteria): int` (the page of results and the total behind it: two statements, as the query and its `count()` were), `contentsOf(list<int>, locale): array<int, StoredPageContent>`, `titlesInOtherLanguages(list<int>, locale): array<int, string>` (the first non-empty title by language code, trimmed) and `ancestorTitles(list<int>, locale): array<int, array{parent, title}>` (level by level, one read per level, the bin part of the chain, a page read once). New objects: `PageListCriteria` (the filters of the screen as the port reads them, with the instant the states are decided at; `PageFilters::criteria($now)` builds it), `AdminListedPage` (a `StoredPage` and its `StoredPageTexts`). The statements are written once in `Page/Storage/PageListSql` and run by both adapters, `PropelPageListRows` (the connection of the models, no object built) and `DbalPageListRows`, so the two keep the same rows in the same order; the double is `Tests/Support/InMemoryPageListRows`. `PageStatus`, `PageDate` and `PageStatusSql` (the renamed `PageStatusCriteria`: the conditions and the content join as SQL text, the instant by `StoredTime`, never `NOW()`) moved to `src/Page/Admin/`. `CmsPageAdminRepository::branch()` and `results()` read through the port, build `PageListRow` (a `StoredPage` and its texts: no model) and read the addresses by `PageAddresses::currentOf()` as before.
- Transactions, dates, pool, four-byte characters. No write. No date is written; the states are decided at the instant of the criteria to the second (`StoredTime::of()`), proved by cases that put a date on the boundary and read the answer of `PageStatus::resolve()` next to the one of the SQL (`PageListRowsContract::testEachStateKeepsExactlyItsPagesAndPhpNamesTheSameState`, `testTheStateIsDecidedAtTheInstantGiven`), and the clock of the core is not read by the list (a fixed clock proves nothing here). The Propel adapter reads by SQL: the pool is neither read nor filled, and each text it reads (title, content) is decoded by `fromNumericReferences()`; the search text is spelled out by `toNumericReferences()` before it is compared with the stored form (`PropelPageListRowsTest::testFourByteCharactersAreStoredAsReferencesAndReadAsCharacters`: the raw table holds `T&#128512;`, the search finds it, the title comes back as a character; the contract case `testATitleWithAFourByteCharacterIsFoundAndRead` runs on the three sides). The DBAL adapter stores and reads the characters as they are.
- What stays in the services. The walk of the tree (what is unfolded, the twenty rows of a branch and the count of the others), the label of an ancestor with no title (`#id`), the choice of the title shown (the language, else another one, else `#id`), the address of a row, the last change (the latest of the page and of its content), `childCounts()` (J3d). The states are still decided in PHP for the rows and in SQL for the filter, kept equal by the contract.
- Symfony. `DbalPageListRows` aliased in `SymfonyServices`, the same contract; the test alias of the demonstration host is added in `demo/src/Kernel.php`. The screens stay Thelia services until step 6.
- Contracts and counts. `Tests/Contract/Page/PageListRowsContract` (17 methods, 21 cases with the five dates): the tree (order, bin, models, parents, texts, every column), the search (no case, no accent, the language listed, a four-byte character), each filter and their sum, the order of the site among the pages of one page, the states (fifteen pages at the boundaries, `PageStatus::resolve()` against the SQL, a union, all of them), the instant, each date with both days included and a page with no such date, the last change as the latest of the page and of its content, the title order against a byte order (`Zèbre`, `apple`, `Éclair`/`eclair`, `Pomme `/`pomme`, a missing and an empty title last in both directions), the dates sorted with a missing one last, a page of results and the total, the contents (every column, the language, the pages not asked), the titles in another language, the ancestors (level by level, the bin, the language, a level by id, a cycle). Played by `PropelPageListRowsTest` (+2: four-byte characters; one statement per gesture, 0 for none, 2 levels for the six children of a page at the root, 1 when the parent is given too, 0 for the root), `DbalPageListRowsTest` (+1: four-byte characters) and `InMemoryPageListRowsTest`; on Thelia the timestamps of the models give a date back to a column set to null, so the Propel test clears it by SQL after the save. New `PageListServiceTest` (6: the total behind a second page of 51, the filters of the screen reaching the port at a given instant, a branch cut at twenty rows, a row's title in another language, its ancestors, open state and address, what the presenter hands to the template, the state of the pages of a drawer). `PageStatusCriteriaTest` became `PageStatusSqlTest` (7, the models arm gone). Statement counts (`CountsStatements`, `var/measure/statements-4j3c-before.txt` on `main` at `4a628b7e`, `-after.txt`; sorted, the two files are identical): `KindContentsTest` 1/1; `PageListingCostTest`: tree 4/4 (small and big site), search 6/6, tag and type 6/6, sort by the last change 6/6, period and author 6/6, authors 1/1, selection 1/1, state counters 1/1; `PublishedAccessibilityFinderTest` 5/5; `StaleTranslationCostTest`: dashboard 13/13, list 16/16. `LinkedPagesFinder` reads two statements (pages, contents) before and after.
- Behaviour that changes. A search for a four-byte character finds the page on Thelia (the old query bound the search as typed against the stored `&#N;` form: read in the code, not measured). Pages with the same position under one parent come in id order (the old query left the order of equal positions to the database). The instant of a state is formatted by `StoredTime` (the PHP time zone) where the old SQL used the zone of the date given: the same for the default instant. `PageStatus::resolve()` takes stored objects only: the model arm is removed, no J3d or J3e caller needs it (its last caller, `LinkedPagesFinder`, reads stored objects now). The `%` and `_` of a search keep acting as `LIKE` wildcards on both adapters, as before; the double reads them as text (no contract case, not read by any screen test).
- Left on the models, with the reason (mentions of `CmsPage*` outside the Propel adapters, in the files of the lot). `CmsPageAdminRepository.php` 12 (`trash()`, the counters, `statusCounts()`, `authors()`, `childCounts()`, `descendantIds()`: J3d), `LinkedPagesFinder.php` 3 (the pages of a tag and of a type given as models by `PageTagRepository::pagesOf()` and `PageTypeRepository::pagesOfType()`: J3d); the other files of the lot name none.
- Sabotage, `var/measure/sabotage-storage-4j3c.py` (`--check` at "not applying: 0": 167 thelia, 107 demo, 54 unit). Journals: `sabotage-storage-4j3c-unit.out` (54: 52 red, 2 equivalent), `-demo.out` (106: 103 red, 3 equivalent) and `-demo.replay.out` (1 added after: red), `-thelia.first.out` (122 played before I stopped the run to add cases: 115 red, 7 green), `-thelia.second.out` (the 44 left, without the wide replay: 26 red, 18 green), `-thelia.replay.out` (the 25 greens of the two journals above: 18 replayed by name once cases were added, all red; the 7 others are equivalent below) and `-thelia.replay2.out` (1 added after: red). Thelia total 160 red of 167, 7 equivalent below. The mutations are on the statements shared by the adapters (tried on both sides), the rule of the states and of the dates in SQL and in PHP, each adapter, the double, and the services of the list (the offset, the filters of `PageFilters::criteria()`, the walk, the rows, the presenter, the drawer). The three mutations that remove every guard against a cycle of parents loop for ever: the run is cut after four minutes and counts red (`Timeout::testTheRunWasCutAfterFourMinutes` in the three journals). The run first aborted (`var/measure/aborted-4j3c/`, three journals, kept) was stopped by me to add the cases that turned 18 mutations from green to red: a total behind a second page, the instant of a state, the filters of the screen, a long branch, the pages above of every row, the address in another language, what the presenter hands over, the drawer, a page with no date in a period or in a sort, a null change date of a published page, the contents and the titles of pages not asked, the language of the ancestors, the cost of a parent given with its children.
- Equivalent mutations, each read in the code: `sql: tree: the id tie not settled` and `double: tree: the id tie lost` (equal positions come in the order of the primary key on both adapters, and the double sorts a list keyed by id with a stable sort; the id stays as the guarantee); `sql: order: the missing date not missing` (a date is never equal to `''`, so `COALESCE(date, '') = ''` is true for the same rows as `IS NULL`; the case with no date passes either way); `dbal: the ancestors without the cycle guard` and `double: ancestors: the cycle guard lost` (the check that a parent is known only saves the read of a parent already read, counted on Propel by `testEveryGestureCostsOneStatementWhateverTheNumberOfPages`, red there as `propel: the ancestors without the cycle guard`; the other check stops a cycle alone, and the mutation that removes both is red); `service: decorate: the titles of the other pages` (the presenter reads the title in another language only when the title of the language is empty); `service: criteria: the tag kept for the untagged` (`untagged` is tested before the tag in the statement and in the double, so tag 0 reaches no condition); `service: linked: a missing page kept` (the ids come from `titles()`, read from the same table just before: a missing page needs a deletion between the two reads); `service: walk: the seen guard lost` (the walk starts at the root and a page has one parent, so a page is reached once and a cycle of parents holds no page under the root); `service: walk: a folded branch walked` (`tree()` reads the children of the unfolded parents only, so `byParent` holds none for a folded page).
- Cases never red, resolved. `InMemoryPageListRowsTest::testTheTreeGivesEveryColumnOfAPage` and `testATitleWithAFourByteCharacterIsFoundAndRead` (the double gives back the stored object and the text it holds: there is nothing to mutate; both are red on the Propel and DBAL adapters through `the tree grouped under the root`, `the title not decoded`, `the search not spelled out`), `testACycleOfParentsEndsTheWalk` (red only by the cut run of the mutation that removes both guards, on the three sides).
- Schema-held cases: none; no table, key or index changed.

The counters, the bin, the authors and the pages of a tag or a type (lot J3d, 2026-11-26):

- Where the gestures went. Eleven gestures on `PageListRows`, each one statement: `binned(locale, search)` (the ordinary pages in the bin with their title, the last binned first then the highest id; no model, no content of a kind: `model` is 0), `countInTrash()`, `countLive()`, `statusCounts(locale, now)` (the five states in one read, the instant by `StoredTime`, the content joined as the filter does), `childCounts()`, `authors()` (the accounts by name in `utf8mb4_general_ci` whatever the table, the accounts gone last by id; the accounts table and the SQL of the name are given by the adapter: `admin` and the first and last names or the login on Thelia, `cms_administrator.user_identifier` on Symfony), `idsOfTag()` (the bin and the models included, by parent, position, id), `idsOfType()` (the bin included, no model, no content of a kind, the code compared as the column does), `countsByTag()`, `countsByType()`, `modelIdsByType()` (the lowest id out of the bin; `modelIds()` was the J3d row too). Statements written once in `PageListSql`, run by both adapters; the double counts and sorts as the column does. `CmsPageAdminRepository::trash()` gives `AdminListedPage` (`restorable`, `days_left` as before); `descendantIds()` keeps its name and callers over `PageRows::childrenOf()`, one statement per level. `PageTagRepository::pagesOf()` and `PageTypeRepository::pagesOfType()` became `pageIdsOf()` and `pageIdsOfType()` (ids); `countPagesOf()` and `countPagesOfType()` read the counts by tag and by type (one statement).
- Transactions, dates, pool, four-byte characters. No write but one effect: `PropelPageTagRows::delete()` follows the table for the pages in hand (the key detaches the pages and the deletion empties the pool of the pages: the instances held before are read first and set to no tag, as saved; `PageTaxonomyServicesTest::testDeletingATagLeavesTheInstancesOfItsPagesAgreeingWithTheDatabase`, red as `propel: tag deleted: the pages held not detached`). The search of the bin is spelled out by `toNumericReferences()` on Thelia (`PropelPageListRowsTest::testFourByteCharactersAreStoredAsReferencesAndReadAsCharacters`) and stored as it is on Symfony.
- What stays in the services. The deadline of a page of the bin (`TrashRetention::daysLeft()`), the page that comes back with its parent (`restorable`), the walk of `descendantIds()` (the seen guard).
- Templates. `pages/trash.html.twig` reads the `AdminListedPage` (`row.page.page` for the stored page, `row.page.texts.title` for the title). Twig is not checked by PHPStan: every accessor (title, `deletedAt`, `id`, `restorable`, `days_left`, the two badges, the count of the matches) is proved by the new `PageTrashScreenTest` (2 cases, with a retention of 40 days so a hardcoded one is red) and one mutation each. The compiled templates of the test container are not rebuilt when a template changes: a template mutation is replayed with `var/cache/test` put aside before and after (`sabotage-storage-4j3d-thelia.replay2.out`).
- Contracts and counts. `PageListRowsContract` +9 cases (the bin, its search, the counters of the bin and of the live pages, the five states at two instants and in two languages, the pages under each page, the authors by name, the pages of a tag, of a type, the models); `anAuthor()` is abstract (Thelia: a row of `admin`; Symfony: `cms_administrator`; double: `withAccount()`); `PropelPageListRowsTest` +1 (the name of an author) and the statement count of each new gesture (1); new `PageCountersCostTest` (6: counters and bin on 2 and 6 pages, descendants one per level, tag and type reads, the bin apart from the live pages, the instant given, the dashboard) and `PageTrashScreenTest`. Statement counts (`CountsStatements`, `var/measure/cost-4j3d-before.out` on `main` at `c499c344` with the new cost test written against the old names, `cost-4j3d-after.out` on the final code; same assertions in both): live 1/1, bin 1/1, children 1/1, bin list 1/1 (the settings read of the first call apart, 2 statements on both), bin search 1/1, descendants of a 3-level chain 4/4, pages of a tag 1/1, count of a tag 1/1, counts by tag 1/1, pages of a type 1/1, count of a type 1/1, counts by type 1/1, dashboard 13/13, authors 1/1, state counters 1/1. Suites: unit 3386 (`unit-4j3d-final.out`), integration 3047 (`integration-4j3d-mine.out`, with the case of the accounts in utf8mb3; 3046 in `integration-4j3d-3.out`, 7 skipped, 1 incomplete as before), demo 1284 (`demo-4j3d-final2.out`), stan, cs and `lint:container` green.
- Behaviour that changes. Pages of the bin with the same deletion second come in descending id order (the old query left the order to the database). A search in the bin for a four-byte character finds the page on Thelia (the old query bound it as typed against the stored `&#N;`). The authors are sorted by the collation of the column in SQL (the old PHP sort was by bytes: `Zoé` before `alice`). `PageTagWriter::delete()` no longer sets the tag of the models it read: the adapter does it for the instances in the pool. The authors are ordered by `CONVERT(`name` USING utf8mb4) COLLATE utf8mb4_general_ci` (`PageListSql::authors()`): the table of the accounts is the host's, and a site come from Thelia 2 can keep `admin` in utf8mb3, where the collation alone is refused (error 1253, measured on MariaDB 10.11) and the list of the pages would fail; the test database holds `admin` in utf8mb4, so no suite saw it. Proved by `PropelPageListRowsTest::testTheAuthorsAreReadFromATableOfAccountsKeptInUtf8mb3` (a temporary table in utf8mb3), red with the 1253 when `CONVERT` is removed (run by hand at review, not in the script).
- Left on the models, with the reason. `ShowcaseStats.php` 3 mentions (the five last pages by change date and the published counts over `cms_page_content`: J3e). The Propel adapters name them as allowed. No other file of the lot names a model (grep `CmsPage[A-Za-z]*|Propel` in the lot files: 1 mention left in each, a class name or `ConnectionInterface`).
- Old call forms. `(tags|types)->pagesOf(Type)?\(|PropelPageListRows::joinContent|AdminTableMap` in `*.php`: 7 at `git grep HEAD`, 0 at the end (also in `Tests/` and `Tests/Browser/sample-site/seed.php`: none used them); `$row['page']->getId()` of the bin in `KindContentsTest` changed to `->page->id`.
- Sabotage, `var/measure/sabotage-storage-4j3d.py` (`--check` at "not applying: 0": 130 thelia, 74 demo, 36 unit). Journals: `sabotage-storage-4j3d-unit.out` (36: 31 red, 5 green), `-unit.replay.out` (the 5: 4 red, 1 equivalent), `-demo.out` (74: 69 red, 5 green), `-demo.replay.out` (the 5: 3 red, 2 equivalent), `-thelia.out` (130: 110 red, 20 green), `-thelia.replay.out` (9 non-template greens: 6 red, 2 equivalent, and `service: bin: the live count` still green), `-thelia.replay2.out` (11 template mutations, one by one with the cache of the container put aside: 10 red, `trash screen: the count of the matches` green; the first pass had run them on the stale compiled template, all green), `-thelia.replay3.out` (`service: bin: the live count` red once its case was added; the template one in it is not valid, cache stale) and `-thelia.replay4.out` (`trash screen: the count of the matches` red once its case was added). Totals: thelia 128 red of 130, demo 72 of 74, unit 35 of 36; 3 distinct equivalents below. The mutation that removes the seen guard of `descendantIds()` loops: cut after four minutes and counts red (`Timeout::` in `-thelia.out`). Cases added by the greens: the bin and the live pages apart (3 live against 2 in the bin), a page moved under a later parent (order of the parents), a tag whose pages come first, the case-insensitive order of type codes (`aa-counted` before `Zz-counted`), the page with no author, the retention of 40 days, the instant given to `statusCounts()`, the bin in `descendantIds()`, the count of each tag, the numbers of the matches in the bin.
- Equivalent mutations, each read in the code: `sql: authors: not distinct` (both adapters key the rows by author id, so a row twice changes nothing: same keys, same order); `sql: tag: the id tie lost` (the pages of one parent and one position come in primary-key order on InnoDB; the id stays as the guarantee, as `tree: the id tie` in J3c); `double: binned: the page with no title found` (the title of a page with none is empty, and a non-empty search is never in it; an empty search short-circuits before).
- Cases never red, resolved. None named: the contract cases of the double are red through the adapters' mutations and the double's own.
- Schema-held cases: none; no table, key or index changed.

The reports over the content (lot J3e, 2026-11-26):

- Where the gestures went. A new port `Page/Storage/PageReportRows`, eleven reads, each one a fixed number of statements whatever the number of pages: `documentsHolding(text)` and `documents()` (the draft and the published document, every language, of the pages out of the bin, the models of the types included, by page then language), `publishedHtmlHolding(list<string>)` (the published HTML, of the rows with a publication date, that holds any word), `publishedHtmlWithImagesOrLinks(now, offset, limit)` (what a visitor reaches: visible, out of the bin, in its window, no model; a chunk), `translatedWithSource(?locale, ?list<int>)` (the translated rows of the live ordinary pages with the draft and the five texts of the header of the language they were written from), `publishedPageCount()` and `publishedCountsByLocale()` (one read for every language), `lastChanged(locale, limit)` (the date of the row of the page, not of its content), and the three reads of the page picker (`pickable()`, `countPickable()`, `pickablePage()`). New port rather than `PageContentRows`, because those reads join `cms_page` (bin, model, visibility, window) and `cms_page_i18n` (titles, header) and one reads no content at all (the picker): `PageContentRows` stays the rows of one page and one language. Four objects: `PageContentDocuments`, `PublishedPageHtml`, `TranslatedPageContent`, `ChangedPage`. The statements are written once in `PageReportSql` and run by `PropelPageReportRows` and `DbalPageReportRows`; the double is `Tests/Support/InMemoryPageReportRows` (it works the tree of `TreeOrder` out in PHP).
- Transactions, dates, pool, four-byte characters. No write. The window of a visitor is read at the instant given, formatted by `StoredTime::of()`; the accessibility finder passes the clock of the core (`Clock::get()`), where it read `new \DateTimeImmutable()`. The Propel adapter reads by SQL: the pool is neither read nor filled, each text it reads is decoded by `fromNumericReferences()` (the documents, the HTML, the draft and the header of the source, the titles and the path of the picker, the title of the last pages) and each text searched is spelled out by `toNumericReferences()`; proved on the raw table (`PropelPageReportRowsTest::testFourByteCharactersAreStoredAsReferencesAndReadAsCharacters`) and by one mutation each. The `%`, `_` and `\` of a text searched are the characters themselves on both adapters (the contract plays them); the match has no case and no accent, as the column compares.
- What stays in the services. The sections read out of the JSON, the schema that refuses them and the cut at fifteen sentences (`SiteComponentUsage`), the count by component and the catalogue items (`SectionUsageFinder`), the words of the sample sentences and the check of the placeholder (`SampleTextPageFinder`), the language and the title shown (`FoundPageNamer`, which reads the languages by `LangQuery`: a table of the host, not a page model), the comparison of the fingerprints (`StalePages`), the chunks of a hundred and the check of the images (`PublishedAccessibilityFinder`), the figures and the languages of the dashboard.
- Symfony. `DbalPageReportRows` aliased in `SymfonyServices`, the test alias of the demonstration host in `demo/src/Kernel.php`. `TreeOrder::with()` and `TranslatedTitle::join()` took the default language from the `lang` table of Thelia: they now take the SQL of that language, which defaults to the same subquery (the catalogue pickers are unchanged) and which the DBAL adapter gives as a bound parameter (`:default_locale`, from `Languages::default()`), the demonstration host having no `lang` table.
- Contracts and counts. `Tests/Contract/Page/PageReportRowsContract` (12 cases) played by `PropelPageReportRowsTest` (+2: four-byte characters, a `lang` table kept in utf8mb3), `DbalPageReportRowsTest` (+1) and `InMemoryPageReportRowsTest`. New `PageReportServicesTest` (4), `ShowcaseDashboardScreenTest` (1), `PageReportsCostTest`, and cases added to `PublishedAccessibilityFinderTest` (2) and `ShowcaseStatsTest` (1). Statements, on the same pages, main at `1110e970` then the final code (`var/measure/costs-4j3e-before.json`, `costs-4j3e-after1.json`; `PageReportsCostTest::COSTS` keeps both and fails above the second figure): component breakages 5 to 3, drafts of a component 1 to 1, section counts 2 to 2, sample text 4 to 3, names of the pages found 4 to 2, picker (search, total, one page) 1, 1, 1, stale (ids, counts) 1, 1, accessibility 5 to 3, list of the pages 26 to 23, dashboard 13 to 9 (`PageCountersCostTest` says 9 now); `KindContentsTest` (1 statement for all the contents) and `StaleTranslationCostTest` (the same on 5 and on 50 pages) unchanged and green. The 13 of the dashboard were: the published count twice, one count per language, the five last pages through the models.
- Screens. No template changed. The screens that render these reports each keep a screen test: the dashboard block (figures, pages written last with their day, sample text, translation to do again: new `ShowcaseDashboardScreenTest`), the component and section usage drawers (`LinkedPagesTest`, `SiteComponentScreenTest`), the page list warnings (`AccessibilityWarningScreensTest`), the translations to do again on the list (`TranslatedHeaderScreenTest`, `StaleTranslationCostTest`), the page picker (`CatalogueSourcesTest`, `PageListUnderPageTest`, `KindOfflineTest`, `PageTemplateTest`).
- Behaviour that changes. The page picker finds a title with a four-byte character on Thelia and gives the title and its path decoded (the old SQL bound the search as typed against the stored `&#N;` and returned the stored form). The source draft and the header that `StalePages` compares are decoded on Thelia (the old read gave the stored `&#N;` form to the fingerprint of the words: read in the code, not measured). Every order is now settled by the page, then the language: the sentences of the component breakages and the rows of the sample text come by page and language (the old reads left it to the database; the usage counts were by page), the last pages come by date then the highest id. The titles of the sentences of a breakage are one read per language, not one per sentence; the titles of the pages found one read per language, not one per page. The pages written last are `DateTimeImmutable` (they were `DateTime`); the dashboard reads the published count once. The accessibility finder asks the clock of the core.
- Left on the models, with the reason (control grep of the brief, outside `Model/`, `Tests/` and `vendor/`: 15 files at `git grep HEAD`, 9 at the end, the six files of the lot gone: `SectionUsageFinder`, `SiteComponentUsage`, `ShowcaseStats`, `FoundPageNamer`, `SampleTextPageFinder`, `PickablePages`). The nine left: the four Propel adapters (`PropelPageContentRows`, `PropelPageRows`, `PropelPageSearchRows`, `PropelPageTagRows`), the webhook pair (`Webhook/PagePayload.php`, `PageWebhooks.php`) and the three of lot K (`SiteExporter`, `MediaUsageFinder`, `DocumentChecker`). Raw SQL on the tables in the eight files of the lot (`cms_page|CmsPage|Propel`): 49 mentions at HEAD, 1 at the end (a comment of `SampleTextPageFinder`).
- Old call forms. `new SiteComponentUsage(new PropelItemContentRows())` in `*.php`: 5 at `git grep HEAD`, 0 at the end (the five tests build it with the port and `PropelPageRows`); every other service of the lot is built by the container (`new` of the seven others: none at HEAD, none at the end, also in `Tests/Browser/sample-site/seed.php`).
- Sabotage, `var/measure/sabotage-storage-4j3e.py` (`--check` at "not applying: 0": 141 thelia, 91 demo, 58 unit; 290 mutations). Journals: `sabotage-storage-4j3e-unit.out` (58: 54 red, 4 green), `-unit.replay.out` (3 of the 4 replayed by name once cases were added: red), `-demo.out` (91: 87 red, 4 green), `-demo.replay.out` (2 of the 4: red), `-thelia.out` (141: 118 red, 23 green, the services run against the screens then the whole of the site when green) and `-thelia.replay.out` (19 of the 23 replayed by name once cases were added: red). Total: 290 mutations, 283 red once the cases were added (137 thelia, 89 demo, 57 unit), 7 equivalent below (5 mutations, the SQL ones tried on each side).
- Equivalent mutations, each read in the code: `sql: pickable: the id tie lost` and `double: pickable: the id tie lost` (the order is `path.sort_key`, the ranks of each level joined: two pages never share one, so the identifier settles nothing; it stays as the guarantee); `sql: translated: no source language needed` (the join on `s.locale = t.translated_from` drops a null `translated_from` by itself); `service: stale: the source language not given` (the language only names the link, `isStale()` reads the differences); `service: stale: no page asked read` (the port guards an empty list too).
- Cases never red, resolved. None named: every contract case is red through a mutation of the adapters or of the double; the mutations green on the first pass got a case each (the double: `documents holding: the accents kept`, `html holding: a row listed once per word`, `pickable: the bytes of the title`, which was first an asymmetrical mutation and is rewritten on both sides of the comparison; the DBAL side: `documents: the models left out`, `html holding: the order lost`; the Thelia side: the four-byte characters of the published document, of the title of the last pages, of the path of the picker and of a word searched, the state of a breakage, the pages counted by the published document alone, the names of the pages found, the total of the picker with pages left out, the second chunk and the two languages of a chunk of the accessibility finder, the window at the instant, the five last pages and a page with no title).
- Schema-held cases: none; no table, key or index changed.

The checker of a document and the citations of an icon (lot K1, 2026-11-26):

- Where the gestures went. `MenuRows::existingIds(list<int>)` (the ids that are a menu row, shared or detached, ascending) and `FormRows::liveFormIds(list<int>)` (the ids of the forms out of the bin, ascending), one `IN` each, an empty list asking nothing; the pages of the checker are `PageRows::idsOutOfTheBin($ids)`, already there. A new port `Catalogue/CatalogueRecords` of the core, `existing(kind, ids)` for `product`, `category`, `folder` (constants of the interface): `Catalogue/TheliaCatalogueRecords` reads `ProductQuery`, `CategoryQuery`, `FolderQuery` (the same three queries, moved), a kind nobody knows asks no table. Aliased in `TheliaCMS::configureServices()`. The Symfony adapter `NoCatalogueRecords` answers "none exists": the catalogue of the shop stays Thelia-side ("Decided"), and a link to a product in a host that sells nothing is a broken link, so the checker leaves it out. Aliased in `SymfonyServices`, test alias in `demo/src/Kernel.php`.
- Transactions, dates, pool, four-byte characters. No write, no date, no transaction. The Propel gestures read by `select('Id')`: the pool is neither read nor filled. No text is read: ids only, so no `&#N;` form.
- What stays in the services, and where they live. `DocumentChecker` keeps the walk of the props, the router, the parser and the theme (`ParserResolver`, `TemplateHelperInterface`, `TheliaCMS::DOMAIN_NAME`, `TheliaCMS\Content\Document`): it stays in the Thelia adapter, it names no model any more (it took four ports in its constructor). `IconCitations` reads the three ports with no connection and no SQL: the pages by `PageReportRows::documentsHolding()`, the items by `ItemContentRows::documentsHolding()` (Thelia only, "Decided": it stays in the Thelia adapter), the components by `ComponentRows::all()` and `IconName::isQuotedIn()`. The old `LIKE BINARY` becomes a byte-for-byte `str_contains` on the documents the case-insensitive port returned (the narrowing by the SQL stays, the exact test is PHP). The count of pages is by page id, of items by type and id, of components by row, as the three `COUNT` did.
- Symfony. `DbalMenuRows` and `DbalFormRows` carry the two gestures, `NoCatalogueRecords` the port; `DocumentChecker` and `IconCitations` are not in a Symfony host (the generation and the icon sheet are Thelia screens until step 6), nothing else was added there.
- Contracts and counts. `MenuRowsContract::testTheExistingIdsAreThoseOfAMenuSharedOrDetachedInAscendingOrder` and `FormRowsContract::testTheLiveFormIdsAreThoseOfTheFormsOutOfTheBinInAscendingOrder` (two found, one missing, an id twice, an empty list, one deleted or restored; the codes sort the other way round than the ids, so a read left to an index on the code shows), played by the three sides (`PropelMenuRowsTest`, `DbalMenuRowsTest`, `InMemoryMenuRowsTest`, and the three forms tests). `CatalogueRecordsContract` (2 cases: no record, unknown kind, no ids) is played by `TheliaCatalogueRecordsTest` and `NoCatalogueRecordsTest`; the presence is Thelia only (`testTheRecordsOfAKindAreFoundByTheirIdInAscendingOrderAndTheKindsDoNotMix`: two of each kind, one missing, the last category above every product and the last folder above every category). `PropelMenuRowsTest`, `PropelFormRowsTest` and `TheliaCatalogueRecordsTest`: no id asks no statement, several are one. `DocumentCheckerTest::testSeveralRecordsOfEveryKindAreLookedUpTogetherAtOneReadPerKind` (two records per kind in two sections, one missing, a page and a form in the bin; 8 problems judged section by section) and `IconCitationsTest` (+3: the case of the name in a page, an item and a template; an item in two languages; an invalid name).
- Statement counts, measured on main before coding (`var/measure/k1-before-counts.out`, the new cases run on the old code) and on the final code (`integration-k1-1.out`, same assertions green). The check of a document naming one record of each kind: 6 statements (one per kind: products, categories, folders, menus, forms, pages), before and after. The citations of an icon: 3 statements (pages, items, components), before and after. The page read now brings the documents of the matching rows instead of a `COUNT`: more bytes for a name that is cited, not more statements.
- Behaviour that changes. None listed. A page of the models of the types and a hidden content stay "pages" for the checker (as `CmsPageQuery::filterById` did, `idsOutOfTheBin()` has no model filter).
- Left on the models, with the reason (control grep of the brief, outside `Model/`, `Tests/` and `vendor/` and the `Propel*` adapters: 7 files at `git grep HEAD`, 6 at the end: `DocumentChecker` gone; left `SiteExporter` and `MediaUsageFinder` (K2) and the four webhook files, which stay by decision). Old call forms: `new DocumentChecker(` 1 at HEAD (the test), 1 at the end (with the four ports); `new IconCitations(` none at either (container); the old queries `CmsMenuQuery|CmsFormQuery|CmsPageQuery|ProductQuery|CategoryQuery|FolderQuery` in `DocumentChecker.php`: 6 at HEAD, 0 at the end.
- Sabotage, `var/measure/sabotage-storage-4k1.py` (`--check` at "not applying: 0": 42 thelia, 11 demo, 10 unit; 63 mutations). Journals: `sabotage-storage-4k1-unit.out` (10: all red, one of them only because the mutation did not parse, which proves nothing), `-unit.second.out` (that one rewritten: red by its case), `-demo.out` (11: 7 red, 4 green: the two `no order`, the two empty list guards), `-demo.second.out` (11 again after the codes were put against the ids: 8 red, 3 green: the form `no order` and the two guards, equivalent below), `-thelia.out` (42: 34 red, 8 green), `-thelia.second.out` (5 replayed after cases were added: all red), `-thelia.third.out` (the two `no order` replayed after the codes were put against the ids: menu red, form green).
- Equivalent mutations, each read in the code or the plan of the query: `dbal` and `propel: form ids: no order` (the only index the engine reads for `id IN (…) AND deleted_at IS NULL` is `idx_cms_form_deleted_at`; `EXPLAIN` on the test database gives that key, and its entries of a same `deleted_at` are in the order of the primary key; the `ORDER BY` stays as the guarantee, the case with the codes against the ids is red for menus); `dbal: menu ids: the empty list asks the table` and `dbal: form ids: the empty list asks the table` (DBAL expands an empty array to `NULL`, `ExpandArrayParameters.php:100`, so the statement answers nothing; the guard saves the statement and Propel's guard is proved by a statement count); `service: checker: every page is a page asked` (the answer is searched by `in_array` for each id asked: a wider answer changes nothing, only its size).
- Cases never red, resolved. The first journals left green the empty list of the three Propel gestures, an item counted per language and the guard of an invalid name in `IconCitations`: a statement count per gesture (`testNoIdAsksNoStatementAndSeveralAreOneStatement`) and two cases in `IconCitationsTest` kill them. The `no order` of the menus was first green because the codes followed the ids.
- Schema-held cases: none; no table, key or index changed.

The usage of a media and the export (lot K2, 2026-11-26):

- Where the gestures went. `PageReportRows::contentsOutOfTheBin()` (every column of the content of the pages out of the bin, the models of the types included, by page then language; statement in `PageReportSql::contentsOutOfTheBin()`, shared by the Propel and DBAL adapters). `ItemContentRows::all()` (every row by family, id, language; interface and Propel only, item contents are Thelia only, "Decided"). `PageRows::textsOfPages(list<int>)` (the texts of many pages in every language, by page id then language, one read), `PageRows::inTreeOrder()` (out of the bin, by parent, position, id) and `PageRows::showing(list<int>)` (page id => image id of the pages out of the bin whose image is one of these, by page id). `MenuRows::allMenus()` (shared menus first, then by language, then by id). Adjusted from the design pass: the export reads the texts by one batch gesture (`textsOfPages()`), not `textsIn()` per page and language (the old code was one read per page, language and getter); the tags by `PageTagRows::all()`, the types by `PageTypeRows::types()`, the forms by `FormRows::liveForms()` and `fields()`, the entries by `MenuRows::entries()`, nothing new there.
- Transactions, dates, pool. No write, no date, no transaction. Every Propel gesture reads by `select()` (the pool is neither read nor filled), except `ItemContentRows::all()`, which builds the models and maps them by `stored()` as `find()` does.
- Four-byte characters. The Propel gestures that read by `select()` or SQL decode (`SupplementaryCharacters::fromNumericReferences()`): `PropelPageReportRows::contentsOutOfTheBin()` (the seven text columns), `PropelPageRows::textsOfPages()` (the twelve). Raw-table cases (`UPDATE … SET col = '…&#128512;…'`, then the port): `PropelPageReportRowsTest::testTheContentOfEveryPageIsReadAsCharactersInOneStatement`, `PropelPageRowsTest::testTheTextsOfSeveralPagesAreReadAsCharactersAndInOneStatement`. The old `MediaUsageFinder` read the four columns raw (references): the scan looks for URLs and quoted icon names, ASCII, so the decoded text answers the same. Item contents: no guard on the model, read as before.
- What stays in the services. `SiteExporter` and `MediaUsageFinder` stay in the Thelia adapter and name no model (they took the ports in their constructors). Re-sorted in PHP on integers only: the entries of a menu (parent, position, id: the port gives position then id) and the forms (by id: the port gives them by code). `pageDocument()` takes a `StoredPage` (it reads the texts, the contents by `PageContentRows::locales()`/`find()` sorted by language, and the tag of that one page); its outside caller, `CmsIntegrationTestCase::exportedPage()`, reads the page through `PropelPageRows::find()`. The Twig template `media/edit.html.twig` reads `usage.title` and `usage.pageId` instead of `usage.page.setLocale(...).title`. `MediaUsageFinder::pagesUsing(int $imageId, ?string $titlesIn = null)` gives `list<array{pageId, title, locales}>` by page id (the title by one `PageRows::titlesIn()` read, only when a language is asked: `CmsMediaAdminController` asks, `LinkedPagesFinder` does not).
- Order guaranteed now. Contents: by page, then language (main gave the order of the index `unq_cms_page_content_page_locale`, which is the same on the test site, byte-identical export). Pages: by parent, position, id (as main). Entries: parent, position, id. Menus: language ('' first) then id. Forms: id. Item contents: family, id, language. Page texts: page then language.
- Symfony. `DbalPageReportRows`, `DbalPageRows`, `DbalMenuRows` carry the gestures; nothing else was added there (`SiteExporter` and `MediaUsageFinder` are Thelia screens until step 6).
- Contracts and counts. `PageReportRowsContract::testTheContentOfEveryPageOutOfTheBinIsReadWithItsColumnsByPageThenLanguage`, `PageRowsContract` (`testTheTextsOfSeveralPagesAreReadInEveryLanguageByPageThenLanguage`, `testThePagesOutOfTheBinComeInTheOrderOfTheTree`, `testThePagesShowingAnImageAreThoseOutOfTheBinByPageId`), `MenuRowsContract::testEveryMenuIsReadSharedOnesFirstThenByLanguageThenById`, `ItemContentRowsContract::testEveryRowIsReadWithItsColumnsByFamilyThenIdThenLanguage`, each with two pages and two languages set so the wrong order differs (a language that sorts before the page order, a child whose position beats its parent's, codes against ids), played by the Thelia test, the demo test and the double (the item contents: Thelia and double). Statement counts of the gestures on Propel (0 for no id, 1 otherwise). New tests: `SiteExportOrderTest` (5 cases: the orders above on the real export, a title or label of spaces, the single page), `SiteExportCostTest` (contents and texts one statement each, 2 pages then 6), `MediaUsageFinderTest` (the four columns of a page and of an item, a family unknown to the CMS, a component with no template, the order of the pages), `MediaPageUsageScreenTest` (the sheet of an image: the title in the language of the screen, the link, the languages, the id for a page with no title). Callers of the old form of `pagesUsing()` (`$usage['page']`): `IconCitationsTest`, `MediaVideoUsageTest`, `PageImageTest`, the two production callers and the template.
- Statement counts and the export, measured on main before coding and on the final code with the same site (`var/measure/K2MeasureTest.php.keep`, run as a test of the suite; 11 pages, 4 menus, 3 forms, 4 item rows, 2 languages in the pages, rows stored in the reverse of the expected order, `&#128512;` in four columns): `k2-before-costs.json` / `k2-final-costs.json`. Export: 198 statements, 52 after (one read of the contents, one of the texts; what remains is the addresses by page and language, `PageAddresses::current()`, unchanged). `pagesUsing()`: 4, 3 without a title and 4 with one. Usage (items, components): 3 and 3. `countsFor()`: 5 and 5. `useCount()` of two images: 14 and 12. The export of the same site, main against final: `cmp k2-before-export-norm.json k2-final-export-norm.json`, identical (the files are the exports without the line `generated_at`, the only line that differs between two runs); the usage results `k2-before-usage.json` and `k2-final-usage.json` identical.
- Behaviour that changes. None listed. `MediaUsageFinder::pagesUsing()` changes shape (page id, title, locales instead of a `CmsPage`), and the sheet of an image shows the same texts.
- Left on the models, with the reason (control grep of the brief, `git grep -l 'TheliaCMS\\Model\\'` outside `Model/`, `Tests/`, `vendor/` and the `Propel*` files: 6 files at HEAD, 4 at the end): the four webhook files (`Webhook/PagePayload.php`, `PageWebhooks.php`, `SubmissionPayload.php`, `SubmissionWebhook.php`), which stay by decision. Old call forms, `grep -rnE "\['page'\]->|usage\.page|->pagesUsing\("` over production, `Tests/`, `Tests/Browser/sample-site/seed.php` and the templates: `pagesUsing(` has 2 production callers and 5 test callers, all on the new shape (3 tests and the template were still on the old one at HEAD); the other `['page']->` matches are the rows of the page listings, unrelated. `pageDocument(`: its own export, `CmsIntegrationTestCase::exportedPage()` and `SiteExportOrderTest`; the doc comment of `KindRoundTripTest` only names it. The whole integration suite was played (3102).
- Sabotage, `var/measure/sabotage-storage-4k2.py` (`--check` at "not applying: 0": 55 thelia, 23 demo, 11 unit; 89 mutations, the mutation of the fields of a form was dropped with the sort it mutated, redundant after the port's own order). Journals: `sabotage-storage-4k2-unit.out` (11: 8 red, 3 green) and `-unit.second.out` (the same 11 replayed after the cases were reworked: the same), `-demo.out` (23: 15 red, 8 green), `-demo.second.out` (3 replayed after the contracts were reworked: 2 red, 1 green), `-thelia.out` (56: 37 red, 19 green), `-thelia.second.out` (12 replayed after `MediaUsageFinderTest` and `SiteExportOrderTest` were written: all red), `-template.out` (the two mutations of `media/edit.html.twig`, one per run with `var/cache/test` renamed before and after: both red by `MediaPageUsageScreenTest`), `-thelia.third.out` (`service: export: a family unknown to the CMS exported`, green in `-thelia.out` and not replayed by the lot, found at review: red by `SiteExportOrderTest::testTheContentOfAnItemOfAnUnknownFamilyIsNotExported`, added then). Totals: thelia 50 red of 55, demo 17 of 23, unit 8 of 11; the 14 others are the equivalent mutations below.
- Equivalent mutations, each read in the plan of the query (`var/measure/explain-4k2.out`, `EXPLAIN` on the test database and on `cms_demo_test`): `propel: sql: contents: no order` (the join reads `idx_cms_page_deleted_at`, then `unq_cms_page_content_page_locale` by page: the rows come in the order of that key; the `ORDER BY` stays as the guarantee, the case with a language sorting before the page order is red for `the language first`), `propel: texts of pages: no order on the language`, `dbal: texts of pages: ordered by the page alone` (the primary key is `(id, locale)`), `propel` and `dbal: tree: the id not ordered` (no index on `(parent, position)`: the rows are read in the order of the primary key and the sort keeps it on ties), `propel` and `dbal: showing: no order` (no index on `image_id`), `propel` and `dbal: menus: the id not ordered` (no index on `menu_locale`), `dbal: texts of pages: the empty list asks the table` and `dbal: showing: the empty list asks the table` (DBAL expands an empty array to `NULL`, the statement answers nothing; Propel's guards are proved by the statement counts), `double: texts of pages: a page that does not exist answers` (the double holds texts only for the pages it stores, `purge()` removes both), `double: showing: the pages not sorted` and `double: menus: the id not ordered` (the double numbers its rows in ascending order and the sort is stable).
- Cases never red, resolved. The first thelia journal left green: the order of the pages of `pagesUsing()`, a component with no template, a family unknown to the CMS, five of the eight columns of the content, a title and a label of spaces, the contents of the single page and their order: `MediaUsageFinderTest` and `SiteExportOrderTest` kill them. The first demo journal left green the language-first order of the contents (the pages of the case held the same languages) and the order by language alone of the texts (the page with the smaller id held the smaller language): the cases were reworked.
- Schema-held cases: none; no table, key or index changed.
- Suites: unit 3406 (`unit-4k2-final.out`), integration 3103 (`integration-4k2-mine.out`, after the merge of main and with the case of an unknown family; 3102 in `integration-4k2-final.out`, +10 over the 3092 of `integration-4k2-1.out`, taken before `MediaUsageFinderTest` (5) and `SiteExportOrderTest` (5) existed; 7 skipped and 1 incomplete as before), demo 1306 (`demo-4k2-final.out`), stan and cs clean (`stan-4k2-final.out`, `cs-4k2-final.out`), `lint:container` OK (`lint-4k2-final.out`).

The certain refusal of a second generation (merge of TheliaCMS 2.42.3, 2026-11-26):

- Where the gesture went. `GenerationLedger::claim(LedgerValues): ?int` (interface in `src/Generation/Ledger/`, which also carries `CLAIM_INDEX`, the name of the unique index): a running row that holds its target in the language. The guarantee, written in the docblock of the interface: at most one held row per target type, target id and language; two claims made together cannot both pass (the database refuses the second); a refused claim writes no row; `overwrite()` and `interruptSilentSince()` give the hold back; `add()` never holds. Refusal form: a nullable id, not an exception of the core. The refusal is the ordinary outcome of two editors at once, `null` is read at the call site and PHPStan forces the caller to read it, and no exception class has to cross the port; the service turns it into `GenerationUnavailableException`. `GenerationLog::claim()` keeps the fast path of TheliaCMS (`runningFor()` first: it also sees a running row written without a hold, by a text or by a version before the claim), then claims; the message comes from `GatewayFailures::alreadyRunning()` (a constructor argument, as upstream), with the starter and time of the running row, or `null, null` when the claim was refused and the holder has ended since. `PageGenerator::generate()` claims instead of `begin()` and no longer reads the running call itself (upstream's change). `begin()` and `beginComponent()` hold nothing.
- Transactions, dates, pool. No transaction: one insert, which the database accepts or refuses. A claim stamps `created_at` and `updated_at` from `StoredTime`, like `add()`. The hold is the column `running_claim` (`TINYINT`, 1 on the held row, NULL elsewhere: NULLs never collide in a unique index) in the index `unq_cms_page_generation_running (target_type, target_id, locale, running_claim)`, identical to `Config/TheliaMain.sql` (merged from 2.42.3, not touched). Pool: a refused insert has no id and the pool is keyed by it, so nothing is left in it (`PropelGenerationLedgerTest::testThePoolHoldsNeitherARefusedClaimNorAHoldGivenBack`, pool ON: the refusal twice, the row read before is still the held one, and after an interruption by query the model read before shows the hold gone; a line that emptied the pool after a refusal was written then removed, the mutation that dropped it stayed green). Four-byte characters: nothing new, the claim writes the same columns as `add()`.
- The refusal read on the index only. Propel: a `PDOException` 1062 whose message names `CLAIM_INDEX`, anything else is rethrown (a foreign key gives the same SQLSTATE 23000; the table has none today). DBAL: `UniqueConstraintViolationException` on the same name. The name test is equivalent today (the table holds no other unique key reachable by a claim: the primary key is generated), so it stays as the guard for a key added later; any other failure (a language longer than the column) reaches the caller, proved on both adapters (`testAWriteRefusedForAnotherReasonIsNotReadAsAHeldTarget`).
- What stays in the services. `GenerationLog` names no model and no `Propel\` class (constructor: `AdministratorAccess`, `GenerationLedger`, `GatewayFailures`); the starter's name still comes from `AdminQuery` (unchanged). The static `interruptStale()` of upstream stays an instance method: the two arrived tests take it from the service.
- Symfony. `DbalGenerationLedger::withTable()` declares the column (`TINYINT(4) DEFAULT NULL`) and the unique index with the name, columns and order of `TheliaMain.sql`; `StorageSchemaTest` on `cms_page_generation` was red before the change (`demo-claim-schema-red.out`: 2 failures, the missing column and the missing index) and green after (`demo-claim-schema-green.out`, 5 tests).
- Contracts and counts. 7 cases added to `GenerationLedgerContract` (18 in all), played by the Thelia test, the demo test and the new double `Tests/Support/InMemoryGenerationLedger.php` (`Tests/Unit/Generation/InMemoryGenerationLedgerTest.php`): a claimed row read back with its values and dates; a second claim of the same target and language refused, no row written, `latestRunning()` still the first row, with two targets; another language, target id and type accepted (two of each); the hold given back by `overwrite()` (and kept on another row); the hold kept by `touch()`; the hold of a silent row given back by `interruptSilentSince()` (one language, one target, one type, a row touched since kept); a running row written by `add()` holds nothing (a claim passes at port level). Service tests: `GenerationLogClaimTest` (unit, on the double and on `RefusingGenerationLedger`: the fast path, the message with and without the holder, the release at the end and after a dead call) and, on Thelia, `GenerationClaimTest` (adapted: instance `interruptStale()`, `GenerationLedger::CLAIM_INDEX`, `TargetOfPage`, plus the fast path and the name of the starter) and `GenerationClaimRaceTest` (two tests, six processes each: through `GenerationLog::claim()`, and through the ledger alone with no read before, which is the one that proves the index: with the index dropped both go red, three runs out of three; the first, through the service, can pass without the index when the fast path of the others sees the winner).
- Behaviour that changes. None beyond upstream's: a second generation of a page in a language is refused by the database whatever the number of requests, the message names the running call when it is still there.
- Sabotage, `var/measure/sabotage-storage-claim.py` (`--check` at "not applying: 0": 18 thelia, 9 demo, 20 unit). Journals: `sabotage-storage-claim-unit.out` (21: 20 red, 1 green, `service: refusal: the starter not named`, named by a Thelia case only: the unit service has no administrator; the mutation was dropped from the unit list) and `-unit.second.out` (20: 20 red); `-demo.out` (9: 8 red, 1 green); `-thelia.out` (19, run before the second race test was written and before the pool line was removed: 14 red, 5 green) and `-thelia.second.out` (18: 15 red, 3 green). Totals: thelia 15 of 18, demo 8 of 9, unit 20 of 20.
- Equivalent or covered elsewhere. `propel: claim: the index not named` (no other unique key, above). `dbal: claim: every failure read as a refusal` (it drops the name test only: DBAL gives a `UniqueConstraintViolationException` only for a unique key, so the guard on the name never runs another way; the wider mutation, every exception of the driver caught and read as a refusal, was played at review and is red by `DbalGenerationLedgerTest::testAWriteRefusedForAnotherReasonIsNotReadAsAHeldTarget`, which no mutation of the script reached: `claim-dbal-every-driver-failure.out`). The two thelia mutations `service: refusal: always the holder` and `service: refusal: the holder not read again after a refusal` and, on the first journal, `service: claim: the refusal of the ledger not thrown`: green on Thelia because the race never reaches the refusal of the ledger with a holder that ended, red in the unit journal (`GenerationLogClaimTest`, by `RefusingGenerationLedger`, which refuses every claim).
- Cases never red, resolved. The first run of the race through the service stayed green with the index dropped (the fast path of the other processes sees the winner): the second race test claims through the ledger. The name of the starter stayed green (the test site holds no administrator, so the message always said "another editor"): `GenerationClaimTest::testTheRefusalNamesTheEditorWhoStartedTheCall` writes one. At review, `GenerationClaimTest::testTheRowOfATextOrAComponentHoldsNothing`, reached by no mutation of the script, was played under `begin()` claiming instead of adding: red (`claim-begin-holds.out`). The other cases of `GenerationClaimTest` never red in the journals are the update of 2.42.3 (`testTheUpdateKeepsTheNewestRunningCallAndInterruptsTheOthers`, SQL of `Config/update/`, not mutated), the schema-held one below and `testAnotherLanguageTargetOrTypeIsNotHeldUp`, held by the columns of the index (the same case of the contract is red on the three sides).
- Schema-held cases. Thelia: `ALTER TABLE test.cms_page_generation DROP INDEX unq_cms_page_generation_running`, then each of `PropelGenerationLedgerTest` (7 red), `GenerationClaimRaceTest` (2 red, three runs) and `GenerationClaimTest::testTheDatabaseItselfRefusesTwoClaimsOnOnePage` (red) alone, the index added back after each (the `tearDown()` of `GenerationClaimTest` replays the update and restores it: it cannot run with the others while the index is dropped). `SHOW CREATE TABLE` before and after, identical but for `AUTO_INCREMENT`: `claim-show-create-test-before.out`, `claim-show-create-test-after.out` (the dropped state: `claim-show-create-test-dropped.out`; the database as prepared: `claim-show-create-test.out`). Journals `sabotage-storage-claim-schema-thelia-*.out`. Symfony: the index removed, made not unique, or without the hold in `withTable()`: 3 mutations, 3 red (`sabotage-storage-claim-demo.out`).
- Suites: unit 3434 (`unit-claim-final.out`), integration 3127 (`integration-claim-final.out`; 7 skipped and 1 incomplete as before; `GenerationClaimRaceTest` ran, not skipped: `integration-claim-targeted.out`), demo 1314 (`demo-claim-final.out`), stan, cs and `lint:container` clean (`stan-claim-final.out`, `cs-claim-final.out`, `lint-claim-final.out`).

The migrations of a Symfony host (lot L1, 2026-11-26):

- What was added. `demo/` requires `doctrine/doctrine-migrations-bundle` in `require-dev`: 3.7.1, with `doctrine/migrations` 3.10.0 (4.0.1 is the newest and asks for PHP ^8.4; the demo and the CI run 8.3). `demo/src/Kernel.php` registers `DoctrineMigrationsBundle` and configures `migrations_paths` to `Kernel::migrationsDirectory()`, `/tmp/openstudio-cms-demo/migrations`, out of the repository; no migration is committed and the demo has no entity. The directory has to exist for the command (`InvalidDirectory` otherwise): the host creates it, the test does.
- What the code of the bundle does with no entity. Read in the installed version: `OrmSchemaProvider::createSchema()` (`vendor/doctrine/migrations/src/Provider/OrmSchemaProvider.php:33-39`) asks the metadata factory for `getAllMetadata()` and gives whatever it returns, empty included, to `SchemaTool::getSchemaFromMetadata()`, which fires `postGenerateSchema`: the listeners add the tables. `NoMappingFound` is defined (`Provider/Exception/NoMappingFound.php`) and thrown nowhere in `src/`. The same reading was made on 3.9.9 by the orchestrator.
- The tables, counted from the listeners and the databases: 35. The 27 of `TheliaMain.sql` that the Symfony adapter holds (`StorageSchemaTest::COMPARED`, now `public`): `cms_component`, `cms_content_step`, `cms_form`, `cms_form_field`, `cms_form_field_i18n`, `cms_form_i18n`, `cms_form_submission`, `cms_form_throttle`, `cms_icon`, `cms_menu`, `cms_menu_i18n`, `cms_menu_item`, `cms_menu_item_i18n`, `cms_page`, `cms_page_content`, `cms_page_document`, `cms_page_document_i18n`, `cms_page_generation`, `cms_page_i18n`, `cms_page_revision`, `cms_page_search`, `cms_page_type`, `cms_page_type_i18n`, `cms_script`, `cms_skill`, `cms_tag`, `cms_video_conversion`; and the 8 proper to the adapter (`MigrationsFromNothingTest::OF_THE_ADAPTER`): `cms_address`, `cms_administrator`, `cms_media`, `cms_media_tag`, `cms_media_tag_link`, `cms_media_tag_title`, `cms_media_text`, `cms_setting`. `TheliaMain.sql` has 29 tables: the 2 left out are `cms_item_content` and `cms_item_revision` (the number "20 of 22" of the plan was out of date, corrected in "Decided", the table of the target and step 4). The migrated database holds these 35 and `doctrine_migration_versions`.
- Round trip. The first diff, on an empty database (`/tmp` of the container, kept in the plan of the test), writes one migration of 35 `CREATE TABLE` and 20 `ALTER TABLE ... ADD FOREIGN KEY`. The first second diff was not empty (ten `ALTER TABLE ... CHANGE` and one `DROP INDEX`). Fixes: `CmsTables::flag()` (`src/Symfony/Storage/CmsTables.php`, the BOOLEAN type, `setNotNull(true)` and the default as DBAL reads them back from MariaDB: DBAL reads a `TINYINT(4)` as a boolean with its default, the column was declared as a SMALLINT with a default only inside the column definition; the SQL created is the same, `StorageSchemaTest` stays green); `DbalGenerationLedger::withTable()` (`running_claim`, same cause); `AdministratorIdentifiers::withTable()` (the unique key declared as an index, not as a unique constraint, which DBAL reads back as an index and so dropped on the second diff). A last one, found by the test of the `down()`: the four foreign keys of the media tables had no name, and `down()` wrote `DROP FOREIGN KEY ` with no name: named `fk_cms_media_text_media`, `fk_cms_media_tag_title_tag`, `fk_cms_media_tag_link_media`, `fk_cms_media_tag_link_tag` (`DbalMediaLibrary::withTables()`, `DbalMediaTags::withTables()` and `cascadeFrom()`). The TIMESTAMP and FULLTEXT declarations round trip as they are. The second diff then says "No changes detected" (`NoChangesDetected`).
- The test, `demo/tests/Storage/MigrationsFromNothingTest.php` (4 cases), on databases of its own (`cms_demo_migrations`, `cms_demo_migrations_reference`, created and dropped by the test with the user of `DATABASE_URL`; `cms_demo_test` is never touched), through the console application of a kernel pointed at them: the diff writes one migration whose `up()` holds `CREATE TABLE` of exactly the 35 tables and the foreign keys (as many as `SchemaTool` makes, 20) and nothing else, and whose `down()` drops exactly those; the migration is played and the database holds the 35 tables and `doctrine_migration_versions`; a second diff throws `NoChangesDetected` and writes no file; the migrated database equals the one `SchemaTool` builds, `SHOW CREATE TABLE` table by table, `AUTO_INCREMENT` aside; the unique indexes of the adapter tables that `StorageSchemaTest` does not read are in the migrated database. What `StorageSchemaTest` proves against `TheliaMain.sql` carries over by the equality with `SchemaTool`; the test proves nothing about a declaration that both build the same wrong way.
- CI. The job `demo` runs `composer update` (dev packages included) in `demo/` then `vendor/bin/phpunit`: the new test runs there, with the MariaDB service and `root` of the job (`DATABASE_URL` with `charset=utf8mb4`, played here with that form too), PHP 8.3; the job is not changed.
- Sabotage, `var/measure/sabotage-storage-4l1.py` (side demo; `--check` at "not applying: 0": 29). Journals: `sabotage-storage-4l1-demo.first.out` (30 mutations; a table, an index and the test itself reworked after it: the unique index of the administrators dropped and three mutations of the test that made an assertion a tautology were green, the last replaced) and `sabotage-storage-4l1-demo.second.out` (29: 25 red by a case, 2 red because the bootstrap of the suite fails (`listener: the page tags table left out`, `host: the migrations bundle not registered`), 2 green below). Mutations: a table left out of a listener (4), a declaration that does not round trip (10), an index dropped (4, red by `StorageSchemaTest`: the migration and `SchemaTool` agree), the migrations directory or the bundle broken (4), the list of expected tables shorter or longer (4), the test made blind (3). The demo cache is emptied before each run.
- Green under the narrow run, then judged. `round trip: a text declared as JSON` round trips (DBAL reverses the MariaDB alias, `MariaDBPlatform.php:25-50`, `json_valid`), so the two schema tests stay green; it is not equivalent: replayed at review on the whole demo suite, the `CHECK (json_valid(value))` refuses a plain setting and `DbalSettingStoreTest` goes red (9 errors, `4l1-json-wide.out`). Equivalent: `host: the migrations written in another directory`: the configuration and the test read the same `Kernel::migrationsDirectory()`. Never red: `StorageSchemaTest::testTheKeysAreThoseOfTheModuleButForTheTablesToCome` (no key of a table to come, `KEYS_TO_COME` is empty).
- Behaviour that changes. None: the SQL created by the three declarations changed in type only is identical; the four media keys carry a name where MariaDB gave `..._ibfk_N` (a database already created keeps its names; the next diff matches keys by their columns).
- Suites: unit 3434 (`unit-4l1-final.out`), demo 1318 (`demo-4l1-final.out`, 1314 before: the 4 cases), stan, cs and `lint:container` clean (`stan-4l1-final.out`, `cs-4l1-final.out`, `lint-4l1-final.out`). The Thelia integration suite was not played: nothing outside `demo/` and `src/Symfony/` changed.

The files that reach no host move to the core (lot L2, 2026-11-26):

- Rule and measure. A file passes to the core when it reaches no class nor constant of a host, even through another file (`.claude/CLAUDE.md`). Measured on `ac56f60e` by `var/measure/boundary-l2.php` (PHP parser, names resolved, PHPDoc types and Thelia global constants included, propagation through the module's files): 40 free files (`l2-free.txt`), re-measured at the start of the lot by a copy with other output names (`boundary-l2b.php`, `l2b-free.txt`, identical). 35 moved, scripted (`move-l2.php`, copy of the tool of step 1 with the list `l2-move.txt`: map of the 35 classes, `use` lines added to the 19 files of the old namespaces that stay and named a moved class unqualified, rewrite of every reference, rename into `src/`), behaviour unchanged.
- The 35, under `src/` with the same relative path, namespace `OpenStudio\CmsBundle\`: `Content/Admin` 1 (`SectionUsageFinder`), `Content/Kind` 2 (`ContentKind`, `ContentKinds`), `Content/Site` 2 (`SiteComponentRepository`, `SiteComponentStyles`), `Form` 4 (`PurgeSubmissionsCommand`, `SubmissionPurger`, `SubmissionRateLimiter`, `Throttle`), `Form/Admin` 7 (`CmsFormRepository`, `FieldRow`, `FormRow`, `SubmissionChoices`, `SubmissionRepository`, `SubmissionSearch`, `SubmissionSummary`), `Http` 1 (`PageCachePolicy`), `Page` 2 (`PageAuthorship`, `ScheduledChanges`), `Page/Admin` 8 (`LinkedPage`, `LinkedPages`, `PageDocumentRows`, `PageFilters`, `PageForm`, `PageListRow`, `PagePlacement`, `PageResults`), `Page/Document` 3 (`PageDocumentLinks`, `PageDocumentRepository`, `PageDocumentUpload`), `Page/Field` 1 (`WrittenFields`), `Partial/Catalogue` 1 (`PickablePages`), `Script` 1 (`ScriptRenderer`), `Script/Admin` 1 (`CmsScriptRepository`), `Search` 1 (`PageSearch`).
- The 5 kept in the adapter, free by the measure (`l2c-free.txt`, the re-run after the move: exactly these 5): the three files of `I18n/` (`de_DE.php`, `en_US.php`, `fr_FR.php`: translation files returning an array, not classes, and Thelia reads them in the folder of the module); `Media/Library/SiteMediaLibrary.php` and `Content/VideoSource.php` by decision (row "Médiathèque" of `.claude/CLAUDE.md`: the bridge stays out of the core until the sections receive the library by injection). No other file was kept: none needed an edit beyond `use` lines and the namespace.
- Never rewritten: `Config/` (`schema.xml` is identical to TheliaCMS: it names `TheliaCMS\Content\Kind\ContentKind` and `TheliaCMS\Form\Throttle` in comments, as `Config/update/2.10.0.sql` does for `Throttle`), `Model/`, `I18n/`, `.github/`, `CHANGELOG.md`, `docs/` (the blocks above keep the old names: history). Two files the script did not reach were done by hand: `Tests/Integration/Page/PageOpenedByIdTest.php` (`new \TheliaCMS\Page\Admin\PageFilters(`, a name written with a leading `\`, the trap of the "Pièges du chantier" table) and `README.md` (the name of `ContentKind` in the steps that tell a module to implement it).
- Rewrite, counted on the tree: 35 files moved, 134 changed (58 production files of the adapter, 1 of the core, `CoreServices.php`, 73 of `Tests/` and `Tests/Browser/sample-site/seed.php` included, 1 of `demo/tests`, `README.md`; no Twig template, yaml, xml, neon, js nor json held an old name: `check-left-l2.php` over those forms found none). Part of the 134 are lines moved by `composer cs:fix` (the order of the `use` lines after the rewrite).
- Services. `TheliaCMS::configureServices()`: `LinkedPage`, `LinkedPages` and `PageDocumentUpload` leave its exclusion list (values built by the code that uses them) and join that of `CoreServices::configure()` with the same reason; the other moved files were never excluded and stay wired by the core's `src/` load. `KindContents` and `ContentKinds` keep their explicit public `set()` in `TheliaCMS.php` (nothing of the module takes them, a private service would be dropped; the tests replace the registry): `ContentKinds` points to the new name, `KindContents` has not moved. Nothing moved to `CoreServices` as a definition: no moved class needed an alias or an argument of its own. Tagged services, read on the compiled containers: on Thelia each of them is registered once (the old name is gone from the root load). On the Symfony host, `PurgeSubmissionsCommand` (`thelia_cms:forms:purge`, the same name), `SubmissionPurger` and `Throttle` (both `MaintenancePurge`) are now offered by the core: the demo boots, `lint:container` is clean, and `openstudio_cms:maintenance:purge` now runs two purges ("CMS form submissions past their retention", "CMS form counters past their window") on the DBAL storage of step 4. That is the only visible effect: `demo/tests/Maintenance/PurgeCommandTest::testTheApplicationOffersTheCommand` expected "No purge is registered" (its own comment said the storage would come at step 4) and now reads the two lines; the count of cases stays 1318, one assertion more. The services a Symfony host cannot wire (the Thelia-only ports) are not among the 35: none was reached by the demo container.
- Data. The names of the moved classes held as data: grep of each short name between quotes and of each `Name::class` in php, twig, yaml, xml, js, json and sql outside `Tests/` and `docs/`: the only hits are `'ContentKind'` as a Propel column name (`Page/PropelPageRows.php:50,155`, not a class) and `ContentKinds::class` of the `set()` above. `$kind::class` in `ContentKinds` goes to the text of an exception only. No stored class name (no `_controller`, no form type name taken from the class, no serialized object, no cache key built from a class: the keys of the module are written by hand); a site installed keeps nothing that names an old class. The old full names remain in `Config/schema.xml` and `Config/update/2.10.0.sql` as comments only.
- Behaviour that changes. None on Thelia. On the Symfony host, the purge command runs the two purges of the forms (above), which the move to the core offers by itself.
- Proofs. `check-left-l2.php`: no old name left in any form, single and double backslash, outside the excluded paths (`check-left-l2.out`: the first run found `README.md` and `PageOpenedByIdTest.php`, fixed, the second is empty; `move-l2-dry.out`, `move-l2-apply.out`). Boundary after the move: the free files left in the adapter are the 5 kept (`l2c-free.txt`, `boundary-l2c.out`). `git grep --untracked -lE 'Propel\\|TheliaCMS\\Model\\' -- src` is empty and hits `Page/PropelPageRows.php` as a control (`grep-propel-4l2.out`; the control is what showed that a pattern with four backslashes matches a doubled backslash only, and that `--untracked` is needed while the moved files are not staged). `composer stan` clean, `CoreNamesNoHostClassRule` and `class.notFound` included (`stan-4l2-1.out`, `stan-4l2-final.out`). No sabotage: a move of files has no behaviour to mutate.
- Suites: see the line of step 4 in "Steps" (counts equal to `main`: unit 3434, integration 3127 with 7 skipped and 1 incomplete, demo 1318); journals `unit-4l2-1.out`, `integration-4l2-1.out`, `demo-4l2-2.out` (`demo-4l2-1.out`: the one failure above, before the test was updated), `cs-4l2-final.out`, `lint-4l2-final.out`.

## Public output, lot by lot (step 5)

### Split of step 5

Measured on 2026-11-26 at `bf7522c4`, before any code of the step (scripts on the host of test, not versioned: `host-names-5.php` lists every host name each file of the adapter names; `boundary-5.php` reruns the boundary of step 1 with chosen names counted as free). To serve a page in the demonstration host, the code that draws it has to be in the core: the sections, the dynamic blocks, the page served, its head. Five files of the adapter were free of any host. The rest of that code was held by a few knots:

- `TheliaCMS::DOMAIN_NAME`, the translation domain, named 149 times in 61 production files. Freed alone, it frees 64 files.
- The templates of the theme (`Thelia\Core\Template`, 7 files on the public side): 15 files more.
- Ten small bindings: a `ConnectionInterface` argument left in `PageTypeRepository`, `new PropelVideoConversionRows` in `VideoPoster`, the countries of the shop in `CountryChoices`, `THELIA_LOCAL_DIR` in `PageDocumentStorage` and `SiteFonts`, `ConfigQuery` in `AlternateUrls` and `SiteIcon`, the shared cache of the core, `Tools\URL`. With the two knots above: 210 free files.
- The one rule for alternates and sitemap ("Decided") was never written in TheliaCMS: hreflang keeps a language where the page is noindex (`AlternateUrls::forLocale()` asks `isReachable()` only), the sitemap drops it (`indexableLocales()`).

Lots, one pull request each, validated by the developer on 2026-11-26 (the moves of 5A, 5B and 5C go over 25 files, as scripted moves with no behaviour, like L2):

| Lot | Content |
|---|---|
| 5P | TheliaCMS first: a language where the page is noindex or not visible is left out of hreflang and of the sitemap; release 2.42.4, merged here |
| 5A | The translation domain in the core, then the files it freed moved to the core |
| 5B | Theme port for templates (Thelia adapter on its template system, Symfony adapter on the default theme of the bundle), contract, then the freed files moved |
| 5C | The ten small bindings, then the drawing of sections, the dynamic blocks and the page served moved to the core |
| 5D | Head of a page: one object per page and language computed by the core, handed to SEOne and Flexy on Thelia; the contract below on both hosts |
| 5E | Serving on Symfony: a route on the stored address, 404, 301, home, maintenance, cache headers, the routes of the stylesheets, fonts and documents, `/sitemap.xml` |
| 5F1 | The places written by the core (a service, its writers, the one theme hook of Thelia, the footer menu in the core with a port for the catalogue), the default layout that fires them, the loader of the theme folders and of `@TheliaCMSModule`, `theme_hook()` and the embed route on Symfony |
| 5F2 | Twig functions of `CmsExtension` in the core (a port for the language switcher), the module fallback page template served on Symfony and the demonstration template replaced, the search page and its route condition, the home of a language that is neither the default nor on its own domain |
| 5G1 | Read API: a page by the path a visitor asks for (document with its live blocks drawn, stylesheets, head, switcher, status) and a menu, plain JSON controllers of the Symfony adapter, payloads built by core services; no route on Thelia |
| 5G2 (done) | Form submission on Symfony: the HTML post of `cms.form.submit` and its JSON form, the store, the mail and the webhook of a submission behind ports; the form block a page draws (`FormPartial` generates a route only Thelia declares) |
| 5H (done) | Closing: assumption 2 proved (a page drawn outside Flexy, on Thelia and on the demonstration host alone), checked in a browser |

### The translation domain (lot 5A, 2026-11-26)

- Where it went. `OpenStudio\CmsBundle\Locale\TranslationDomain::NAME` (`src/Locale/TranslationDomain.php`), value `theliacms`, the value of `TheliaCMS::DOMAIN_NAME`, which stays (the Thelia module class keeps its constant; the core takes a domain of its own at step 8, see "What the name touches"); `Tests/Unit/Locale/TranslationDomainTest` holds the two equal. 62 production files of the adapter name the core constant instead (`5a-domain-files.txt`), and `src/Page/Admin/PageAddressType.php` its literal. Other literals `'theliacms'` of form types are left as they are.
- Boundary after the replacement (`5-5a-after-free.txt`): 69 free files, the 64 of the simulation and the 5 kept since L2. The 64 moved to `src/` by `move-5a.php` (`moved-5a.txt`, `move-5a-dry.out`, `move-5a-apply.out`), namespace and `use` lines only; the free files left in the adapter are the 5 kept.
- By hand: 7 files that wrote an old name with a leading `\` (`Page/Admin/CmsPageWriter.php` and 6 tests), two docs pages, `.claude/rules/section-forms.md`, three paths of `phpstan-baseline.neon`, the source paths read by `DocumentProblemsCatalogueTest`. Two traps met: the moved class `TheliaCMS\Content\Section` is the prefix of the namespace `TheliaCMS\Content\Section\`, which the script rewrote in `Content/Section/SectionStories.php` (it stays, put back as on main, as `TheliaCMS.php` and `ToolkitLink.php` that import it); `BenchMediaImporter` reads its folder by `dirname(__DIR__, 3)` now (no test sees it).
- Services. The five value objects and exceptions of the content (`Section`, `Prop`, `PropSchema`, `InvalidDocumentException`, `UnknownSectionException`) and `CmsIconRegistry` (wired by hand on Thelia when ux-icons is installed) move from the exclusions of `TheliaCMS::configureServices()` to those of `CoreServices::configure()`. `IconCacheInvalidator` is loaded by the core, which the demonstration host needs for `IconNames`; on Thelia the `set()` after `CoreServices::configure()` still replaces it. The 64 classes are in the compiled container of the Thelia test host as often as before (`registration-5a-before.txt`, `registration-5a-after.txt`, same counts).
- Proofs. An old name in any form (single or double backslash, leading `\` or not), searched per moved class over php, twig, yaml, neon, md, xml and js outside the plan and the CHANGELOG: two hits, both in comments of `Config/schema.xml`, kept identical to TheliaCMS; the control (`TheliaCMS\Content\Section\SectionStories`) is found. `composer stan`, `composer cs`, `lint:container` clean. No sabotage: a move has no behaviour to mutate.
- Behaviour that changes. None.
- Suites: unit 3435 (one more, `TranslationDomainTest`), integration 3127 with 7 skipped and 1 incomplete, demo 1318 (`unit-5a-orch.out`, `integration-5a-orch.out`, `demo-5a-orch.out`).

### The theme port for templates (lot 5B, 2026-11-26)

- The port. `OpenStudio\CmsBundle\Theme\FrontTheme` (`src/Theme/FrontTheme.php`), one interface for one object per host (on Thelia the parser chosen to answer is the one that draws): `directories()` (the theme first, then its parents, nearest first, no trailing separator; empty with no theme, the Thelia adapter raises when the theme it is set to is not installed, as `getActiveFrontTemplate()` did, and `ThemeIcons` and `SkillFiles` keep their `catch`), `templateFile(name)` (`name.html.twig`, or null when no folder ships it; asking never configures the engine), `render(template, context)` (a file the theme ships or a namespaced path), `componentNamespace()` (no `@`), `shipsHeadingLooks()` (the question `ThemeSections.php:94` answered with the name `flexy`: the theme draws its six headings with a look of its own; a theme that declares `heading_styles` overrides it). The core names no theme any more: `ThemeSections::FLEXY` is gone, `FLEXY_HEADING_STYLES` is `HEADING_LOOKS`, `ComponentPropsReader` reads `@<componentNamespace()>/`.
- Thelia. `Theme/TheliaFrontTheme.php`, the only file of the public side naming `Thelia\Core\Template`, aliased in `TheliaCMS::configureServices()`: the active front template and its parent list, the parser probe on `index` for `templateFile()` (without `getParser()`, so the parser of the request is left alone), `getParser()` and `setTemplateDefinition()` once for `render()`; namespace `Flexy`; heading looks when `flexy` is the theme or one of its parents. Behaviour unchanged.
- Symfony. `src/Symfony/Theme/TwigFrontTheme.php`, aliased in `SymfonyServices`, on three optional parameters: `openstudio_cms.theme_directories` (default `templates/default-theme` of the bundle, a placeholder layout until lot 5F), `openstudio_cms.theme_namespace` (default `OpenStudioTheme`), `openstudio_cms.theme_heading_looks` (default false). The folders are added to the Twig loader after the templates of the application, `<folder>/components` under the namespace. Left for 5F: the folders are added when the service is built, so a template drawn by Twig before anything asks the theme does not see them; 5F registers them with the container.
- Double and contract. `Tests/Support/InMemoryFrontTheme.php`; `Tests/Contract/Theme/FrontThemeContract.php`, 13 cases on themes of two or three folders where a wrong order or a wrong pick differs from the right one, played by `Tests/Integration/Theme/TheliaFrontThemeTest` (17 tests: real themes written under `templates/frontOffice/` with a parent in `template.xml`, removed after; real Flexy; a theme without `index` gives null; the parser of the request untouched), `demo/tests/Theme/TwigFrontThemeTest` (17) and `FrontThemeServiceTest` through the container, `Tests/Unit/Theme/InMemoryFrontThemeTest` (14).
- Callers. `ThemeTemplateRenderer`, `PageTemplateResolver`, `ThemeComponentSections` (with `ThemeSections::declaredIn(directories, headingLooks)`), `ThemeIcons`, `PreviewWidths`, `SkillFiles`, `ComponentPropsReader` ask the port; held by `ThemeTemplateRendererTest` (new), `PageTemplateResolverTest` (on the double), `PageTypeTest`, `PageTemplateTest`, `TitleBandTest`, `ThemeComponentSectionsDeclarationTest` (new), `ThemeSectionsTest`, `HeadingChoiceTest`, `HeadingSectionTest`, `ThemeIconsTest`, `PreviewWidthsTest`, `SkillFilesTest`, `SkillRepositoryTest`, `ComponentPropsReaderTest`. `PageDocumentsBlockTest` no longer reads a private property of the renderer: it activates a fixture theme.
- Boundary and move. 14 files freed (`5-5b-after-free.txt`; the simulation said 15, `NavigationSectionVoter` names a back-office interface of Thelia and stays), moved to `src/` by `move-5b.php` (`moved-5b.txt`): `SiteIcon`, `ThemeTemplateRenderer`, `PreviewWidths`, `IconSourceController`, `IconCatalogue`, `KnownIcons`, `ThemeIcons`, `PageTemplateResolver`, `PartialCache`, `PartialFragmentRenderer`, `CmsSearchController`, `SkillFiles`, `SkillRepository`, `ThemeIconsExtension`. `PageTemplateResolver` and `SkillFiles` read the module folder by `dirname(__DIR__, 2)`, now in a static method each, held by a test. The free files left in the adapter are the 5 kept (`5-5b-final-free.txt`). Registration in the compiled Thelia test container identical for the 14 (`registration-5b-before.txt`, `registration-5b-after.txt`). No old name left (the 14 names, single and double backslash, over the repo outside the plan and the CHANGELOG; found in `HEAD` as the control). Still naming `Thelia\Core\Template`, by design: `DocumentChecker` (views of the host), `NavigationSectionVoter` and the hooks of the back office.
- Sabotage. `sabotage-theme-5b.py`: demo 22 mutations, 22 red, 20 of 20 cases (`sabotage-theme-5b-demo.out`); unit 38, 38 red (`sabotage-theme-5b-unit.second.out`; the first run left two defaults of folders green, a test each was added); Thelia 45 (`sabotage-theme-5b-thelia.out`, the mutation "separator appended" added and ten replayed by name in `.second.out`): every case of the contract red in one of the two runs; the mutations of callers green on Thelia are red on the unit side. One equivalent on this host: "no probe on `index`" finds the same parser, `ParserResolver` holding one parser once `ParserFallback` is left out; the case "a theme without `index` gives null" turns it red. Not mutated: the memo of the parser, which changes how often the engine is configured, not what is drawn.
- Behaviour that changes. None on Thelia. On Symfony, a theme port answers where none did.
- Suites: unit 3462 (+27), integration 3144 (+17) with 7 skipped and 1 incomplete, demo 1338 (+20) (`unit-5b-orch.out`, `integration-5b-orch.out`, `demo-5b-orch.out`); stan, cs, `lint:container` clean.

### The one rule for the languages a page advertises (lot 5P, merge of TheliaCMS 2.42.4, 2026-11-26)

- TheliaCMS first. TheliaCMS 2.42.4 (pull requests 253 and 254 of TheliaCMS) writes the rule of "Decided": a language where a page is noindex, or a language that is not visible, is left out of hreflang and of the sitemap, entries and `xhtml:link` alternates alike; the language switcher (`AlternateUrls::all()`, `cms_page_alternates()`) keeps a language where the page is noindex, since the page exists there and a visitor may go. Read on the way: SEOne already left the languages that are not visible out of hreflang (it walks the active languages filtered on visibility); the gap of visibility was in the sitemap only, the gap of noindex in hreflang only. Upstream wrote the rule in `Page/AdvertisedLanguages` on `LangQuery` and `CmsPageI18nQuery`, with an SQL form read by the sitemap's own statement.
- Here, on the ports. The languages port learns visibility: `Language::$visible` (default true), mapped from `Lang::getVisible()` by `TheliaLanguages`, read from an optional `visible` key of a configured language on Symfony (`SiteConfiguration::languages()`, default true); contract case `testALanguageOfferedAndNotVisibleIsListedFoundAndSaysItIsNotShown` on the Thelia adapter, the demonstration host and the double. The rule is in the core, `src/Page/AdvertisedLanguages.php`, on `Languages` and `PageRows`: `locales()` (active and visible, in the order of the site) and `isAdvertised(pageId, locale)` (one of those, and not noindex in `textsIn()`; a page with no texts in the language is not noindex, as upstream). Upstream's `Page/AdvertisedLanguages.php` is gone. The sitemap passes the advertised locales to `PageRows::indexableLocales()`, which already drops noindex per page and language, and keeps its 8 statements (measured on main and after, `sitemap-count-main.out`, `sitemap-count-after.out`); hreflang asks `AlternateUrls::advertisedForLocale()`, which asks the core rule. No file outside the `Propel*` adapters names `LangQuery` or `CmsPageI18nQuery` for it.
- Conflicts. `Locale/AlternateUrls.php`: the constructor of the chantier (ports) and the core rule as last argument; `advertisedForLocale()` as upstream. `Sitemap/SitemapThemeHook.php`: the body of the chantier, no SQL of its own; the languages from the core rule. `CHANGELOG.md`: the `[Unreleased]` of the chantier, then the section `[2.42.4]` identical to the tag.
- Tests. The eight arrived tests (`OneLanguageRuleHreflangTest` 5, `SitemapOneLanguageRuleTest` 3) keep their assertions; `PublishesInOtherLanguages` writes its pages by id (`SavedDraft::of()`, `saveContent`, `publish`), as the chantier does since lot J2c1. Contract `Tests/Contract/Page/AdvertisedLanguagesContract.php` (two pages, four languages) on the double (`Tests/Unit/Page/AdvertisedLanguagesTest`) and on the demonstration host through `DbalPageRows` (`demo/tests/Page/AdvertisedLanguagesTest`); on Thelia the arrived tests hold the rule end to end.
- Sabotage. `sabotage-merge-2424.py`: unit 8 mutations, 8 red; demo 11, 11 red; Thelia 16, 16 red (`sabotage-merge-2424-thelia.out` and `.third.out`; `.second.out` applied nothing, a name given without its prefix). Every new or arrived case red; the mapping of visibility, its default, the core rule (visibility, noindex, the language check, the offered languages), the sitemap call and the hreflang call each mutated.
- Behaviour that changes. Those of 2.42.4, on both hosts. On Symfony, a configured language may be set not visible.
- Suites: unit 3467 (+5), integration 3153 (+9) with 7 skipped and 1 incomplete, demo 1345 (+7) (`unit-2424-orch.out`, `integration-2424-orch.out`, `demo-2424-orch.out`); stan, cs, `lint:container` clean.

### The knots of the render path (lot 5C, 2026-11-26)

- Measured on main at `f432df6b` (`5c-paths-main.txt`, `paths-5c.php`): seven knots held the drawing of sections, the dynamic blocks and the page served, and a gesture was decided for each.
- 1. `VideoPoster` (`Media/Video/VideoPoster.php`) is an instance service on the port `VideoConversionRows`, same behaviour; `ThemeComponentSections` receives it (autowired, optional) and hands it to each `ThemeComponentSection` (optional last argument: none, no poster drawn, as for a video never converted). Held by `Tests/Unit/Media/Video/VideoPosterTest` (id parsing, one read of the rows by id, no conversion, no poster, a poster the library lost), `Tests/Unit/Content/Theme/ThemeVideoPosterHandOverTest` (the catalogue hands it over, for a prop and for the rows of a list, and does without), `ThemeVideoPosterTest` and `ThemeVideoPropTest` on Thelia, `ThemeComponentSectionsWiringTest` (the container gives it).
- 2. `src/Http/SharedPageCache.php` (`isActive()`, `tag()`); `Http/SharedCache/CoreSharedCache` implements it with `CachePurgerInterface` and is aliased in `TheliaCMS::configureServices()` inside the guard that registers it; `PageCacheListener` takes `?SharedPageCache`. `SharedMaxAgeCapListener` keeps `CoreSharedCache` and stays in the adapter (it caps the TTL of the shared cache of Thelia: nothing on Symfony). Held by `Tests/Unit/Http/PageCacheListenerTest` (no port, port off, port on, a page of the shop, with the tags written out) and the integration tests that already ran the listener (`CoreSharedCacheTest`, `PageCacheHeadersTest`, `FormPageCacheTest`).
- 3. Port `src/Form/Countries.php` (`names(locale)`: raw names, never empty); `CountryChoices` keeps `regionName()` and `sorted()` and adds the dedup, and moved. Thelia: `Form/TheliaCountries` (visible countries, title in the locale, else intl from the ISO code, else the default language). Symfony: `src/Symfony/Form/ConfiguredCountries`, parameter `openstudio_cms.countries` (ISO codes, each named by intl, a code intl cannot name left out); without it, the two-letter codes of the English region list of intl (`ResourceBundle::create('en', 'ICUDATA-region')`) less 13 that are not countries (`AC CP DG EA EU EZ IC QO TA UN XA XB ZZ`), 251 codes on this host (264 two-letter codes in the English list, `probe` of 2026-11-26; the French list holds 263, it lacks `CQ`, Sark: the list is read from English so that it does not follow the language asked; BV, CX and NF are kept, they are territories intl names), empty without ext-intl. No new package. Double `Tests/Support/InMemoryCountries`; contract `Tests/Contract/Form/CountriesContract` (Germany and Spain in English and in French, no empty name, a list) played by `TheliaCountriesTest`, `demo/tests/Form/ConfiguredCountriesTest` and `InMemoryCountriesTest`; Thelia cases: a hidden country, a country with no title in the language (intl names it), one intl cannot name (the default language), none named at all, a padded or blank title.
- 4. The `?ConnectionInterface $connection` parameters of `PageTypeRepository` (`codes`, `exists`, `details`, `modelOf`) and `PageTagRepository` (`all`, `namesById`, `find`, `findByName`) are gone, and the arguments at their callers (`PageTagWriter`, `ImportExport/Step/PageTaxonomy`, `PagesStep`, `PageTypesStep`); the import steps keep their own `ConnectionInterface` (step 6), as do the writers' `add()`. PHPStan (`arguments.count`) and the integration suite hold it.
- 5. `PageDocumentStorage` and `SiteFonts` take their directory as a constructor argument, no default. Thelia sets `THELIA_LOCAL_DIR.'media/documents/cms-page/'` and `THELIA_LOCAL_DIR.'media/cms-fonts'` (same strings as before) in `configureServices()`; Symfony sets them by `Symfony/Settings/SiteFiles` from `openstudio_cms.page_document_directory` (default `<media_directory>/page-documents/`) and `openstudio_cms.font_directory` (default `<media_directory>/fonts`). The separator at the end of the documents directory mattered (`path()` concatenated): the constructor now adds it when missing. Held by `PageDocumentStorageTest` (the separator is optional), `SiteLocalDirectoriesTest` (Thelia), `demo/tests/Settings/SiteFilesTest`. `Tests/Support/TheliaLocalFiles` gives the Thelia tests the storage they built with `new`.
- 6. `ImageSource`, `VideoSource` and `SiteMediaLibrary` moved to the core with the sections; the injection of the library into the sections stays for later. Thelia keeps `SiteMediaLibraryBoot` (`TheliaEvents::BOOT`). Symfony: `src/Symfony/Media/SiteMediaLibraryFill`, a listener on `kernel.request` and `console.command` at priority 4096. No hook runs at the boot of a kernel short of a bundle class, which the module has not before step 8; a request and a command are the first things a process does, and the library goes in as a closure (nothing is built before an image is asked for). Not covered: a process that draws with no request nor command (a Messenger worker): the bundle class of step 8 takes the fill. `demo/tests/Media/SiteMediaLibraryFillTest` goes through the kernel (a request, a command, and a listener of the application placed after the fill sees it filled), and the proof of the lot starts by a request.
- 7. `NotFoundPageListener` (view `cmspage`, rewriting router) and `TrailingSlashRedirectListener` (`Request::getRealPathInfo()`) stay in the adapter, untouched: the 404 and the 301 of the Symfony host are lot 5E.
- Out of 5C. `SiteIcon` (shop setting `favicon_file`, `THELIA_ROOT`) and `AlternateUrls` (language switcher of Thelia, multi-domain) go with the head of a page (5D); `PublicAddress` and `CoreUrls` (`Tools\URL`) with the serving (5E); `CmsPageAdminRepository::addressOf()` with the screens (step 6), as the 21 files of editing and import bound only by `ConnectionInterface`; `CmsPageViewListener` and `CmsHomeViewListener` (Thelia routing) stay; `CmsExtension` and `CmsMenuProvider` (5F).
- Boundary and move. After the knots (`5-c5-after-free.txt`, `boundary-5c.php c5-after`): 78 free files, the 79 of the simulation (`5-c5-free.txt`) less `Http/SharedCache/SharedMaxAgeCapListener.php`, kept on purpose; no new free file at the root (the new adapter files name a host). The 3 of `I18n/` stay, the 75 others moved to `src/` by `move-5c.php` (`5c-move.txt`, `moved-5c.txt`, `move-5c-dry.out`, `move-5c-apply.out`, map `5c-map.json`): namespace and `use` lines, 26 files given an import, 369 files with a reference rewritten. The script now refuses a class that is the prefix of a namespace (`TheliaCMS\Content\Section` against `TheliaCMS\Content\Section\`: none this time). Rewritten by hand, found by `check-left-5c.php` (the control, a name present in `HEAD`, is found; then zero left, `check-left-5c.final.out`): names with a leading `\` in 11 tests, and the messages of `phpstan-baseline.neon` (`\:` after a name; the paths of 6 entries moved to `src/`); two docs pages (`docs/sections.md`, `docs/creating-a-component.md`); the paths read by `DocumentProblemsCatalogueTest`. `Config/schema.xml` keeps a comment that names `TheliaCMS\Content\Document`, identical to TheliaCMS.
- Registration. 10 value objects and results move from the exclusions of `TheliaCMS::configureServices()` to those of `CoreServices::configure()`. The 75 classes are in the compiled Thelia test container as often as before (`registration-5c-before.txt`, `registration-5c-after.txt`: 73 present, 0 differ).
- Symfony container. `lint:container` passes (`lint-5c-final.out`). One dependency was missing in the demonstration host: `Symfony\UX\TwigComponent\ComponentRendererInterface` of `ThemeComponentSections` (symfony/ux-twig-component is not in `demo/composer.json`). The argument is now optional (after the logger): without it the theme opens no component to the pages and puts none of the module's sections away (`hidden()` empty), what a theme without `theliacms.yaml` does; Thelia always has it (`ThemeComponentSectionsDeclarationTest`, `ThemeVideoPosterHandOverTest`). No other argument is optional for the container; no package added. No route: the moved controllers (`PageDocumentController`, `SiteStylesController`, `CmsPagePreviewController`) answer nowhere on Symfony until 5E.
- On the Symfony host, listeners that are now active: `PageCacheListener` (a response of the module carries its cache headers; with no page of the module on the way and no shared cache it does nothing, and a closed site is made `private, no-store`) and `MaintenanceListener` (a closed site answers 503 with `Retry-After` and `no-store`, the admin and the tooling stay open). `demo/tests/Http/MovedListenersTest`: both are on the dispatcher; an ordinary answer of the demonstration host (status, `Cache-Control`, no `Retry-After`, no `Cache-Tag`) is the same with and without them while the site is open; the closed answer is proved by calling the listener. Left for 5E: a closed site through the whole HTTP cycle gives 500 on Symfony, since `kernel.response` names the route `cms.csp_report`, which only Thelia has; and the closed page draws `@TheliaCMSModule/front/maintenance.html.twig`, a Twig namespace the demonstration application now registers itself (`twig.paths` of `demo/src/Kernel.php`) until the bundle does.
- Proof of the lot on the Symfony host. `demo/tests/Content/DocumentDrawingTest`: a request first, then the container draws a document of a rich text, a heading, an image and two columns of the media library with `DocumentRenderer`, and the HTML carries the addresses of `MediaAddresses`. The first page body drawn outside Thelia. Its first version passed in the whole suite and failed alone (the bridge had been filled by an earlier test): it now empties the bridge and goes through the kernel.
- Sabotage (`sabotage-5c.py`, `--check` "not applying: 0 .keep left: 0" on the three sides, 37 unit, 38 demo, 38 Thelia). Unit: 37 mutations, 33 red in `sabotage-5c-unit.out`, the 4 others (the row poster, the two renderer guards, the sort locale) red after tests were added (`.second.out`); the first run of the guards was green because the test added for them had not landed (a replaced text that matched nothing). Demo: 38 (`sabotage-5c-demo.second.out`, the first run of 29 in `sabotage-5c-demo.out`): 8 green there, 5 turned red by cases added (`.third.out`: the list read in another language, the regions of three digits, the fill after the controller, after the response, at the end of a command), 2 more crash the container at boot (the storage services removed: red by crash, counted red), 3 equivalent: the codes not upper-cased by `ConfiguredCountries` (`regionName()` upper-cases, `src/Form/CountryChoices.php`), the guard on `ResourceBundle` (intl is loaded on this host, untestable here), the explicit alias of `Countries` (a single implementation is aliased by the load of the resource). Thelia: 37 in `sabotage-5c-thelia.out` (an earlier run, cut because the services were not recompiled between two mutations, is `sabotage-5c-thelia.cut.out`; the script now renames `var/cache/test` around a mutation of `TheliaCMS.php` or `CoreServices.php`): 25 red, 12 green of which 9 are red on the unit side (the renderer guards, the four of `CountryChoices`, the shared cache port asked while off, the shown tags, the hand-over of the poster), 1 equivalent (the separator of the documents directory, added by the constructor), 1 red in `.second.out` (a padded title) and the poster service excluded from the core, red in `.third.out` once `ThemeComponentSectionsWiringTest` was in the filter. 38 on the Thelia side with that one added.
- Behaviour that changes. Thelia: none expected; the directories are the same strings, the shared cache is wired as before, the countries are read as before. Symfony: two listeners active (above), the countries a form offers (parameter or intl), the bridge of the media library filled, the two directories, and a theme that opens no component to the pages (no renderer).
- Suites: unit 3487 (+20), integration 3163 (+10) with 7 skipped and 1 incomplete, demo 1367 (+22) (`unit-5c-final.out`, `integration-5c-final.out`, `demo-5c-final.out`); `composer stan`, `composer cs`, `lint:container` clean (`stan-5c-final.out`, `cs-5c-final.out`, `lint-5c-final.out`).

### The head of a page (lot 5D, 2026-11-26)

- The object. `OpenStudio\CmsBundle\Page\Head\PageHead` (`src/Page/Head/PageHead.php`), one per page and language, every address absolute, built by `PageHeads::of(PublishedPage, standIn)` (`src/Page/Head/PageHeads.php:57`), which reads only ports and core services (`HostValues`, `CmsSettings`, `PublicPageUrls`, `PublishedPageRepository::isReachable()`, `PageRows`, `AdvertisedLanguages`, `Languages`, `PageAlternates`, `SiteBase`). Values and where each comes from: title (meta title, page title, site name, first non blank, line 61), description (meta description, site description; never the summary, line 62), `metaRobots` and `robotsHeader` (lines 73-76), canonical (stand-in: its own address; else the typed one SEOne would take, `'/'` first or `FILTER_VALIDATE_URL`, written once in `isAcceptedCanonical()`; else the address of the page in its language, lines 106-130) with `canonicalIsDefault` (added to the design: it tells a host whether the canonical was asked for, which Thelia needs to leave the default to SEOne), `alternates` and `xDefault` (the 5P rule through `AdvertisedLanguages::locales()`, shop order, `fr-FR` as the sitemap writes it), share title, description and image (social, else title, description, page image; the image made absolute by `SiteBase`), `twitterCard` (`summary` only when asked), `shareType` `article`, `siteName`, `structuredData` (the WebPage with the description as typed, read raw from the texts), `breadcrumb` (rules of the old `getSeoBreadcrumb()`: ancestors then page, unreachable ancestor and home left out, home has none, a cycle stops), `languageCode`, `standIn`. Value classes `PageHeadAlternate` and `PageHeadCrumb`, all `final readonly`, excluded from the container load in `CoreServices`.
- The two rules moved to the core. `Address/SiteBase` (language domain when active, else the site URL of the host, else scheme and host of the main request, else the path as it is; `absolute()` leaves a full address alone) is the rule of `AlternateUrls::baseUrl()`, which now calls it. `Page/Head/PageAlternates` (`url()`: reachable in the language, home on the root, address of the page under the base; `advertisedUrl()`: the same unless noindex or not visible) is the page part of `AlternateUrls`, whose `cmsPage()` and `advertisedForLocale()` now call it.
- Base address compared (`TheliaPageUrls` against `AlternateUrls::cmsPage()` plus `baseUrl()`): they differ. `TheliaPageUrls` builds on the core URL service (scheme, host and base path of the request, the language domain swapped in for any language that has one), `AlternateUrls` on the domain of an active language, else the configured shop URL, else the host of the request. Kept: `PageAlternates` takes only the path of `PublicPageUrls` and puts it under `SiteBase`, so the hreflang addresses and the canonical of a stand-in are the ones of today. Two edges move, both listed in "Behaviour that changes".
- Thelia hands it over. `CmsPageViewListener` computes the head once, puts it on the request (`TheliaCMS::PAGE_HEAD_ATTRIBUTE`, which replaces `PAGE_CANONICAL_ATTRIBUTE`, read by nothing else), sends `X-Robots-Tag` from `robotsHeader`, renders with it; `NotFoundPageListener` does the same with `standIn: true` and keeps its 404 and its own `noindex`. `CmsPageRenderer::render(page, ?head)` computes the head when none is given (previews) and hands `cms_head` to the template with `cms_page`. The two module templates fill title, description, robots, and on Flexy `og_image`, `twitter_card`, `og_type` from `cms_head`; `og_title` and `og_description` still hand Flexy the raw social values (it falls back on its own to the same title and description, proved by `PageHeadRenderingTest`). `Seo/RequestPageHead` (new, public service) gives SEOne's side the head of the request, or computes one (draft included). `Seo/CmsPageSeoElement` reads it for title, description, microdata and trail (the h1 stays read from the texts). `Seo/PageCanonicalListener` is now the one canonical listener (priority 192): it hands `canonical` only where the module answered before (a stand-in, a typed canonical SEOne accepts) and leaves SEOne its own default; `StandInPageCanonicalListener` is gone. `Seo/CmsPageHreflangListener` hands the address of the alternate of the event's language, `''` when the head has none. x-default, the hreflang codes, `og:locale`, the site name and the logo stay SEOne's and Flexy's.
- Symfony prints it. `templates/front/partials/page-head.html.twig` prints a `PageHead` alone: title, description, robots, canonical, hreflang and x-default, `og:*`, `twitter:*`, one JSON-LD script (the WebPage, and the BreadcrumbList when there is a trail; `JSON_HEX_TAG|JSON_HEX_AMP|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE`). `templates/default-theme/base.html.twig` includes it when `cms_head` is defined (and takes `<html lang>` from it), else keeps its `<title>` block. The demonstration application ships a page layout of its own (`demo/templates/theme/cmspage.html.twig`, set through `openstudio_cms.theme_directories`; `FrontThemeServiceTest` now expects it before the default theme): the module fallback needs the hooks and functions of Thelia, which the default theme does not offer before 5F.
- `SiteIcon`. Port `Settings/SiteIconSource` (`fileName()`, `directory()`); the rules (basename, allowed types, `is_file`) moved with the class to `src/Settings/SiteIcon.php`; Thelia `Settings/TheliaSiteIconSource` (`favicon_file`, `images_library_path`, the same strings), Symfony `Symfony/Settings/ConfiguredSiteIconSource` on the optional parameter `openstudio_cms.site_icon_file` (an absolute path; none, no icon). `Front/SiteIconController` moved to `src/Front/` (the route attribute is found there as for the other moved controllers; no Symfony route: 5E). `cms_site_icon()` unchanged. The head does not print the icon.
- Stays in the adapter, and why. `Locale/AlternateUrls` (the other views of the shop through `CoreUrls`, `ConfigQuery::isMultiDomainActivated()` for `sameUrlAnotherLanguage()`); the `Seo/` files (they implement or listen to SEOne); `CmsPageViewListener` and `NotFoundPageListener` (Thelia routing and exceptions; the serving on Symfony is 5E); `SitemapThemeHook` (5E); `PublicAddress`, `CoreUrls`, `TrailingSlashRedirectListener` untouched.
- Contract and counts. `Tests/Contract/Page/PageHeadContract` (25 cases, two pages and four languages where a set, an order or a fallback is read) played by `Tests/Unit/Page/Head/PageHeadsTest` (doubles), `Tests/Integration/Page/Head/PageHeadsTest` (Thelia ports for pages, contents, addresses, settings; the languages and the host values are the doubles, their own contracts hold them) and `demo/tests/Page/Head/PageHeadsTest` (DBAL). `SiteIconContract` (5 cases) on the double, `TheliaSiteIconSourceTest` and `ConfiguredSiteIconSourceTest`. Printing: `PageHeadPrintingTest` (demo, a page and its parent stored through DBAL, drawn by `CmsPageRenderer`, every tag read back from the DOM, the JSON-LD decoded) and `PageHeadPartialTest` (unit, a hand-built head: escaping of `"<'&` and of `</script>`). Thelia: `PageHeadHandOverTest`, `RequestPageHeadTest`, `AlternateUrlsTest`, `PageHeadRenderingTest`; the five `Seo/*` tests, `NotFoundPageTest`, `TitleBandTest` and `PageTemplateTest` unchanged. `SiteBaseTest` (unit). `TheliaPageUrls` no longer warns on a locale the site does not list (`?->domain`).
- Sabotage (`sabotage-5d.py`, `--check` "not applying: 0 .keep left: 0" on the three sides: 203 unit, 218 demo, 226 Thelia; 291 distinct mutations). Unit `sabotage-5d-unit.out` (172 red, 31 green) then `sabotage-5d-unit.second.out` after cases were added (196 red, 7 green, one cut after four minutes: the cycle guard, counted red). Demo `sabotage-5d-demo.out` (173 red, 45 green, 29 of them red on the unit side or by the layout case added, `sabotage-5d-demo.second.out`). Thelia `sabotage-5d-thelia.out` (170 red, 56 green), `.second.out` (the 43 Thelia-only greens replayed after cases were added: 24 red, 19 green), `.third.out` (3 red, among them the wiring of the new service, red by crash). 268 of the 291 are red on at least one side; the 23 others are equivalent, each read in the code: an address is never empty and never carries a query (`PageAlternates::url()` returns null or an absolute address, `AddressForm` allows no `?`), so "empty address kept", "query dropped" and the head's empty-address guard change nothing; the shop languages against the advertised ones (`isAdvertised()` tests the membership of `locales()` itself); a blank or empty icon name is refused by the type check that follows; the whole path as the icon name (`SiteIcon` cuts it itself); the unknown page id zero (storage gives no page); the empty typed canonical (a non-default canonical is never empty); on Flexy, the description, the social title and the social description handed as fallen back values print the same tags (Flexy and SEOne fall back to the same values) and the logo fallback of the image cannot show on a shop with no logo; the base of a language when no language has its own domain on this host (`SiteBaseTest` holds the step); the visitor language against the default one (same language on this host); the partial given its variable without `only`; the services excluded or aliased by name where a single class makes the container do the same (`PageHead` is never instantiated by the container, the icon source has one implementation, as in 5C).
- Behaviour that changes. Thelia: `og:image` is made absolute on the `SiteBase` (domain of the language, configured site URL, request) instead of `absolute_url()` (host of the request plus its base path): the same on a shop whose configured URL is the one it is served on, different otherwise; the hreflang addresses and the canonical of a stand-in take their path from the address of the page, where a page with no rewritten address gave the `?view=` URL and a shop with one domain per language and a subfolder kept the subfolder (neither occurs with addresses written by the module); on a theme that takes the module fallback template, `meta_desc` falls back to the description of the site; the head of a draft (preview) is read by SEOne's element. To be accepted by the orchestrator. Symfony: the head is printed, a layout can draw a page, an icon can be configured.
- Suites: unit 3534 (+47), integration 3215 (+52) with 7 skipped and 1 incomplete (a first final run, `integration-5d-final.before-prepare.out`, had 10 failures on the settings screens, from rows the sabotage runs cut after four minutes left in the test database: `php bin/test-prepare`, then the run kept), demo 1402 (+35) (`unit-5d-final.out`, `integration-5d-final.out`, `demo-5d-final.out`); `composer stan`, `composer cs`, `lint:container` clean (`stan-5d-final.out`, `cs-5d-final.out`, `lint-5d-final.out`).

### Serving on Symfony (lot 5E, 2026-11-27)

- One rule for a served page. `src/Page/ServedPage.php` owns the three request attributes (`HEAD` `_cms_page_head`, `PAGE` `_cms_served_page_id`, `STAND_IN` `_cms_stand_in_page_id`); `TheliaCMS::PAGE_HEAD_ATTRIBUTE`, `SERVED_PAGE_ATTRIBUTE` and `STAND_IN_PAGE_ATTRIBUTE` equal them, so no reader on Thelia changed. `src/Page/PageResponder.php` is the body of `CmsPageViewListener::onKernelView()` from the home check on (`respond(Request, pageId, locale)`): the home page on another path than the root answers 301 to `getBaseUrl().'/'` (query dropped), a page not live in the language throws `NotFoundHttpException` (never another language), else the head once, the two attributes, the render, `X-Robots-Tag` from `robotsHeader`, the cache tags attribute, the policy mark. `src/Page/StandInPage.php` is the stand-in: `find(Request, locale)` (reserved paths, `notFoundPageId()`, the page in that language) and `respond(Request, PublishedPage)` (head with `standIn: true`, the three attributes, render, 404, `noindex`, mark; a failure to render is logged, the attributes are taken off and the answer is null).
- Thelia, what each does now. `Page/CmsPageViewListener` keeps the main request, `_view`, the id of the query bag and `visitor()`, and sets what the responder returns. `Vitrine/NotFoundPageListener` keeps `serveAs()` (view and query id, before the render) and `restoreView()` (on null) around `find()` and `respond()`. `Sitemap/SitemapThemeHook` keeps `supports()`, the context filter, the language pattern and the `CoreUrls::instance()` guard, and calls `SitemapUrls::entries()`. `CmsHomeViewListener`, `TrailingSlashRedirectListener`, `PublicAddress` and `CoreUrls` are untouched. Nothing printed or returned changed but the redirect base below: `NotFoundPageTest`, `Seo/*`, `Page/*`, `Sitemap/*`, `TrailingSlashRedirectTest` and `PageCacheHeadersTest` stay green unchanged (`integration-5e-final.out`); the sitemap keeps its 8 statements (`SitemapCostTest`, green; the figure of `sitemap-count-main.out`).
- Symfony serves. `src/Symfony/Front/PageController` (invokable, no `#[Route]`: Thelia reads every attribute of the module folder) reads `_cms_page_id` and `_cms_locale` and calls the responder; it is the default of `SymfonyServices::configure()`'s `$pageController` (null still leaves the page to the application). `PageAddressListener` (kernel.request 33, main request, no controller yet), in this order: (a) trailing slash, safe method only, path not `/` and ending with `/`, not an address the table holds with its slash (`RewrittenAddressReachability::isKnown()`), cut path not reserved and answering (`answers()`: a page address or a former one whose page is reachable), all slashes cut in one hop, 301 to the host asked for with the query as it came; (b) the root `/`: home page set and reachable (`isReachable()`) in the language of the visitor, else the router; (c) as before. `src/Symfony/Front/NotFoundPageListener`: kernel.exception, main request, `NotFoundHttpException` only, the stand-in with the visitor locale, priority -64: above the error listener of Symfony (-128), below the listeners of an application at their default priority (which may answer first). Symfony forces the status of the exception on a response that is not an error, so the 404 of the stand-in is held by the status on Thelia only (the mutation is green on the demonstration host).
- `ConfiguredLanguages::visitor()`, in this order: `_cms_locale` of the main request, then a locale the request was given (the `_locale` attribute, or a locale other than the default locale of the request), each matching an ACTIVE language by locale or code, then the active language whose `domain` has the host of the request, then the default language. Consumers (grep `visitor()`): `Locale/AlternateUrls`, `Locale/TheliaLanguages`, `Menu/CmsMenuProvider`, `Page/CmsHomeViewListener`, `Page/CmsPageViewListener`, `Seo/RequestPageHead`, `Twig/CmsExtension`, `Twig/ItemContentExtension`, `Vitrine/NotFoundPageListener`, `Zone/HeaderZoneThemeHook`, `Form/Front/CmsFormSubmitController`, and in the core `Search/Front/CmsSearchController`, `Vitrine/MaintenanceListener`, `Partial/Definition/PageListPartial`, `Symfony/Front/NotFoundPageListener`, `Symfony/Address/PageAddressListener`; only the Symfony implementation changed, the Thelia one (`TheliaLanguages`) is untouched. Cases: every case of `LanguagesContract` and `ConfiguredLanguagesTest` stays, one edited (`testARequestInTheCodeOfALanguageReadsIt`: the router is simulated by its `_locale` attribute next to `setLocale('en')`, the only way to tell it from an unset locale, since `Request::create()` has `en` as default locale); new cases with two languages where the wrong pick differs: the locale of the page found comes first, a request on the default locale with no attribute reads the default language of the site (the root: `en` is the framework default and matches `en_US` by its code), the host picks the language that has its domain, a locale given beats the domain.
- Routes, `SymfonyRoutes::configure()`: the attribute routes of `SiteStylesController`, `PageDocumentController`, `SiteIconController` and `ContentSecurityPolicyReportController` imported by class (same names and paths as on Thelia), `/sitemap.xml` (GET, HEAD) on `Symfony/Sitemap/SitemapController` without attribute. The core loads those four controllers as plain services: `SymfonyServices` tags them `controller.service_arguments`. A closed site now answers 503 through the whole cycle (the report route exists; `ContentSecurityPolicyListener` untouched). Not in 5E: `EmbedScriptController` and the search page (5F), the signed previews (step 6), form submission (5G). Duties of the host, as `LiipImagineBundle`: register `@TheliaCMSModule` (`twig.paths`) until the bundle class (step 8, or 5F with the theme folders), call `SymfonyRoutes::configure()`, in debug (dev, test) set `framework.disallow_search_engine_index: false` (it defaults to `kernel.debug`: Symfony then adds `X-Robots-Tag: noindex` to every answer without one, which hides the header of a page; production, debug off, has no such listener).
- Sitemap. `src/Sitemap/SitemapUrls.php` (`entries(requested, host)`, the cache call, `xml()`, `alternates()`, `publishedPages()`, `addresses()`, `locales()` moved from the hook); `SitemapController` wraps every advertised language, the host of the request as key, as `sitemap-urlset.html.twig` does (`<?xml …?>`, `urlset` with the sitemap and `xhtml` namespaces), `application/xml; charset=UTF-8`. Not played on Symfony: the emptying on a page change by `PageInvalidator`, which is Thelia and comes with the screens (step 6); the TTL (`cache_ttl`) and the next scheduled change hold until then. Rules held on both hosts: Thelia by the existing `Sitemap/*` tests (they run through the hook, so through `SitemapUrls`), Symfony by `demo/tests/Front/SitemapTest` (two pages, two languages, noindex language, a language with no address, alternates, XML parsed by DOM).
- POST on a page address, measured first on Thelia (`PageServingContract::testAPostOnTheAddressOfAPageRendersThePageAsAGetDoes`, probe before the case was written): 200, the page is rendered. The same on Symfony: 200. Nothing refuses a method; a POST on a slash form is not redirected on either host.
- Contract. `Tests/Contract/Front/PageServingContract.php` (12 cases, rows in "Status codes and cache" above) played by `Tests/Integration/Front/PageServingTest` (Thelia kernel, `handle()` of the whole cycle, French default language set in the test) and `demo/tests/Front/PageServingTest`; hook `sharesAVisitorWithNoSession()` for the one row Thelia cannot play (a session cookie on every front answer). Thelia: `Tests/Integration/Front/PageListenersTest` (what the listeners keep: other view, sub request, missing id, non-404 exception, attributes left on the request). Symfony only: `demo/tests/Front/PublicRoutesTest` (stylesheets 200 `text/css`, a font present 200 and absent 404, a document of a live page 200 and of a binned page 404, the icon with and without `openstudio_cms.site_icon_file` (the demo kernel reads it from `DEMO_SITE_ICON`), a policy report 204 and GET 405), `SitemapTest`, and `Address/PageAddressListenerTest` rewritten on stored pages (page in its language, accented address, former address, path left to the router, an address kept with its slash, two addresses that differ by the slash, a back office address, a page nobody can open, the root with no home or a draft, route and locale named on the request, a controller already set, a sub request).
- Behaviour that changes. Thelia: the home slug redirect goes to `getBaseUrl().'/'` instead of `'/'` (identical on a site served at the root, different for a site under a subfolder, which is the right target). Symfony: pages, the home page, the 404 page, the trailing slash, the former addresses, the stylesheets, fonts, documents, icon, policy report and `/sitemap.xml` are served; a closed site answers 503; `ConfiguredLanguages::visitor()` order (above), where the root and an unknown path no longer read the framework default locale.
- Sabotage (`sabotage-5e.py`, `--check` "not applying: 0 .keep left: 0": 71 Thelia, 137 demo; the unit side has none, the contract needs a host). Thelia `sabotage-5e-thelia.out` (47 red, 24 green), the 24 replayed by name in `sabotage-5e-thelia.second.out` after `PageListenersTest` and the attribute cases were added (the first replay, `.second.cut.out`, was stopped: the filter did not hold the new test); 17 stay green there, 6 of them red on the demo side. Demo `sabotage-5e-demo.out` (99 red, 38 green), the 38 replayed in `sabotage-5e-demo.second.out` after cases were added (`.second.noise.out` is a replay disturbed by a leftover file of a test, kept): 30 stay green there, 12 of them red on the Thelia side. `sabotage-5e-demo.third.out` replays four more after a subfolder case and a root case were added (the base url of the home and of the slash redirect, the root served with no home or an unreachable home): all four red. 18 mutations stay green on every side that plays them: 10 shared, 3 of Thelia only, 5 of Symfony only; each is read below. Equivalent or unreachable, each read in the code: `render($page)` without the head (the renderer computes the same head); the stand-in with no configured page asked for page 1 (not live: null, the same); `/` redirected by the slash step and a path with no slash redirected (the cut path of `/` is empty, and a path without slash that answers is a known address, caught by the guard before); the request locale and the `_locale` attribute set by `serve()` (either is enough, `LocaleListener` reads the attribute); a language published but not in the alternates, and an alternate language that is not published (alternates are built from the published languages); the stand-in status (Symfony forces the exception status; red on Thelia); the failure path of the stand-in (attributes taken off, logged, caught `\Throwable`) and the view restored by the Thelia listener on a failure: no case can make the renderer fail, it falls back to the module template (as in 5D, `StandInPageListenerSymmetryTest` reads the Thelia listener only); the `CoreUrls::instance()` guard of the hook (the service exists in every request the tests make); a missing id served by the Thelia view listener (the responder throws the same 404).
- Suites: unit 3534, integration 3231 (7 skipped, 1 incomplete), demo 1435 (`unit-5e-final.out`, `integration-5e-final.out`, `demo-5e-final2.out`); `composer stan`, `composer cs`, `lint:container` clean (`stan-5e-final.out`, `cs-5e-final.out`, `lint-5e-final.out`). The stub `demo/src/Controller/PageController.php` of the demonstration host, unused once the core serves the page, was removed after the lot (pull request of its own).

### Places written by the core (lot 5F1, 2026-11-27)

- One service writes a place. `src/Theme/Place/PlaceWriter` (`writes(place)`, `write(place, parameters)`, tag `thelia_cms.place_writer` autoconfigured), `PlaceWriters` (every writer that writes the place, fragments concatenated; a writer that throws is logged at `error` and skipped, rethrown when `kernel.debug` is true; an unknown place is empty) and `PlaceOrder`, the one table of priorities (`#[AsTaggedItem]` on each writer: edit button 50, embed script 40, scripts 30, site styles 20, the others 10). Moved to the core, behaviour unchanged: `Consent/ConsentPlaceWriter`, `Settings/SiteStylesPlaceWriter`, `Script/ScriptPlaceWriter`, `Front/EmbedScriptPlaceWriter`, `Zone/HeaderZonePlaceWriter`, `Menu/FooterMenuPlaceWriter` (the six hooks `*ThemeHook` of the adapter are gone). `Front/EditButtonPlaceWriter` and `Catalogue/ItemContentPlaceWriter` stay Thelia and are writers of the adapter in the same service.
- Thelia: ONE hook, `Theme/PlacesThemeHook` (`supports()` = a writer writes the place, `render()` = the core), plus `Sitemap/SitemapThemeHook` untouched. Order on `main` and after, from `places-5f1-main.out` (the bytes are the same, `PlacesWrittenTest` against `Tests/Fixtures/places/nine-places.txt`, recorded on `main` before any change and green after): `layout.head.top` SEOne, consent; `layout.head.bottom` SEOne, scripts, then the sheets (blocks, components, site styles); `layout.body.top` scripts; `layout.body.bottom` edit button, embed script, scripts; `layout.header.bottom` HeaderHighlights, header zone; `layout.footer.top` footer menu; `sitemap.urls`, `product.content`, `category.bottom` one writer each. The writers of the module stay contiguous in each place, after the other modules, as before: the bridge sits where the first hook of the module sat.
- Menu in the core. `Menu/CmsMenuProvider`, `MenuTargetType` and `MenuTargetResolver` moved to `src/Menu/`; the resolver asks a port for the four kinds of the catalogue, `CatalogueMenuTargets::find(type, id, locale)` giving a `CatalogueMenuTarget` (title, visible, address read only for a visible item) or null. Thelia: `Menu/TheliaCatalogueMenuTargets` (the four queries and `CoreUrls`, as the resolver did). Symfony: `Symfony/Menu/NoCatalogueMenuTargets`, an entry on the catalogue reads `TargetMissing`. Statement counts of a cold read of the footer menu (`MenuReadCostTest`, figures of `menu-counts-5f1-main.out` kept as the ceiling): page 9, content 3, folder 3, category 3, product 3, missing item 1, address 0, heading 0, whole menu of 8 entries 23; after: `menu-counts-5f1-after.out`, equal.
- Symfony. `theme_hook(name, parameters = {})` (`Symfony/Twig/PlacesExtension`, markup left as it is, an unknown place prints nothing). `templates/default-theme/base.html.twig` fires `layout.head.top` after `<meta charset>`, the head of the page, `layout.head.bottom` last in the head, `layout.body.top` first in the body, a `header` ending with `layout.header.bottom`, the `body` block, a `footer` starting with `layout.footer.top`, `layout.body.bottom` last; blocks `title`, `body_class` (on `<body>`), `body`; no style. The loader: `Symfony/Theme/ThemeLoader`, defined by `SymfonyServices`, tagged `twig.loader` at priority -10 (the native loader of Twig, which reads the `templates/` of the application, is 0: a template of the application hides the same template of the theme, the theme folders being read in the order of the parameter), holding the theme folders, their `components/` under the components namespace, and `templates/` of the bundle under `TheliaCMSModule`. It reads the parameters when the service is built: the application may set `openstudio_cms.theme_*` before or after `SymfonyServices::configure()` (the demonstration host sets them first, and that is the order the other written cases use). `TwigFrontTheme` no longer touches a loader (it takes the Twig environment and the parameters); the duty of the host written in 5E (`twig.paths` for `@TheliaCMSModule`) ends and the demonstration kernel no longer registers it. `cms.embed_script` is imported by `SymfonyRoutes::configure()` (the controller was callable as it is: no argument to resolve) and tagged `controller.service_arguments` with the others. On Symfony `site_typography` and `footer_menu_hook` are values of `SiteConfiguration` (not stored): the demonstration kernel reads them from the environment at build time, with a cache directory of its own per value (`PlacesTest`).
- Contract. `Tests/Contract/Theme/PlacesContract` (8 cases, rows in "Places a theme offers" above), played by `Tests/Integration/Theme/PlacesTest` and `demo/tests/Theme/PlacesTest`: consent only when configured (and nowhere but the head), the three sheets in order and on their conditions, scripts at their placement before the sheets, embed script before the scripts of the end of the body, header zone in the language of the visitor (a draft nothing, a language taken offline nothing, its dynamic blocks drawn), footer menu on or off with entries in two languages (a heading is no link, escaping, a new tab only when asked), an unknown place empty, a failing writer skipped (debug off) and rethrown (debug on). `Tests/Contract/Menu/MenuTargetResolverContract` (5 cases: page linked, offline in another language, hidden, in the bin, unknown; address; heading) played by `Tests/Integration/Menu/MenuTargetResolverTest` and `demo/tests/Menu/MenuTargetResolverTest`. Thelia only: `PlacesWrittenTest` (the nine places, bytes), `PlacesThemeHookTest`, `MenuReadCostTest`, the catalogue adapter cases of `MenuTargetResolverTest`, `FooterMenuThemeHookTest` (a setting never saved is off), and every test of a moved hook followed its class (the cases kept). Demo only: `DefaultLayoutPlacesTest` (a page through the whole cycle, each place in its position of the layout), `ThemeHookFunctionTest` (a writer of the application, the parameters, markup, an unknown place, the blocks of the layout), `ThemeLoaderTest` (`@TheliaCMSModule` with no `twig.paths`, an application template hides the theme\'s), `PublicRoutesTest::testTheScriptOfTheEmbeddedVideosIsServedAndKeptForAYear`, `TwigFrontThemeTest` (the loader assembled as the container does). `Unit/Theme/Place/PlaceWritersTest` (order, not asked, parameters, logged at `error`, debug).
- Behaviour that changes. Thelia: none printed (the bytes above); the log message of a failing writer is the core\'s, not Thelia\'s (the renderer of Thelia no longer sees the failure of a module writer, the service catches it first; in debug it is rethrown, so the renderer rethrows it as before). Symfony: the places print, the layout fires them, `@TheliaCMSModule` and the embed script exist. Noticed, kept: the footer menu writes a nested entry as a link of its own followed by a second `ul` (the comment of the class says "flat list"; the row of the contract says so too; the case holds what the code does).
- Left on the adapter, the boundary (`boundary-5f1-after.out`, `boundary-5c.php after5f1`): 356 files of the adapter before, 349 after; naming a host 238 then 231; reaching one through another file 115 then 113; free 3 then 5 (`Menu/Admin/MenuItemData`, `MenuItemRow`). Left the adapter for the core: `ConsentThemeHook`, `SiteStylesThemeHook`, `ScriptThemeHook`, `EmbedScriptThemeHook`, `HeaderZoneThemeHook`, `FooterMenuThemeHook`, `CmsMenuProvider`, `MenuTargetResolver`, `MenuTargetType` (`Menu/MenuTargetResolver` and `MenuTargetType` named a host directly). Stay: `EditButtonPlaceWriter` (LangService, Lang, admin routes: step 6), `ItemContentPlaceWriter` (catalogue), `TheliaCatalogueMenuTargets`, `PlacesThemeHook`. Production files of the lot: 29 (new or moved with a change, the scripted `use` changes of the moved menu classes not counted).
- Sabotage (`sabotage-5f1.py`, `--check` "not applying: 0 .keep left: 0": 132 Thelia, 140 demo, 74 unit; 169 distinct mutations). First runs: `sabotage-5f1-thelia.out` (100 red, 32 green), `-demo.out` (90 red, 49 green, 1 broken by a parenthesis of the mutation, rewritten), `-unit.out` (27 red: the unit side plays the service, the embed script, the zone and the footer links; the contract needs a host). Cases added after the first runs (the contract, `MenuTargetResolverContract`, the demo cases, `FooterMenuThemeHookTest`) and the greens replayed by name: `sabotage-5f1-demo.second.out`, `-thelia.second.out` (the filter did not yet hold `MenuTargetResolverTest`), `-thelia.third.out` (11 red, 6 green), `-demo.third.out`, `-thelia.fourth.out` (the dynamic blocks of the zone). 151 of the 169 are red on at least one side. 18 stay green on every side that plays them, each read in the code: the failing address of the catalogue adapter not caught and no guard outside a request (`catch (\Throwable)` covers the error, and no case makes `retrieve()` throw); a footer entry with no label written, and a label not trimmed (an entry with an address but no label is unusable and dropped by the provider, the resolver trims the label before); the priority of the consent, header zone, footer menu and item content writers (the only writer of their place), and of the site styles (0 is still after scripts at 30); a failure not logged (the template text of the log is blanked, the call and its context stay: the unit case reads the level); the links of the sheets not escaped (the only parameter is a hexadecimal `v`); the place not checked by `SiteStylesPlaceWriter::write()` (the service asks `writes()` first; the embed script and the zone have the same guard, red on the unit side); the dynamic blocks of the zone drawn in French (the menu block draws the same in both languages on the data); on the demonstration host the wiring of the catalogue targets alias (the loader aliases an interface that one class implements), the embed controller tag (no argument to resolve), the loader tag by its constant (same value), the loader tagged twice (kept after the native loader by registration order, nothing a case can order), the loader not excluded from the load (the explicit definition replaces it).
- Suites (journals of `var/measure/`): unit 3540 (`unit-5f1-final.out`), integration 3252 (7 skipped, 1 incomplete; `integration-5f1-final.out`), demo 1459 (`demo-5f1-final.out`); `composer stan`, `composer cs`, `lint:container` clean (`stan-5f1-final.out`, `cs-5f1-final.out`, `lint-5f1-final.out`).

### Twig functions and the default page on Symfony (lot 5F2, 2026-11-27)

- The functions in the core. `Twig/CmsExtension` and `Twig/AiLabelExtension` moved to `src/Twig/` (the 15 functions unchanged, every test of them kept: `Twig/CmsExtensionTest`, `PageDocumentsBlockTest`, `PageTagTest`, `PageTemplateTest`, `PageListImageTest`, `PageCacheHeadersTest` only changed their `use`). Two ports: `Locale/LanguageAlternates::all()` (the switcher; Thelia: `Locale/AlternateUrls` implements it, nothing else changed in it; Symfony: `Symfony/Locale/ServedPageAlternates`, the page served by `ServedPage::PAGE` through `PageAlternates::url()`, a request that is not a page gets the home page of each language, a language with neither is left out) and `Generation/ProvenanceMarks` (`attributes()`, `sentence()`; Thelia: `Generation/TheliaProvenanceMarks` over `AiTransparencyExtension`, byte for byte; Symfony: `Symfony/Generation/StoredProvenanceMarks`, the stored JSON read in the format of the Thelia core, the sentence by the translator of the bundle in the domain `theliacms`, so a host translates it itself: the demonstration host ships `demo/translations/theliacms.fr_FR.php`). `ai_provenance_attributes` on Symfony is `Symfony/Twig/ProvenanceExtension`; `cms_ai_label` is the core's.
- Bytes of Thelia. `Tests/Integration/Twig/TwigFunctionsWrittenTest` against `Tests/Fixtures/twig/twig-functions.txt`, recorded on `main` before any change (`page-5f2-main.out`, same text): the switcher (a page in two languages, in one, the home page, a request that is not a page), the mark and the label (shown, not shown, an invalid mark), the body of a page served through the module fallback template on Flexy (fields, documents block, mark, label, the only `h1`, body class). Green after, the fixture not touched.
- The limit of 5E on the home of a language that is neither the default nor on a domain of its own (`PageResponder` answered 301 to a root that serves the default language, `PageAlternates::url()` gave it `/`) is settled: the home page of that language is served on its own address and advertised there. The root-language question (decision of the developer, 2026-11-27). It went to `Languages::rootServes(locale)`: "the root of the site answers in this language for the current request". It is a question about languages and the request, and every host has `Languages`; a gesture of `PageAlternates` or a setting would have to know the domains. Thelia answers true (its 301 and its alternates unchanged), `ConfiguredLanguages` answers: the default language, or an active language whose domain is the host of the request. Consumers of the home rule, listed before the change (grep `homePageId()`, `PageAlternates`, `PageResponder`): `PageResponder::respond()` (the 301 only where the root serves the language), `PageAlternates::url()` (the home on the root where `PublicPageUrls::homeIsOnRoot()` says so, else the address `PublicPageUrls::url()` gives), and through it `PageHeads` (canonical, hreflang, x-default), `AlternateUrls` (switcher, hreflang), `ServedPageAlternates`. Left as they were: `PageAddressListener::serveHome()`, `CmsHomeViewListener`. `PublicPageUrls::urls()` was first left pointing the home page of every language at `/` (menus, sitemap, results, form catalogue): that is the complement below. Cases that read a home before the change, all green unchanged: `PageServingContract` (home leaves its address, home on the root in the language of the visitor), `PageHeadContract` (home on the root, without an address, in the domain of a language, no trail), `Page/ReachabilityCostTest`, `Front/PageServingTest`, `Seo/OneLanguageRuleHreflangTest`. `LanguagesContract` has no home case. The one constructor changed in a test is the `PageAlternates` of `PageHeadContract` (one argument more). New cases: `Tests/Contract/Front/HomeAndSwitcherContract` (4 cases, played by `Tests/Integration/Front/PageServingTest` and `demo/tests/Front/PageServingTest`: home on the root or on its own address, the switcher over two pages and two languages with the current one flagged, a language the page is not live in left out, the home page in the switcher), two cases in `PageHeadContract` (a language off the root, a language on a domain of its own whatever the root serves), one in `LanguagesContract`, `Locale/TheliaLanguagesTest` (Thelia: every language), `demo/tests/Locale/ConfiguredLanguagesTest` (default, domain = host, domain not the host, offline, unknown, outside a request).
- The default page on Symfony. The module fallback `@TheliaCMSModule/front/cmspage.html.twig` renders on `templates/default-theme/base.html.twig`, which gained `nav.cms-languages` in its header (one link per language the page is live in, `hreflang`, `aria-current` on the current one, drawn only with two languages or more, no style). The demonstration host no longer points `openstudio_cms.theme_directories` at `demo/templates/theme`: it points at `demo/templates/theme-probes` (the two probe templates of the loader tests, copied) then the default theme. `demo/templates/theme/` (`cmspage.html.twig`, `probe.html.twig`, `probe-theme-only.html.twig`) stays in place, unused, for the orchestrator to remove. Proof, the whole HTTP cycle: `demo/tests/Front/DefaultPageTest` (11 cases: the title the only `h1`, body class, the title band and its hidden form, fields in two languages with a duration written as a visitor reads it, the documents block, the mark and the sentence only when the site shows it, a page nobody generated, the four `cmspage.*` places where the template fires them, the switcher of the layout, the switcher on a request that is not a page, no page template in the theme of the application).
- Search on Symfony. `SymfonyRoutes` imports `Search/Front/CmsSearchController` and clears the route condition: the condition `service('theliacms_settings').isShowcase()` needs `symfony/expression-language`, which the demonstration host does not have and no package may be added here (the router of the whole host fails to compile with it: 80 errors on the first try). A Symfony host has no shop, so the condition has nothing to keep apart. `SymfonyServices` tags the controller. `demo/tests/Front/SearchPageTest`: `/search` and `/recherche` (200, `noindex, follow`, the two pages), the results of the language of the visitor (two pages, two languages, addresses), nothing found, too short, the search page after the routes of the application in the route collection (priority -100 against 0; not played with a real route of the application on `/search`: a kernel variant for it left a container of another variant in the process and broke `DefaultLayoutPlacesTest`, see the sabotage), no condition on the route.
- Site mode. `CmsSettings` gained `SiteMode $defaultSiteMode = SiteMode::Commerce`, read by `siteMode()` through `SiteMode::fromStorage($stored, $default)` (an unreadable stored value is the default too); `SymfonyServices` redefines the service with `SiteMode::Showcase`. Read in the core by `CmsSettings::isShowcase()` only: `cms_is_showcase()` (`Twig/CmsExtension`) and the routing condition of the search page (cleared on Symfony, kept on Thelia). `ShowcasePriceDisplay`, `ShopRoutesListener`, the settings screen and the import of settings read it on Thelia only (root folders) and see `commerce` as before. Cases: `Unit/Settings/CmsSettingsTest`, `demo/tests/Settings/SiteModeDefaultTest`.
- Contracts. `Tests/Contract/Generation/ProvenanceMarksContract` (4 cases: attributes of a stored mark, as array or JSON; escaping; ten invalid marks print nothing; the sentence in English and in French) played by `Tests/Integration/Generation/ProvenanceMarksTest` and `demo/tests/Generation/ProvenanceMarksTest`. Symfony only: `demo/tests/Twig/CmsFunctionsTest` (every other function of the extension from a template: cards of a type in two languages, fields labelled in the language of the card, type, tag, menu in two languages, section, catalogue, image attributes, icons, the site icon, the heading of the documents and the sentence of the mark in the language given).
- Behaviour that changes. Thelia: nothing printed or answered differently (bytes above). Symfony: the default page, the search page, the switcher, `cms_is_showcase()` true by default, the home page of a language the root does not serve answers 200 on its own address (it was a 301 to a root that serves another language) and is that address in canonical, hreflang and switcher. Menus, sitemap, search results, form catalogue and crumbs follow the same rule (complement below).
- Left on the adapter, files of the lot: 25 production files (new, moved with a change or changed; scripted `use` changes not counted). Not played: `absolute_url()` and `ux_icon()` of "To settle" (neither is used by the fallback page template; Thelia and the UX bundle provide them); `cms_item_content` (catalogue, Thelia: `ItemContentExtension`).
- Sabotage (`sabotage-5f2.py`, `--check` "not applying: 0 .keep left: 0": 67 Thelia, 103 demo, 10 unit; the journals `sabotage-5f2-demo.out` and `.second.out` are INVALID and kept as such: `DefaultLayoutPlacesTest::testEachPlaceIsWrittenWhereTheLayoutPutsIt` was red under every mutation, 103 of 103 and 30 of 30, because `SearchPageTest` had a kernel variant (an application route on `/search`) whose container, built in the same process, was reused by the footer-menu variant (two containers of one class name): the test passes alone and in the plain suite, fails after that variant. Fixed by removing the variant from the test (the property is proved on the route collection), the test shown green under the script's own filter with fresh caches (`demo-5f2-5-sabfilter.out`), the whole demo side replayed). Valid journals: Thelia `sabotage-5f2-thelia.out` (44 red, 23 green; no case red under every mutation), demo `sabotage-5f2-demo.third.out` (91 red, 12 green), `.fourth.out` (the 12 replayed after cases were added: 3 red, 9 green), `.fifth.out` (1 more red), unit `sabotage-5f2-unit.out` (9 red, 1 green) and `.second.out` (red). The Thelia greens were not replayed: of the 23, 16 are red on the demo or unit side, and the other 7 are the ones still green on every side that plays them, each read in the code: the documents block drawn with no file (the template of the block prints nothing for no file); the documents block and the label in the language of the visitor instead of the page (`$locale ??=` only differs for a page served in a language other than the visitor's, which never happens: the visitor reads the language of the page found); documents of a page `<= 0` (`forPage(0)` finds no row); the host of the request compared with case (`Request::getHost()` is lower case already); the search controller untagged (the core loads it as a service by class, the tag only serves arguments the framework resolves anyway); the switcher outside the header (the mutation moves white space only). On Thelia only: `cms_ai_label()` with a locale other than the session language and the fields in the language of a card are proved on the demo side.
- The home link of a language off the root (complement of 5F2, 2026-11-27). One rule, written once, in `PublicPageUrls::homeIsOnRoot(locale)`: the home page links to the root of its language where the root serves it (`Languages::rootServes()`) or the language has a domain of its own, else to its own address. `PublicPageUrls::urls()` (and `url()`, which reads `urls()`) apply it; `PageAlternates::url()` asks `homeIsOnRoot()` and no longer holds the condition (its `Languages` argument and `PublicPageUrls::ownUrl()` are gone). Inventory before the change, callers of `PublicPageUrls::url()/urls()`: `Menu/MenuTargetResolver` (menu entry; on Symfony off-root home: now its own address), `Sitemap/SitemapUrls` (batch `urls()`, entry `loc` and `xhtml:link`; changes the same way), `Search/Front/CmsSearchController` (result link; changes), `Form/FormCatalog` (privacy page link; changes), `Page/Head/PageHeads` (`structuredData.url` and the breadcrumb crumb; change: they now agree with the canonical), `Page/Head/PageAlternates`. `ownUrl()`: only `PageAlternates` (removed). `SiteRoot::of()`: `PublicPageUrls::urls()` (the one place), `Page/PublicAddress` (Thelia sitemap and webhooks address, `rootServes()` being always true there: not touched), `CmsPageMicroDataTest`. On Thelia nothing printed changes (`rootServes()` is true): `TwigFunctionsWrittenTest`, `Sitemap/*`, `Menu/*`, `Search/*`, `Seo/*` green unchanged. Statement counts, measured on the tree before the change and after (`counts-5f2b-before.*.out`, `counts-5f2b-after.*.out`, identical): sitemap 8 statements for 3 pages and for 12; menu `page` entry 9, whole menu 23 (every figure of `MenuReadCostTest` equal); `SitemapCostTest`, `MenuReadCostTest` green unchanged. `urls()` stays one batch (`PublicPageUrlsTest::testManyPagesAreAskedOfTheAddressesInOneBatch`). New cases: `Tests/Contract/Front/HomeLinksContract` (3 cases: the menu entry, the sitemap entry with its `xhtml:link`, a search result, for the home page and another page in each of two languages; Thelia `Tests/Integration/Front/HomeLinksTest`, outside the suite transaction for the FULLTEXT index, both languages on the root; Symfony `demo/tests/Front/HomeLinksTest`, French on the root and English on its own address), `demo/tests/Front/HomeLinksTest::testTheSitemapAndThePageGiveTheHomePageOfEnglishTheSameAddress` (whole HTTP cycle: `/sitemap.xml` `loc` and `xhtml:link` agree with the hreflang of the page served), three cases in `Tests/Unit/Address/PublicPageUrlsTest` (off-root language, domain of its own, one batch).
- Sabotage of the complement (`sabotage-5f2.py`, `--check` "not applying: 0 .keep left: 0": 74 Thelia, 110 demo, 17 unit; 13 mutations added or rewritten for the rule: each branch, the domain case, the host kept, the single read, the batch, the home lookup). Journals kept, the earlier ones untouched: unit `sabotage-5f2-unit.third.out` (12 red, 1 green: the batch read page by page, which no in-memory read can count; killed by the case added after it, `sabotage-5f2-unit.fourth.out`), Thelia `sabotage-5f2-thelia.second.out` (11 red by the new cases, `home: the batch read page by page` red by `SitemapCostTest::testReadingTheSitemapCostsTheSameWhateverTheNumberOfPages`; 1 green: `home: the root drops the host of the language`, the Thelia test shop has no domain per language and the contract compares paths, so `/` and `https://host/` agree; red on unit and demo), demo `sabotage-5f2-demo.sixth.out` (12 red; `home: the batch read page by page` green on that side, the demo has no statement counter: red on unit and Thelia).
- Suites after the complement (`unit-5f2-final2.out`, `integration-5f2-final2.out`, `demo-5f2-final2.out`; `stan-5f2-final2.out`, `cs-5f2-final2.out`, `lint-5f2-final2.out`): unit 3547, integration 3268 (7 skipped, 1 incomplete), demo 1504; `composer stan`, `composer cs`, `lint:container` clean. Replayed by the orchestrator (`*-5f2-review.out`, `integration-5f2-review2.out`): the same counts; an integration run on a test database left with rows by the sabotage runs counts 6 assertions fewer (18689), the same run after `bin/test-prepare` counts 18695. The folder `demo/templates/theme/` (the page template of the demonstration and the two probes of 5F1, copied to `demo/templates/theme-probes/`) was removed after the lot, as agreed by the developer on 2026-11-27.
- Suites (journals of `var/measure/`): unit 3544 (`unit-5f2-final.out`), integration 3265 (7 skipped, 1 incomplete) (`integration-5f2-final.out`), demo 1500 (`demo-5f2-final.out`); `composer stan`, `composer cs`, `lint:container` clean (`stan-5f2-3.out`, `cs-5f2-3.out`, `lint-5f2-2.out`).

### Read API, a page and a menu (lot 5G1, 2026-11-27)

- Two routes, Symfony host only, declared by `SymfonyRoutes::configure()` (no `#[Route]`: Thelia reads every attribute of the module folder; no route on Thelia), under the first segment `api` that `Vitrine/ReservedPaths` keeps from any page: `cms.api.page` `GET|HEAD /api/cms/page?path=<the path a visitor asks for, with its leading slash>` and `cms.api.menu` `GET|HEAD /api/cms/menus/{code}?locale=<locale>` (the language of the visitor when none, or an empty one). Thin controllers `Symfony/ReadApi/PageApiController`, `MenuApiController`, one answer builder `ApiResponse` (JSON, `X-Robots-Tag: noindex` on every answer, cache tags attribute).
- The resolution of an address moved out of `PageAddressListener` into `Symfony/Address/AddressResolution::resolve(request, path, query)`: answers `AddressAnswer` of kind `Page` (a page address), `Home` (the root: home page set and reachable in the language of the visitor), `Redirect` (trailing slash cut in one hop with the query given, or a former address, both with an absolute target), or null (the router goes on; the API says 404). The listener keeps the main-request and `_controller` guards, the 301 and `serve()`; every case of `Address/PageAddressListenerTest` and `Front/PageServingTest` is green unchanged (`demo-5g1-final.out`).
- Payloads built by the core, arrays only, playable on both hosts: `ReadApi/PagePayload::of(page, head, status, standIn)` (fields and documents from the `CmsExtension` functions, mark from `ProvenanceMarks`, label from `AiLabelExtension`, document drawn by `CmsPageRenderer::withBlocksDrawn()`, stylesheets by `Settings/SiteStylesheets`, head by `Page/Head/PageHeadNormalizer`, switcher by `LanguageAlternates`), `ReadApi/MenuPayload::of(code, locale)` (what `CmsMenuProvider::menu()` gives: label, url, blank, children). `SiteStylesheets::hrefs()` is the one place that decides the three stylesheets; `SiteStylesPlaceWriter` prints them as links (bytes of Thelia unchanged, `PlacesWrittenTest`). `PageResponder::leavesForTheRoot()` and `StandInPage::findFor(path, locale)` are parts of the existing rules, shared; their behaviour is unchanged.
- Status of the page endpoint: the status the address answers (200; 404 for an unknown address, a page not live in the language, a reserved path; 503 for a closed site, by `MaintenanceListener`, with its HTML body), except a redirect (former address, trailing slash, home slug of a language the root serves): HTTP 200, body `{"status": 301, "location": "<absolute address>"}` and no `Location` header. A 404 with a configured stand-in (found in the language of the visitor, never on a reserved path) carries the full payload with `"status": 404` and `"standIn": true`; without one `{"status": 404}`. A missing `path`, an empty one, an array or one not starting with `/` answers 400 `{"status": 400}`. The root is the home page in the language the root serves; the home page of another language answers on its own address. The `path` carries no query string (the one of the API call is not the visitor's).
- Headers: `Content-Type: application/json`, `X-Robots-Tag: noindex` on every answer of the two controllers (not on the 503 of the closed-site listener, which has none on a page either). The page endpoint is filed under the tags of a page (`CacheTags::forPage`, the same request attribute as `PageResponder`: `Cache-Tag`, `Surrogate-Key`, `public`/`s-maxage` with a TTL above 0 and no session, `private, no-store` otherwise); a redirect is filed under the page it leaves; a 404, a 400 and the stand-in are filed under nothing. The menu endpoint: `cms` and `cms-menu`. No CORS, no authentication, no rate limit in the bundle: a host adds its own.
- The payload of the demonstration site (`/api/cms/page?path=/p1-fr`, one page, two languages, shortened; keys and types are the frozen ones):
  `{"status":200,"locale":"fr_FR","page":{"id":1,"type":"default","title":"Nos ateliers","chapo":null,"titleBand":true,"fields":[],"documents":[],"provenance":null,"aiLabel":""},"html":"<p>Corps Nos ateliers</p>","stylesheets":["/cms/blocks.css?v=431cc8b192d3"],"head":{"pageId":1,"locale":"fr_FR","languageCode":"fr","title":"Nos ateliers","description":"…","metaRobots":null,"robotsHeader":null,"canonical":"https://demo.example/p1-fr","canonicalIsDefault":true,"alternates":[{"locale":"fr_FR","hreflang":"fr-FR","url":"https://demo.example/p1-fr"},{"locale":"en_US","hreflang":"en-US","url":"https://demo.example/p1-en"}],"xDefault":"https://demo.example/p1-fr","shareTitle":"…","shareDescription":"…","shareImage":null,"shareType":"article","twitterCard":"summary_large_image","siteName":"OpenStudio CMS demo","structuredData":{"@context":"https://schema.org/","@type":"WebPage","url":"https://demo.example/p1-fr","name":"Nos ateliers","description":null},"breadcrumb":[{"url":"https://demo.example/p1-fr","title":"Nos ateliers"}],"standIn":false},"alternates":[{"locale":"fr_FR","code":"fr","title":"Français","url":"https://demo.example/p1-fr","current":true},{"locale":"en_US","code":"en","title":"English","url":"https://demo.example/p1-en","current":false}],"standIn":false}`. A menu: `{"code":"api-5g1","locale":"en_US","items":[{"label":"Contact us","url":"https://example.com/contact","blank":true,"children":[{"label":"Our plans","url":"https://example.com/plans","blank":false,"children":[]}]}]}`. `provenance` is the list of the four `data-ai-*` attributes read back from `ProvenanceMarks::attributes()` (null without a valid mark), `fields` and `documents` carry `code, label, text` and `title, url, size, mime`.
- A page holding a form on Symfony (gap of 5G2): `FormPartial` generates `cms.form.submit`, which only Thelia declares; the block cannot render, `PartialRenderer` logs a warning and removes the placeholder, so the endpoint answers 200 with the rest of the document and no form (`ReadApiTest::testAPageHoldingAFormIsGivenWithoutThatBlock`). Not fixed here; fixed in 5G2 (the case became `testAPageHoldingAFormIsGivenWithTheFormDrawn`).
- Contracts. `Tests/Contract/ReadApi/PagePayloadContract` (10 cases: the values in each language, fields, documents in the order of the editor with their texts, the mark and the label shown / not shown / invalid, the language of the page whatever the visitor reads, the mark unescaped, the live blocks drawn, stylesheets, head equal to `PageHeads::of()` normalized, switcher with the current flag and a language left out, stand-in) and `MenuPayloadContract` (2 cases: two languages, a nested entry, an entry that links nowhere; a menu that does not exist), played by `Tests/Integration/ReadApi/ReadPayloadTest` (Propel ports; the payload services have no consumer on Thelia, so they are built from their wiring) and `demo/tests/ReadApi/ReadPayloadTest` (DBAL ports). `Tests/Unit/Page/Head/PageHeadNormalizerTest` holds every property of `PageHead` and every list. Demo, the whole HTTP cycle: `demo/tests/Front/ReadApiTest` (15 cases: keys and headers, an encoded address, root and home of the off-root language, home slug, former address and trailing slash as bodies with no `Location` header, 404 and stand-in, 400, methods, 503, cache tags and sharing, the routes' names, the menu in two languages with an unknown locale and an unknown code, the form block).
- Behaviour that changes. Thelia: nothing printed or answered differently (`PlacesWrittenTest`, `TwigFunctionsWrittenTest` unchanged and green; no route added). Symfony: the two routes, and the resolution shared by the listener (same answers).
- Files of the lot: 17 production files (10 new: `ReadApi/PagePayload`, `MenuPayload`, `Page/Head/PageHeadNormalizer`, `Settings/SiteStylesheets`, `Symfony/Address/AddressResolution`, `AddressAnswer`, `AddressAnswerKind`, `Symfony/ReadApi/PageApiController`, `MenuApiController`, `ApiResponse`; changed: `PageAddressListener`, `SiteStylesPlaceWriter`, `CmsPageRenderer`, `PageResponder`, `StandInPage`, `SymfonyRoutes`, `SymfonyServices`).
- Sabotage (`sabotage-5g1.py`, `--check` "not applying: 0 .keep left: 0": 77 Thelia, 139 demo, 26 unit). Journals: `sabotage-5g1-thelia.out` (50 red, 27 green), `sabotage-5g1-demo.out` (108 red, 30 green), `sabotage-5g1-unit.out` (26 red); the run was interrupted by a crash of the machine after the three first journals were complete (DONE); replays by name after cases were added: `sabotage-5g1-demo.second.out`, `sabotage-5g1-thelia.second.out` (disturbed: a test database left in a state where `PlacesWrittenTest` fails alone, red under every mutation, kept as such) and `sabotage-5g1-thelia.third.out` (clean, after `bin/test-prepare` and a whole integration suite). Spread checked before counting: no case red under every mutation (the most red case holds 15 of the 108 demo mutations). Greens, each read in the code: the 23 `head:` mutations are red on the unit side (the Thelia and demo contracts compare the head with its own normalization, which is not independent; the unit test holds every key); `responder: the home leaves whatever the language` is equivalent on Thelia (`rootServes()` is always true there), red on the demo; `page api: the locale of the page not named` and `the request locale not set` are redundant alone (the visitor reads `_cms_locale`, else the request locale), red together (`neither ...`); `menu api: no locale in the language of the visitor` is equivalent in the demo (the visitor language is the default one with no domain per language; not proved by a case). Replayed and killed: documents in the language of the visitor and document title (contract, both hosts), html not drawn and renderer blocks not drawn (`testTheLiveBlocksOfTheDocumentAreDrawn`), a `Location` header, the route name, a post on the menu route.
- Suites (journals of `var/measure/`): unit 3549 (`unit-5g1-final.out`), integration 3281 (7 skipped, 1 incomplete; `integration-5g1-2.out`, after `bin/test-prepare`), demo 1532 (`demo-5g1-final.out`); `composer stan`, `composer cs`, `lint:container` clean (`stan-5g1-final.out`, `cs-5g1-final.out`, `lint-5g1-final.out`).

### Form submission on Symfony (lot 5G2, 2026-11-27)

- One rule, in the core. `Form/Front/FormSubmission::submit(request, code, input)` holds what `CmsFormSubmitController::__invoke()` held, with no HTTP answer, and returns a `SubmissionOutcome` (`SubmissionOutcomeKind`: Unknown, Closed, Dropped, Rejected, Refused, Throttled, Sent). Order of the checks, unchanged: the form (unknown), its closing, the trap and the stamp (Dropped, silent, logged), the validation (Rejected, with what was typed), `SubmissionCheckEvent` (Refused, with what was typed), the rate limit per form and sender (Throttled, minutes to wait), the stamp spent once (a replay is Dropped), the keeping (Sent, with the lead flag: the form reports one and the agreement was given). The messages are translated in the language of the visitor, passed to the translator (the translator of a Symfony application holds the language of its request, `en` by default, not the visitor's).
- The HTML controller. `Form/Front/CmsFormSubmitController` moved to `src/Form/Front/` (it keeps its `#[Route]`, name `cms.form.submit`, path, requirement and method: Thelia reads it from the module folder as before; `SymfonyRoutes` imports it, `SymfonyServices` makes it a service). It maps an outcome to the flash and the redirect exactly as before (Closed and Throttled: the reason; Refused: the reason and what was typed; Rejected: the errors; Dropped: sent; Sent: sent with the lead flag; Unknown: 404). The form block of a page now draws on Symfony: `FormPartial` and `PageListPartial` asked for an admin route to give the editor the source of a reference prop, which a host with no admin screens (a Symfony application before step 6) does not have, so the block was dropped by `PartialRenderer`; `Partial/EditorSource::of()` gives an empty source when the route is missing (only the editor reads it). 5G1's case `testAPageHoldingAFormIsGivenWithoutThatBlock` became `testAPageHoldingAFormIsGivenWithTheFormDrawn` (the form, its action, its stamp and its title are in the document); the same fix draws the page-list block on Symfony.
- Two ports, the store and the mails in the core. `SubmissionStore` and `SubmissionMailer` moved to `src/Form/` (the composition of the mails, subjects, bodies, reply-to, the receipt and its ceiling, is the core's). `Form/Mail/MailDelivery::deliver(from, to, subject, html, text, replyTo)`: Thelia `Form/TheliaMailDelivery` on `MailerFactory::sendSimpleEmailMessage()` as before; Symfony `Symfony/Form/SymfonyMailDelivery` on `Symfony\Component\Mailer\MailerInterface`, injected only when the application has one (optional argument, `null` otherwise): without a mailer each mail is skipped and said once in the log (`no mailer`, with the subject), the message is kept and the visitor told as usual; a mailer that throws is caught by `SubmissionMailer`, logged, and loses no message. The link to the answers screen is built only when `admin.cms.forms.submissions` exists (`SubmissionMailer::answerUrl()` catches the missing route): none on Symfony before step 6. `Form/Mail/SubmissionAnnouncer::announce(FormSubmitted)`, told for a kept submission only: Thelia `Webhook/SubmissionWebhook` as before (it reads the model by the id); Symfony `Symfony/Form/EventSubmissionAnnouncer` dispatches `Form/FormSubmitted` (form code, submission id, locale), a listener that throws is logged and loses no message. A Symfony host that sends mail requires `symfony/mailer` (in the `suggest` of `composer.json`; the demonstration host requires it, transport `null://null`, and reads the mails by `mailer.message_logger_listener`).
- The JSON form, Symfony only. `cms.api.form` `POST /api/cms/forms/{code}` (`SymfonyRoutes`, no `#[Route]`, `Symfony/ReadApi/FormApiController`): a JSON object or a form-encoded body, the trap and stamp fields of the HTML form (the stamp is in the form a client reads in the HTML of the page payload of 5G1). Answers, with `Content-Type: application/json`, `X-Robots-Tag: noindex`, `Cache-Control: no-store` on every one:
  - sent, and dropped as automated (the same answer, a robot is told what a person is told): `201 {"status":"sent","lead":false}` (`lead` true only for a form that reports one with the agreement given);
  - rejected: `422 {"status":"rejected","errors":{"name":["This field is required."],"email":["This is not an email address."]},"entered":{"name":"","email":"not-an-address","message":"I would like a quote","contact_me":false}}`;
  - refused by a check: `422 {"status":"refused","message":"Try again in a moment.","entered":{…}}` (`entered` is `{}` for a form with no field);
  - closed: `410 {"status":"closed","message":"Ce formulaire est fermé et n’accepte plus de messages."}`;
  - throttled: `429 {"status":"throttled","message":"Trop de messages ont été envoyés depuis ici. Réessayez dans 60 minutes."}` with `Retry-After: 3600`;
  - unknown form: `404 {"status":404}`; a body that is not a JSON object (a list, a scalar, a text that is not JSON, `null`, nothing): `400 {"status":400}`.
  The answers above are the real ones of the demonstration site (`json-5g2-samples.txt`, shortened). `Cache-Control` reads `no-store, private` there (Symfony adds `private`); the answer is never filed under a cache tag. No CORS, no authentication, no rate limit of its own beyond the sender cap of the rule: a host adds its own.
- Texts. The messages are in the `theliacms` domain (the sentences of Thelia's catalogue); the demonstration host ships them in `demo/translations/theliacms.fr_FR.php` (the closed form, the limit, the two mails, the copy, yes and no).
- Contracts. `Tests/Contract/Form/FormSubmissionContract` (17 cases, each hook read from the host: the rows of the forms, the service, what was kept, mailed and told), played by `Tests/Integration/Form/FormSubmissionContractTest` (Propel ports, the mail read from `mailer.message_logger_listener`, the webhook by a mock HTTP client) and `demo/tests/Form/FormSubmissionContractTest` (DBAL ports, `symfony/mailer` with its null transport read by the message logger, the event): each outcome and the order of the checks (the check of another module asked only for a message worth keeping; the stamp not spent by a message sent back or refused; the rate limit counts only what would be kept), a kept submission stored with its sender hashed (and not when the form keeps none), told (webhook, event) with its id and language, the two mails (recipients, reply-to, subject, link to the answers only where the host has the screen, no copy without an email field), the copy only when asked, with the text of the form in each language and none of the answers, its ceiling of three a day per address whoever sends, the answers escaped in the HTML mail, the agreement read yes or no, two forms and two languages. Thelia: `Tests/Integration/Form/FormSubmitControllerTest` (4 cases: the redirect back with its anchor and never off the host, the lead flash, the 404, the route of the attribute and no `cms.api.form`); `FormSubmissionTest` and `SubmissionWebhooksTest` only changed a `use`. Symfony adapter, unit: `Tests/Unit/Symfony/Form/SymfonyMailDeliveryTest`, `EventSubmissionAnnouncerTest`, `Tests/Unit/Partial/EditorSourceTest`. Demo, the whole HTTP cycle: `demo/tests/Front/FormSubmitTest` (18 cases: the form a page draws, its stamp read from the page and honoured after the three seconds, the redirect and the flash for sent, rejected with what was typed, closed, throttled, refused, a robot, a lead; an unknown form and an address of another host; each JSON answer with its status and headers; form-encoded body; the 400s; the names of the two routes), `demo/tests/Form/WithoutMailerTest` (4 cases: the delivery wired with no mailer, a message kept with each mail skipped and said in the log, a mailer that fails, a robot logged).
- Behaviour that changes. Thelia: nothing printed, flashed, redirected or mailed changes, no route added (`FormSubmissionTest` and `SubmissionWebhooksTest` green, only their `use` changed; `FormSubmitControllerTest`). Symfony: the form block of a page is drawn, the form post `cms.form.submit` and the JSON form `cms.api.form` exist, the page-list block is drawn too, a kept submission is an event, the mails go by the mailer of the application or are skipped.
- Files of the lot: 20 production files (11 new: `Form/FormSubmitted`, `Form/Mail/MailDelivery`, `Form/Mail/SubmissionAnnouncer`, `Form/Front/FormSubmission`, `SubmissionOutcome`, `SubmissionOutcomeKind`, `Partial/EditorSource`, `Symfony/Form/SymfonyMailDelivery`, `Symfony/Form/EventSubmissionAnnouncer`, `Symfony/ReadApi/FormApiController`, `Form/TheliaMailDelivery`; 3 moved with a change: `Form/Front/CmsFormSubmitController`, `Form/SubmissionStore`, `Form/SubmissionMailer`, from the root to `src/`; 6 changed: `Webhook/SubmissionWebhook`, `TheliaCMS`, `SymfonyRoutes`, `SymfonyServices`, `Partial/Definition/FormPartial`, `PageListPartial`), `composer.json` (`suggest`), and for the demonstration host `demo/composer.json` (`symfony/mailer`, `composer update -d demo symfony/mailer` only: it added `symfony/mailer` and `egulias/email-validator`), `demo/src/Kernel.php` (the transport), `demo/translations`. Left in place by the moves: the folder `Form/Front/` of the root is empty.
- Sabotage (`sabotage-5g2.py`, `--check` "not applying: 0 .keep left: 0": 107 Thelia, 166 demo, 17 unit). Journals: Thelia `sabotage-5g2-thelia.out` (88 red, 19 green) and `.second.out` (the 6 `html:` mutations replayed after `FormSubmitControllerTest` was added: 6 red); demo `sabotage-5g2-demo.out` (134 red, 31 green; the run `sabotage-5g2-demo.broken-first.out` is INVALID and kept as such: a rename loop of the script ended with a failing `mv` and `ddev exec` stopped, every run after the first came back empty, "no case parsed") and `.second.out` (16 of the greens replayed after cases were added: 16 red); unit `sabotage-5g2-unit.out` (14 red, 1 green: the reply-to guard of `SymfonyMailDelivery`, equivalent, `replyTo()` with no address sets none, the guard was removed), `.second.out` (14 red) and `.third.out` (17 red, after `EditorSourceTest`). Spread checked before counting: no case red under every mutation (the most red case holds 29 of the 166 demo mutations, 27 of the 107 Thelia ones). Greens that remain, each read in the code: the explicit aliases of the two ports (4 mutations, Thelia and Symfony: `FileLoader` aliases an interface that one class implements, `vendor/symfony/dependency-injection/Loader/FileLoader.php:213,253-254`); `symfony wiring: the form controller not a service` (the `#[Route]` attribute autoconfigures `controller.service_arguments`, `FrameworkExtension.php:833-834`); `rule: the stamp spent by another form` (a stamp is signed with its form code, `Form/AntiSpam.php:129-135`, a stamp of one form is never plausible for another); `rule: the messages not in the language of the visitor` on Thelia (its translator already holds the language of the visitor: the French case of the contract passes without the explicit locale; red on the demo) and the three `store: told …` mutations on Thelia (`Webhook/SubmissionWebhook.php:36` reads the submission by its id only: red on the demo); the seven mail-link mutations on the demo (no admin route there: red on Thelia); `symfony mail: the names lost` and the two `symfony announcer:` mutations on the demo (red on the unit side), `editor source:` on both (red on the unit side).
- Suites (journals of `var/measure/`): unit 3557 (`unit-5g2-final.out`), integration 3302 (7 skipped, 1 incomplete; 19056 assertions on a database fresh from `bin/test-prepare`; `integration-5g2-final.out`), demo 1571 (`demo-5g2-final.out`); `composer stan`, `composer cs`, `lint:container` clean (`stan-5g2-final.second.out`, `cs-5g2-final.second.out`, `lint-5g2-final.out`). Each new test run alone on a fresh database: Thelia `integration-5g2-contract-alone.third.out` (17), `integration-5g2-controller-alone.out` (4); demo `demo-5g2-FormSubmitTest-alone.third.out` (18), `demo-5g2-WithoutMailerTest-alone.third.out` (4), `demo-5g2-FormSubmissionContractTest-alone.third.out` (17), `demo-5g2-ReadApiTest-alone.out` (15); unit `unit-5g2-new-alone.second.out` (8).

### Closing of step 5 (lot 5H, 2026-11-27)

- Thelia, a page outside Flexy. The active front theme is read by `TheliaFrontTheme` from the template helper (`getActiveFrontTemplate()`), which reads the variable `ACTIVE_FRONT_TEMPLATE` of the host first (it wins over the `config` row) and then the folder `templates/frontOffice/<name>`. `Tests/Integration/Front/PageOutsideFlexyTest` (5 cases, through `handle()` of the whole cycle, on the Propel ports) writes a bare Twig theme there with the support trait `WritesFrontThemes` (a `base.html.twig` that fires the six places `layout.*` and the blocks the module template fills, an `index` for the parser probe, no parent), activates it by the variable, and removes both after the test. It proves: a page holding `cms:richtext`, `cms:heading`, `cms:image`, `cms:columns` (two), `cms:highlights`, `Partial:cms-page-list` and `Partial:cms-form` draws each of them with the fallback template of the module (body class, article, no live block left as a placeholder), its title the only `h1` (hidden when the page opens on its sections); the three stylesheets are linked in order and each answers 200 `text/css` through the kernel (`blocks.css`, `site-components.css` once a component has styles, `site-styles.css` once a typography is set); the theme path is the bare folder alone (no parent, so no file of Flexy is on it), the theme ships no `cmspage` (the module fallback draws the page), and none of five Flexy markers (`SkipLink`, `container-l`, `no-js`, `fonts.googleapis.com`, `main-content`) nor a `<twig:` tag is in the page. Cleanup: a case calls `forgetWrittenThemes()` and reads the folder gone, the shop back on its theme and the variable as it was; `tearDownAfterClass()` fails the class if a `cmsbare*` folder is left in `templates/frontOffice/`; after the full integration run the folder holds `flexy` alone (`ls templates/frontOffice`). Left unproved on Thelia: a page drawn by the Flexy template of the module is not compared byte for byte with the fallback (not the question of the assumption).
- Demonstration host, served. `demo/public/index.php`, the usual front controller of the kernel (environment from `APP_ENV`, `prod` by default; debug unless `prod` or `APP_DEBUG=0`); it also fixes `php demo/bin/console list`, which failed on "Root image path not resolvable …/demo/public" (the web root of the image filters; shown red again with the folder moved away, `demo-5h-FrontControllerTest-public-missing.out`). `demo/src/Kernel.php` reads the address of the site from `DEMO_SITE_URL` (default `https://demo.example`, part of the cache variant), so that links, canonical and hreflang lead back to the server. Serve: `php -S 0.0.0.0:8099 -t demo/public demo/public/index.php` with `DATABASE_URL`, `APP_ENV=dev`: the front controller must be given as the router script, since the built-in server answers a missing file with an extension (`.css`, `.png`) by a 404 of its own (seen first: the three stylesheets and every image answered 404; the page itself 200). `demo/tests/Front/FrontControllerTest` (4 cases) starts that server on a free port against the database of the tests: a stored page served, its address of the site, its stylesheet 200 `text/css`; the 404 of the kernel in debug and, with `APP_DEBUG=0`, a plain one; the console listing its commands.
- Browser, at 1440 px (`var/measure/browser-5h/check.mjs`, Playwright 1.49.0 in `mcr.microsoft.com/playwright:v1.49.0-jammy` on the network `ddev_default`, against `http://ddev-OpenStudioCMS-web:8099`; seed `var/measure/seed-5h-browser.php` builds the database `cms_demo_browser`, left in place: two languages, a home, an About page, a page holding every section with three images of the media library, a form, a footer menu, a 404 page; typography and a component with styles so that the three sheets are linked; `report-5h.json`, 39 checks, 39 pass). Screenshots in `var/measure/browser-5h/`: `01-sections-fr-full-page` (every section visible), `02-columns-side-by-side` (computed style `display: grid`, two columns of 584 px at the same top, 120 and 736 px from the left), `03-heading-styled-by-site-styles` (h1 at 40 px = 2.5rem), `04-language-switched-to-english` and `05-language-back-to-french` (switcher, `html lang` en then fr, one `h1` each), `06-footer-menu` (three entries, labels in English on the English page, the click leads to the page), `07-form-rejected` (the error summary and the field error shown, what was typed kept), `08-form-sent` (the flash), `09-not-found-stand-in-404` (404, `X-Robots-Tag: noindex`, the stand-in), `10-api-cms-page-json`. The three sheets: linked in order, each 200 `text/css; charset=utf-8`, applied (grid on the columns from `blocks.css`, the rule of the component in `site-components.css`, the 40 px heading from `site-styles.css`). Every image loaded (naturalWidth above 0). `GET /api/cms/page?path=/sections`: 200 JSON, the same seven sections in the same order, the same text as the article drawn (331 characters both), the same three sheets, `head.languageCode` `fr`. Console: one entry, the browser's report of the deliberate 404 of check 5. Responses of 400 or more: that 404 only; no failed request. Seen and not a bug of the lot: the texts of the bundle that the demonstration catalogue does not carry (the form hint, the button, the sent and rejected messages) are in English on a French page (see "Left open", translations).
- Served demo and the suite share a folder. The server wrote its media variants under `/tmp/openstudio-cms-demo/media` (`variants/`), the directory the demo tests empty with `unlink()`: the demo suite then had 69 errors (`demo-5h-final.first-media-polluted.out`, `Warning: unlink(…/media/variants): Is a directory`). The folder was renamed to `media.5h-browser` (kept, never deleted) and the suite replayed green (`demo-5h-final.second.out`). Left open: a served demo should have its own media directory.
- Head contract on both hosts, row by row. Tags of a page: the thirteen rows are cases of `PageHeadContract`, played on Thelia (`Tests/Integration/Page/Head/PageHeadsTest`, Propel ports; printed by Flexy and SEOne, `PageHeadHandOverTest`) and on the demonstration host (`demo/tests/Page/Head/PageHeadsTest`, DBAL ports; printed by `page-head.html.twig`, `PageHeadPrintingTest`, and seen in a browser here: title, description, canonical, three alternates with x-default, `og:*`, `twitter:*`, one JSON-LD with the breadcrumb on `/sections`). Held in the same way on both: title, description, robots, canonical default and home, canonical typed, stand-in, hreflang and x-default, share title and description, social image, twitter card, structured data, breadcrumb, `html lang` and the `h1` (here also on a theme that is not Flexy). Differences kept: on Thelia the head is handed to Flexy and SEOne (a Flexy page without SEOne has no canonical, hreflang or structured data, "Without SEOne"); on Symfony the default theme prints it all. Sitemap: the four rows hold on Thelia (`Sitemap/*`) and on Symfony (`SitemapTest`), except the cache row, which is not played on Symfony (below). Status codes and cache: the twelve rows of `PageServingContract` hold on both hosts through the whole cycle; the half of the cache row that shares (`public`, `s-maxage`) is not played through the Thelia kernel (Thelia opens a session on every front request: `PageCacheHeadersTest` holds it on the listener), played in full on Symfony. Browser, Symfony: 404 stand-in with `noindex`, the 301 and the trailing slash are held by the contract, not replayed by hand.
- Left open at the end of step 5, each with the lot that found it and the step that takes it:

| Item | Found by | Taken at |
|---|---|---|
| The sitemap cache is not emptied on a page change on Symfony (`PageInvalidator` is Thelia): the TTL and the next scheduled change hold until then | 5E | Step 6 (screens that change a page) |
| The translations of the bundle are not loaded on a Symfony host: the host ships the texts it needs (`demo/translations/theliacms.fr_FR.php` covers a few); the form hint, the button and the messages show in English on a French page (browser, 5H) | 5F2, 5G2, 5H | Step 8 (final domain name and catalogue of the bundle) |
| A page holding a form is answered `private, no-store` on Symfony (browser, `Cache-Control: no-store, private`): the form block has no cache lifetime, the stamp is per visit | 5G2, 5H | Step 8, written in the host guide |
| The closed-site 503 of the page API is the HTML page of the maintenance listener, not JSON | 5G1 | Not planned: to decide with the maintenance screen (step 6) |
| The language of a menu read by the API with no `locale` is the visitor language; with no domain per language it is the default one, so the case is unproved (equivalent mutation) | 5G1 | Step 8 (a demonstration site with a domain per language) |
| The route condition of the search page needs `symfony/expression-language`, which a Symfony host has no reason to install: cleared on Symfony | 5F2 | Step 8 (requirements of the bundle) |
| Two kernel variants of the demonstration host in one process leave a container of the other in the process (`DefaultLayoutPlacesTest` broke after a variant of `SearchPageTest`) | 5F2 | Step 6 (a kernel per variant in the tests) |
| A process that draws with no request nor command (a Messenger worker) does not fill the media bridge `SiteMediaLibrary` | 5C | Step 8 (the bundle class) |
| `absolute_url()` and `ux_icon()` of a theme page template are not offered nor played by the default theme | 5F2 | Step 6 |
| Signed previews, the item preview, the content preview and the edit button have no screen on Symfony; the 404 status of the stand-in is held on Thelia only (Symfony forces the exception status) | 5E, 5F1 | Step 6 |
| `symfony/mailer` is a `suggest`: a Symfony host without it skips the mails and logs it; `framework.disallow_search_engine_index: false` is a host duty in debug | 5E, 5G2 | Step 8 (host guide) |
| The footer menu draws a nested entry as a link of its own then a second list (kept, held by a case) | 5F1 | Not planned |
| A served demonstration host shares `/tmp/openstudio-cms-demo/media` with its suite and breaks `DbalMediaLibraryTest` (above) | 5H | Step 6 (demo: a media directory per environment) |
| The Thelia side was proved through the kernel only, not in a browser (the developer decided that the dev database stays empty) | 5H | Not planned |
| A list of pages (`Partial:cms-page-list`) shows the configured 404 page and the home page like any other page, on both hosts (no list reads `notFoundPageId()`; seen in the browser check, screenshot `01-sections-fr-full-page.png`) | 5H, orchestrator review | To decide: leave out the 404 page from the lists, a correction on TheliaCMS first |
| The demonstration suite counts 18 more assertions when `/tmp/openstudio-cms-demo/media` holds files of an earlier run (20609 against 20591 on a fresh folder, `demo-5h-review3-freshmedia.out`): a case reads every file of the folder | 5H, orchestrator review | Step 6, with the media directory per run above |

- Boundary after step 5 (`boundary-5h-after5.out`, `php var/measure/boundary-5c.php after5`, files read in `5-after5-*.txt`) against its start (`5-base-*.txt`, 2026-11-26, `bf7522c4`): 508 files of the adapter then 346 now; naming a host 248 then 231; reaching one through another file 255 then 110; free 5 then 5 (the same five: `I18n/` and `Menu/Admin/MenuItemData`, `MenuItemRow`). The files left the adapter for the core in the lots 5A to 5G2; the 346 left name Thelia (screens and Propel adapters, steps 6 to 8).
- Sabotage (`sabotage-5h.py`, `--check` "not applying: 0 .keep left: 0": 34 Thelia, 13 demo). Thelia `sabotage-5h-thelia.out` (33 mutations, 30 red, 3 green), `.second.out` and `.third.out` (the greens replayed after a case for the hidden heading and a check of the variable were added): 32 of 34 red, each of the five cases red by at least one; the spread of the first run (33 mutations): no case red under every mutation (the case of the sections is red under 15, the stylesheets under 14, the path under 5, the cleanup under 2). Red: each section removed from the drawing (rich text, heading, image, columns, highlights, page list, form, the live blocks left as placeholders), the two headings of the template as a level two and a second level one heading, the body class, the content, the title block, the article class, each sheet not linked or linked in the wrong order, the place writer and the Thelia hook silent, each sheet as plain text or 404, Flexy probed, Flexy on the path, the heading looks of Flexy, the theme switch undone (Flexy stays active: three cases red), the folder not removed and the switch not put back (the cleanup case). Equivalent, read: "the switch not unset" (the variable is set in the environment of this host, so the `unset` branch of the support trait is never taken), "the theme written without its descriptor" (the bare theme resolves without `template.xml`: it has no parent to name). Template mutations ran on a renamed `var/cache/test` each. Demo `sabotage-5h-demo.out` (13 mutations, 9 red: response not sent, request not read, kernel not asked, autoloader path, environment ignored, debug ignored and inverted, address of the site not read and not in the cache variant); green and unplayed, each read in `demo/public/index.php`: the default environment `prod` (the tests give `APP_ENV`), debug allowed in `prod` (same), `terminate()` (nothing observable), the address of the site read without its default (every case that reads it sets it). The console case is red only by the folder moved away (`demo-5h-FrontControllerTest-public-missing.out`).
- Suites (journals of `var/measure/`): unit 3557 (`unit-5h-final.out`, no change), integration 3307 (+5; 7 skipped, 1 incomplete; 19119 assertions after `bin/test-prepare`; `integration-5h-final.out`), demo 1575 (+4; `demo-5h-final.second.out`); `composer stan`, `composer cs`, `lint:container` clean (`stan-5h-final.out`, `cs-5h-final.out`, `lint-5h-final.out`). Each new test run alone on a fresh database: Thelia `integration-5h-PageOutsideFlexyTest-alone.second.out` (5 tests, after `bin/test-prepare`; the first version `…-alone.out` had 4), demo `demo-5h-FrontControllerTest-alone.out` (the suite bootstrap recreates the database).

## Contract of the head of a page (step 5)

What the SEO of a page is today, read on TheliaCMS `main` at `d6c936f`, with the Flexy theme (`7f17e43`) and
SEOne as they sit in the local clones. The module holds the values and the rules. Most tags are printed by
the theme or by SEOne, so a port that has neither must print them itself. Tests marked SEOne skip without it.

### Tags of a page

| Behaviour | Written today by | Test today |
|---|---|---|
| Title: meta title, else page title, else store name. Module fills block `title`; Flexy hands it to the SEOne hook, which prints `<title>` | module, theme block, SEOne | none |
| Meta description: meta description, else store description. No fallback to summary or description. The module block alone gives empty | module, theme block, SEOne | none |
| Robots: `meta robots` only if noindex or nofollow is set ("noindex or index, nofollow or follow"). `X-Robots-Tag` only if noindex (adds nofollow); nofollow alone sends no header | module (template block, header), theme | none |
| Canonical default: language site URL plus request path, trailing slash cut, query dropped; home is the root. No pagination on CMS pages | SEOne | `Seo/PageSocialMetaTest` (path only) |
| Canonical typed in the page (per language) replaces the default; `og:url` follows; an invalid value is ignored | module listener, SEOne tag | `Seo/PageSocialMetaTest` |
| Stand-in page (the 404 page): canonical is the address of the page served, before any typed canonical | module listener, SEOne tag | `Seo/StandInPageCanonicalTest` |
| Hreflang: one tag per visible active language where the page is reachable; absolute address from the language switcher service; other languages dropped; `x-default` is the default language | module (addresses), SEOne (tags) | none |
| Open Graph and Twitter title and description: social field, else the title and description above | module (Flexy blocks only), SEOne | `Seo/PageSocialMetaTest` (values only) |
| Social image, absolute: social image, else page image, else theme logo; same address in `twitter:image`. Only the Flexy template of the module fills it | module (Flexy), theme | `Seo/PageSocialMetaTest` |
| Twitter card: `summary` or `summary_large_image`, anything else is null; null gives large image. `og:type` is `article` on Flexy; site name and `og:locale` come from the theme | module, theme | `Seo/PageSocialMetaTest` (card only) |
| Structured data: `WebPage` with url, name (page title), description (meta description, raw) | SEOne, from module element | `Seo/CmsPageMicroDataTest` |
| Breadcrumb: ancestors then page; unreachable ancestor and home left out; home has none; JSON-LD `BreadcrumbList` | module (trail), SEOne (JSON-LD), theme (visible) | `Seo/CmsPageBreadcrumbTest` |
| Language tag `html lang` and the level 1 heading: lang from the theme; h1 is the page title, hidden if no title band | theme (lang), module (h1) | none |

Held now (lot 5D): every row the head object carries is a case of `Tests/Contract/Page/PageHeadContract.php`, played by `Tests/Unit/Page/Head/PageHeadsTest` (doubles), `Tests/Integration/Page/Head/PageHeadsTest` (Thelia ports) and `demo/tests/Page/Head/PageHeadsTest` (DBAL ports); the printing of the Symfony host by `demo/tests/Page/Head/PageHeadPrintingTest` and `Tests/Unit/Page/Head/PageHeadPartialTest`; the hand-over on Thelia by `Tests/Integration/Seo/PageHeadHandOverTest` and the five `Seo/*` tests, unchanged.

| Row | Contract case |
|---|---|
| Title | `testTheTitleIsTheMetaTitleElseThePageTitleElseTheNameOfTheSite` |
| Meta description | `testTheDescriptionIsTheMetaDescriptionElseTheOneOfTheSiteNeverTheSummary` |
| Robots (meta and header) | `testTheRobotsMetaAndTheRobotsHeaderOfTheFourCombinations` |
| Canonical default, home on the root | `testTheCanonicalIsTheAddressOfThePageInItsLanguage`, `testTheHomePageIsOnTheRootOfTheSite`, `testTheHomePageIsOnTheRootEvenWithoutAnAddressOfItsOwn`, `testALanguageWithADomainOfItsOwnIsReachedOnIt` |
| Canonical typed (address, path, invalid) | `testACanonicalTypedInThePageWinsWhenItIsAnAddressOrAPath`, `testACanonicalThatIsNeitherAnAddressNorAPathIsIgnored` |
| Stand-in | `testAStandInNamesItsOwnAddressBeforeAnythingTyped`, `testAStandInWithNoAddressInItsLanguageKeepsWhatWasTypedElseNothing` |
| Hreflang and x-default | `testTheAlternatesLeaveOutALanguageNotPublishedNoindexOrNotVisibleAndKeepTheOrderOfTheSite`, `testXDefaultIsTheAddressOfTheDefaultLanguageWhenThePageIsAdvertisedInIt` |
| Open Graph and Twitter title and description | `testTheShareTitleAndDescriptionFallBackOnTheTitleAndTheDescription` |
| Social image | `testTheShareImageIsTheSocialImageElseTheImageOfThePageElseNoneAndIsAbsolute` |
| Twitter card, `og:type`, site name | `testTheCardIsTheSmallOneOnlyWhenAskedAndTheTypeIsArticle` |
| Structured data | `testTheStructuredDataIsTheWebPageWithTheDescriptionAsTyped`, `testTheStructuredDataNamesThePageNotItsMetaTitleAndIsAtItsOwnAddressInItsLanguage` |
| Breadcrumb | `testTheBreadcrumbListsTheAncestorsThenThePage`, `testAnAncestorNobodyCanOpenIsLeftOutOfTheTrail`, `testTheHomePageHasNoTrailAndIsNotInTheTrailOfItsChildren`, `testACycleOfParentsStopsTheTrail`, `testACycleThePageIsNotPartOfStopsTheTrail` |
| `html lang` | `testTheLanguageCodeAndThePageAreThoseOfTheHead` (the h1 stays the theme's and the template's) |

### Sitemap

| Behaviour | Test today |
|---|---|
| No file and no `robots.txt` line: the theme serves `/sitemap.xml` and calls hook `sitemap.urls` (context `content`); the module adds `<url>` entries | `Sitemap/SitemapThemeHookTest` (hook stays out of catalogue sections) |
| Entered: visible, not binned, not a model, inside its publish window, published HTML in an active language, not noindex in that language | `Sitemap/SitemapThemeHookTest`, `Sitemap/SitemapCostTest`, `Page/ModelPageOfflineTest` |
| Entry: address (home is the root), `lastmod` is the publication date of that language, `xhtml:link` to every listed language, itself included, written `fr-FR`; no changefreq, no priority | `Sitemap/SitemapEntryTest`, `Sitemap/SitemapThemeHookTest` |
| Cache: XML per language and host, 3600 s (`cache_ttl`), emptied on any page change, expires at the next scheduled online or offline date | `Sitemap/SitemapCostTest`, `Sitemap/SitemapBoundaryTest` |

Held now (lot 5E), by host. The entries are written by `src/Sitemap/SitemapUrls.php`; Thelia calls it from the hook, Symfony from `SitemapController`.

| Row | Thelia | Symfony (demonstration host) |
|---|---|---|
| The theme serves `/sitemap.xml` and calls the hook; the module adds entries | `Sitemap/SitemapThemeHookTest` (the hook, its context, the catalogue sections), `Front/PageListenersTest::testTheHookAnswersTheSitemapHookOnly` | `demo/tests/Front/SitemapTest::testTheSitemapListsEveryAdvertisedLanguageOfEveryPageAsXml` (route `openstudio_cms_sitemap`, GET and HEAD, no attribute; wrapper, namespaces and content type of Flexy's `sitemap-urlset.html.twig` written by the controller) |
| Entered pages and languages | `Sitemap/SitemapThemeHookTest`, `Sitemap/SitemapOneLanguageRuleTest`, `Page/ModelPageOfflineTest` | same case: two pages, two languages, a noindex language and an unpublished page left out |
| Entry: address, `lastmod`, `xhtml:link` alternates written `fr-FR` | `Sitemap/SitemapEntryTest`, `Sitemap/SitemapThemeHookTest` | same case (alternates), `SitemapTest::testALanguageWithNoAddressIsLeftOutAndTheRestStays` |
| Cache: per language and host, TTL, scheduled change | `Sitemap/SitemapCostTest`, `Sitemap/SitemapBoundaryTest` | not played: emptied on a page change by `PageInvalidator`, which is Thelia and comes with the screens (step 6); on Symfony the TTL and the next scheduled change hold until then |

### Status codes and cache

| Behaviour | Test today |
|---|---|
| A page not live (draft, unpublished, hidden, binned, model, outside window, no HTML in that language) is 404, never another language. No 410 exists | none |
| The configured 404 page is served with 404 and `X-Robots-Tag: noindex`; admin and API paths keep the core answer | `Vitrine/NotFoundPageTest` |
| 301: home slug to `/` (query dropped); trailing slash to none (GET and HEAD, query kept, one hop); old address after a rename or move (core) | `Vitrine/TrailingSlashRedirectTest`, `Page/PageAddressTest`; home: none |
| Maintenance: 503, `Retry-After`, `no-store`, `meta robots noindex`, before routing; admin, allow list, signed-in admin pass. No `X-Robots-Tag` | none |
| Signed preview link: `X-Robots-Tag: noindex, nofollow`, `no-store`; search page (showcase only) is `noindex, follow` in header and meta | `Generation/SectionEditScreenTest` (preview); search: none |
| `Cache-Tag` and `Surrogate-Key` always. `public` and `s-maxage` only if `http_cache_ttl` above 0 (max 1 day, cut at the next scheduled change), plain GET, 200, no session, no cookie; else `private, no-store`. With the core shared cache on, the core writes headers | `Http/PageCacheHeadersTest`, `Http/CoreSharedCacheTest`, `Unit/Http/PageCachePolicyTest` |

Held now (lot 5E), by host: `Tests/Contract/Front/PageServingContract.php`, played through the whole HTTP cycle by `Tests/Integration/Front/PageServingTest` (Thelia kernel, Propel ports) and `demo/tests/Front/PageServingTest` (Symfony kernel, DBAL ports); two pages and two languages wherever a language or a set is read.

| Row | Contract case | Thelia | Symfony |
|---|---|---|---|
| Page on its address in its language | `testAPageIsServedOnItsAddressInItsLanguage` | played | played |
| Page not live (draft, not published in that language): 404, never another language | `testAPageNotLiveInALanguageIsNotFoundNeverServedInAnotherOne` | played | played |
| Configured 404 page: 404, `X-Robots-Tag: noindex`, its body; none, not published in the language, admin path: no stand-in | `testTheConfiguredNotFoundPageAnswersWithTheNotFoundStatusAndNoindex`, `testThereIsNoStandInWhenNoneIsConfiguredWhenItIsNotPublishedInTheLanguageOrOnAReservedPath` | played | played |
| 301 home slug to the root, query dropped | `testTheHomePageLeavesItsOwnAddressForTheRootAndTheQueryIsDropped` | played | played |
| Home on the root, in the language of the visitor | `testTheHomePageIsOnTheRootInTheLanguageOfTheVisitor` | played (`?lang=en`) | played (the request is given `_locale`, as a router does) |
| 301 trailing slash: GET and HEAD, query kept, several slashes one hop, POST not redirected | `testATrailingSlashGoesToTheAddressWithoutOneForGetAndHeadWithTheQueryKeptInOneHop` (more on Thelia: `Vitrine/TrailingSlashRedirectTest`) | played | played, plus `Address/PageAddressListenerTest` (an address kept with its slash, a back office address, a page nobody can open) |
| 301 former address | `testAFormerAddressAnswersWithARedirectionToTheCurrentOne` | played | played |
| POST on a page address | `testAPostOnTheAddressOfAPageRendersThePageAsAGetDoes` | measured first: 200, the page | measured after: 200, the page |
| `X-Robots-Tag` of a noindex page (none for a nofollow alone) | `testTheRobotsHeaderOfANoindexPageAndNoneOtherwise` | played | played (in debug, which defaults `framework.disallow_search_engine_index` to true, Symfony adds `noindex` to every answer without a header: the demonstration host sets it false) |
| `Cache-Tag`, `Surrogate-Key`; `public`/`s-maxage` with a TTL above 0 and no session; `private, no-store` otherwise | `testAPageCarriesItsCacheTagsAndIsSharedOnlyWithATtlAndNoSession` | tags and `private, no-store` played; the `public` half is not played through the kernel: Thelia opens a session on every front request (`PageCachePolicy`), so the contract hook `sharesAVisitorWithNoSession()` is false; held by `Http/PageCacheHeadersTest` on the listener | played in full |
| Maintenance: 503, `Retry-After`, `no-store`, `meta robots noindex`, no `X-Robots-Tag`, admin path open | `testAClosedSiteAnswers503WithRetryAfterNoStoreAndNoindexExceptTheBackOffice` | played | played (was a 500: the report route is now imported) |
| Signed preview link; search page | not in 5E (step 6; 5F) | `Generation/SectionEditScreenTest` | not played |

Held now (lot 5G1), by the read API (Symfony host): the head object of the rows above is served as JSON by `PageHeadNormalizer` in the `head` key of `GET /api/cms/page` (`Tests/Unit/Page/Head/PageHeadNormalizerTest`, `Tests/Contract/ReadApi/PagePayloadContract`); status codes 404 (page not live, stand-in with its flag), 301 (as a body, never a header) and 503, `X-Robots-Tag: noindex` and the cache tags of a page by `demo/tests/Front/ReadApiTest`.

### Without SEOne

- Missing: canonical, hreflang, `og:url`, title and description of shares, `WebPage` and `BreadcrumbList`, and on Flexy the title and description tags themselves. Flexy `base.html.twig` calls an SEOne function on line 1.
- Still there: robots meta and header, `og:image`, `twitter:image`, `twitter:card`, `og:locale`, `html lang`, h1, sitemap, status codes, cache.
- The fallback `cmspage.html.twig` fills only title, description and robots blocks: no social tag on a theme that is not Flexy.

### To settle when the tests are written

- Hreflang keeps a noindex language, the sitemap drops it; the sitemap lists active languages marked not visible, hreflang does not. Pick one rule. Settled: one rule, TheliaCMS 2.42.4 and lot 5P (above).
- The default canonical needs one source for the site URL (SEOne reads it from the shop setting); the empty-description fallback exists only in SEOne. Settled (lot 5D): one source, `PublicPageUrls` for the path of a page and `SiteBase` for the address of the site (language domain, then the site URL of the host, then the request); the empty-description fallback is in the core (`PageHeads`: meta description, else the description of the site). Thelia keeps the default canonical of SEOne on an ordinary page (its base address may carry a subfolder).
- Generator proposes `meta_title` (60) and `meta_description` (155) and fills only empty ones; no publish check on SEO fields. Alt text and headings are checked: warn by default, block by setting.

## Contract of the theme port (steps 5 and 6)

What the contract tests of the theme port fix, read on TheliaCMS `main` at `d6c936f`. The core asks of a host theme: a base
layout with named blocks, hook positions the host fires, template files the theme may override, optional components
declared in `config/theliacms.yaml`, icons and breakpoints. Tests are under `Tests/Integration/` unless marked `Unit/`.

### Layout and page templates

| Behaviour | Test today |
|---|---|
| Five templates extend `base.html.twig` (`templates/front/cmspage.html.twig:13`, `cms-search.html.twig:9`, `cms-item-preview.html.twig:8`, `cms-page-content-preview.html.twig:8`, `templates/frontOffice/flexy/cmspage.html.twig:14`). A page fills `title`, `meta_desc`, `meta_description`, `robots`, `body_class`, `body` (`cmspage.html.twig:15-27`); Flexy adds `og_image`, `og_title`, `og_description`, `twitter_card`, `og_type` (`flexy/cmspage.html.twig:33-37`); both previews empty `header` and `footer` (`cms-page-content-preview.html.twig:16-18`). Flexy reads each with `block('x') is defined` (Flexy `base.html.twig:29-71`), so a missing block is skipped; only `og_image` needs one, it calls `parent()` (`flexy/cmspage.html.twig:33`) | Symfony (5F2): `demo/tests/Front/DefaultPageTest` (the fallback on `default-theme/base.html.twig`: `title`, `body_class`, `body` blocks) ; Thelia: `Page/Head/PageHeadRenderingTest` (head blocks of both templates); the other blocks, the search, preview and Flexy templates: none |
| A page of type `recipe` gets the first file found: theme `cmspage-recipe`, module `cmspage-recipe`, theme `cmspage`, module `cmspage` (`Page/PageTemplateResolver.php:50-68`). The theme parser is found with the `index` template; with no parser the module files are used (`ThemeTemplateRenderer.php:82-84`, `PageTemplateResolver.php:77-85`) | `Unit/Page/PageTemplateResolverTest`, `Page/PageTypeTest`; Symfony (5F2): no template in the theme of the application, the module one is served (`DefaultPageTest::testThePageHasNoTemplateInTheThemeOfTheApplication`) |
| Every page template draws the title as the only `h1` (hidden when the page opens on its sections, no band) and fires `cmspage.top`, `cmspage.content.before`, `cmspage.content.after`, `cmspage.bottom` with `page` (`cmspage.html.twig:28-73`) | Both hosts (5F2) for the `h1`: Thelia `Page/TitleBandTest`, `Twig/TwigFunctionsWrittenTest` (one `h1`, body class, fields, documents block, mark); Symfony `DefaultPageTest` (the only `h1`, the title band and its hidden form, the four `cmspage.*` places where the template fires them, through a writer of the application). The four places on Thelia: not played (no writer of the module writes them, Thelia's renderer is covered by `PlacesWrittenTest`) |
| Search, documents list, item preview, content preview, page-list and form each ask the theme for a file, then use a module file (`Search/Front/CmsSearchController.php:42-43`, `Twig/CmsExtension.php:288`, `Preview/ItemPreviewController.php:39-41`, `Page/CmsPageRenderer.php:29-31`, `Partial/Definition/PageListPartial.php:71`, `FormPartial.php:69`) | partly: `Twig/PageDocumentsBlockTest` (Thelia, documents list), Symfony (5F2): `DefaultPageTest` and `CmsFunctionsTest` (documents list), `SearchPageTest` (search, both paths, the module template); item preview, content preview, page-list and form on Symfony: not played (screens of step 6, partials) |
| The Flexy page template draws the band with the component `Layouts:Subheader:Item` and `breadcrumb`; the fallback draws its own `header` (`flexy/cmspage.html.twig:48-52`, `cmspage.html.twig:31-35`) | partly: `Page/PageTemplateTest` (Flexy layout only) |

### Places a theme offers

| Place | What the product writes there | Test today |
|---|---|---|
| `layout.head.top` | Consent layer, only when a consent platform is set; without the place it is not written (`src/Consent/ConsentPlaceWriter.php`) | Both hosts (5F1): `PlacesContract::testNoConsentLayerIsWrittenUntilAPlatformIsConfigured`; Thelia bytes: `PlacesWrittenTest`; the map: `Unit/Consent/ConsentMapTest` |
| `layout.head.bottom` | Scripts placed in the head (`src/Script/ScriptPlaceWriter.php`, `ScriptPlacement.php`), then links to `/cms/blocks.css`, then `/cms/site-components.css` if a component has styles, then `/cms/site-styles.css` if typography is set (`src/Settings/SiteStylesPlaceWriter.php`) | Both hosts (5F1): `PlacesContract::testTheThreeStylesheetsAreLinkedInOrderAndOnTheirConditions`, `testEachScriptIsWrittenAtItsPlacementAndOnlyThere`; Thelia bytes: `PlacesWrittenTest` |
| `layout.body.top` | Scripts placed right after the page opens (`ScriptPlacement.php:42`) | Both hosts (5F1): `PlacesContract::testEachScriptIsWrittenAtItsPlacementAndOnlyThere`; Thelia bytes: `PlacesWrittenTest` |
| `layout.body.bottom` | Edit button for an administrator who may update pages, page then `private, no-store` (`Front/EditButtonPlaceWriter.php`, Thelia only: the admin screens are step 6); `/cms/embed.js` (`src/Front/EmbedScriptPlaceWriter.php`); scripts placed at the end (`ScriptPlacement.php:43`) | Both hosts (5F1): `PlacesContract::testTheEmbedScriptIsLinkedAtTheEndOfTheBodyBeforeTheScriptsOfTheSite`; Thelia: `Front/EditButtonTest`, `Front/EditButtonItemTest`, `Unit/Front/EmbedScriptTest`, `PlacesWrittenTest`; the edit button has no case on Symfony (no admin screen to lead to) |
| `layout.header.bottom` | The published header zone in `div.cms-zone--header`, per language; nothing until published (`src/Zone/HeaderZonePlaceWriter.php`) | Both hosts (5F1): `PlacesContract::testTheHeaderZoneIsWrittenInTheLanguageOfTheVisitorOnceItIsPublished` (two languages, a draft, a language taken offline); Thelia: `Zone/HeaderZoneTest`, `Unit/Zone/HeaderZoneThemeHookTest` |
| `layout.footer.top` | `nav.cms-menu--footer` when `footer_menu_hook` is on and the menu has entries (`src/Menu/FooterMenuPlaceWriter.php`); a nested entry is a link of its own followed by a second `ul` (the comment of the class says flat, the code has always nested the list; kept) | Both hosts (5F1): `PlacesContract::testTheFooterMenuIsWrittenOnlyWhenOnAndWithEntriesWithANestedEntryAsALinkOfItsOwn` (two languages); Thelia: `Menu/FooterMenuThemeHookTest`, `Unit/Menu/FooterMenuThemeHookTest` |
| `sitemap.urls` (`context`, `lang`) | `url` entries of online, indexable, visible pages with publication date and alternates, for context empty or `content` (`Sitemap/SitemapThemeHook.php:55-65`); without it pages are not in the sitemap | Thelia: `Sitemap/SitemapThemeHookTest`; Symfony serves `/sitemap.xml` itself (5E, `demo/tests/Front/SitemapTest`), no theme place; unchanged in 5F1 |
| `product.content` (`product`) | Published document of the product in `div.cms-item-hook`, if `item_content_hook` is on, on by default (`Catalogue/ItemContentPlaceWriter.php`, Thelia only: the catalogue stays Thelia) | Thelia: `Catalogue/ItemContentThemeHookTest`, `PlacesWrittenTest`; not played on Symfony (no shop) |
| `category.bottom` (`category`) | The same for a category (`ItemContentPlaceWriter.php`) | Thelia: same cases; not played on Symfony (no shop) |

### Components

| Behaviour | Test today |
|---|---|
| A theme lists `Group:Name:Base` under `sections.components`, and may add `hidden`, `examples`, `richtext_class`, `controllers`, `heading_styles` (`Content/Theme/ThemeSections.php:198-203`); the name is read as `@Flexy/Group/Name/Base.html.twig` (`ComponentPropsReader.php:77`). Props come from `{# @prop name type text #}` comments and the `{% props name = default %}` tag; no default and not nullable means required; types: text, html, integer, boolean, choice, image, video, embed, icon, record ids, list of rows, object (`ComponentPropsReader.php:22-48`) | `Unit/Content/Theme/ThemeSectionsTest`, `Unit/Content/Theme/ComponentPropsReaderTest` |
| A component is drawn at save time by the UX component renderer, names in camelCase, pictures as addresses, unknown icons emptied; visitors get the stored HTML (`ThemeComponentSection.php:38-41,348`, `ThemeComponentSections.php:157-160`) | `Content/Theme/ThemeComponentSectionTest`, `Unit/Content/Theme/ThemeComponentSectionTest` |
| A declared component the theme does not ship is logged and skipped (`ThemeComponentSections.php:64-70`); a document naming an unknown section is refused (`Content/DocumentValidator.php:62`), its render raises (`DocumentRenderer.php:51-53`) | partly: `Unit/Content/DocumentRendererTest` (the skip is not tested) |
| A wrong prop type, range or choice is refused with every problem listed; an unknown prop is dropped; a missing one gets its default (`Content/PropSchema.php:20-26`) | `Unit/Content/PropSchemaTest`, `Unit/Content/DocumentValidatorTest` |
| With no `theliacms.yaml` the catalogue holds module sections only; `hidden` removes module sections, never the theme's own (`Content/SectionCatalog.php:154-161`); no `heading_styles` and not Flexy means one look per level (`ThemeSections.php:149-153`); declared `controllers` keep their attributes in published HTML | `Content/Theme/ThemeComponentSectionTest`, `Unit/Content/SectionCatalogHidingTest`, `Unit/Content/Theme/ThemeSectionsTest` |

### What the product draws on its own

| Behaviour | Test today |
|---|---|
| Sections `cms:richtext`, `cms:heading`, `cms:columns`, `cms:image`, `cms:highlights`, `Partial:cms-page-list`, `Partial:cms-form` are drawn by the module with `/cms/blocks.css`, a layered sheet made for any theme (`Content/ColumnsSection.php:26`, `assets/blocks.css:4-6,26`). Components of the site are Twig kept in the database, sandboxed to `if`, `for`, `set`, a few filters, `cms_icon`, `cms_component`; they use no theme file (`Content/Site/SiteTemplateRenderer.php:52-69`) | `Unit/Content/ColumnsSectionTest`, `Unit/Content/HeadingSectionTest`, `Content/Partial/PartialSectionTest`, `Content/Site/SiteComponentTest` |
| Icons: the theme gives `assets/icons/*.svg` (`Media/Icon/ThemeIcons.php:95-115`), none without ux-icons; an unknown icon draws nothing (`Content/Site/SiteIcon.php:52-56`). Breakpoints come from `assets/styles/variables.css`, Flexy values by default (`Generation/Admin/PreviewWidths.php:67-79`). Typography is the site's own, scoped to `.cms-page-content` (`Settings/SiteStylesCss.php:23`) | `Unit/Media/Icon/ThemeIconsTest`, `Unit/Generation/PreviewWidthsTest`, `Unit/Settings/SiteStylesCssTest` |
| Page, component and item previews are signed public links; they draw the type template or the content-only file through the theme (`Preview/CmsPagePreviewController.php:60-62`, `ComponentPreviewController.php:100-109`). The Flexy toolkit is optional: stories load only if `StoryProviderInterface` exists (`TheliaCMS.php:557-559`, `Generation/Admin/ToolkitLink.php:53`) | partly: `Content/ComponentCompositionTest`, `Unit/Preview/PreviewLinkTest`, `Unit/Generation/ToolkitLinkTest` (`SectionStories`: none) |

### Twig functions offered to a theme

`cms_menu`, `cms_page_alternates`, `cms_is_home`, `cms_is_showcase`, `cms_site_icon`, `cms_pages_tagged`, `cms_pages_of_type`, `cms_page_type`, `cms_page_fields`, `cms_page_documents`, `cms_page_documents_block`, `cms_image_attributes`, `cms_item_content`, `cms_section`, `cms_catalogue`, `cms_library_icons`, `cms_theme_icons`, `cms_ai_label`.

Lot 5F2: every one but `cms_item_content` is registered by the core on both hosts (`src/Twig/CmsExtension`, `ThemeIconsExtension`, `AiLabelExtension`), plus `theme_hook` (5F1) and `ai_provenance_attributes` (Thelia's core; `Symfony/Twig/ProvenanceExtension`). The case that holds each, Thelia / Symfony (`demo/tests/Twig/CmsFunctionsTest` unless named):

| Function | Thelia | Symfony |
|---|---|---|
| `cms_page_alternates` | `HomeAndSwitcherContract` in `Front/PageServingTest`, `Locale/AlternateUrlsTest`, `Twig/TwigFunctionsWrittenTest` (bytes) | `HomeAndSwitcherContract` in `demo/tests/Front/PageServingTest`, `DefaultPageTest` (the layout, a request that is not a page) |
| `cms_is_home`, `cms_is_showcase` | `Twig/CmsExtensionTest` | `Settings/SiteModeDefaultTest` |
| `cms_site_icon` | none | `CmsFunctionsTest` (a file, none: `SiteModeDefaultTest`) |
| `cms_page_fields` | `Page/PageTemplateTest`, `TwigFunctionsWrittenTest` | `DefaultPageTest` (two languages, a duration), `CmsFunctionsTest` (a card in another language) |
| `cms_page_documents`, `cms_page_documents_block` | `Twig/PageDocumentsBlockTest` | `CmsFunctionsTest` (texts and heading in the language given), `DefaultPageTest` |
| `cms_pages_tagged`, `cms_pages_of_type`, `cms_page_type` | `Page/PageTagTest`, `Page/PageTypeTest`, `PageTemplateTest` | `CmsFunctionsTest` (a tag with no page: nothing; the tagged list is not played) |
| `cms_menu` | `Menu/*` (provider) | `CmsFunctionsTest` (two languages), `PlacesTest` |
| `cms_image_attributes` | `Page/PageListImageTest` | `CmsFunctionsTest` (an image with no file); an image with a file: not played (media library) |
| `cms_section`, `cms_catalogue` | `Content/*` | `CmsFunctionsTest` |
| `cms_library_icons`, `cms_theme_icons` | `Unit/Media/Icon/ThemeIconsTest` | `CmsFunctionsTest` (listed only) |
| `cms_ai_label` | `Generation/ProvenanceTest`, `TwigFunctionsWrittenTest` | `CmsFunctionsTest`, `DefaultPageTest` |
| `ai_provenance_attributes` | Thelia core; `ProvenanceMarksContract` | `ProvenanceMarksContract`, `DefaultPageTest` |
| `theme_hook` | Thelia core; `PlacesWrittenTest` | `ThemeHookFunctionTest`, `DefaultPageTest` |
| `cms_item_content` | `Catalogue/*` | not played (catalogue, Thelia only) |

### To settle when the tests are written

- The theme namespace is `@Flexy` in code, and `flexy` is the only theme name known (`ThemeSections.php:94`). Page templates call `theme_hook`, `ai_provenance_attributes` (core), `absolute_url`, `ux_icon`; the port must provide each (5F2: `theme_hook` and `ai_provenance_attributes` provided and played on Symfony; the fallback page template uses neither `absolute_url` nor `ux_icon`, not played). A `sections` key with no `components` key throws out of the catalogue (`ThemeSections.php:193-195`), untested.

## Contract of the AI port (step 7)

What the contract tests of the AI port fix, read on TheliaCMS `main` at `d6c936f`. The core asks of a host: a gateway
with `complete()` and `stream()`, usages declared by attribute, and a usage log. The module runs the tool loop itself.
Tests are under `Tests/Integration/`; `Unit/` marks `Tests/Unit/`. Paths below are from the module root.

### Usages

| Usage | What it does, tier and audience | Test today |
|---|---|---|
| `theliacms.page_generation` (`PageGenerator.php:71`) | Writes or changes a page or section from a brief. Advanced, admin. Structured output, tools, streaming. Generative mark. Guardrail `reference_file` in block mode | partly: `Generation/AiAvailabilityTest` (declared), tier not asserted |
| `theliacms.page_translation` (`PageGenerator.php:85`) | Translates a page or catalogue item. Standard, admin. Same capabilities, no guardrail | `Generation/PageGeneratorTest` (tier) |
| `theliacms.component` (`ComponentGenerator.php:72`) | Writes a site component from a request. Advanced, admin. Structured output, streaming, no tools. Guardrail in block mode | `Generation/Component/ComponentGeneratorTest` (id, audience, tier, mark) |
| `theliacms.text` (`TextGenerator.php:54`) | Writes one rich-text field. Standard, admin. Structured output, tools, no streaming (`complete()`) | partly: `Generation/AiAvailabilityTest` (declared) |
| `theliacms.guardrail_reference` (`ReferenceFileGuardrail.php:74`) | Judge of a joined file, called by the guardrail. Fast, system, no mark, no capability | partly: `Generation/ReferenceFileGuardrailTest` (installed, listed) |

### A call and its answer

| Behaviour | Test today |
|---|---|
| A request holds the usage id, one user message, a system text, an output schema, a token cap and a correlation id (`PageGenerator.php:185`, `TextGenerator.php:97`, `ComponentGenerator.php:118`). Effort goes only as `providerOptions['anthropic']['effort']`; the cap is `maxOutputTokens` | `Generation/PageGeneratorTest`, `Generation/Text/TextGeneratorTest`, `Generation/GenerateCommandTest` (effort) |
| The module drives the tool loop: on tool calls it answers each with a tool result by call id, resends with `AiMessage::fromResponse` (carries the provider state), stops at 12 turns (page) or 8 (text) (`PageGenerator.php:289`, `:248`, `TextGenerator.php:140`). An answer sent back goes as an assistant message, or a placeholder when empty (`SentBackAnswer.php:29`) | `Generation/PageGeneratorTest`, `Generation/Text/TextGeneratorTest` (ceiling, unoffered tool), `Generation/GatewayRefusalsTest` (empty answer) |
| Only offered tools run; unknown name gets a sentence; a tool exception becomes a sentence (`GeneratorTools.php:84`). Tools: `search_*`, `read_skill`, `read_section`, `read_url`, `import_image`, `make_component` (which runs a nested `theliacms.component` call) | `Generation/PageGeneratorTest`, `Generation/MakeComponentToolTest` |
| Page and component use `stream()`; text uses `complete()`. Of the events the module reads only `TextDelta` (character count) and `StreamCompleted` (the whole response); `ToolCallReceived` and unknown events are ignored (`ObservedStream.php:47`) | `Unit/Generation/Ai/ObservedStreamTest` |
| A stream that fails after its first event, or ends with no `StreamCompleted`, is asked again once, same conversation, no turn counted, cost of the cut added from the core log (`PageGenerator.php:256`, `ObservedStream.php:59`) | `Generation/GenerationRunTrackingTest` |
| Joined file and read web pages go as `UntrustedContent` (sources `Document`, `WebPage`) with a name, never in the message; pages read replace the previous ones each turn (`PageGenerator.php:192`, `:527`) | `Generation/PageGeneratorTest` |
| The envelope is the only schema. The module reads `response->text`, never `data`, strips a code fence round the JSON (`PageGenerator.php:567`), and reads finish reason (`ContentFilter`, `MaxTokens`, `Other` handled), token counts incl. cache read and write, cost string, model, log id, provenance (`PageGenerator.php:281`) | `Unit/Generation/Ai/GatewayFailuresTest`, `Generation/PageGeneratorTest` (schema, ledger cost, log id); fence: none |

### Refusals and failures

| Behaviour | Test today |
|---|---|
| Each core exception becomes one sentence with no provider text: budget, rate limit, jurisdiction, inactive usage or no model, key unreadable, provider down are "unavailable"; a guardrail block is "refused" (file instructs, file not judged, other check); anything else is a generic failure. The editor sees an error event with the sentence and a link to the ledger row (`GatewayFailures.php:56`, `GenerationRunner.php:140`) | `Generation/GatewayRefusalsTest` (page, text, component), `Unit/Generation/Ai/GatewayFailuresTest` (all seven) |
| A `ContentFilter` finish is a refusal; `MaxTokens` is a failure that names the cap, or the AI settings when it stopped below the cap; `Other` with nothing in it fails (`GatewayFailures.php:140`) | `Unit/Generation/Ai/GatewayFailuresTest`, `Generation/GatewayRefusalsTest` |
| Every end writes the ledger row (`done`, `refused`, `invalid`, `failed`); a row left `running` over 30 minutes reads as interrupted; a second run on the same page is refused (`PageGenerator.php:144`, `:367`) | `Generation/GenerationRunTrackingTest` |

### What the host does on its own

| Service of the host | Does the module break without it | Test today |
|---|---|---|
| Usage registry, tier to model choice, connection and key (`AiUsageRegistryInterface`, `AiTargetResolver`) | Yes. Buttons hide, calls fail; `AiAvailability.php:124` reads `isActive()` and `resolve()->jurisdiction` | `Unit/Generation/Ai/AiAvailabilityTest`, `Generation/AiAvailabilityTest` |
| Usage log table `ai_usage_log`: the module reads cost by `logId` and its prompt column, and ledger rows point at it (`GatewayFailures.php:110`, `PromptPurger.php:46`); `AiProvenance` needs `logId >= 1` | Yes. Cost of cut or failed calls and prompt retention depend on it | `Generation/PromptPurgerTest`, `Generation/GenerationRunTrackingTest` |
| Provenance: the host builds `AiProvenance` for generative usages and returns it on the response | Yes. No mark is stored or printed without it | `Generation/ProvenanceTest` |
| Guardrail runner: runs `reference_file` at the input stage, first turn only, before the paid call; reads `ai_usage_setting` for the merchant's choice (`ReferenceFileJudgeSetting.php:34`) | Safety only. Joined files pass unjudged; no crash | `Generation/ReferenceFileGuardrailTest`, `Generation/ReferenceFileJudgeSettingTest` |
| Wrapping of untrusted content, output cap held under the usage and model limits, one retry before the first stream event; monthly budget, rate limit, EU-only jurisdiction, key encryption | Cap, retry and wrapping: assumed (`GatewayFailures.php:168`, `ObservedStream.php:24`). The rest: no, each only raises a core exception the module words | partly: `Generation/GatewayRefusalsTest` (exceptions), `Generation/GenerationRunTrackingTest` (no retry by the module); wrapping: none |

### To settle when the tests are written

- The module sets no actor (`actor` null): the host must find the signed-in administrator; the judge uses a system actor.
- Prompts are kept by the module (ledger `prompt`, `TheliaMain.sql:623`) and emptied when the core log row has none; the file text is never stored (`GenerationLog.php:511`). Purge runs on `maintenance:purge` (`PromptPurgeListener.php:32`). Mark storage: JSON text in `draft_provenance`, `published_provenance`, `provenance` columns (`TheliaMain.sql:61`, `:89`, `:647`); front printing uses core Twig `ai_provenance_attributes` and `cms_ai_label` (off by default) (`cmspage.html.twig:61`, `AiLabelExtension.php:48`).

## Host events (step 2)

Not a port of its own: what the module hears from Thelia outside the hooks and outside SEOne, read on
TheliaCMS `main` at `964e8bf`. The module sends no event to the host; its only message is the conversion of a
video, on Messenger (`Media/Video/VideoConversions.php:63`).

| Event of Thelia | What the module does | Where it goes |
|---|---|---|
| `MAINTENANCE_PURGE` | Deletes the form answers past their retention and the rate-limit counters past their window (`Form/SubmissionPurgeListener.php:37`); empties the generator prompts (`Generation/PromptPurgeListener.php:32`); deletes the pages past their time in the bin (`Page/TrashPurgeListener.php:35`). Each adds a line to the report of the event | The three purges are services of the core; the listeners stay in the Thelia adapter |
| `PRODUCT_DELETE`, `CATEGORY_DELETE`, `CONTENT_DELETE`, `FOLDER_DELETE` | Deletes the content of the item (`Catalogue/ItemDeletionListener.php:36-54`) | Thelia adapter |
| 24 events on products, categories, contents and folders: created, changed, deleted, shown or hidden, moved, SEO changed | Empties the menu cache, since a menu entry may point to one of them (`Menu/NativeContentMenuCacheListener.php:51-97`) | Thelia adapter |

- The hooks belong to the theme port and to the screens (steps 5 and 6), the events of SEOne to the head of a
  page (step 5).
- The purge of the answers and the purge of the prompts honour the dry run of the event. The purge of the bin
  does not read it: `Page/TrashPurger.php:45` takes no such argument.
- Two purges also have a command (`Page/PurgeTrashCommand.php`, `Form/PurgeSubmissionsCommand.php`). The
  prompts have none: they are emptied through the event only.
- The rule of step 1 refuses `TheliaEvents` under the core, as any class of a host.

### Settled with the tests (step 2)

- **One way to purge, two hosts to run it.** `Maintenance/MaintenancePurge` (core) is what every purge of the
  product answers: `purgeDue(dryRun)` lets go of what is due, or counts it and changes nothing, and gives a
  `PurgeReport` (subject, count, verb of a run and of a dry run, the line of the report). `MaintenancePurges`
  runs every service tagged `openstudio_cms.maintenance_purge`, in turn. Four purges answer it today, all in
  the Thelia adapter until the storage port (step 4): `SubmissionPurger`, `Throttle`, `PromptPurger`,
  `TrashPurger`.
- **Thelia.** The three listeners of `MAINTENANCE_PURGE` stay and write the line of each report, the same
  text as before. The bin now honours the dry run of the event: it counts the pages due and deletes none.
- **Symfony.** `Symfony/Maintenance/PurgeCommand`, `openstudio_cms:maintenance:purge [--dry-run]`, for the
  scheduler of the application (a cron line or Symfony Scheduler; once a day is enough). Until step 4 no purge
  is registered in a Symfony application, and the command says so.
- **Seen red.** `Unit/Maintenance/MaintenancePurgesTest`, `Integration/Maintenance/MaintenancePurgeTest` and
  `demo/tests/Maintenance/PurgeCommandTest`: every case went red under a sabotage (`var/measure/sabotage-e.py`
  on the host of test, 11 mutations).
- **Left as they are.** The deletion of the content of a catalogue item and the emptying of the menu cache on
  the 24 catalogue events: a Symfony host has no catalogue of Thelia. A language added after activation still
  has no listener (see the languages port).

## Proof for installed Thelia sites, before the cutover

- The whole suite of TheliaCMS, green in a Thelia host on the supported cores.
- The schema, the update files and `TheliaMain.sql` identical to the last 2.x release.
- Routes, Twig functions, module code and `theliacms.yaml` unchanged; a theme written for 2.x renders as is.
- An update from the last 2.x on a copy of a real site: no SQL run, same pages, same addresses.
- Way back: the 2.x line stays installable, and gets fixes until the sites have moved.

## Extension points, not implemented here

Several sites in one host, media on a CDN, form answers sent elsewhere than the bundle's table, menu targets
of the host, components of the host in the catalogue.

Forms need one of them built, since a host with a form system of its own is a likely case. Today nothing is
dispatched when an answer is accepted: `Form/SubmissionStore.php` is final, injected straight into the
controller, and writes the table and the mails itself. Two things make the forms fit such a host, and both are
generic:

- an event of the core, "an answer was accepted", with the code of the form, the locale and the values, sent
  after the checks against robots; a host listens to it to feed its own records;
- a switch per feature in the configuration of the bundle, so that a host that keeps its own forms hides the
  form screens and the form section, and puts its form in a page through a component of its own.

## Risks

| Risk | Answer |
|---|---|
| A fix of TheliaCMS lands on a file the work has moved or rewritten | Each release is merged within the week; a fix that no longer applies is redone by hand, with its test |
| A port leaks a Propel object | Contract tests on both adapters; the PHPStan rule reads types too |
| Two storage adapters drift apart | One schema as reference (`TheliaMain.sql`); the tables of the Symfony adapter compared to it in CI (`StorageSchemaTest`), but for the two tables of catalogue items; the same contract tests on both adapters |
| The media logic exists twice, in TheliaLibrary and in the bundle | The contract tests of the port are the reference; a change of behaviour in TheliaLibrary shows up as a red test on the Thelia adapter |
| A Thelia site stores four-byte characters as `&#N;`, its connection being `utf8mb3` | The core never sees that form: the Thelia adapter encodes and decodes, the Symfony adapter stores the characters |
| A save writes the addresses of the host in the same transaction as the page | The storage and the addresses ports share one unit of work per host; a contract test cuts a save in the middle |
| The suite proves the Thelia adapter only | Contract tests per port; browser checks of step 6 in the demonstration host |
| A feature is needed on Thelia sites before the cutover | It is built on the core and waits; an urgent one reopens the decision "fixes only" |

## Open

- The translation domain of the core after the split, and whether themes rely on `theliacms` today.
- Which skills a Symfony host starts with: the six that name no host, or a set written for it.
- Forms in a host that has its own: whether the table and the mails of the bundle can be switched off while
  the event stays, and which features get a switch.
- Small points, with the default this plan takes unless told otherwise: a write in a Symfony host is checked
  with the CSRF token of Symfony, sent in one header by the scripts; an address is matched byte for byte, as
  today; an image created without a title takes its file name; an animated GIF gets no rule of its own.

## Out of scope

- The migration of a project that runs another CMS today, beyond the converters of the optional step 10 (Thelia,
  WordPress, Sylius): a site of another tool, or a page builder's layout, is not converted into sections; its pages
  come in as filtered free text, or by a converter a host writes on the source interface.
- Doctrine inside a Thelia host. The Thelia adapter stays on Propel.
- PostgreSQL, API Platform, and a budget, a rate limit or a jurisdiction check for AI in a Symfony host.
- A screen for the six settings that have none.

# Features of TheliaCMS, one by one

Annex of `standalone-bundle.md`. Read on TheliaCMS `main` at `d6c936f` (2.32.0), from the README, section by
section, and from the code for what the README does not say. One line per thing an editor, an administrator, a
visitor or a theme can do or see: 413 lines (three added on 2026-11-26 for the page of a component, TheliaCMS pull
request 238, merged here with 2.40.0 to 2.42.0).

How to read a line:

- `Where today`: the section of the README, the main file, and the commands, tables, Twig functions and public
  routes the feature uses.
- `Lands in`: the core, the Thelia adapter, or the core with a part that stays in the Thelia adapter.
- `Needs`: the ports the feature asks of a host.
- `Symfony host`: `same` when the feature is there in a Symfony host, else why it is not.
- `Proof (8E)`: how lot 8E saw the feature work in its host. `seen`: a test of the demonstration host plays it, or a
  test of the Thelia module for a line of the Thelia adapter, or it was seen in a browser on the demonstration
  host on 2026-12-06; `in part`: what is named plays part of the line only; `unit only`: only a unit test of the
  bundle; `not seen`: no test, and the demonstration host cannot show it; `listed`: not in a Symfony host, the
  line names where it stays ("The features one by one (lot 8E)" of the plan). The tests are named by class, the
  host first. Lot 8G (2026-12-07) played screen tests of Thelia as cases of contracts both hosts run: a line it
  proved names the test of the demonstration host, its contract and the lot.

The three columns before the last are where this plan puts each feature. They follow the decisions of the plan.

They were reread against the code once: for the 350 lines that name a file, the classes that file imports
were compared with the line. Three lines changed where they land. 135 lines got the ports their files import
and the line did not name (208 ports); a file that serves several features may bring a port one of them does
not use. The 60 lines that name no file were not reread this way.

## Summary

| Domain | Features | Core | Core, with a Thelia part | Thelia adapter | Not in a Symfony host |
|---|---|---|---|---|---|
| Page tree and list | 25 | 24 | 1 | 0 | 0 |
| Editing and publishing a page | 39 | 34 | 3 | 2 | 3 |
| Versions, undo and bin | 11 | 10 | 0 | 1 | 1 |
| Addresses | 15 | 10 | 5 | 0 | 0 |
| Page types, templates, fields and tags | 32 | 28 | 2 | 2 | 1 |
| Documents of a page | 16 | 16 | 0 | 0 | 0 |
| Previews | 7 | 5 | 1 | 1 | 2 |
| Site modes: showcase, maintenance, 404 | 11 | 5 | 0 | 6 | 6 |
| Dashboard, documentation and notices | 12 | 5 | 3 | 4 | 6 |
| Moving content between sites | 14 | 10 | 3 | 1 | 1 |
| Install, update and commands | 26 | 15 | 0 | 11 | 25 |
| Document and sections of a page | 12 | 11 | 1 | 0 | 0 |
| Content editor | 9 | 8 | 0 | 1 | 1 |
| Checks before publishing | 7 | 7 | 0 | 0 | 0 |
| Components of the site | 9 | 9 | 0 | 0 | 1 |
| Catalogue of components and partials | 15 | 10 | 2 | 3 | 3 |
| Content of a catalogue item | 8 | 0 | 0 | 8 | 8 |
| Writing from a brief | 13 | 9 | 3 | 1 | 2 |
| Text of one field, translation, reference file, web | 8 | 7 | 1 | 0 | 1 |
| Mark of generated content and prompts | 4 | 3 | 1 | 0 | 0 |
| Skills | 3 | 2 | 0 | 1 | 1 |
| Header zone, edit button, scripts, consent, site icon | 8 | 3 | 4 | 1 | 1 |
| Twig functions and theme integration | 12 | 8 | 2 | 2 | 2 |
| Evaluation bench | 3 | 3 | 0 | 0 | 1 |
| Media library | 11 | 8 | 2 | 1 | 1 |
| Images in a page | 4 | 2 | 2 | 0 | 0 |
| Videos | 5 | 4 | 1 | 0 | 0 |
| Icons and SVG | 6 | 5 | 1 | 0 | 0 |
| Menus | 12 | 6 | 3 | 3 | 2 |
| Forms | 12 | 9 | 1 | 2 | 1 |
| Answers to a form | 7 | 6 | 1 | 0 | 0 |
| Search | 4 | 3 | 0 | 1 | 1 |
| Sitemap and SEO fields | 7 | 2 | 4 | 1 | 4 |
| Cache | 4 | 3 | 0 | 1 | 1 |
| Security headers and consent | 5 | 3 | 2 | 0 | 0 |
| Settings of the site | 13 | 8 | 2 | 3 | 1 |
| Rights | 4 | 1 | 1 | 2 | 2 |
| **All** | **413** | **302** | **52** | **59** | **79** |

299 features go to the core, 52 to the core with a Thelia part, 59 stay in the Thelia adapter.
334 are the same in a Symfony host; 79 are not, most of them because they belong to a shop or to the life
of a Thelia module: 26 are for a shop only, 13 need another Thelia module, about ten are the install and the
updates of the module, and about twenty need an equivalent written in the bundle (a default theme, roles, a
log, a cache). Lot 8E moved 32 lines to `no`, whose code is in the Thelia adapter only (the export and the import of a
site, what the activation of the module creates, eight commands, the browser scripts of the sample site), and 8 lines a
Symfony host serves today to `same`. The transfer of a site, moved to the core since ([plan](site-transfer.md)), took 14
of the 32 back to `same`.

## How completeness was checked

Every name below was taken from the code, then looked for in this file. A name that is missing means a feature
that is missing.

| Taken from the code | Found here |
|---|---|
| Console commands (`#[AsCommand]`) | 16 of 16 |
| Tables of `Config/schema.xml` | 22 of 22 |
| Twig functions (`new TwigFunction`) | 22 of 22 |
| Sections of the README (titles of level 2 and 3, without Compatibility, Installation, Scope, Tests, Licence) | 49 of 49 |
| Top-level folders of the module | 33 of 33 |
| Public routes (`/cms/…`, `/cms-form/…`) | 8 of 8 |
| Groups of back-office screens (`/admin/cms/…`) | 14 of 14 |
| Settings of the module | 25 of 29 by name |
| Places of a theme the module writes to | 10 of 13 by name |

The seven names not found are features that are listed under other words:

| Name | Line that covers it |
|---|---|
| `csp_hosts` | "Content-Security-Policy", under Security headers and consent |
| `generator_ai_label` | "Sentence under a generated page", under Mark of generated content and prompts |
| `site_typography` | "Site typography (hidden)" |
| `is_initialized` | the lines on the first activation, under Install, update and commands |
| `layout.head.top` | "Consent platform": the consent layer is written first in the head |
| `layout.head.bottom` | "Styles and fonts served", and the scripts placed in the head |
| `layout.body.top` | "Scripts and measurement": the scripts placed right after the page opens |

Six features are listed twice, once in each domain they touch: the removal of the AI mark, the previous drafts,
the retention of the bin, the Editor profile, the settings of the generator, the site icon.

What the check does not prove: that a behaviour is described rightly. A name found says the feature has its
line, not that the line is exact.

## Pages and the life of the site

### Page tree and list
| Feature | What it does | Where today | Lands in | Needs | Symfony host | Proof (8E) |
|---|---|---|---|---|---|---|
| Tree one level at a time | An editor sees the root pages, each parent showing the number it holds, and opens a branch on a chevron | "Finding a page"; `Page/Admin/PageListPresenter.php`; `cms_page` | core | access, languages, storage, settings | same | seen: demo `PageScreenTest` |
| Open branches kept in the address | What was opened travels in the address, so a bookmark or the back button restores the view | "Finding a page"; `Page/Admin/PageFilters.php` (`foldChosen`) | core | storage | same | seen: demo `PageScreenTest` |
| Small site opens whole | A site of fewer than forty pages shows the whole tree unfolded | "Finding a page"; `Page/Admin/PageListPresenter.php` | core | storage, languages, settings | same | seen: demo `PageScreenTest` (`PageScreenContract`, 8G1) |
| Pages of one page | An editor lists only the pages under one chosen page and creates a child there | not in the README; `Page/Admin/PageFilters.php` (`inside`), `Page/Admin/CmsPageAdminController.php`; `/admin/cms/pages/new` (`?parent=`) | core | access, storage, languages, settings | same | seen: demo `PageScreenTest` (`PageScreenContract`, 8G3) |
| Find a page | An editor looks for a word in the title of the language being edited and gets a flat list, fifty a screen, each row naming its parents | "Finding a page"; `Page/PageListQuery.php`; `cms_page_i18n` | core | languages, storage | same | seen: demo `PageScreenTest` (`PageScreenContract`, 8G1), `DbalPageListRowsTest` |
| Filter by state | An editor keeps pages that are draft, scheduled, published, modified since publication or unpublished, in the language edited | "Finding a page" (state); `src/Page/Admin/PageStatus.php`, `src/Page/Admin/PageStatusSql.php`; `cms_page_content` | core | languages, storage | same | seen: demo `PageScreenTest`, `DbalPageListRowsTest` |
| Filter by visibility | An editor keeps pages shown or hidden on the site | "Finding a page"; `Page/Admin/PageFilters.php`; `cms_page` | core | storage | same | seen: demo `PageScreenTest` (`PageScreenContract`, 8G1), `DbalPageListRowsTest` |
| Filter by tag | An editor keeps the pages carrying one tag | not in the README; `Page/Admin/PageFilters.php`; `cms_tag` | core | storage | same | seen: demo `PageScreenTest` |
| Filter by page type | An editor keeps the pages of one type | not in the README; `Page/Admin/PageFilters.php`; `cms_page_type` | core | storage | same | seen: demo `PageScreenTest` (`PageScreenContract`, 8G2), `DbalPageListRowsTest` |
| Filter by author | An editor keeps the pages last changed by one administrator | not in the README; `Page/Admin/PageFilters.php`, `Page/PageAuthorship.php`; `cms_page` | core | access, storage | same | seen: demo `PageScreenTest` (`PageScreenContract`, 8G2), `DbalPageListRowsTest` |
| Filter by date | An editor keeps pages created, modified, published, going online on or going offline on a period | not in the README; `Page/Admin/PageDate.php`; `cms_page` | core | storage | same | seen: demo `PageScreenTest` (`PageScreenContract`, 8G2), `DbalPageListRowsTest` |
| Sort the list | An editor sorts results by title, last change or creation, up or down | not in the README; `Page/Admin/PageSort.php` | core | storage | same | seen: demo `PageScreenTest` (`PageScreenContract`, 8G2), `DbalPageListRowsTest` |
| Move a page up or down | An editor changes the position of a page among its siblings, on the tree only | "Finding a page"; `/admin/cms/pages/{id}/move/{direction}`; `cms_page` | core | access, storage | same | seen: demo `PageScreenTest` |
| Select pages in a list | A box on each row of a list of results selects the page; the tree has none | "Finding a page"; `Page/Admin/CmsPageBulkController.php` | core | storage, languages | same | seen: demo `PageScreenTest` (`PageScreenContract`, 8G1) |
| Selected pages: show | An editor shows the selected pages on the site | "Finding a page"; `Page/Admin/PageBulkAction.php`; `/admin/cms/pages/bulk` | core | access, storage | same | seen: demo `PageScreenTest` |
| Selected pages: hide | An editor hides the selected pages from the site | "Finding a page"; `Page/Admin/PageBulkAction.php`; `/admin/cms/pages/bulk` | core | access, storage | same | seen: demo `PageScreenTest` |
| Selected pages: give or remove a tag | An editor gives a tag to the selected pages or takes it off | "Finding a page"; `Page/Admin/CmsPageBulkController.php`; `/admin/cms/pages/bulk`; `cms_tag` | core | access, storage, languages | same | seen: demo `PageScreenTest` (`PageScreenContract`, 8G1) |
| Selected pages: move to the bin | An editor bins the selected pages, with the pages under each counted once on a confirmation screen | "Finding a page"; `Page/Admin/CmsPageBulkController.php`; `/admin/cms/pages/bulk` | core | access, storage, languages | same | seen: demo `PageScreenTest` (`PageScreenContract`, 8G1) |
| Selected pages: publish | An editor publishes the selected pages in the list language; each is checked first and the refused ones are named with the reason | "Finding a page"; `Page/Admin/PublicationRefusal.php`; `/admin/cms/pages/bulk` | core | access, storage | same | seen: demo `PageScreenTest` (`PageScreenContract`, 8G1) |
| Selected pages: unpublish | An editor unpublishes the selected pages in the list language | "Finding a page"; `Page/Admin/PageBulkAction.php`; `/admin/cms/pages/bulk` | core | access, storage | same | seen: demo `PageScreenTest` |
| One right per bulk action | Each action takes its own right, so an editor who changes pages may not bin them | "Finding a page"; `Page/Admin/PageBulkAction.php` | core | access | same | seen: demo `PageScreenTest` (`PageScreenContract`, 8G2) |
| Use without a mouse or JavaScript | Branches open on links, moves are buttons, and the list works with JavaScript off but for the bin confirmation | "Finding a page"; `templates/backOffice/default-twig/pages/list.html.twig` | core | none | same | in part: demo `PageScreenTest` |
| List cost independent of site size | The state, address and number of pages below are read once for the whole screen, never per row | "Finding a page"; `Page/Admin/PageListPresenter.php`; `Page/Admin/CmsPageAdminRepository.php` | core | storage, languages, addresses, settings | same | not seen: not checkable in the demonstration host |
| Pages behind a number | A drawer lists the pages that use a component, a tag, a page type or an image | not in the README; `Page/Admin/LinkedPagesController.php`, `Page/Admin/LinkedPagesFinder.php`; `/admin/cms/linked-pages/{kind}` | core, with a Thelia part: the drawer in the back-office theme | access, storage | same | seen: demo `PageScreenTest` (`LinkedPagesScreenContract`, 8G4); Thelia `PageScreenTest` |
| Late translation flag | The list tells which translated drafts were written from a source draft that changed since | not in the README; `Page/StalePages.php`; `cms_page_content` | core | languages, storage | same | seen: browser 2026-12-06 |

### Editing and publishing a page
| Feature | What it does | Where today | Lands in | Needs | Symfony host | Proof (8E) |
|---|---|---|---|---|---|---|
| Create a blank page | An editor creates a page, optionally of a given type and under a given parent | not in the README; `Page/Admin/CmsPageAdminController.php`; `/admin/cms/pages/new` (`?page_type=`, `?parent=`); `cms_page` | core | access, storage, languages, settings | same | seen: demo `PageScreenTest` (`PageScreenContract`, 8G3) |
| Title, summary and description | An editor writes the title, summary and detailed description of a page, per language | "Editing a page"; `Page/Admin/CmsPageType.php`; `cms_page_i18n` | core | languages, storage | same | seen: demo `PageScreenTest` (`PageScreenContract`, 8G3), `DbalPageRowsTest` |
| Parent field | An editor moves a page under another page by the Parent field of its form | "Finding a page"; `Page/Admin/CmsPageType.php`; `cms_page` | core | storage | same | seen: demo `PageScreenTest` (`PageScreenContract`, 8G3), `PageWriterTest` |
| Page type field | An editor picks the type of a page in the General tab | "Page types"; `Page/Admin/CmsPageType.php`; `cms_page` | core | storage | same | seen: browser 2026-12-06 |
| Tag field | An editor picks one tag, or none, for a page in the General tab | "Tags"; `Page/Admin/CmsPageType.php`; `cms_page` | core | storage | same | in part: demo `DbalPageRowsTest` |
| Visible field | An editor keeps a page off the site without unpublishing it | "Editing a page"; `Page/Admin/CmsPageType.php`; `cms_page` | core | storage | same | seen: demo `PageScreenTest` (`PageScreenContract`, 8G3), `PageWriterTest` |
| Title band field | An editor opens a page on its title band or on its sections | "Page types"; `Page/Admin/CmsPageType.php`; `cms_page` | core | storage | same | seen: demo `PageScreenTest` (`PageScreenContract`, 8G1), `DefaultPageTest` |
| Edit language | An editor chooses the language being edited, which the back-office language switcher shares with the other screens | not in the README; `Page/Admin/EditLanguage.php` | core, with a Thelia part: the switcher of the core | languages, storage | same | seen: demo `PageScreenTest`, `ConfiguredLanguagesTest`; Thelia `PageScreenTest`, `TheliaLanguagesTest` |
| Publication window | A page goes online and offline on dates the editor sets | "Editing a page"; `Page/ScheduledChanges.php`; `cms_page` | core | storage | same | in part: demo `DbalPageRowsTest` |
| Meta title and description | An editor sets the meta title and meta description of a page, per language | "Editing a page"; `Page/Admin/CmsPageType.php`; `cms_page_i18n` | core | head of a page, languages | same | seen: demo `PageHeadsTest`, `PageScreenTest` |
| Social title, description and image | An editor sets the title, description and image used when the page is shared, and the card type | "Editing a page"; `Page/Admin/CmsPageType.php`; `cms_page_i18n` | core | head of a page, media library | same | seen: demo `PageHeadsTest` |
| Canonical address | An editor sets a canonical address that replaces the default one | "Editing a page"; `Page/Admin/CmsPageType.php`, `Page/CmsPageViewListener.php`; `cms_page_i18n` | core | head of a page, languages, settings | same | seen: demo `PageHeadsTest` |
| Noindex and nofollow | An editor asks search engines to skip a page or its links, sent as `X-Robots-Tag` | "Editing a page"; `Page/CmsPageViewListener.php`; `cms_page_i18n` | core | head of a page, languages, settings | same | seen: demo `PageHeadsTest`, `PageServingTest` |
| SEO tab of other modules | A module adds its own cards to the SEO tab of a page | not in the README; `templates/backOffice/default-twig/pages/edit.html.twig` (hooks `cmspage.seo.update-form`, `tab-seo.update-form`, `tab-seo.bottom`) | Thelia adapter | none | no: needs SEOne | seen: Thelia `PageSeoModulesScreenTest` |
| Page image | One image shared by every language, picked in the media library | "Editing a page"; `Page/PageImage.php`; `cms_page` | core | media library | same | seen: demo `PageScreenTest` (`PageScreenContract`, 8G3) |
| Upload an image with the page | An editor uploads a new image into the media library, saved with the page, with the right to create media | "Editing a page"; `Page/Admin/CmsPageType.php` | core | media library, access | same | seen: demo `PageScreenTest` (`PageScreenContract`, 8G3), `MediaScreenTest` |
| Edit content screen | An editor opens the document of a page, one per language, brief on the left and draft on the right | "Editing a page"; `/admin/cms/pages/{id}/content`; `cms_page_content` | core | access, languages, theme, storage | same | in part: demo `ContentScreenTest`, `PageScreenTest` |
| Independent language versions | Each language holds its own draft, written from its own brief | "Editing a page"; `cms_page_content` | core | languages, storage | same | seen: demo `ContentScreenTest`, `DbalPageContentRowsTest` |
| Publish a page | The draft is sanitized, images get responsive attributes, the text is indexed and a revision is kept | "Editing a page"; `Page/Admin/CmsPageWriter.php`; `/admin/cms/pages/{id}/publish`; `cms_page_content`, `cms_page_search`, `cms_page_revision` | core | storage, media library, AI, languages, addresses, settings | same | in part: demo `PageWriterTest`, `ContentScreenTest` |
| What a publication says | After publishing, the message tells the content is published and whether the page is online given its settings | not in the README; `Page/Admin/PageOnlineMessage.php` | core | storage | same | seen: browser 2026-12-06 |
| Unpublish a page | An editor takes one language of a page offline | "Editing a page"; `/admin/cms/pages/{id}/unpublish`; `cms_page_content` | core | access, storage | same | seen: demo `PageScreenTest`, `PageWriterTest` |
| Refusal: nothing to show | A draft with no content is not published | "Publishing from the command line"; `Page/Admin/EmptyPageContentException.php` | core | none | same | seen: demo `ContentScreenTest` |
| Refusal: sample text | A draft that still holds the sample text of a seeded legal page is not published | "Publishing from the command line"; `Page/Admin/PlaceholderPageContentException.php` | core | none | same | seen: browser 2026-12-06 |
| Refusal: required field empty | A page is not published while a required field of its type is empty | "Templates of pages"; `Page/Admin/MissingPageFieldsException.php` | core | none | same | seen: browser 2026-12-06 |
| Refusal: model page | The model page of a type is never published | "Templates of pages"; `Page/Admin/ModelPagePublicationException.php` | core | none | same | seen: demo `PageScreenTest` (`PageScreenContract`, 8G3) |
| Heading check on publication | Heading structure problems are reported, or refuse publication when `heading_check_mode` is `block` | "Editing a page"; `Page/Admin/HeadingStructureException.php`; `heading_check_mode` | core | settings | same | seen: browser 2026-12-06 |
| Accessibility check on publication | An image without description or a link saying nothing is reported, or refuses publication in `block` mode | "Editing a page"; `Page/Admin/AccessibilityException.php`; `accessibility_check_mode` | core | settings, media library | same | in part: browser 2026-12-06, in part |
| Show or hide a page | An editor toggles whether a page is shown on the site | "Editing a page"; `/admin/cms/pages/{id}/visibility`; `cms_page` | core | access, storage | same | seen: demo `PageScreenTest` (`PageScreenContract`, 8G1), `DbalPageRowsTest` |
| Set as home page | An editor makes a page the one served on `/` | "Pages, Page module and TheliaBlocks"; `/admin/cms/pages/{id}/set-as-home`; `home_page_id` | core | settings, storage | same | seen: demo `PageScreenTest` |
| Home page served on / | `/` serves the home page when published in the visitor language, else the theme index | "Pages, Page module and TheliaBlocks"; `Page/CmsHomeViewListener.php`; `home_page_id` | core | settings, theme, languages | same | seen: demo `PageServingTest`, `PageAddressListenerTest` |
| Home slug redirects to / | The own address of the home page answers 301 to `/` | "Pages, Page module and TheliaBlocks"; `Page/CmsPageViewListener.php` | core | addresses, languages, settings | same | seen: demo `PageServingTest` |
| Serve a published page | A visitor reads a page on its address; a language where it is not published answers 404 | "Addresses"; `Page/CmsPageViewListener.php`, `Page/CmsPageRenderer.php` | core | theme, languages, head of a page, settings | same | seen: demo `PageServingTest` |
| Duplicate a page | An editor copies a page with its content, fields, tag and documents | "Documents of a page"; `/admin/cms/pages/{id}/duplicate` | core | access, storage | same | in part: demo `PageScreenTest` (`PageScreenContract`, 8G3) |
| Remove the AI mark | An editor removes the mark of generated content from a page in one language | "Editing a page"; `/admin/cms/pages/{id}/remove-ai-mark` | core | AI | same | seen: demo `PageScreenTest` (`PageScreenContract`, 8G3), `DbalPageContentRowsTest` |
| Translated header | A translation can fill the empty header fields and address of a page in a language, never overwriting what an editor wrote | not in the README; `Page/Admin/PageHeaderTranslator.php` | core | languages, addresses, storage | same | seen: demo `PageWriterTest` |
| Author of a change | Who created a page and who last changed it is kept; nobody is recorded for commands and installs | not in the README; `Page/PageAuthorship.php`; `cms_page` | core | access, storage | same | in part: demo `DbalPageRowsTest` |
| Activity log | Each publication, unpublication and similar change is written to the admin log | "Scope"; `Page/Admin/CmsActivityLog.php` | core, with a Thelia part: the admin log of the core | access | same (a PSR-3 log) | in part: demo `PsrActivityLogTest`, `PageWriterTest`; Thelia `TheliaActivityLogTest`, `PageWriterEffectsTest` |
| Page cache invalidation | A change to a page drops the page, the lists and what other pages show of it, no wider | not in the README; `Page/PageInvalidator.php` | core, with a Thelia part: the shared cache of the core | none | no: needs a cache in the bundle | seen: demo `PageWriterTest`; Thelia `PageInvalidationTest`, `CoreSharedCacheTest` |
| Four-byte characters | An emoji typed in a title or a page is stored as a character reference and read back as typed | "Emoji and other four-byte characters"; `Storage/EncodesSupplementaryCharacters.php`, `Storage/SupplementaryCharacters.php` | Thelia adapter | storage | no: utf8mb4 hosts need none | seen: demo `DbalPageRowsTest`; Thelia `EmojiRoundTripTest` |

### Versions, undo and bin
| Feature | What it does | Where today | Lands in | Needs | Symfony host | Proof (8E) |
|---|---|---|---|---|---|---|
| Previous drafts | An editor lists the drafts a generation replaced (last five) and the twenty publications | "Editing a page"; `Page/Admin/PageRevisionStore.php`; `cms_page_revision`, `cms_item_revision` | core | storage | same | in part: demo `ContentScreenTest`, `DbalPageRevisionRowsTest` |
| Put a draft back | An editor makes a previous draft the draft again, and the current one is kept in turn | "Editing a page"; `Page/Admin/PageRevisionStore.php`; `cms_page_revision` | core | storage | same | seen: demo `ContentScreenTest` |
| Undo | An editor goes back over changes of the content screen (Ctrl+Z), the last thirty per content and language | "Editing a page"; `cms_content_step` | core | storage | same | seen: demo `ContentScreenTest`, `DbalContentStepRowsTest` |
| Redo | An editor plays undone changes again (Ctrl+Shift+Z or Ctrl+Y); a stale step is refused | "Editing a page"; `cms_content_step` | core | storage | same | seen: demo `ContentScreenTest` |
| Move a page to the bin | A deleted page goes to the bin with everything under it, its addresses released | "Editing a page"; `/admin/cms/pages/{id}/delete`; `cms_page` | core | access, addresses | same | seen: demo `PageScreenTest` (`PageScreenContract`, 8G1), `PageWriterTest` |
| Bin list and search | CMS > Pages > Bin lists deleted pages with date and time left, with the same search box | "Editing a page"; `/admin/cms/pages/trash`; `cms_page` | core | storage | same | seen: demo `PageScreenTest` (`PageScreenContract`, 8G2) |
| Restore from the bin | An editor puts a page back with what was nested under it; a page whose parent is binned waits for it | "Editing a page"; `/admin/cms/pages/{id}/restore`; `cms_page`, `cms_page_i18n` | core | addresses, storage | same | in part: demo `PageScreenTest` (`PageScreenContract`, 8G2), `PageWriterTest` |
| Bin retention | The bin empties itself after `trash_retention_days` (30), and 0 keeps everything until asked | "Editing a page"; `Page/TrashRetention.php`; `trash_retention_days` | core | settings | same | seen: demo `TrashPurgeTest` |
| Purge with the Thelia purge command | The bin is emptied by `maintenance:purge`, the command a site already schedules | "Editing a page"; `Page/TrashPurgeListener.php`, `Page/TrashPurger.php`; `maintenance:purge` | Thelia adapter | storage, addresses | no: needs a scheduled command | seen: Thelia `MaintenancePurgeTest`, `TrashMaintenanceTest` |
| Purge on demand | An administrator empties the expired bin from the command line | "Editing a page"; `Page/PurgeTrashCommand.php`; `thelia_cms:pages:purge-trash` | core | storage | same | seen: demo `TrashPurgeTest` |
| Purge dry run | The same command lists what would go with `--dry-run` and deletes nothing | "Editing a page"; `Page/PurgeTrashCommand.php`; `thelia_cms:pages:purge-trash` | core | none | same | seen: demo `TrashPurgeTest` |

### Addresses
| Feature | What it does | Where today | Lands in | Needs | Symfony host | Proof (8E) |
|---|---|---|---|---|---|---|
| Slug per language | A page has one slug per language, the last segment of its address | "Addresses"; `Page/CmsUrlService.php`; `cms_page_i18n` | core, with a Thelia part: the rewriting table | addresses, languages, storage | same | seen: demo `DbalPageAddressesTest`; Thelia `TheliaPageAddressesTest` |
| Slug derived from the title | An empty slug is built from the title, accents transliterated and lowercased | "Addresses"; `Page/PageSlugSource.php` | core | none | same | in part: demo `PageWriterTest` |
| Ancestors prefixed | The slugs of the ancestors are prefixed to the address of a page automatically | "Addresses"; `Page/CmsUrlService.php`; `rewriting_url` | core, with a Thelia part: the rewriting table | addresses, storage | same | seen: demo `PageWriterTest`; Thelia `PageAddressTest` |
| Address shown before saving | The edit form shows the address a slug would get, without writing | not in the README; `Page/AddressProposal.php`; `/admin/cms/pages/address-proposal` | core | addresses | same | seen: browser 2026-12-06 |
| Fixed address | A page keeps in a language a whole address that does not follow the tree, `.html` included | "Fixed addresses"; `Page/FixedAddressException.php`; `cms_page_i18n` | core | addresses | same | seen: browser 2026-12-06 |
| Fixed address check | The form checks a fixed address against what other objects answer on | not in the README; `/admin/cms/pages/fixed-address-check` | core | addresses | same | seen: browser 2026-12-06 |
| Address taken over from another object | An address held by a redirection or an obsolete row goes to the page; one held by another object is refused | "Fixed addresses"; `Page/CmsUrlService.php`; `rewriting_url` | core, with a Thelia part: the rewriting table | addresses, storage | same | seen: demo `DbalPageAddressesTest`; Thelia `TheliaPageAddressesTest`, `PageAddressTest` |
| Move re-addresses the branch | Moving a page rewrites the address of every descendant in every language, in the save transaction | "Moving a page"; `Page/CmsUrlService.php`; `rewriting_url` | core | addresses, storage | same | in part: demo `PageWriterTest` |
| Rename keeps a 301 | Renaming a page keeps its previous address as a 301, descendants included | "Addresses"; `Page/CmsUrlService.php`; `rewriting_url` | core | addresses, storage | same | in part: demo `DbalPageAddressesTest`, `PageServingTest` |
| First address from a translation | A language with no address gets one from the translated title, under the parent address in that language | "Addresses"; `Page/Admin/PageHeaderTranslator.php` | core | addresses, languages, storage | same | in part: demo `PageWriterTest` |
| Addresses kept on the page | Each slug is stored on the page so a deactivation and reactivation restore the same addresses | "Addresses"; `cms_page_i18n`, `rewriting_url` | core, with a Thelia part: the rewriting table | addresses, storage | same | in part: demo `DbalPageRowsTest`; Thelia `PageAddressRemovalCallersTest`, `PageAddressTest` |
| Reserved first segments | A slug such as `admin`, `api`, `assets`, `search` or `robots.txt` is refused | "Addresses"; `Page/ReservedSlugException.php`, `Vitrine/ReservedPaths.php` | core | addresses | same | seen: browser 2026-12-06 |
| Trailing slash 301 | An address of a page with a trailing slash answers 301 to the form without it, on the request | "Trailing slashes"; `Vitrine/TrailingSlashRedirectListener.php` | core | addresses | same | seen: demo `PageServingTest` |
| Redirect only when the page answers | The 301 only happens if the page is published, visible and inside its window; other views are left alone | "Trailing slashes"; `Vitrine/RewrittenAddressReachability.php` | core, with a Thelia part: the rewriting lookup | addresses, storage | same | in part: demo `PageAddressListenerTest`; Thelia `TrailingSlashRedirectTest` |
| Address in other languages | A theme gets the page in each language it exists in, for a language switcher | "Twig functions"; `Locale/AlternateUrls.php`; `cms_page_alternates` | core | addresses, languages, settings, storage | same | seen: demo `DefaultPageTest`, `PageServingTest` |

### Page types, templates, fields and tags
| Feature | What it does | Where today | Lands in | Needs | Symfony host | Proof (8E) |
|---|---|---|---|---|---|---|
| Page type | A page has one type that chooses its template; the type `default` always exists | "Page types"; `Page/PageTypeRepository.php`; `cms_page_type` | core | storage | same | seen: demo `DbalPageTypeRowsTest`, `PageTypeScreenTest` |
| Type code | A type is identified by a code of lowercase letters, digits and single hyphens | "Page types"; `Page/PageTypeCode.php`; `cms_page_type` | core | none | same | seen: demo `PageTypeScreenTest`, `PageTypeCodeTest` |
| Type name per language | A type is named and described in each language | "Templates of pages"; `Page/Admin/CmsPageType.php`; `cms_page_type_i18n` | core | languages, storage | same | seen: demo `PageTypeScreenTest` |
| Page templates screen | CMS > Page templates lists the types and says which template each gets | "Page types"; `Page/PageTemplateSource.php`; `/admin/cms/settings` | core | access, theme | same | seen: demo `PageTypeScreenTest` |
| Delete a type | A type is deleted unless a page, the bin included, has it; its model page goes with it | "Page types"; `Page/PageTypeWriter.php`, `Page/PageTypeInUseException.php` | core | storage, addresses | same | seen: demo `PageTypeScreenTest` |
| Template lookup | A page renders with the typed template of the theme, then of the module, then the generic one | "Page types"; `Page/PageTemplateResolver.php`; `cmspage-{type}.html.twig` | core, with a Thelia part: the theme template lookup | theme | same | in part: demo `DefaultPageTest`; Thelia `PageTypeTest`, `PageOutsideFlexyTest` |
| Type class on the body | The fallback template puts `cms-page--{type}` on the body | "Page types"; `templates/front/cmspage.html.twig` | core | theme | same | seen: demo `DefaultPageTest` |
| Level 1 title drawn by the template | Every template draws the title as the level 1 heading above the sections | "Page types"; `templates/front/cmspage.html.twig` | core | theme | same | seen: demo `DefaultPageTest` |
| Flexy page template | The Flexy theme lays a page out like a content, with its heading band and the fields of its type | "Page types"; `templates/frontOffice/flexy/cmspage.html.twig` | Thelia adapter | theme | no: needs a default theme | seen: Thelia `PageTemplateTest`, `TitleBandTest` |
| Page hooks for modules | A module adds markup on `cmspage.top`, `cmspage.content.before`, `cmspage.content.after` and `cmspage.bottom` | "Page types"; `templates/front/cmspage.html.twig` | Thelia adapter | none | same (places of the theme) | in part: demo `DefaultPageTest` |
| Type brief | A type has a brief with a tone and an audience that the generator reads before every page brief | "Templates of pages"; `cms_page_type` | core | AI | same | seen: demo `TypedPageGenerationTest` (`PageGenerationContract`, 8G5), `PageTypeScreenTest` |
| Type writing instructions | A type has free markdown rules the generator reads for each of its pages | "Templates of pages"; `cms_page_type` | core | AI | same | seen: demo `TypedPageGenerationTest` (`PageGenerationContract`, 8G5), `PageTypeScreenTest` |
| Declare fields | A type declares fields: whole number, decimal, duration, short or long text, yes or no, word from a list, date | "Templates of pages"; `Page/Field/FieldDefinitions.php`, `Page/Field/FieldKind.php`; `cms_page_type` | core | storage | same | seen: demo `PageTypeScreenTest` |
| Field options | A field has a code, a label per language, a unit, bounds, and may be per language or required | "Templates of pages"; `Page/Field/FieldDefinition.php` | core | languages | same | seen: demo `PageTypeScreenTest` |
| Fields tab of a page | An editor fills the values of a page in the Fields tab; invalid values are refused | "Templates of pages"; `Page/Field/PageFields.php`, `Page/Field/InvalidFieldsException.php`; `cms_page.fields`, `cms_page.translated_fields` | core | storage | same | seen: browser 2026-12-06 |
| Generator writes fields | The generator writes the field values along with the content | "Templates of pages"; `Page/Field/PageFields.php` | core | AI, storage | same | seen: demo `TypedPageGenerationTest` (`PageGenerationContract`, 8G5) |
| Model page | A type has a model page of demo content, never published and not listed | "Templates of pages"; `Page/Admin/CmsPageWriter.php`; `cms_page` | core | storage, AI, languages, addresses, settings | same | in part: demo `PageScreenTest` (`PageScreenContract`, 8G3), `PageTypeScreenTest`, `DbalPageListRowsTest` |
| Start a page from a template | An editor copies the model of a type, with content and field values, under a typed title | "Templates of pages"; `/admin/cms/pages/from-type` | core | access, storage | same | seen: browser 2026-12-06 |
| Raw field values in a theme | A theme reads `cms_page.fields.<code>` | "Templates of pages"; `Page/PublishedPage.php` | core | theme | same | seen: demo `PublishedPagesTest` (`PublishedPagesContract`, 8G5) |
| Labelled field values in a theme | A theme lists the fields holding a value, labelled for a visitor | "Templates of pages"; `cms_page_fields` | core | theme | same | seen: demo `DefaultPageTest`, `CmsFunctionsTest` |
| Pages of a type in a theme | A theme lists the online pages of a type, model left out, sorted, filtered and cut | "Templates of pages"; `Page/PageListQuery.php`, `Page/PublishedPageRepository.php`; `cms_pages_of_type` | core | theme, media library, storage | same | seen: demo `PublishedPagesTest` (`PublishedPagesContract`, 8G5), `CmsFunctionsTest` |
| Pages of a type section | An editor places the list of pages of a type in a page, rendered on every visit | "Templates of pages"; `templates/front/partials/page-list.html.twig`; `Partial:cms-page-list` | core, with a Thelia part: the partial of the theme | theme | same | seen: Thelia `PageTemplateTest`; browser 2026-12-06 |
| Type heading data | A theme reads the code, title and description of a type for the heading of a list | "Twig functions"; `cms_page_type` | core | theme, languages | same | in part: demo `CmsFunctionsTest` |
| Image attributes of a card | A theme prints width, height, srcset and sizes on the image of a card | "Templates of pages"; `cms_image_attributes` | core | media library, theme | same | in part: demo `CmsFunctionsTest` |
| Add a tag | An editor adds a tag with a name shown as it is in every language | "Tags"; `Page/Admin/CmsTagAdminController.php`; `/admin/cms/tags`; `cms_tag` | core | access, storage | same | seen: demo `TagScreenTest` |
| Edit a tag | An editor renames a tag or changes its colors | "Tags"; `Page/Admin/CmsTagAdminController.php`; `/admin/cms/tags/{id}`; `cms_tag` | core | access, storage | same | seen: demo `TagScreenTest` |
| Delete a tag | Deleting a tag leaves its pages without one; the screen says how many | "Tags"; `Page/Admin/CmsTagAdminController.php`; `cms_tag` | core | access, storage | same | seen: demo `TagScreenTest` |
| Tag background color | A tag has a free background as a `#rrggbb` code, grey without one | "Tags"; `Page/PageTagColor.php`; `cms_tag` | core | none | same | seen: demo `TagScreenTest` |
| Tag text color | The text color is chosen or left to contrast, black or white by WCAG 2 luminance | "Tags"; `Page/PageTagColor.php`; `cms_tag` | core | none | same | in part: demo `TagScreenTest` |
| Pages of a tag in a theme | A theme lists the online pages of a tag, newest first, with tag colors | "Tags"; `Page/PublishedPageRepository.php`; `cms_pages_tagged` | core | theme, media library, storage | same | seen: demo `PublishedPagesTest` (`PublishedPagesContract`, 8G5) |
| Tag of the served page | A template reads `cms_page.tag`, and modules on `cmspage.*` read `page.tag` | "Tags"; `Page/PublishedPage.php` | core | theme | same | seen: demo `PublishedPagesTest` (`PublishedPagesContract`, 8G5) |
| Types and tags travel with the site | Page types and tags are exported and imported, an import creating the missing ones | "Page types", "Tags"; `ImportExport/Step/PageTypesStep.php`, `ImportExport/Step/PageTaxonomy.php` | core | storage, languages | same | seen: demo `SiteRoundTripTest`; Thelia `PageTagTest` (2026-12-28) |

### Documents of a page
| Feature | What it does | Where today | Lands in | Needs | Symfony host | Proof (8E) |
|---|---|---|---|---|---|---|
| Documents tab | The tab lists the files a page offers to download; it is inactive until the page is saved | "Documents of a page"; `templates/backOffice/default-twig/pages/_documents.html.twig`; `cms_page_document` | core | access | same | in part: demo `PageScreenTest` |
| Add documents | An editor adds several files to a page at once, saved at once, draft or not | "Documents of a page"; `Page/Admin/CmsPageDocumentController.php`; `cms_page_document` | core | access, storage, languages | same | seen: demo `PageScreenTest` |
| Describe a document | An editor sets the title and description of a file per language; no title shows the original name | "Documents of a page"; `Page/Admin/CmsPageDocumentController.php`; `cms_page_document_i18n` | core | languages, storage, access | same | seen: demo `PageScreenTest` |
| Order documents | An editor orders the files of a page | "Documents of a page"; `Page/Admin/CmsPageDocumentController.php`; `cms_page_document` | core | storage, languages, access | same | seen: demo `PageScreenTest` |
| Delete a document | An editor removes a file, which takes the DELETE right | "Documents of a page"; `Page/Admin/CmsPageDocumentController.php`; `cms_page_document` | core | access, storage, languages | same | seen: demo `PageScreenTest` (`PageDocumentScreenContract`, 8G4) |
| Accepted file types | Only pdf, doc, docx, xls, xlsx, ppt, pptx, odt, zip and txt pass; html, svg and php are refused | "Documents of a page"; `Page/Document/PageDocumentFormat.php`, `Page/Document/PageDocumentRefusal.php` | core | none | same | in part: demo `PageScreenTest` |
| Extension and detected type agree | A file whose detected type disagrees with its extension is refused | "Documents of a page"; `Page/Document/PageDocumentUpload.php` | core | storage | same | seen: browser 2026-12-06 |
| Upload size | The size is bounded by the PHP settings only | "Documents of a page"; `Page/Document/PageDocumentSize.php` | core | none | same | in part: demo `PageScreenTest` (`PageDocumentScreenContract`, 8G4); browser 2026-12-06, in part |
| Document storage | Files are named by slug, eight hex characters and extension, under `local/media/documents/cms-page/` | "Documents of a page"; `Page/Document/PageDocumentStorage.php` | core | storage | same | in part: demo `SiteFilesTest`, `PageScreenTest` |
| Download a document | A visitor gets a file on `/cms/documents/{id}/{file}`; a bad name, binned page or missing file answers 404 | "Documents of a page"; `Page/Document/PageDocumentDelivery.php`; `/cms/documents/{id}/{file}` (`cms.page_document`) | core | storage | same | seen: demo `PageScreenTest` (`PageDocumentScreenContract`, 8G4), `PublicRoutesTest` |
| Safe delivery headers | A document is sent with nosniff and a sandbox policy; pdf and txt open in the tab, others download | "Documents of a page"; `Page/Document/PageDocumentDelivery.php` | core | none | same | seen: browser 2026-12-06 |
| Document cache headers | A document is cacheable five minutes with ETag and Last-Modified | "Documents of a page"; `Page/Document/PageDocumentDelivery.php` | core | none | same | seen: browser 2026-12-06 |
| Document list in a theme | A theme gets the documents of a page as data, read when the page is served | "Documents of a page"; `Page/Document/PageDocumentLinks.php`; `cms_page_documents` | core | theme | same | seen: demo `CmsFunctionsTest`, `DbalPageDocumentsTest` |
| Document block in a theme | A theme draws the list with a block, overridable by `cms-page-documents.html.twig`, called by the Flexy and generic templates | "Documents of a page"; `Page/Document/PageDocumentBlock.php`; `cms_page_documents_block` | core | theme | same | in part: demo `DefaultPageTest` |
| Documents copied on duplication | Duplicating a page or starting one from a model copies the files too | "Documents of a page"; `Page/Document/PageDocumentWriter.php` | core | storage | same | seen: browser 2026-12-06 |
| Documents removed with the page | Emptying the bin or deleting a type removes the files after the commit | "Documents of a page"; `Page/TrashPurger.php` | core | storage, addresses | same | seen: demo `TrashPurgeTest` |

### Previews
| Feature | What it does | Where today | Lands in | Needs | Symfony host | Proof (8E) |
|---|---|---|---|---|---|---|
| Signed draft link | A client without an account opens the draft of a page for 72 hours; an unsigned or expired link is a 404 | "Editing a page"; `Preview/PreviewLink.php`, `Preview/CmsPagePreviewController.php`; `/cms-preview/{id}/{locale}/{expires}/{signature}` (`cms.page.preview`) | core | theme | same | seen: demo `PagePreviewTest` |
| Draft never indexed or cached | The preview is `noindex` and `no-store` | "Editing a page"; `Preview/CmsPagePreviewController.php` | core | none | same | seen: demo `PagePreviewTest` |
| Preview width | A list sets the preview to a breakpoint read from the `--breakpoint-*` tokens of the theme | "Editing a page"; `templates/backOffice/default-twig/` | core, with a Thelia part: breakpoints read from the Flexy tokens | theme | no: needs a default theme | in part: Thelia `ItemContentScreenTest`, `ComponentPreviewTest`, `PreviewWidthsTest` |
| Whole page or content only | Two buttons switch the preview and its link between whole page and content only (`?content=1`) | "Editing a page"; `Preview/PreviewLink.php` | core | theme | same | in part: demo `PagePreviewTest`; Thelia `SectionEditScreenTest` |
| Content-only template | A theme draws the content-only preview with `cms-page-content-preview.html.twig` | "Editing a page"; `templates/front/cms-page-content-preview.html.twig` | core | theme | same | in part: demo `PagePreviewTest` |
| Component preview | A signed link draws a candidate or kept component alone in the theme for one hour | not in the README; `Preview/ComponentPreviewController.php`, `Preview/ComponentPreviewLink.php`; `/cms-component-preview/{subject}/{locale}/{expires}/{signature}` (`cms.component.preview`) | core | theme | same | seen: demo `ComponentPreviewTest` |
| Catalogue item preview | A signed link shows the draft document of a product, category, content or folder | not in the README; `Preview/ItemPreviewController.php`, `Preview/ItemPreviewLink.php`; `/cms-preview/item/{type}/{id}/{locale}/{expires}/{signature}` (`cms.item.preview`) | Thelia adapter | theme | no: shop only | in part: Thelia `ItemContentScreenTest`, `ItemDraftResponseTest` |

### Site modes: showcase, maintenance, 404
| Feature | What it does | Where today | Lands in | Needs | Symfony host | Proof (8E) |
|---|---|---|---|---|---|---|
| Showcase mode switch | An administrator turns the site into a showcase site and back, one save away | "Showcase mode, maintenance and the 404"; `site_mode` | Thelia adapter | settings | no: shop only | seen: Thelia `SettingsScreenTest` |
| Shop paths closed | A showcase site answers 404 on `/cart`, `/order` and `/checkout` | "Showcase mode, maintenance and the 404"; `Vitrine/ShopRoutesListener.php` | Thelia adapter | none | no: shop only | seen: Thelia `ShopRoutesTest` |
| CMS first in the menu | A showcase site moves CMS to the top of the back-office menu | "Showcase mode, maintenance and the 404"; `Hook/CmsSideNavHook.php` | Thelia adapter | access, theme | no: shop only | in part: Thelia `HiddenScreensTest`, `FolderNavigationTest` |
| Editor profile | Saving showcase mode creates an Editor profile (pages, menus, media, forms, news; no shop, settings or free HTML), never touched again | "Showcase mode, maintenance and the 404"; `Settings/EditorProfileSeeder.php` | Thelia adapter | access, languages, storage | no: shop only | seen: Thelia `SettingsScreenTest`, `PagePublishRightTest` |
| Showcase flag for themes | A theme asks whether the site is a showcase | "Twig functions"; `cms_is_showcase` | Thelia adapter | settings | no: shop only | seen: Thelia `CmsExtensionTest` |
| Maintenance 503 | The site answers 503 with `Retry-After`, addresses that do not resolve included | "Showcase mode, maintenance and the 404"; `Vitrine/MaintenanceListener.php`; `maintenance_active` | core | settings, languages, access | same | seen: demo `PageServingTest`, `MovedListenersTest` |
| Maintenance allow list | IP addresses and ranges keep seeing the site while it is closed | "Showcase mode, maintenance and the 404"; `Vitrine/MaintenanceListener.php`; `maintenance_allowlist` | core | settings, languages, access | same | in part: demo `ClosedSiteSignedInTest` |
| Maintenance for signed-in administrators | An administrator already signed in browses the site normally while it is closed, and the back office stays reachable | "Showcase mode, maintenance and the 404"; `Vitrine/MaintenanceListener.php` | core | access, languages | same | seen: demo `ClosedSiteSignedInTest` |
| Maintenance page | The page shown is a CMS page, or a plain page of the module when it is not published in the language | "Showcase mode, maintenance and the 404"; `Vitrine/MaintenanceListener.php`; `maintenance_page_id` | core | settings, theme, languages, access | same | seen: demo `MovedListenersTest`; browser 2026-12-06 |
| Editable 404 | An address that does not exist serves a CMS page with the 404 status | "Showcase mode, maintenance and the 404"; `Vitrine/NotFoundPageListener.php`; `404_page_id` | core | settings, theme, languages | same | seen: demo `PageServingTest` |
| Folders menu hidden | The Folders section of the back-office menu is hidden and the CMS section links to the folders | "Permissions"; `Navigation/NavigationSectionVoter.php` | Thelia adapter | theme | no: shop only | seen: Thelia `FolderNavigationTest` |

### Dashboard, documentation and notices
| Feature | What it does | Where today | Lands in | Needs | Symfony host | Proof (8E) |
|---|---|---|---|---|---|---|
| Showcase dashboard block | The back-office home shows messages of thirty days, online and draft pages, completeness per language and the five last changed pages, only in showcase mode and for those who may see pages | "Dashboard"; `Dashboard/ShowcaseStats.php`, `Hook/CmsDashboardHook.php`; `cms_page_content` | core, with a Thelia part: the dashboard hook | access, languages, storage, theme | no: shop only | in part: Thelia `ShowcaseDashboardScreenTest`, `ShowcaseStatsTest` |
| Sample text warning | The page list and the dashboard name online pages still holding the sample text, as a link to the page and language | "Pages online with the example text on them"; `Page/SampleTextPageFinder.php`; `cms_page_content` | core | languages, storage | same | in part: demo `PageScreenTest`; Thelia `ShowcaseDashboardScreenTest`, `SampleTextPageFinderTest` |
| Accessibility warning | The list and dashboard name online pages with an image nobody described or a link saying nothing | not in the README; `Page/PublishedAccessibilityFinder.php` | core | media library, storage | same | in part: demo `PageScreenTest`; Thelia `AccessibilityWarningScreensTest`, `PublishedAccessibilityFinderTest` |
| Documentation for editors | CMS > Documentation explains each screen and setting, in French or English after the back-office language | "Documentation for editors"; `Documentation/CmsDocumentationController.php`; `/admin/cms/documentation` | core | languages | same | in part: demo `DocumentationScreenTest`; Thelia `DocumentationScreenTest` |
| Documentation summary | The summary is read off the section ids and headings of the text, the same in every language | "Documentation for editors"; `Documentation/DocumentationLink.php` | core | access | same | in part: demo `DocumentationScreenTest` |
| Link to the documentation | Each CMS screen links to the section that explains it, by its route name | "Documentation for editors"; `Hook/CmsDocumentationLinkHook.php` | core, with a Thelia part: the hook above the screen | theme | same | in part: demo `CmsDocumentationLinkHookTest`; Thelia `DocumentationScreenTest` |
| Existing contents notice on the Pages screen | A shop with contents is told they stay in Folders and nothing is converted, until somebody closes the notice | "Installation"; `Notice/NativeContentNotice.php`; `native_content_notice_dismissed` | Thelia adapter | settings, storage | no: shop only | seen: Thelia `NativeContentNoticeTest` |
| Close the notice | Somebody with the right to change pages closes the notice for the whole shop | "Installation"; `Notice/NativeContentNoticeController.php`; `/admin/cms/pages/native-content-notice/dismiss` | Thelia adapter | access | no: shop only | seen: Thelia `NativeContentNoticeTest` |
| Existing contents notice on the console | The same line is written at the end of `module:activate`, `module:post-activate-all` and `thelia:demo:import` | "Installation"; `Notice/NativeContentConsoleNotice.php` | Thelia adapter | none | no: shop only | in part: Thelia `NativeContentNoticeTest` |
| Permission resources | Nine resources are seeded on activation with no access, opened per profile | "Permissions"; `Security/CmsResources.php`; `admin.cms.page` | core, with a Thelia part: the Thelia resources and profiles | access | no: needs Symfony Security attributes | in part: Thelia `AdminResourcesUpdateTest` |
| Every admin route guarded | Every route under `/admin/cms` is held to the resource of its section | "Permissions"; `Security/CmsAdminGuard.php` | core | access | same | in part: demo `PageScreenTest`, `MediaScreenTest`, `MenuScreenTest`, … |
| Split rights keep access | A right split off an older one starts with the access each profile had | "Permissions"; `TheliaCMS.php` (`seedAdminResources`) | Thelia adapter | access, languages, addresses, settings, storage | no: needs profiles | seen: Thelia `AdminResourcesUpdateTest` |

### Moving content between sites
| Feature | What it does | Where today | Lands in | Needs | Symfony host | Proof (8E) |
|---|---|---|---|---|---|---|
| Export a site | One file, JSON or ZIP, holds the page tree, content, catalogue documents, components, menus, forms and settings | "Moving content between sites"; `ImportExport/SiteExporter.php`, `ImportExport/ExportCommand.php`; `openstudio_cms:export` | core, with a Thelia part: catalogue documents | storage, settings, media library, languages | same | seen: demo and Thelia `SiteRoundTripTest`, `TransferCommandsTest`, `SiteTransferScreenTest`; Thelia `SiteExportOrderTest`, `ItemContentRoundTripTest` (2026-12-28) |
| Import a site | An import adds what is missing and leaves what exists, counting and naming it | "Moving content between sites"; `ImportExport/SiteImporter.php`, `ImportExport/ImportCommand.php`; `openstudio_cms:import` | core, with a Thelia part: catalogue step | storage | same | seen: demo and Thelia `SiteRoundTripTest`, `SiteTransferScreenTest`; demo `SiteOfAShopTest`; Thelia `CatalogueContentsImportTest` (2026-12-28) |
| Import with replace | `--replace` overwrites what exists | "Moving content between sites"; `ImportExport/ImportOptions.php`; `openstudio_cms:import` | core | storage | same | seen: demo `SiteTransferScreenTest`, `SiteComponentTransferTest`; Thelia `CatalogueContentsImportTest`, `SiteComponentImportTest` (2026-12-28) |
| Import with settings | `--with-settings` applies the settings, never by surprise | "Moving content between sites"; `ImportExport/Step/SettingsStep.php`; `openstudio_cms:import` | core | settings | same | seen: demo and Thelia `SiteRoundTripTest` (2026-12-28) |
| Import custom code | `--allow-custom-code` keeps iframes, the equivalent of the custom code right | "Moving content between sites"; `ImportExport/ImportOptions.php`; `openstudio_cms:import` | core | access | same | seen: demo and Thelia `HostileImportTest` (2026-12-28) |
| Imported markup filtered | Markup of pages and items, drafts included, goes through the publication filter | "Moving content between sites"; `ImportExport/Step/ImportedContent.php` | core | none | same | seen: demo and Thelia `HostileImportTest` (2026-12-28) |
| Images | A ZIP brings the images, the videos and the documents of the pages; a JSON file names the images, and the report names those missing | "Moving content between sites"; `ImportExport/MediaReferences.php`, `ImportExport/Step/MediaStep.php` | core | media library, storage | same | seen: demo and Thelia `SectionMediaTransferTest`, `SiteArchiveTest` (2026-12-28) |
| Menus by language | A menu is matched on its code and locale; one for a missing language is named and left out | "Moving content between sites"; `ImportExport/Step/MenusStep.php`; `cms_menu` | core, with a Thelia part: the entries that point to a shop | languages, storage | same | seen: demo and Thelia `ImportStructureTest`; Thelia `LocaleMenuTest` (2026-12-28) |
| Documents of catalogue items | The document of an item goes on the item with the same reference or address; unknown items are named | "Moving content between sites"; `ImportExport/Step/CatalogueContentsStep.php`; `cms_item_content` | Thelia adapter | storage | no: shop only | seen: Thelia `CatalogueContentsImportTest` |
| Components checked | A component of the file is checked as if just generated; one refused is left out | "Moving content between sites"; `ImportExport/Step/ComponentsStep.php`; `cms_component` | core | storage | same | seen: demo `SiteComponentTransferTest`, `HostileImportTest`; Thelia `SiteComponentImportTest` (2026-12-28) |
| Forms checked | A form keeps its code, recipients and retention only when its screen would accept them | "Moving content between sites"; `ImportExport/Step/FormsStep.php`; `cms_form` | core | storage | same | seen: demo and Thelia `HostileImportTest` (2026-12-28) |
| Format version | The file is format version 3 (4 with the header zone); an older module refuses it, an older file imports | "Moving content between sites"; `ImportExport/ExportFormat.php` | core | none | same | seen: demo `HeaderZoneTransferTest`; unit `SiteDocumentTest`; Thelia `KindRoundTripTest` (2026-12-28) |
| Import report | The report counts what was imported, kept, left out or missing, each named | "Moving content between sites"; `ImportExport/ImportReport.php` | core | none | same | seen: demo and Thelia `SiteTransferScreenTest`; unit `ImportReportTest` (2026-12-28) |
| All or nothing | The import runs in one transaction; a broken file leaves the site as it was | "Moving content between sites"; `ImportExport/SiteImporter.php` | core | storage | same | seen: demo and Thelia `ImportUnitOfWorkTest` (2026-12-28) |

### Install, update and commands
| Feature | What it does | Where today | Lands in | Needs | Symfony host | Proof (8E) |
|---|---|---|---|---|---|---|
| Rewriting required | The module refuses to activate with URL rewriting off | "Compatibility"; `TheliaCMS.php` (`preActivation`); `rewriting_enable` | Thelia adapter | languages, addresses, settings, storage | no: install step of the bundle | in part: none |
| Full-text search required | The module refuses to activate without a native FULLTEXT index | "Compatibility"; `TheliaCMS.php` (`assertFullTextSearchIsAvailable`) | Thelia adapter | languages, addresses, settings, storage | no: install step of the bundle | in part: none |
| Schema installed on activation | Activation creates the tables from `Config/TheliaMain.sql` and plays every update file | "Installation"; `TheliaCMS.php` (`postActivation`); `cms_page` | Thelia adapter | storage, languages, addresses, settings | no: migrations of the bundle | in part: Thelia `SchemaInstallTest`, `ModuleLifecycleTest` |
| Search index created | Activation adds the FULLTEXT index on the search table | "Installation"; `TheliaCMS.php` (`createSearchIndex`); `cms_page_search` | Thelia adapter | storage, languages, addresses, settings | no: install step of the bundle | in part: Thelia `PropelPageSearchRowsTest`, `StorageSchemaTest` |
| Access resources seeded | Activation seeds the access resources with no access granted | "Installation"; `TheliaCMS.php` (`seedAdminResources`) | Thelia adapter | access, languages, addresses, settings, storage | no: needs Symfony Security attributes | in part: Thelia `AdminResourcesUpdateTest` |
| Page addresses generated | Activation generates the addresses of every page in every language | "Installation"; `TheliaCMS.php` (`regenerateRewrittenUrls`); `rewriting_url` | Thelia adapter | addresses, languages, settings, storage | no: install step of the bundle | seen: Thelia `ModuleLifecycleTest`, `KindGuardsTest` |
| Main and footer menus seeded | Activation creates two empty menus a theme expects: `main` and `footer` | "Installation"; `Install/MenuSeeder.php`; `cms_menu`, `cms_menu_i18n` | core | languages, storage | no: created at the activation of the Thelia module (8E) | listed: none |
| Legal pages seeded | Four unpublished legal pages (legal notice, privacy policy, cookies, accessibility statement) are created in every active language that has a text | "Installation"; `Install/LegalPagesSeeder.php`; `cms_page` | core | languages, storage | no: created at the activation of the Thelia module (8E) | listed: Thelia `PageSeedersTest` |
| Legal page sample texts | The sample intro and section titles exist in English and French, shared by the seeder and the publication refusal | "Installation"; `Install/LegalPageTemplates.php` | core | languages | no: created at the activation of the Thelia module (8E) | listed: demo `PageScreenTest`; Thelia `PageSeedersTest`, `PlaceholderContentCheckerTest` |
| Example home page seeded | A site with no page gets a published example home page, French and English, set as home | "Installation"; `Install/HomePageSeeder.php`; `home_page_id` | core | languages, storage, settings | no: created at the activation of the Thelia module (8E) | listed: Thelia `SchemaInstallTest`, `PageSeedersTest` |
| Seeding only on an empty site | A site that already has pages gets neither the home page nor the legal pages | "Installation"; `TheliaCMS.php` (`postActivation`) | core | storage, languages, addresses, settings | no: created at the activation of the Thelia module (8E) | listed: Thelia `SchemaInstallTest`, `PageSeedersTest` |
| Update files | An update plays the `Config/update/*.sql` files between two versions, only where the schema exists | "Installation"; `TheliaCMS.php` (`update`, `migrationsBetween`); `Config/update/` | Thelia adapter | storage, languages, addresses, settings | no: migrations of the bundle | seen: Thelia `ModuleLifecycleTest`, `MigrationSelectionTest` |
| Update of old page types | The update to 1.2.0 turns the three former layouts into the types `default`, `full-width` and `landing` | "Page types"; `Config/update/1.2.0.sql`; `cms_page_type` | Thelia adapter | storage | no: Thelia history only | seen: Thelia `PageTypeMigrationTest` |
| Update of tag colors | The update to 2.7.0 turns the six former tag names into color codes | "Tags"; `Config/update/2.7.0.sql`; `cms_tag` | Thelia adapter | storage | no: Thelia history only | seen: Thelia `TagFreeColorMigrationTest` |
| Update of the content model | The update to 2.0.0 puts 1.x pages back to draft and keeps their old markup in legacy tables | not in the README; `Config/update/2.0.0.sql`; `cms_legacy_page_content`, `cms_legacy_page_revision` | Thelia adapter | storage | no: Thelia history only | seen: Thelia `ContentMigrationTest` |
| Deactivation | Deactivating removes the rewritten addresses the module owns so the site answers 404, and reactivating puts them back | "Installation"; `TheliaCMS.php` (`preDeactivation`); `rewriting_url` | Thelia adapter | addresses, languages, settings, storage | no: Thelia module life cycle | seen: Thelia `ModuleLifecycleTest`, `PageAddressRemovalCallersTest` |
| Publish command | Drafts go online through the same pipeline as the button | "Publishing from the command line"; `Page/PublishPagesCommand.php`; `thelia_cms:publish` | core | storage, settings | no: a command of the Thelia adapter (8E) | listed: Thelia `PublishPagesCommandTest` |
| Publish selection | `--page` names pages, `--all` takes every draft not in the bin | "Publishing from the command line"; `Page/PublishPagesCommand.php`; `thelia_cms:publish` | core | storage | no: a command of the Thelia adapter (8E) | listed: Thelia `PublishPagesCommandTest` |
| Publish dry run | `--dry-run` lists the page and language pairs and runs the same refusals | "Publishing from the command line"; `Page/PublishPagesCommand.php`; `thelia_cms:publish` | core | storage | no: a command of the Thelia adapter (8E) | listed: Thelia `PublishPagesCommandTest` |
| Render drafts again | Drafts are rendered again from their documents, publishing nothing, with `--page`, `--all`, `--locale` | "Rendering drafts again"; `Page/RenderPagesCommand.php`; `thelia_cms:render` | core | storage, theme | no: a command of the Thelia adapter (8E) | listed: Thelia `RenderPagesCommandTest` |
| Render what is online again | Published HTML is rewritten from the published documents, with `--all`, `--page`, `--locale`, `--dry-run` | "Rendering what is online again"; `Page/RenderPublishedCommand.php`; `thelia_cms:render-published` | core | storage, theme | no: a command of the Thelia adapter (8E) | listed: Thelia `RenderPublishedCommandTest` |
| Site address for commands | `--url` or the `url_site` setting gives the address of the shop to commands that render links and images | "Rendering drafts again"; `Page/RenderPagesCommand.php`; `thelia_cms:render`, `thelia_cms:publish`, `thelia_cms:generate` | core | settings, storage | no: a command of the Thelia adapter (8E) | listed: Thelia `ConsoleRequestTest`, `KindOfflineTest`, `ZonePageOfflineTest` |
| Custom code kept out of renders | A render that would drop an iframe leaves the page alone and lists it | "Rendering drafts again"; `Page/Admin/DraftRendering.php` | core | access | no: a command of the Thelia adapter (8E) | listed: Thelia `RenderPagesCommandTest`, `DraftRaceTest` |
| Browser checks | Playwright scripts check the tree, the section list and the action bars on a sample site, outside CI | "Tests"; `Tests/Browser/` | core | none | no: scripts written for the sample site of Thelia (8E) | listed: none |
| Accessibility checks | axe-core scans the visitor pages, failing on critical and serious violations | "Tests"; `Tests/Accessibility/` | core | none | no: scripts written for the sample site of Thelia (8E) | listed: none |
| Unit and integration tests | Two PHPUnit suites, one without a database and one against a shop test database | "Tests"; `phpunit.xml.dist`, `phpunit.integration.xml.dist` | core | none | same | seen: none |

## Content, components and writing

### Document and sections of a page
| Feature | What it does | Where today | Lands in | Needs | Symfony host | Proof (8E) |
|---|---|---|---|---|---|---|
| Page as a document | A page is an ordered list of sections, each a component with props, checked on the way in with every problem listed | "Sections"; `Content/Document.php`, `Content/DocumentValidator.php`; `cms_page_content` | core | storage | same | in part: demo `DocumentDrawingTest` |
| Free text section | A piece of markup held at a readable width | "The catalogue"; `Content/RichTextSection.php`; `cms:richtext` | core | none | same | seen: demo `DocumentDrawingTest` |
| Heading section | A heading between sections at h2, h3 or h4, never h1, with a theme style | "Sections"; `Content/HeadingSection.php`; `cms:heading` | core | theme | same | in part: demo `DocumentDrawingTest` |
| Columns section | Two to four columns, each an image over a heading and a short text | "Sections"; `Content/ColumnsSection.php`; `cms:columns` | core | media library | same | seen: demo `DocumentDrawingTest` |
| Highlights section | A band of one to three blocks, picture, title, catchphrase, button, narrow-screen picture | "Header zone"; `Content/HighlightsSection.php`; `cms:highlights` | core | media library | same | seen: browser 2026-12-06 |
| Image section | One picture with caption, four widths, box size, fit, focus and zoom, cropped on the server | not in the README; `Content/ImageSection.php`, `Content/ImageFrame.php`; `cms:image` | core | media library | same | in part: demo `DocumentDrawingTest` |
| Section appearance | Any section gets a background, text colour, room, alignment, drawn in a full-width band | not in the README; `Content/SectionAppearance.php`; `cms-section-styled` | core | none | same | seen: browser 2026-12-06 |
| Prop types | Props are text, html, integer, boolean, choice, image, embed, video, url, items, reference, json | not in the README; `Content/PropType.php`, `Content/PropSchema.php` | core, with a Thelia part (reference to a product) | media library | same, reference to a product is shop only | not seen: Thelia `SiteReferencePropTest`; not checkable in the demonstration host |
| Embedded video facade | A YouTube, Vimeo or Dailymotion video shows a play button and loads only on click | not in the README; `Content/EmbedFacade.php`, `Front/EmbedScript.php`, `Front/EmbedScriptController.php`; `/cms/embed.js` | core | head of a page | same | in part: demo `PublicRoutesTest`, `PlacesTest` |
| Section by code in a theme | A theme draws one section anywhere by its code | "Sections"; `Twig/CmsExtension.php`; `cms_section` | core | theme, languages, settings | same | seen: demo `CmsFunctionsTest` |
| Section catalogue in a theme | A theme or a screen reads the list of offered sections | not in the README; `Twig/CmsExtension.php`; `cms_catalogue` | core | theme, languages, settings | same | seen: demo `CmsFunctionsTest` |
| Section from a module | Another module adds a section by implementing a definition or provider interface | "Components"; `Content/SectionDefinitionInterface.php`, `Content/SectionProviderInterface.php` | core | none | same | unit only: none |

### Content editor
| Feature | What it does | Where today | Lands in | Needs | Symfony host | Proof (8E) |
|---|---|---|---|---|---|---|
| Content screen of a page | One screen for the brief, the sections and a live preview of the draft | "Sections"; `Generation/Admin/ContentController.php`; `/admin/cms/pages/{id}/content` | core | access, languages, AI | same | in part: demo `ContentScreenTest`, `GenerationScreensTest` |
| Add, move, remove, duplicate a section | An editor changes the draft one section at a time | not in the README; `Generation/Admin/ContentController.php` | core | access, AI | same | seen: demo `ContentScreenTest` |
| Edit a section by hand | A drawer shows one field per prop, with pickers, rows, help tooltips and precise room | not in the README; `Generation/Admin/SectionFormBuilder.php`, `Generation/Admin/CmsPageComponentController.php` | core | access, media library, languages, storage | same | in part: demo `ContentScreenTest` |
| Undo and redo | Each change keeps a step, played back only on the draft it left | not in the README; `Content/Editing/ContentSteps.php`; `cms_content_step` | core | storage, access | same | seen: demo `ContentScreenTest` |
| Previous drafts | A replaced draft stays available to put back | not in the README; `Content/Editing/RevisionStore.php`, `Content/Editing/RestorableDraft.php`; `cms_page_revision` | core | storage | same | seen: demo `ContentScreenTest` |
| Draft and publication per language | Each language has its own draft and published document | "The content of a catalogue item"; `Content/Editing/ContentWriter.php`; `cms_page_content` | core | languages, storage, AI, access | same | seen: demo `ContentScreenTest`, `PageServingTest` |
| Rich text editor | A reduced Tiptap toolbar edits html props when the Tiptap module is there | not in the README; `Generation/Admin/SectionFormBuilder.php` | Thelia adapter | media library, access | no: needs Tiptap | seen: Thelia `SectionEditScreenTest` |
| Section usage list | The editor sees which pages use a component, drafts included | not in the README; `Content/Admin/SectionUsageFinder.php` | core | storage | same | in part: demo `ComponentScreenTest` |
| Pages that print a document with partials | A section draws live content such as a form or a page list on every visit | "The catalogue"; `Content/Partial/PartialSections.php` | core | none | same | seen: demo `FormSubmitTest`, `ReadApiTest` |

### Checks before publishing
| Feature | What it does | Where today | Lands in | Needs | Symfony host | Proof (8E) |
|---|---|---|---|---|---|---|
| HTML sanitizer | Published HTML keeps only safe tags, attributes and styles; h1 becomes h2 | "Generated content and the mark of the AI Act"; `Content/Pipeline/PublishedContentSanitizer.php`, `Content/Pipeline/CssAllowList.php`, `Content/Pipeline/StimulusAttributeSanitizer.php`, `Content/Pipeline/SvgAttributeSanitizer.php`, `Content/Pipeline/EmbedAttributeSanitizer.php` | core | none | same | seen: browser 2026-12-06 |
| Image rewriting | Publishing gives each image a modern format, several widths and its size | not in the README; `Content/Pipeline/ImageRewriter.php` | core | media library | same | seen: browser 2026-12-06 |
| Accessibility check | Warns or blocks on an image without a description, an empty link or a "click here" link | "Configuration"; `Content/Pipeline/AccessibilityChecker.php`; `accessibility_check_mode` | core | settings | same | seen: demo `SettingsScreenContract`; browser 2026-12-06 |
| Heading check | Warns or blocks on heading problems | "Configuration"; `Content/Pipeline/HeadingChecker.php`; `heading_check_mode` | core | settings | same | seen: browser 2026-12-06 |
| Empty page check | Refuses to publish a page that would show nothing | not in the README; `Content/Pipeline/EmptyContentChecker.php` | core | none | same | in part: demo `ContentScreenTest` |
| Placeholder check | Refuses to publish a page still holding its seeded sample text | not in the README; `Content/Pipeline/PlaceholderContentChecker.php` | core | none | same | seen: browser 2026-12-06 |
| Content normalizer | HTML is normalized when saved and again when published | not in the README; `Content/Pipeline/PageContentNormalizer.php` | core | none | same | seen: browser 2026-12-06 |

### Components of the site
| Feature | What it does | Where today | Lands in | Needs | Symfony host | Proof (8E) |
|---|---|---|---|---|---|---|
| Make a component from a prompt | An editor asks for a component, previews it at three widths, asks changes, keeps it as `Site:<Code>` | "Components"; `Component/Admin/CmsSiteComponentController.php`, `Generation/Component/ComponentGenerator.php`; `cms_component` | core | AI, access, theme, storage | same | seen: demo `GenerationScreensTest`, `ComponentPreviewTest`, `ComponentScreenTest` |
| Prototype from a page | A component is asked from the add-a-section drawer and kept as a prototype with a section added | "Components"; `Generation/Admin/CmsPageComponentController.php` | core | AI, access, languages, storage | same | seen: demo `GenerationScreensTest` |
| Keep a prototype for the site | A prototype becomes a component offered to everyone | "Components offered to the generator"; `Component/Admin/CmsSiteComponentController.php` | core | access, storage | same | seen: demo `ComponentScreenTest` |
| Copy a component | A component is copied into a new one to vary it, with no AI call | "Components"; `Component/Admin/CmsSiteComponentController.php` | core | access, storage | same | seen: demo `ComponentScreenTest` |
| Delete or change a kept component | A component used by a page or drawn by another cannot be deleted or broken | "Components"; `Content/Site/SiteComponentUsage.php`, `Content/Site/SiteComponentCallers.php` | core | access, storage | same | seen: demo `ComponentScreenTest` |
| Sandboxed template and scoped CSS | A component runs in a restricted Twig and a stylesheet scoped to its own class | "Components"; `Content/Site/SiteTemplateRenderer.php`, `Content/Site/SiteCssScoper.php`; `/cms/site-components.css`; `cms_icon` | core | theme | same | in part: demo `ComponentPreviewTest`, `PublicRoutesTest` |
| Component drawn inside another | A component draws another by its code, one level, 24 at most | "Components"; `Content/Site/SiteTemplateRenderer.php`; `cms_component` | core | none | same | not seen: not checkable in the demonstration host |
| Heading style upgrade | A command moves older components to the heading call | not in the README; `Generation/Component/SiteHeadingUpgradeCommand.php`; `thelia_cms:components:site-heading` | core | languages | no: a command of the Thelia adapter (8E) | listed: Thelia `SiteHeadingUpgradeTest` |
| Styles and fonts served | The module serves its block styles, site styles and fonts | not in the README; `Front/SiteStylesController.php`; `/cms/blocks.css`, `/cms/site-styles.css`, `/cms/fonts/{file}` | core | head of a page | same | seen: demo `PublicRoutesTest` |

### Catalogue of components and partials
| Feature | What it does | Where today | Lands in | Needs | Symfony host | Proof (8E) |
|---|---|---|---|---|---|---|
| Components list | CMS > Components lists each component, its source and how many pages use it | "Components offered to the generator"; `Component/Admin/CmsComponentAdminController.php`; `/admin/cms/components` | core | access | same | seen: demo `ComponentScreenTest` |
| Page of a component | Every component has its page: its props on the left, the component drawn in the theme on the right, drawn again as values are typed; an Edit / Documentation switch | not in the README; `Component/Admin/CmsComponentScreenController.php`, `Preview/ComponentPreviewController.php`, `templates/backOffice/default-twig/components/show.html.twig`; `/admin/cms/components/{name}` | core, its generic part in `openstudio/ux-showcase-bundle` (ADR bundle 0002) | access, theme, media library | same | seen: demo `ComponentScreenTest`, `ComponentPreviewTest` |
| Keep the values as the example | The values typed become the example of a component made on the site: the toolkit, the preview, the generator and a new section start from them | not in the README; `Component/Admin/CmsSiteComponentController.php` (`sample()`) | core | storage | same | seen: demo `ComponentScreenTest` |
| Add a component to a page | The section, filled with the values typed, goes at the end of the draft of a page in a language; nothing is published, Undo takes it out, a draft saved in between is refused | not in the README; `Generation/Admin/ContentController.php` (`addComponentToPage()`), `Content/Editing/DraftLock.php` | core | access, storage, languages | same | seen: demo `ComponentScreenTest` |
| Switch a component off | A component leaves the generator catalogue, the schema and the toolkit; pages keep it | "Components offered to the generator"; `Content/SectionAvailability.php`; `disabled_sections` | core | settings | same | seen: demo `ComponentScreenTest`, `ShowcaseLibraryTest` |
| Theme components | A theme opens its Twig components to pages in its config file, props read from the template | "Components"; `Content/Theme/ThemeComponentSections.php`, `Content/Theme/ComponentPropsReader.php` | Thelia adapter | theme | no: needs a theme with a config file | seen: Thelia `ThemeComponentSectionTest` |
| Components put away by a theme | A theme hides module sections it does not want | not in the README; `Content/SectionHidingInterface.php` | core | theme | same | not seen: not checkable in the demonstration host |
| Product and category pickers | A prop naming a product or a category is picked by search among online ones | "Products, categories, videos, maps"; `Partial/Catalogue/PickableProducts.php`, `Partial/Admin/CatalogueSourceController.php`; `/admin/cms/partials/sources/products`, `/admin/cms/partials/sources/categories` | Thelia adapter | storage | no: shop only | seen: Thelia `CatalogueSourcesTest` |
| Pickers of folders, menus, forms | A reference prop is picked from folders, menus or forms | not in the README; `Partial/Admin/CmsPartialController.php`; `/admin/cms/partials/sources/folders`, `/admin/cms/partials/sources/menus`, `/admin/cms/partials/sources/forms` | core, with a Thelia part (folders) | languages | same, folders shop only | seen: demo `PartialSourcesTest`; Thelia `CatalogueSourcesTest`, `PartialSourcesTest` |
| Live partials | A partial is live content drawn on every visit, as a section `Partial:<name>` | "The catalogue"; `Partial/PartialRegistry.php`, `Partial/PartialRenderer.php`; `/admin/cms/partials/render` | core | none | same | seen: demo `PartialSourcesTest`, `FormSubmitTest` |
| Form partial | A form of the site goes into a page, its fields read when served | "The catalogue"; `Partial/Definition/FormPartial.php`; `Partial:cms-form`; `cms_form` | core | languages | same | seen: demo `PartialSourcesTest`, `ReadApiTest`, `FormSubmitTest` |
| Page list partial | The online pages of a type go into a page, read at each visit | not in the README; `Partial/Definition/PageListPartial.php` | core | languages | same | seen: browser 2026-12-06 |
| Partial from a module | Another module registers a partial with an interface | "The catalogue"; `Partial/PartialDefinitionInterface.php` | core | none | same | unit only: none |
| Toolkit page of all sections | A button opens a page rendering every offered component | "Components offered to the generator"; `Generation/Admin/ToolkitLink.php`, `templates/front/sections/toolkit/all.html.twig` | Thelia adapter | theme | no: needs the Flexy toolkit | in part: Thelia `ToolkitLinkTest` |
| Icons for components | A theme or the library gives icon names to templates | not in the README; `Twig/ThemeIconsExtension.php`; `cms_theme_icons`, `cms_library_icons`, `cms_icon` | core, with a Thelia part (theme icons) | media library, theme | same | in part: demo `PartialSourcesTest`, `CmsFunctionsTest`; Thelia `IconPropTest` |

### Content of a catalogue item
| Feature | What it does | Where today | Lands in | Needs | Symfony host | Proof (8E) |
|---|---|---|---|---|---|---|
| Document per item | A product, category, content, folder or store carries a document of sections per language | "The content of a catalogue item"; `Catalogue/ItemContentRepository.php`, `Catalogue/CatalogueItemType.php`; `cms_item_content`, `cms_item_revision` | Thelia adapter | storage, languages | no: shop only | seen: Thelia `PropelItemContentRowsTest`, `ItemContentRoundTripTest` |
| CMS content tab | The item edit screen in the back office has a tab with the document state per language | "The content of a catalogue item"; `Catalogue/Admin/ItemContentTabHook.php`; `/admin/cms/catalogue/{type}/{id}/content` | Thelia adapter | access, languages, storage, theme | no: shop only | seen: Thelia `ItemContentScreenTest` |
| Print an item document | A theme prints the document of an item | "Twig functions"; `Twig/ItemContentExtension.php`; `cms_item_content` | Thelia adapter | theme, AI, languages | no: shop only | seen: Thelia `ItemContentExtensionTest` |
| Automatic print on product and category | The module prints the document on `product.content` and `category.bottom` | "Configuration"; `Catalogue/ItemContentThemeHook.php`; `item_content_hook` | Thelia adapter | theme, settings | no: shop only | seen: Thelia `ItemContentThemeHookTest` |
| Item preview, two ways | The draft shows in the whole page by a signed `cms_preview` token or alone on a module page | "The content of a catalogue item"; `templates/front/cms-item-preview.html.twig`, `Catalogue/PrintedDocuments.php` | Thelia adapter | theme | no: shop only | seen: Thelia `ItemContentScreenTest` |
| Item document unpublish | An editor takes an item document offline | not in the README; `Generation/Admin/ContentController.php` | Thelia adapter | access, AI | no: shop only | seen: Thelia `ItemContentScreenTest` |
| Store document | A Dealer store carries a document that follows it by the slug of its SEO record | "The content of a catalogue item"; `Catalogue/DealerStores.php` | Thelia adapter | storage | no: needs Dealer | seen: Thelia `DealerStoreContentTest` |
| Item document cleanup and export | The document goes when the shop deletes the item and travels in the export | "The content of a catalogue item"; `Catalogue/ItemDeletionListener.php` | Thelia adapter | storage | no: shop only | in part: Thelia `ContentWriterTest`, `DealerStoreContentTest` |

### Writing from a brief
| Feature | What it does | Where today | Lands in | Needs | Symfony host | Proof (8E) |
|---|---|---|---|---|---|---|
| Write a page from a brief | The generator answers a brief with a document saved as the draft | "Prompts and their retention"; `Generation/PageGenerator.php`, `Generation/PromptBuilder.php`; `cms_page_generation` | core | AI, access | same | seen: demo `GenerationScreensTest`, `PageGeneratorTest` |
| Change or rewrite one section | An editor asks a change on the whole draft or rewrites one section kept in place | not in the README; `Generation/Admin/ContentController.php`; `thelia_cms:generate` | core | AI, access | same | seen: demo `GenerationScreensTest` |
| Generator on the command line | A command writes, revises, previews or translates a page or an item | not in the README; `Generation/GenerateCommand.php`; `thelia_cms:generate` | core, with a Thelia part (item option) | AI, storage | no: a command of the Thelia adapter (8E) | listed: Thelia `GenerateCommandTest` |
| Live progress | The call streams its turns and text to the screen | not in the README; `Generation/Admin/GenerationStream.php` | core | AI | same | seen: demo `GenerationRunnerTest` |
| Ledger of calls | Each call is a row with brief, model, tokens, cost, duration, status and what was left out | "Prompts and their retention"; `Generation/GenerationLog.php`, `Generation/RunDetails.php`; `cms_page_generation` | core | AI, storage, access | same: gateway and bundle journal, no budget | seen: demo `DbalGenerationLedgerTest`, `GenerationHistoryTest`, `PageGeneratorTest` |
| Prompt retention | A prompt is emptied once the core log empties its own | "Prompts and their retention"; `Generation/PromptPurger.php`, `Generation/PromptPurgeListener.php` | core | AI, storage | same | seen: demo `PromptPurgerTest`, `PromptRetentionDaysTest` |
| AI availability | Buttons show only when the AI can serve the usage | not in the README; `Generation/Ai/AiAvailability.php`, `Twig/AiAvailabilityRuntime.php`; `cms_ai_available` | core | AI | same | seen: demo `GeneratorAvailabilityTest` |
| Generator settings | Effort, token limit, web reading, component making, text effort and text limit | "Configuration"; `Generation/GeneratorSettings.php`; `generator_effort`, `generator_max_tokens`, `generator_web_fetch`, `generator_text_effort`, `generator_text_max_tokens` | core | settings | same | in part: browser 2026-12-06, in part |
| Guard against double runs | A second call on the same page and language is refused while one runs | not in the README; `Generation/GenerationLog.php` | core | storage, AI, access | same | seen: demo `DbalGenerationLedgerTest` |
| Read the site while writing | The generator searches products, categories, forms, media, pages and reads sections and skills | "Components offered to the generator"; `Generation/Tool/GeneratorTools.php`, `Generation/Tool/SearchProductsTool.php`, `Generation/Tool/SearchCategoriesTool.php` | core, with a Thelia part (products, categories) | AI, media library | same, products and categories shop only | in part: demo `GeneratorToolsTest`, `TextGeneratorTest` |
| Shop context for the model | The model is told the shop name, description, language and currency | not in the README; `Generation/ShopContext.php` | core, with a Thelia part (currency) | settings, languages, storage | same | in part: none |
| Written on the item page | The model is told which item the document shows on and what the theme already shows | "The content of a catalogue item"; `Generation/Admin/ItemScreenTarget.php` | Thelia adapter | AI, languages | no: shop only | in part: Thelia `ItemContentScreenTest` |
| Make a component from a brief | The generator may make up to two components for a page, when allowed | "Configuration"; `Generation/Tool/MakeComponentTool.php`; `generator_component_making` | core | AI, storage | same | not seen: not checkable in the demonstration host |

### Text of one field, translation, reference file, web
| Feature | What it does | Where today | Lands in | Needs | Symfony host | Proof (8E) |
|---|---|---|---|---|---|---|
| Text beside a field | A brief button next to a rich-text field writes a text for it | "Generated content and the mark of the AI Act"; `Generation/Text/TextGenerator.php`, `Generation/Text/Admin/TextBriefController.php`; `/admin/cms/text/generate`, `/admin/cms/text/outcome` | core, with a Thelia part (hook on Thelia forms) | AI, access | same: host places the button | seen: demo `GenerationScreensTest`; Thelia `TextBriefScreenTest` |
| Write a language from another | A page or item is written in a language from its draft in another, sections and images kept | not in the README; `Generation/TranslationGraft.php`, `Generation/Admin/TranslateType.php` | core | AI, languages | same | seen: demo `GenerationScreensTest` |
| Out of date translations | A translation is compared to its source and offers to write again or mark up to date | not in the README; `Content/Editing/TranslationFreshness.php`, `Content/TranslatableWords.php` | core | languages | same | in part: demo `ContentScreenTest` |
| Follow older translations | A command ties older translations to their source when the ledger proves it | not in the README; `Generation/TranslationsFollowCommand.php`, `Generation/TranslationBackfill.php`; `thelia_cms:translations:follow` | core | languages, storage | no: a command of the Thelia adapter (8E) | listed: Thelia `TranslationsFollowCommandTest` |
| Reference file | A md, txt or pdf file joins a brief or a change, read once, never stored | not in the README; `Generation/ReferenceFile.php`, `Generation/ReadableText.php`, `Generation/Admin/ReferenceFileType.php` | core | AI | same | in part: demo `PageGeneratorTest` |
| Reference file judge | A fast model refuses a file that reads as instructions before the paid call | not in the README; `Generation/Guardrail/ReferenceFileGuardrail.php`; `theliacms.guardrail_reference` | core | AI | same | in part: demo `ReferenceFileJudgeTest`, `PageGeneratorTest` |
| Read web pages a brief cites | The generator reads up to five cited pages, off by default | "Configuration"; `Generation/Tool/ReadUrlTool.php`, `Generation/WebPageRead.php`; `generator_web_fetch` | core | AI | same | in part: demo `SymfonyPublicWebClientTest` |
| Import cited pictures | A cited https picture is copied into the library and used by id | not in the README; `Generation/Tool/ImportImageTool.php` | core | AI, media library | same | not seen: not checkable in the demonstration host |

### Mark of generated content and prompts
| Feature | What it does | Where today | Lands in | Needs | Symfony host | Proof (8E) |
|---|---|---|---|---|---|---|
| Machine-readable AI mark | A generated page or item document carries a mark, printed as `data-ai-*` attributes | "Generated content and the mark of the AI Act"; `Content/ProvenanceMark.php`; `cms_page_content`, `cms_item_content`, `ai_provenance_attributes` | core, with a Thelia part (core mark) | AI | same: bundle writes its own mark | seen: demo `ProvenanceMarksTest`, `DefaultPageTest`; Thelia `ProvenanceMarksTest`, `ProvenanceTest` |
| Sentence under a generated page | An optional sentence tells the reader the content was generated | "Generated content and the mark of the AI Act"; `Twig/AiLabelExtension.php`; `cms_ai_label` | core | settings, languages, AI | same | seen: demo `DefaultPageTest`, `CmsFunctionsTest` |
| Remove the AI mark | A reviewer takes the mark off the draft and the online page in one language | "Generated content and the mark of the AI Act"; `Content/ProvenanceMark.php` | core | access, AI | same | seen: demo `PageScreenTest` (`PageScreenContract`, 8G3) |
| Text beside a field is not marked | The log keeps the trace under usage `theliacms.text` | "Generated content and the mark of the AI Act"; `Generation/Text/TextOutcomes.php` | core | AI | same | in part: demo `TextGeneratorTest` |

### Skills
| Feature | What it does | Where today | Lands in | Needs | Symfony host | Proof (8E) |
|---|---|---|---|---|---|---|
| Shipped skills | Nine instruction files seed the generator, from catalogue to motion and content migration | "Skills"; `skills/catalogue/SKILL.md`, `skills/content-migration/SKILL.md`; `cms_skill` | core | storage | same | seen: demo `ShippedSkillsTest` |
| Skills screen | The site rewrites, switches off, reorders and restores a skill | "Skills"; `Skill/Admin/CmsSkillAdminController.php`; `/admin/cms/skills` | core | access | same | seen: demo `SkillScreenTest` |
| Theme skills | A theme ships its own skills, which replace a shipped one by code | "Skills"; `Skill/SkillFiles.php`, `Skill/SkillRepository.php` | Thelia adapter | theme, access, storage | no: needs a theme | in part: none |

### Header zone, edit button, scripts, consent, site icon
| Feature | What it does | Where today | Lands in | Needs | Symfony host | Proof (8E) |
|---|---|---|---|---|---|---|
| Header zone | A block under the header of every page, written per language, hidden page `cms_page.model = 2` | "Header zone"; `Zone/HeaderZone.php`, `Zone/Admin/HeaderZoneController.php`, `Zone/HeaderZoneThemeHook.php`; `/admin/cms/zones/header`; `layout.header.bottom` | core, with a Thelia part (the hook) | access, theme, languages, storage | same | seen: demo `HeaderZoneScreenTest`, `PlacesTest`; Thelia `HeaderZoneScreenTest`, `HeaderZoneTest` |
| Import HeaderHighlights | A command copies the banner of HeaderHighlights into the zone as a draft | "Migrating from HeaderHighlights"; `Zone/ImportHeaderHighlightsCommand.php`, `Zone/HeaderHighlightsImporter.php`; `thelia_cms:import:header-highlights` | Thelia adapter | media library, languages, settings, storage | no: needs HeaderHighlights | seen: Thelia `HeaderHighlightsImportTest` |
| Edit button | A signed-in editor sees a button on the site that opens the content screen of what they read | "Edit button"; `Front/EditButtonThemeHook.php`, `templates/front/edit-button.html.twig`; `layout.body.bottom` | core, with a Thelia part (the hook) | access, theme, languages | same | seen: demo `EditButtonTest`; Thelia `EditButtonTest`; browser 2026-12-06 |
| Scripts and measurement | Third-party snippets sit on every page, held in a `<template>` until the vendor is agreed (not offered in this version) | "Scripts and measurement"; `Script/Admin/CmsScriptAdminController.php`, `Script/ScriptRenderer.php`, `Script/ConsentGate.php`; `cms_script`; `/admin/cms/scripts` | core | access, head of a page, storage | same | in part: demo `PlacesTest`, `ScriptsStayClosedTest` |
| Consent platform | Axeptio loads first in the head with Google Consent Mode denied by default | "Scripts and measurement"; `Consent/ConsentSettings.php`, `Consent/ConsentThemeHook.php`, `Script/Admin/ConsentSettingsType.php`; `axeptio_client_id`, `axeptio_cookies_version`, `axeptio_consent_map` | core, with a Thelia part (hook) | settings, head of a page, theme | same | in part: demo `PlacesTest`; Thelia `PlacesTest`, `PlacesWrittenTest` |
| Site icon | A theme links its icon to the file uploaded in the store settings | "Site icon"; `Front/SiteIconController.php`, `Content/Site/SiteIcon.php`; `cms_site_icon`; `/site-icon` | core, with a Thelia part (store file) | settings, storage | same | seen: demo `PublicRoutesTest`, `ConfiguredSiteIconSourceTest`, `CmsFunctionsTest`; Thelia `TheliaSiteIconSourceTest`, `SiteIconControllerTest` |
| Policy violation reports | A browser posts what a report-only policy would block, logged with limits | "Configuration"; `Front/ContentSecurityPolicyReportController.php`; `csp_mode`; `/cms/csp-report` | core | none | same | in part: demo `PublicRoutesTest` |
| Page document download | A page offers its files, served by the module | not in the README; `Front/PageDocumentController.php`; `cms_page_document`; `/cms/documents/{id}/{file}` | core | storage | same | seen: demo `PublicRoutesTest`, `DefaultPageTest` |

### Twig functions and theme integration
| Feature | What it does | Where today | Lands in | Needs | Symfony host | Proof (8E) |
|---|---|---|---|---|---|---|
| Page template override | A theme supplies `cmspage.html.twig`; otherwise the module falls back to its own | "Theme integration"; `Front/ThemeTemplateRenderer.php`, `templates/front/cmspage.html.twig` | core | theme | same | in part: demo `DefaultPageTest`, `ThemeLoaderTest` |
| Page hooks | The page fires four extension points: top, before content, after content, bottom | "Theme integration"; `cmspage.top`, `cmspage.content.before`, `cmspage.content.after`, `cmspage.bottom` | core, with a Thelia part (hooks) | theme | same: host maps them | in part: demo `DefaultPageTest` |
| Page image and summary | A theme reads `chapo`, `description` and `image` of the published page | "Theme integration"; `Page/PublishedPage.php` | core | theme | same | in part: browser 2026-12-06, in part |
| Menu in a theme | A theme builds navigation from the menu tree | "Twig functions"; `cms_menu` | core | languages | same | seen: demo `CmsFunctionsTest` |
| Language switcher data | A theme gets the current page in each language | "Twig functions"; `cms_page_alternates` | core, with a Thelia part (product and category addresses) | languages, head of a page | same, shop objects excluded | in part: demo `PageServingTest`, `DefaultPageTest`; Thelia `AlternateUrlsTest`, `PageServingTest` |
| Pages by tag, by type, type heading | A theme lists pages by tag or type and reads a type | "Twig functions"; `cms_pages_tagged`, `cms_pages_of_type`, `cms_page_type` | core | languages | same | in part: demo `CmsFunctionsTest` |
| Fields and images of a card | A theme reads the fields of a page and the image attributes of a card | "Twig functions"; `cms_page_fields`, `cms_image_attributes` | core | languages | same | in part: demo `CmsFunctionsTest` |
| Documents of a page | A theme reads or draws the files a page offers | "Twig functions"; `cms_page_documents`, `cms_page_documents_block`; `templates/front/cms-page-documents.html.twig` | core | theme | same | seen: demo `CmsFunctionsTest`, `DefaultPageTest` |
| Home check and mode check | A theme asks if a page is home or if the site is a showcase | "Twig functions"; `cms_is_home`, `cms_is_showcase` | core | settings | same | seen: demo `SiteModeDefaultTest` |
| Back-office assets | A back-office template links the module assets with a version | not in the README; `Twig/BackOfficeAssetExtension.php`; `cms_asset`, `cms_asset_version` | Thelia adapter | settings | no: back-office hook | seen: Thelia `BackOfficeAssetTest`, `TheliaAdminAssetsTest` |
| SEOne description | CMS pages describe themselves to SEOne, with a breadcrumb from the page tree | "Twig functions"; `Page/PublishedPage.php` | Thelia adapter | none | no: needs SEOne | seen: Thelia `CmsPageMicroDataTest`, `CmsPageBreadcrumbTest` |
| Wrapper rule for styled sections | A theme targets `.cms-section-styled` children in its width rules | "Components"; `cms-section-styled` | core | theme | same | in part: browser 2026-12-06, in part |

### Evaluation bench
| Feature | What it does | Where today | Lands in | Needs | Symfony host | Proof (8E) |
|---|---|---|---|---|---|---|
| Page generator evaluation | Ten briefs and a rubric of eight points score the generator by hand | not in the README; `docs/evaluation/README.md`; `thelia_cms:generate` | core | AI | same | in part: none |
| Component bench | 31 cases with machine checks measure component quality and reuse against a real generator | not in the README; `Evaluation/ComponentBench/ComponentBenchRunCommand.php`; `thelia_cms:component-bench:run`, `thelia_cms:component-bench:check`, `thelia_cms:component-bench:media` | core | AI, storage | no: `run` and `check` are commands of the Thelia adapter, `media` is in the core (8E) | listed: Thelia `ComponentOracleTest`, `BenchCaseFolderTest`, `ComponentBenchMediaCommandGuardTest` |
| Compare runs | A command compares two evaluation runs | not in the README; `Evaluation/CompareRunsCommand.php`; `thelia_cms:compare-runs` | core | none | same | in part: browser 2026-12-06, in part |

## Media, menus, forms, search, cache, settings and rights

### Media library

| Feature | What it does | Where today | Lands in | Needs | Symfony host | Proof (8E) |
|---|---|---|---|---|---|---|
| Upload images | An editor drops JPEG, PNG, WebP or SVG files (10 MB, 25 megapixels), sent one by one; a refused file is named with its reason | "Media"; `Media/Admin/CmsMediaAdminController.php`, `Media/Admin/MediaUpload.php`, `Media/Admin/MediaUploadRefusal.php`; `admin.cms.media.add` | core, with a Thelia part (storage is TheliaLibrary) | media library, storage, access, languages | same (media library rewritten in the bundle) | in part: demo `MediaScreenTest`; Thelia `MediaUploadScreenTest`, `TheliaMediaLibraryTest` |
| Alternative text per language | Alt text is required in every language unless the image is marked decorative, which records the choice | "Media"; `Media/ImageState.php`, `Media/MediaDescriptions.php` | core | media library, languages | same | seen: demo `MediaScreenTest`, `MediaCatalogLanguagesTest` |
| Empty alt report at publication | Publishing reports an undescribed, non decorative image, and a missing `alt` elsewhere | "Media"; `Media/MediaDescriptions.php` | core | media library, languages | same | in part: demo `PageScreenTest` |
| Image sheet | One image shows size, weight, format, pages and catalogue items using it, description status per language, and a preview of a replacing file | "Media"; `Media/Admin/MediaUsageFinder.php`, `Media/Admin/MediaItem.php`; `admin.cms.media.edit` | core, with a Thelia part (catalogue items using the image) | media library, languages, storage | same, without catalogue usage | in part: demo `MediaScreenTest`; Thelia `MediaUsageFinderTest`, `MediaPageUsageScreenTest`, `MediaSheetScreenTest` |
| Delete guard | An image still in use cannot be deleted | "Media"; `Media/Admin/MediaUsageFinder.php`; `admin.cms.media.delete` | core | media library, storage | same | seen: demo `MediaScreenTest` |
| Tags on images | Tags are suggested from those the library has; the CMS slice shows only images uploaded for content pages | "Media"; `Media/CmsMediaLibrary.php` | core | media library, languages, storage | same | seen: demo `DbalMediaTagsTest`, `MediaScreenTest` |
| List, filters and search | 48 images a page, filters (to describe, unused, decorative, one tag), four orders, search in title, alt, caption and tags | "Media"; `Media/Admin/MediaQuery.php`, `Media/Admin/MediaGrid.php`, `Media/Admin/MediaTally.php`, `Media/MediaFilter.php`, `Media/MediaOrder.php`; `admin.cms.media.list` | core | media library, languages | same | in part: demo `MediaScreenTest`, `DbalMediaLibraryTest` |
| Describe one by one | A queue walks the undescribed images of the language edited; Enter saves, an image can be decorative or skipped | "Media"; `Media/Admin/MediaDescriptionType.php`; `admin.cms.media.describe` | core | media library, languages | same | in part: demo `MediaScreenTest` |
| Bulk actions on images | A selection takes or loses a tag, is marked decorative or not, or is deleted when unused | "Media"; `admin.cms.media.bulk` | core | media library | same | seen: demo `MediaScreenTest` |
| Image picker | A page editor picks an image of the library from a dialog | not in the README; `templates/backOffice/default-twig/media/_picker.html.twig`; `admin.cms.media.picker` | core | media library, access | same | seen: demo `MediaScreenTest` |
| Import catalogue images | A command copies images of products, categories, brands, folders and contents into the library with titles, alt text, decorative flag and kind tags; no copy twice | "Media"; `Media/CatalogueImageImporter.php`, `Media/ImportCatalogueImagesCommand.php`; `thelia_cms:media:import-catalogue` | Thelia adapter | media library, languages, storage | no: shop only | seen: Thelia `CatalogueImageImportTest` |

### Images in a page

| Feature | What it does | Where today | Lands in | Needs | Symfony host | Proof (8E) |
|---|---|---|---|---|---|---|
| Responsive picture at publication | Each image becomes a `<picture>` with WebP, a bounded `srcset`, `width`, `height` and lazy loading after the first | "Media"; `Media/MediaResolver.php`; `cms_image_attributes` | core, with a Thelia part (image derivatives from TheliaLibrary) | media library | same (derivatives rewritten in the bundle) | in part: demo `CmsFunctionsTest`, `DbalMediaVariantsTest`; Thelia `PageListImageTest`, `ImageRewriterTest` |
| Size of an Image section | The image is column width, content width, screen width or 160 to 2400 pixels, with an optional height frame that fills or shows the whole picture | "Size and framing of an Image section" | core | media library | same | seen: demo `ImageFrameTest`, `ImageSectionTest`; browser 2026-12-06 |
| Crop dialog | An editor sets centre and zoom by drag, click, keys or sliders; served as a zone of the file, never upscaled | "Size and framing of an Image section"; `templates/backOffice/default-twig/assets/content-editor.js` | core, with a Thelia part (zone served by TheliaLibrary) | media library | same | seen: Thelia `ImageFramingRenderTest`; browser 2026-12-06 |
| Proportions | Image, Columns and theme or made components take a shape (16:9, 4:3, 3:2, 1:1, 3:4) with a crop per picture | "Size and framing of an Image section" | core | media library, theme | same | seen: demo `ImageFramingTest`, `ColumnsSectionTest`; browser 2026-12-06 |

### Videos

| Feature | What it does | Where today | Lands in | Needs | Symfony host | Proof (8E) |
|---|---|---|---|---|---|---|
| Video upload | MP4 up to 50 MB; with ffmpeg also MOV, MP4 or WebM up to 100 MB | "Videos from a phone"; `Media/Video/VideoIntake.php`, `Media/Video/FfmpegBinary.php` | core, with a Thelia part (TheliaLibrary 2.7.0 storage) | media library, storage | same | in part: demo `MediaScreenTest`; Thelia `VideoConversionUploadTest`, `MediaVideoScreenTest` |
| Background conversion | A job converts to H.264 and AAC, 720 px, fast start, metadata removed, keeping the id; state Processing, Ready or failed | "Videos from a phone"; `Media/Video/ConvertVideoHandler.php`, `Media/Video/VideoConversions.php`; `cms_video_conversion`; `/video-library/<id>.mp4` | core | media library, storage, languages | same, with its own queue worker | seen: demo `MediaScreenTest`, `SymfonyVideoConversionQueueTest`, `DbalVideoConversionRowsTest` |
| Poster frame | A frame at two seconds becomes a linked library image, used when a component leaves `poster` empty | "Videos from a phone"; `Media/Video/VideoPoster.php` | core | media library, storage | same | in part: demo `VideoPosterTest`; browser 2026-12-06, in part |
| Video not offered while unready | A processing or failed video is hidden from the picker; deleting or replacing restarts | "Videos from a phone"; `Media/Video/VideoConversionStatus.php`, `Media/Video/VideoFailure.php` | core | media library | same | seen: demo `MediaScreenTest` |
| Server limits notice | The media screen states the real upload size and asks to raise PHP limits | "Videos from a phone"; `Media/Admin/MediaUpload.php` | core | media library | same | seen: Thelia `MediaUploadScreenTest`; browser 2026-12-06 |

### Icons and SVG

| Feature | What it does | Where today | Lands in | Needs | Symfony host | Proof (8E) |
|---|---|---|---|---|---|---|
| SVG cleaning screen | An SVG is cleaned of scripts and optimized on its own screen showing before and after and what was removed | "Media"; `Media/Svg/SvgPreparation.php`, `Media/Admin/SvgPreparationController.php`; `admin.cms.media.svg.show` | core | media library, languages, access | same | in part: demo `MediaScreenTest` |
| SVG optimization options | Figma clip removal, unreferenced id removal and extension points for levels | not in the README; `Media/Svg/Optimization/` | core | none | same | seen: demo `SvgOptimizerTest`; browser 2026-12-06 |
| SVG colour preset | A preset turns text-like colours into `currentColor`, with opacity and gradient handling | not in the README; `Media/Svg/Color/` | core | none | same | seen: demo `SvgRecoloringTest`; browser 2026-12-06 |
| Icon from an SVG | An SVG can be named `cms:<name>`, if the drawing fits what a page keeps; the page keeps the drawing it was published with | "Media"; `Media/Icon/IconEligibility.php`, `Media/Icon/IconNameSuggestion.php`; `cms_icon` | core | media library | same | in part: demo `MediaScreenTest` |
| Rename and remove an icon | A name changes or goes away only if no page, item or component cites it | "Media"; `Media/Icon/IconRenaming.php`, `Media/Icon/IconCitations.php`; `admin.cms.media.icon_rename`, `admin.cms.media.icon_remove` | core | media library, storage | same | in part: demo `MediaScreenTest`, `DbalIconNameRowsTest` |
| Icon picker and lists | A section opens a grid of theme and library icons; a theme lists them | not in the README; `Media/Admin/IconSourceController.php`, `Media/Icon/ThemeIcons.php`, `Media/Icon/KnownIcons.php`; `admin.cms.partials.sources.icons`, `cms_theme_icons`, `cms_library_icons`, `cms_icon` | core, with a Thelia part (theme icons from the Flexy theme) | media library, theme | same | in part: demo `CmsFunctionsTest`; Thelia `IconPropTest` |

### Menus

| Feature | What it does | Where today | Lands in | Needs | Symfony host | Proof (8E) |
|---|---|---|---|---|---|---|
| Menus by code | An editor builds menus under CMS > Menus; a theme calls one by code; `main` and `footer` exist at first activation | "Menus"; `Menu/CmsMenuProvider.php`, `Menu/Admin/CmsMenuAdminController.php`; `cms_menu`, `cms_menu_i18n`, `cms_menu_item`, `cms_menu_item_i18n` | core | storage, languages, access | same; `main` and `footer` are created at the activation of the Thelia module only | in part: demo `MenuScreenTest`, `CmsFunctionsTest` |
| Menu entry to a page, address or nothing | An entry points at a CMS page, a web address (bare domain accepted) or nothing, which makes a group heading | "Menus"; `Menu/MenuTargetResolver.php`, `Menu/MenuAddress.php` | core, with a Thelia part: the entries that point to a shop | storage, languages, settings | same | seen: demo `MenuTargetResolverTest`, `MenuScreenTest`; Thelia `MenuTargetResolverTest`, `CatalogueMenuTargetTest` |
| Menu entry to a shop item | An entry points at a content, folder, category or product and follows its address in each language | "Menus"; `Menu/MenuTargetResolver.php`, `Menu/Admin/MenuTargetChoices.php` | Thelia adapter | storage, settings | no: shop only | seen: Thelia `CatalogueMenuTargetTest`, `MenuScreenHostTest` |
| Entry label and tree | A label is optional (target title shown); three levels; move buttons, drag and drop, parent picker | "Menus"; `Menu/MenuTree.php`, `Menu/MenuPlacement.php`; `admin.cms.menus.entry_save`, `admin.cms.menus.entry_move`, `admin.cms.menus.entry_place` | core | storage, languages | same | seen: demo `MenuScreenTest` |
| Entries left out | A deleted, offline or unpublished target is dropped in that language and listed with the reason; a heading with usable children stays | "Menus"; `Menu/MenuTargetIssue.php` | core, with a Thelia part (shop item state) | storage, languages | same | seen: demo `MenuTargetResolverTest`, `MenuScreenTest`; Thelia `CatalogueMenuTargetTest` |
| Current entry | The entry matching the page served (path and named query) is marked current | not in the README; `Menu/CurrentEntry.php` | core | none | same | not seen: demo `CurrentEntryTest`; not checkable in the demonstration host |
| Menus fill Thelia slots | `main` answers `header_links`, `footer` answers `footer_links`, once a menu has an entry | "Menus"; `Menu/CmsContentSlotResolver.php` | Thelia adapter | theme | no: needs Thelia content slots | seen: Thelia `CmsContentSlotResolverTest` |
| Footer menu hook | `footer_menu_hook` renders the footer menu into `layout.footer.top` | not in the README (table "Configuration"); `Menu/FooterMenuThemeHook.php` | Thelia adapter | theme, settings | same (a value of the site configuration) | in part: demo `PlacesTest`; Thelia `FooterMenuThemeHookTest`, `PlacesTest` |
| Menu cache | Resolved menus are cached per code, language and host (`cache_ttl`), dropped on any change including shop item edits | "Configuration"; `Menu/MenuCache.php`, `Menu/NativeContentMenuCacheListener.php` | core, with a Thelia part (shop item listener) | storage, settings | same | in part: demo `PageInvalidatorTest`, `MenuScreenTest`; Thelia `NativeContentMenuCacheTest`, `MenuVisibilityTest`; browser 2026-12-06, in part |
| A menu per language | A language gets its own menu or reads the shared one under the same code | "A menu per language"; `Menu/Admin/CmsMenuWriter.php`; `admin.cms.menus.detach` | core | storage, languages | same | seen: demo `MenuScreenTest`, `DbalMenuRowsTest` |
| Realign a menu | Entries of a menu are replaced by a copy of another menu of the same code, with a count shown first | "A menu per language"; `admin.cms.menus.realign` | core | storage, languages | same | seen: demo `MenuScreenTest` |
| Back to the shared menu | A language drops its own menu after a confirmation | "A menu per language"; `admin.cms.menus.reattach` | core | storage, languages | same | seen: demo `MenuScreenTest` |

### Forms

| Feature | What it does | Where today | Lands in | Needs | Symfony host | Proof (8E) |
|---|---|---|---|---|---|---|
| Form builder | An editor creates a form with a code, fields, wording per language and recipients | "Forms"; `Form/Admin/CmsFormAdminController.php`, `Form/Admin/CmsFormWriter.php`; `cms_form`, `cms_form_i18n`, `cms_form_field`, `cms_form_field_i18n`; `admin.cms.forms.edit` | core | storage, languages, access | same | seen: demo `FormScreenTest` |
| Field kinds | A field is text, email, textarea, select, checkbox, radio, phone, date, consent or country | "Forms"; `Form/FieldType.php`, `Form/FieldOptions.php` | core | storage | same | in part: demo `FieldOptionsTest`, `SubmissionValidatorTest` |
| Country field | A drop-down of the countries the shop shows, named in the page language and sorted for it | "Forms"; `Form/CountryChoices.php` | Thelia adapter | languages, storage | same | in part: demo `ConfiguredCountriesTest`; Thelia `TheliaCountriesTest` |
| Consent field | An agreement field, never pre-ticked, stores the exact sentence and the moment | "Forms"; `Form/Field.php` | core | storage | same | in part: demo `FormSubmissionContractTest` |
| Field without label | A field with no label in a language is left out there and the back office says so | "Forms"; `Form/FormCatalog.php` | core | languages, settings, storage | same | in part: none |
| Form in a page | A page places a form by code with the `Partial:cms-form` section; fields are read when served | "Forms"; `Form/FormCatalog.php` | core | storage, languages, settings | same | seen: demo `FormSubmitTest`, `ReadApiTest` |
| Recipients and receipt | Recipients are set only in the back office; an optional receipt carries only fixed text, three a day per address | "Answers"; `Form/Recipients.php`, `Form/SubmissionMailer.php`; port `Form/Mail/MailDelivery` (Thelia: `Form/TheliaMailDelivery`; Symfony: `Symfony/Form/SymfonyMailDelivery`) | core | storage, settings | same, with `symfony/mailer` (without it each mail is skipped and logged) | seen: demo `FormSubmissionContractTest`, `WithoutMailerTest` |
| Submit route | A visitor posts a form and is redirected with outcome and typed values kept one request | "Forms"; `Form/Front/FormSubmission.php` (the rule), `Form/Front/CmsFormSubmitController.php`, `Form/Front/SubmissionFlash.php`, `Form/Front/ReturnPath.php`; `/cms-form/{code}`; JSON form `POST /api/cms/forms/{code}` (Symfony only) | core | storage, languages | same, plus the JSON form | seen: demo `FormSubmitTest` |
| Robot checks | A hidden field, a signed one-message timestamp (three seconds minimum) and no captcha | "What stops the robots"; `Form/AntiSpam.php` | core | storage | same | seen: demo `FormSubmissionContractTest`, `FormSubmitTest` |
| Sender cap | One sender gets a capped number of accepted messages, using the shop `form_firewall_*` settings; counts in a table | "What stops the robots"; `Form/SubmissionRateLimiter.php`, `Form/Throttle.php`, `Form/ThrottleScope.php`; `cms_form_throttle` | core, with a Thelia part (`form_firewall_*` settings) | storage, settings | same, with its own settings | in part: demo `FormSubmissionContractTest`, `FormSubmitTest`, `ThrottleRaceTest`, …; Thelia `FormSubmissionContractTest`, `SenderBurstTest`, `PropelThrottleCounterTest` |
| Form pages never shared | A page with a form is served `private, no-store` | "What stops the robots"; `Http/ShownTags.php` | core | none | same | seen: demo `FormSubmitTest` |
| Lead event | A sent form with agreement pushes `generate_lead` with the form code only | "Answers"; `Form/LeadEvent.php` | Thelia adapter | none | no: needs GoogleTagManager | in part: demo `FormSubmitTest`; Thelia `FormSubmitControllerTest`, `FormSubmissionContractTest` |

### Answers to a form

| Feature | What it does | Where today | Lands in | Needs | Symfony host | Proof (8E) |
|---|---|---|---|---|---|---|
| Answers list | CMS > Forms > Answers lists answers, searchable by email, with tabs and counts | "Answers"; `Form/Admin/CmsSubmissionAdminController.php`, `Form/Admin/SubmissionSearch.php`; `cms_form_submission`; `admin.cms.forms.submissions` | core | storage, access | same | seen: demo `SubmissionScreenTest` |
| Status of an answer | An answer is new, handled or archived, changed one by one or in bulk | "Answers"; `Form/SubmissionStatus.php`, `Form/Admin/SubmissionBulkAction.php`; `admin.cms.forms.submissions_status`, `admin.cms.forms.submissions_bulk` | core | storage, access | same | in part: demo `SubmissionScreenTest` |
| Answer filters | Filter by day range and by a choice value, with "no longer offered" values | "Answers"; `Form/Admin/SubmissionFilters.php`, `Form/Admin/SubmissionChoices.php` | core | storage | same | seen: Thelia `SubmissionFiltersScreenTest`; browser 2026-12-06 |
| Answer summary | Counts by period, status and choice value, drawn in plain HTML | "Answers"; `Form/Admin/SubmissionSummary.php`; `admin.cms.forms.submissions_summary` | core | storage | same | in part: demo `SubmissionScreenTest` |
| Export and delete | Export as CSV (formula defused, French separator) or JSON, in batches; delete one or a selection; one admin log line per gesture | "Answers"; `Form/SubmissionExport.php`; `admin.cms.forms.submissions_export`, `admin.cms.forms.submissions_delete` | core | storage, access | same | in part: demo `SubmissionScreenTest` |
| Retention and purge | Each form states a retention (365 days default) and answers are purged | "Answers"; `Form/RetentionPolicy.php`, `Form/SubmissionPurger.php`, `Form/PurgeSubmissionsCommand.php`, `Form/SubmissionPurgeListener.php`; `thelia_cms:forms:purge`, `maintenance:purge` | core, with a Thelia part (hook on `maintenance:purge`) | storage | same, own command | in part: demo `PurgeCommandTest`, `DbalSubmissionRowsTest`; Thelia `FormPurgeTest` |
| Sender hash | The sender address is kept only as a keyed hash | "Answers"; `Form/VisitorFingerprint.php` | core | none | same | seen: demo `FormSubmissionContractTest` |

### Search

| Feature | What it does | Where today | Lands in | Needs | Symfony host | Proof (8E) |
|---|---|---|---|---|---|---|
| Showcase search page | A visitor searches published pages on `/recherche` and `/search`; a shop leaves both to its theme | "Search"; `Search/Front/CmsSearchController.php`, `Search/PageSearch.php`, `Search/SearchTerms.php`, `Search/SearchExcerpt.php`; `cms_page_search`; `/recherche`, `/search` | core | storage, languages, theme, settings | same | seen: demo `SearchPageTest` |
| Search text extraction | Plain text is extracted at publication; only reachable pages are searched, filtered in SQL | "Search"; `Search/SearchTextExtractor.php` | core | storage | same | unit only: demo `SearchPageTest`, `SearchTextExtractorTest` |
| Search results markup | The results page answers `noindex, follow`; a theme overrides `cms-search.html.twig` | "Search"; `Search/Front/CmsSearchController.php` | core | theme, languages, settings | same | in part: demo `SearchPageTest` |
| TntSearch index | With TntSearch, a `CmsPageIndex` is registered on the same rows | "Search"; `Search/Tnt/CmsPageIndex.php` | Thelia adapter | none | no: needs TntSearch | in part: Thelia `ZonePageOfflineTest`, `SoftDependencyGuardTest` |

### Sitemap and SEO fields

| Feature | What it does | Where today | Lands in | Needs | Symfony host | Proof (8E) |
|---|---|---|---|---|---|---|
| Pages in the sitemap | A theme adds published pages with `theme_hook('sitemap.urls')`; `lastmod` is the publication date, hreflang links included | "Sitemap"; `Sitemap/SitemapThemeHook.php`, `Sitemap/SitemapEntry.php` | core, with a Thelia part (theme hook) | head of a page, languages, addresses, settings, storage, theme | same, through a route | in part: demo `SitemapTest`; Thelia `SitemapThemeHookTest` |
| Pages left out of the sitemap | Bin, drafts, scheduled, expired and `noindex` pages are not listed | "Sitemap"; `Sitemap/SitemapBoundary.php` | core | storage | same | seen: demo `SitemapTest`, `DbalPageRowsTest` |
| Sitemap cache | The finished XML is kept per language and host, dropped on change or on a scheduled date | not in the README; `Sitemap/SitemapCache.php` | core | storage, settings | same | in part: demo `SitemapAfterTagChangeTest` |
| Canonical typed by an editor | The canonical address from the SEO tab of a page is served | not in the README; `Seo/PageCanonicalListener.php` | core, with a Thelia part (SEOne event) | head of a page | no: needs SEOne | seen: Thelia `PageHeadHandOverTest` |
| Canonical of a stand-in page | A page shown on a missing address names the page served | not in the README; `Seo/StandInPageCanonicalListener.php` | core, with a Thelia part (SEOne event) | head of a page, languages | no: needs SEOne | seen: Thelia `StandInPageCanonicalTest`, `PageHeadHandOverTest` |
| Hreflang of a page | Alternates point at the page in each language, from the switcher service; `cms_page_alternates` | not in the README; `Seo/CmsPageHreflangListener.php` | core, with a Thelia part (SEOne event) | head of a page, languages | no: needs SEOne | seen: Thelia `PageHeadHandOverTest`, `OneLanguageRuleHreflangTest` |
| SEOne element for pages | SEOne learns the `cmspage` view | not in the README; `Seo/CmsPageSeoElement.php` | Thelia adapter | languages, settings, storage | no: needs SEOne | seen: Thelia `PageHeadHandOverTest`, `RequestPageHeadTest` |

### Cache

| Feature | What it does | Where today | Lands in | Needs | Symfony host | Proof (8E) |
|---|---|---|---|---|---|---|
| Cache tags | Each page carries `Cache-Tag` and `Surrogate-Key` naming page, menus and settings | "Shared cache"; `Http/CacheTags.php`, `Http/PageCachePolicy.php`, `Http/PageCacheListener.php` | core | settings | same | seen: demo `PageServingTest`, `ReadApiTest` |
| Purge hook | A project implements `CachePurgerInterface`; publishing and saving a menu send purges; a failing purger is logged | "Shared cache"; `Http/CachePurger.php`, `Http/CachePurgerInterface.php` | core | none | same | in part: demo `PageWriterTest` |
| Public only when safe | A page is `public` only for a plain GET, no session, 200 and no cookie; `http_cache_ttl` sets the lifetime, never past the next publication date | "Shared cache"; `Http/PageCachePolicy.php` | core | settings | same | in part: demo `PageServingTest` |
| Core shared cache | `shared_cache_mode` hands pages and purges to the Thelia core cache | "Shared cache"; `Http/SharedCache/CmsSharedCacheContributor.php`, `Http/SharedCache/CoreSharedCache.php`, `Http/SharedCache/SharedMaxAgeCapListener.php` | Thelia adapter | none | no: needs Thelia 3.3 cache | seen: Thelia `CoreSharedCacheTest` |

### Security headers and consent

| Feature | What it does | Where today | Lands in | Needs | Symfony host | Proof (8E) |
|---|---|---|---|---|---|---|
| Content-Security-Policy | An admin picks `off`, `report-only` or `enforce` and extra hosts for images and fonts; shop pages never get it | "Security headers"; `Http/ContentSecurityPolicy.php`, `Http/ContentSecurityPolicyListener.php`, `Http/ContentSecurityPolicySettings.php` | core, with a Thelia part (shop pages excluded) | settings | same | in part: demo `SettingsScreenTest`, `PagePreviewTest`; Thelia `ContentSecurityPolicyListenerTest` |
| CSP report log | The browser posts reports, logged once an hour per kind, at most 100 an hour | "Security headers"; `Front/ContentSecurityPolicyReportController.php`; `/cms/csp-report` | core | none | same | in part: demo `PublicRoutesTest` |
| Scripts screen (hidden) | An admin pastes third-party snippets with a placement and a consent vendor; saved snippets still render, the screen answers 404 | "Scripts and measurement"; `Script/Admin/CmsScriptAdminController.php`, `Script/ScriptRenderer.php`, `Script/ScriptPlacement.php`, `Script/ScriptThemeHook.php`; `cms_script`; `admin.cms.scripts.` | core, with a Thelia part (theme hook) | theme, access, storage | same | in part: demo `ScriptsStayClosedTest`, `PlacesTest`, `DbalScriptRowsTest`; Thelia `HiddenScreensTest`, `PlacesTest` |
| Consent gate | A snippet naming a vendor is written in a `<template>` and released after consent | "Scripts and measurement"; `Script/ConsentGate.php` | core | head of a page | same | not seen: demo `ConsentGateTest`; not checkable in the demonstration host |
| Axeptio and Consent Mode | The Axeptio layer loads first, Consent Mode defaults are denied, a JSON map grants signals per vendor | "Scripts and measurement"; `Script/Admin/ConsentSettingsType.php`; `axeptio_client_id`, `axeptio_cookies_version`, `axeptio_consent_map` | core | head of a page, settings | same | in part: demo `PlacesTest` |

### Settings of the site

| Feature | What it does | Where today | Lands in | Needs | Symfony host | Proof (8E) |
|---|---|---|---|---|---|---|
| Settings screen | CMS > Settings holds mode, 404, bin, cache, CSP, maintenance and generator values stored in `module_config` | "Configuration"; `Settings/Admin/CmsSettingsController.php`, `Settings/Admin/CmsSettingsType.php`, `Settings/CmsSettings.php`; `admin.cms.settings.edit` | core | settings, access | same | seen: demo `SettingsScreenTest` |
| Showcase mode | A showcase site answers 404 on `/cart`, `/order`, `/checkout` and puts CMS first in the menu; exposed as `cms_is_showcase` | "Showcase mode, maintenance and the 404"; `Settings/SiteMode.php`; `site_mode`, `cms_is_showcase` | Thelia adapter | settings | same, without the cart and the menu of the shop | in part: demo `SiteModeDefaultTest`; Thelia `ShopRoutesTest`, `SettingsScreenTest`, `ShowcasePriceDisplayScreenTest` |
| Editor profile | Saving showcase mode creates the Editor profile (pages, menus, media, forms, no shop, no settings, no free HTML) once | "Showcase mode, maintenance and the 404"; `Settings/EditorProfileSeeder.php` | Thelia adapter | access, languages, storage | no: Thelia profiles (default roles instead) | seen: Thelia `SettingsScreenTest`, `ContentRightsTest` |
| Maintenance mode | The site answers 503 with `Retry-After`, with a CMS page, IP and CIDR allow list, back office and signed-in admin let through | "Showcase mode, maintenance and the 404"; `Settings/IpAllowlist.php`; `maintenance_active`, `maintenance_allowlist`, `maintenance_page_id` | core | settings, languages | same | seen: demo `SettingsScreenTest`, `PageServingTest`, `ClosedSiteSignedInTest`, … |
| 404 page | A CMS page is served with status 404 for unknown addresses | "Showcase mode, maintenance and the 404"; `404_page_id` | core | settings, languages | same | seen: demo `PageServingTest` |
| Bin retention | Deleted pages stay `trash_retention_days` days (0 keeps them) | "Configuration"; `Settings/CmsSettings.php`; `trash_retention_days` | core | settings | same | in part: demo `SettingsScreenTest` |
| Publication checks | `warn` or `block` for heading and accessibility problems at publication | "Configuration"; `Settings/CmsSettings.php`; `heading_check_mode`, `accessibility_check_mode` | core | settings | same, the modes set in the configuration `openstudio_cms.site` | in part: demo `DbalSettingStoreTest`, `CmsSettingsTest`; Thelia `PublishAccessibilityTest`; browser 2026-12-06, in part |
| Site icon | A theme draws the store icon with `cms_site_icon()`, served on `/site-icon` cached a day | "Site icon"; `Settings/SiteIcon.php`; `cms_site_icon`, `/site-icon` | Thelia adapter | settings | same | in part: demo `PublicRoutesTest`, `ConfiguredSiteIconSourceTest`, `CmsFunctionsTest`; Thelia `TheliaSiteIconSourceTest`, `SiteIconControllerTest`, `SiteIconRenderingTest` |
| Site styles | The colours, fonts and text sizes of the theme are changed on CMS > Site styles, beside a page of the site, then become a stylesheet | "Permissions"; `Settings/SiteStyles.php`, `Settings/Style/ThemeSettings.php`, `Settings/SiteStylesCss.php`, `Settings/Admin/SiteStylesScreenController.php`, `Settings/SiteStylesPlaceWriter.php`; `/cms/site-styles.css`, `admin.cms.styles.show` | core, with a Thelia part (theme hook) | theme, settings | same | seen: demo and Thelia `SiteStylesScreenTest`, `PlacesTest`; demo `PublicRoutesTest` |
| Uploaded fonts | A `.woff2` file sent from CMS > Site styles is stored under `local/media` and served; a font in use is not deleted | not in the README; `Settings/SiteFonts.php`; `/cms/fonts/{file}` | core | storage | same | seen: demo and Thelia `SiteStylesScreenTest`; demo `PublicRoutesTest`, `SiteFilesTest` |
| Page types screen | An admin lists, creates, edits fields of and deletes page types, with a model | "Page types"; `Settings/Admin/PageTypeAdminController.php`, `Settings/Admin/PageTypeCreateType.php`; `cms_page_type`, `admin.cms.settings.page_types.list` | core | storage, access, languages | same | seen: demo `PageTypeScreenTest` |
| Generator settings | Effort, token limits, web fetch, component making and an AI label sentence | "Configuration"; `Settings/Admin/AiAvailabilityNotice.php`; `generator_effort`, `generator_max_tokens`, `generator_web_fetch`, `cms_ai_label` | core, with a Thelia part (AI settings of the core) | AI, settings | same, gateway only | in part: demo `SettingsScreenTest`, `AiSettingsWordingTest`; Thelia `GeneratorSettingsScreenTest`, `SettingsScreenTest` |
| Tags screen | An editor lists, adds, colours and deletes the page tags; `cms_pages_tagged` lists pages of a tag | "Tags"; `Page/Admin/CmsTagAdminController.php`, `Page/PageTagColor.php`; `cms_tag`, `cms_pages_tagged`, `admin.cms.tags.` | core | storage, access | same | seen: demo `TagScreenTest`, `CmsFunctionsTest` |

### Rights

| Feature | What it does | Where today | Lands in | Needs | Symfony host | Proof (8E) |
|---|---|---|---|---|---|---|
| Nine resources | Nine rights (page, generate, menu, media, custom-code, settings, form, answers, answers export) are seeded with no access | "Permissions"; `Security/CmsResources.php`, `Security/CmsAdminResourcesCompiler.php`; `admin.cms.page`, `admin.cms.generate`, `admin.cms.menu`, `admin.cms.media`, `admin.cms.custom-code`, `admin.cms.settings`, `admin.cms.form`, `admin.cms.form.answers`, `admin.cms.form.answers.export` | core, with a Thelia part (profiles screen) | access | same, Symfony attributes and default roles | in part: demo `SymfonyAdministratorAccessTest`, `CmsRoleVoterTest`; Thelia `TheliaAdministratorAccessTest`, `AdminResourcesUpdateTest` |
| Guard on every admin route | Every `/admin/cms` route is checked by section, with a login redirect and a CSRF token on writes | "Permissions"; `Security/CmsAdminGuard.php` | core | access | same | in part: demo `MediaScreenTest`, `MenuScreenTest`, `PageTypeScreenTest`, …; Thelia `WriteRoutesTest`, `LoginRedirectTest` |
| Split rights inherit | A new right split from an old one gets the old access of each profile | "Permissions" | Thelia adapter | access | no: Thelia profiles | seen: Thelia `AdminResourcesUpdateTest`, `PagePublishRightTest` |
| Folders menu merged | The Thelia Folders menu is hidden and the CMS links to folders, keeping `admin.folder` | "Permissions"; `Hook/CmsSideNavHook.php` | Thelia adapter | access, theme | no: shop only | seen: Thelia `FolderNavigationTest` |

## Not sure

What the reading could not settle.

- Header zone on the page list: `Page/Admin/CmsPageAdminController.php` handles `HeaderZone::MODEL`, but `Zone/` is outside my part, so its behaviour and destination are not established.
- `Config/update/1.0.0-alpha.2.sql` to `Config/update/1.1.0.sql`, `2.13.0.sql` and `2.16.0.sql` were not read line by line; their effect is only taken from file names and headers.
- Symfony host for the activation, update and deactivation rows is a destination guess: no Symfony host code exists to check.
- Video props and the `cms_video_conversion` table: converted in the background (ADR 0013) but the media domain was not mine; owner and port not checked.
- `thelia_cms:media:import-catalogue` (`Media/ImportCatalogueImagesCommand.php`): outside my folders, left to the media part.
- `thelia_cms:publish` and the SEO fields on the content screen: belong to the page lifecycle part.
- Dashboard counts of stale translations and pages with accessibility problems: seen in `README` only, screen code not read.
- Whether the core can use Thelia AI "usages" and guardrails: the Symfony host has only a gateway and a journal, so the judge may not carry over.
- Where `Media/Admin/SvgWay.php` and `Media/Svg/SvgUpload.php` sit in a multi-file SVG flow: read only by docblock.
- Whether the scripts, tags and site styles rows belong to another inventory part; they are listed here because their templates were assigned.
- Destination of `Http/ConsoleRequest.php` and `Http/CoreUrls.php` (Thelia shims for commands and menus); assumed Thelia adapter, no row.
- Table names `cms_menu_i18n`, `cms_menu_item_i18n`, `cms_form_i18n`, `cms_form_field_i18n` follow the Propel i18n behavior in `Config/schema.xml`; not seen in the SQL file.

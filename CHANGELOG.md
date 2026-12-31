# Changelog

All notable changes to the bundle `openstudio/cms-bundle` are documented here. The changes of the Thelia module
(`thelia/cms-module`, folder `thelia-module/`) up to its version 2.43.1 are in `thelia-module/CHANGELOG.md`.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and
this bundle adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.9.2] - 2026-12-31

The home page no longer repeats its address in its `hreflang` tags. Nothing to migrate: `composer update openstudio/cms-bundle`. The
sitemap can show its old version for a while: the notes of 1.9.1 say how long, and how to empty its caches.

### Fixed

- The head of the home page no longer repeats one address in its `hreflang` tags. When every language of the site answers on the
  same address, it has no `hreflang` and no `x-default`; when only some share it, the address is given once, for the default
  language first. The sitemap follows the same rule. `head.alternates` and `head.xDefault` of the page API change with it; the
  language switcher does not.

## [1.9.1] - 2026-12-31

The sitemap no longer repeats the home page. Nothing to migrate: `composer update openstudio/cms-bundle`. On a Thelia shop, the
old sitemap can show for up to three hours: the bundle keeps its entries for one hour by default (`cache_ttl`), then Flexy keeps the
whole sitemap for two (`sitemap_ttl`). To see the new one at once, run these two commands in this order:

```bash
php bin/console cache:pool:invalidate-tags thelia_cms_sitemap
php bin/console cache:clear
```

The second one alone is not enough: it leaves the entries of the bundle.

### Fixed

- The sitemap lists the home page once when every language of the site answers on the same address, with its latest publication
  date and no alternate. It listed that address once per language. Nothing changes when each language has its own address
  (thelia-modules/TheliaCMS#286).

## [1.9.0] - 2026-12-31

An administrator sets the size of the buttons of the whole site from the site styles screen.

To update: `composer update openstudio/cms-bundle`. No table changes, no new right. A Thelia 3.4 shop updates Flexy to 1.5.2 to see
the setting; `thelia/cms-module` 3.6.0 works with this version.

### Added

- The site styles screen sets the size of the large, medium and small buttons, when the buttons of the theme read
  `--font-size-button-l`, `-m` and `-s`. Those of Flexy do in 1.5.2, the version for Thelia 3.4, and after 1.6.2; with another
  version the group is not shown.

## [1.8.0] - 2026-12-30

An administrator changes the colours, the fonts and the text sizes of the whole site from the back office, beside a real page
that follows as they go, and publishes them in one click.

To update: `composer update openstudio/cms-bundle`. No table changes. The new right "Site styles" is given to no profile. On a
Thelia shop, update `thelia/cms-module` to 3.6.0 with it, which needs Thelia 3.4.8.

### Added

- A screen "Site styles" under CMS (`/admin/cms/styles`): the colours, the fonts and the sizes of the texts the theme declares,
  changed beside a real page of the site that follows as you go, on mobile, tablet or desktop. Publishing puts them online at once,
  and the version before comes back in one click. A warning names the texts that become hard to read. A new right opens it,
  "Site styles" (`admin.cms.styles`: view tries, update publishes), that `ROLE_CMS_EDITOR` does not give. A theme offers its
  variables as [Front output](docs/site/docs/front-output.md#what-a-theme-lets-the-site-change) says.
- `.woff2` fonts of the site, sent and deleted from that screen. A font in use is not deleted.
- An export carries the styles of the site, and a ZIP its fonts. An import applies them with the settings, and leaves out what the
  theme of the site does not have.
- The documentation of the back office explains the site styles screen, whose help link opens that part.

## [1.7.0] - 2026-12-28

A site moves from one host to another, with its images, from the back office or the command line, and its import can be checked
first. The numbers 1.6.0 to 1.6.2 are kept by Packagist for old versions of the Thelia module: there is no 1.6 of the bundle.

To update: `composer update openstudio/cms-bundle`, then `doctrine:migrations:diff` and `migrate` (a new table). On a Thelia shop,
update `thelia/cms-module` to 3.5.0 with it. The new right "Import / export" is given to no profile.

### Added

- The export and the import of a site are in the bundle: `ImportExport\SiteExporter`, `ImportExport\SiteImporter` and the steps of
  the import, from the Thelia module. A host gives two ports: `Catalogue\CatalogueItemKeys` (how an item of the shop is named in
  the file) and `ImportExport\ExportingHost` (the version the file carries).
- `openstudio_cms:export` and `openstudio_cms:import`, on a Symfony host too. A file exported from a Thelia shop comes in there:
  what belongs to the shop is left out and named in the report.
- `openstudio_cms:import --dry-run` says what an import would add, replace and leave alone, with its warnings, and changes
  nothing. In code: `SiteImporter::simulate()`.
- `openstudio_cms:export site.zip` writes the images, the videos and the documents attached to the pages with the site, and
  `openstudio_cms:import site.zip` brings them in. An image the site has already is recognised by its content and keeps its texts
  here; importing the same file twice adds nothing. Needs the PHP extension `zip`; a name in `.json` gives the site without its
  files, as before.
- Each file of the archive goes through the checks of the screen it would be sent on, and one that fails is named and left out.
  `openstudio_cms.transfer` (`max_bytes`, 1 GB; `max_files`, 5,000) sets the ceilings of the whole.
- A screen "Import / export" in the back office (`/admin/cms/transfer`): the site as a ZIP or as a JSON file, and the import of a
  file in two steps, its check, which changes nothing, then the import. A new right opens it, "Import / export"
  (`admin.cms.transfer`: view exports, update imports), that `ROLE_CMS_EDITOR` does not give.
- The report of an import, and the reason a file is refused, are read on the screen in the language of the back office, in French
  and in English. The commands stay in English. In code: `ImportReport::warningTexts()`, beside `warnings()`.
- The documentation of the back office explains the import / export screen, whose help link opens that part.
- The table `cms_imported_media` (port `ImportExport\Storage\ImportedMediaRows`): run `doctrine:migrations:diff` and `migrate`.
- Contracts of the export and of the import in `Tests/Contract/ImportExport/`, played on both hosts.

### Changed

- Conflicts with `thelia/cms-module` before 3.5.0, which holds the export and the import itself: Composer keeps 1.5 on a shop that
  has not moved.
- The import runs through `Storage\Transactions`: the caches are emptied once the import has committed, by the same rule as the
  other writes of the bundle.
- The file of an export says of each image its SHA-256, its texts by language and whether it is decorative. The version of the
  format stays 5: an older reader ignores these keys.
- A page type or a tag written in a unit of work enters the activity log once the unit has committed.

### Fixed

- The pictures of the back office documentation keep to the width of the screen on a Symfony host: the page scrolled sideways.

## [1.5.4] - 2026-12-28

An imported document shows the images of the site it is imported on. Nothing to migrate: `composer update
openstudio/cms-bundle`.

### Added

- `ImportExport\DocumentMedia` reads and replaces the ids of the images and videos the sections of a document hold.

### Fixed

- `ImportExport\Step\ImportedContent` points the images and videos of an imported document at the ones of the site, and takes
  out the ones it does not have. It takes a `DocumentMedia` as its last argument.

## [1.5.3] - 2026-12-28

A free text section the model leaves empty is sent back. Nothing to migrate: `composer update openstudio/cms-bundle`.

### Fixed

- A free text section the model leaves without text is sent back, like a brief answered without a section. The model could
  leave `html` out or name it otherwise: the prop is optional, so the section was stored empty while the reply said the text
  was written, and a translation wrote that nothing over the text of its source. The generation fails if the text is still
  missing after the corrections. A section that was already empty before the request is left as it is.

## [1.5.2] - 2026-12-24

Corrections of the variants of the components of the theme. Nothing to migrate: `composer update openstudio/cms-bundle`.

### Fixed

- A variant of a component of the theme takes the place of the original on a page, at the same width and with the same space
  around it. It was as wide as the components of the site, and changed the layout of a page that holds only components of the
  theme. A variant with something written around the component keeps the width of the components of the site. A page already
  online takes the correction when it is published again, or with a new rendering of the pages.
- The screen of a component of the theme that can have no variant names the prop by the label of its form, not by its code.
- A code already taken by another component of the site is said in the language of the back office.
- Putting away a component that a single other one draws is said in the singular.
- The help named "Ask a change" a panel called "Make it change" on the screen of a component of the site.

## [1.5.1] - 2026-12-24

The same code as `1.5.0`, under a number Packagist can serve. A site on `^1.4` or `^1.5` takes it with
`composer update openstudio/cms-bundle`.

### Fixed

- `1.5.0` on Packagist is not this bundle: under that name Packagist had kept a tag of TheliaCMS, an old Thelia module, as it
  had for `1.0.0`. Do not install it. A test now refuses the numbers Packagist keeps for those tags.

## [1.5.0] - 2026-12-24

Do not install `1.5.0` from Packagist: take `1.5.1`, the same code.

A component of the theme can have a variant, a component of the site that draws it and has its own styles (ADR 25). Nothing
to migrate, on a Thelia shop as on a Symfony host.

### Added

- "Make a variant" on the screen of a component of the theme: a component of the site that draws it, with the same props and
  the same example, as a prototype and without a call to the generator. It is made to be given styles of its own or something
  around it; the theme keeps what is inside. A component with a prop that a component of the site cannot hold (a JSON value, a
  list of plain texts, a list of more than 24 rows) has none, and its screen names the prop.
- A component of the site names the components it draws, and one of the theme the components that draw it, on their screens and
  in the list. Putting a component away names, before and after, the ones that will draw nothing in its place.
- A change asked of a component that draws one of the theme sends the generator the markup of that one, so its styles target
  classes that exist. The generator may answer that the change cannot be made, and says why: what is inside belongs to the
  theme. An answer whose example leaves the place of the theme empty is sent back for correction.
- The help of the back office explains how to make a variant of a component of the theme, and what it can change.

### Fixed

- A picture a component of the site hands to another with `cms_component()` keeps the framing its editor chose.

## [1.4.0] - 2026-12-24

A catalogue item follows a page template, as a page does (ADR 24). A Thelia site needs `thelia/cms-module` 3.3.0, which
stores the template of an item and implements the method added to `PageTypeRows`: the bundle conflicts with the versions
before it, and Composer keeps 1.3.0 on a site that has not moved.

### Added

- The help of the back office explains how to give a page template to a sheet of the shop, and what differs from a page.
- What a page template applies to is ticked on its settings screen, on a host that has catalogue items: pages, and the
  types of items the host names (`Catalogue\OfferedItemTypes`, none on a Symfony host, where nothing is asked). A
  template that does not apply to pages is no longer offered to a new page; the pages that have it keep it.
- The content screen offers a content that picks its template there (`ContentSubject::$templateChoice`) the templates that
  apply to it, and "Start from the model": the draft takes the sections of the model page in the language edited, the one it
  replaces is kept with the previous drafts, and Undo brings it back.
- The generator follows the page template of a catalogue item: `GenerationTargets::forItem()` gives its details and the
  draft of its model, and the request names the item where that of a page names the page. The request of a page, and of an
  item without a template, is the same to the byte.
- A catalogue item holds values for the fields of its page template (`Catalogue\ItemFields`), filled in on its content
  screen in the "Fields" tab of a page, or by the generator. They wait for the publication, where the ones of a page are
  online once saved: publishing a language puts online its values and the ones shared by the languages, and is refused
  while a required field is empty. An item with values and no section can be published. "Start from the model" fills the
  fields left empty.
- A content screen of your own saves the fields of its template by implementing `Generation\Admin\FieldsScreenTarget`, and
  a content that may go online with no section answers `Content\Editing\PublishedWithoutSections`. Neither changes the
  interfaces they stand next to.
- The storage of the page template of a catalogue item: the port `Catalogue\Storage\ItemTemplateRows`, answered empty
  on a Symfony host, and what a template applies to (`Page\PageTypeTargets`, column `applies_to` of `cms_page_type`),
  pages only for every template that exists. A Symfony host generates a migration for the column
  (`doctrine:migrations:diff`). An implementation of `PageTypeRows` of your own has a method to add, `writeAppliesTo()`.

## [1.3.0] - 2026-12-23

### Added

- The fields of the template of a page are filled in on its content screen, in a "Fields" tab with the same form as the one
  of its settings, which stays. They are saved apart from the draft and are online at once on a published page, as they were.
  A publication refused for an empty required field opens the tab on that field. A value its field refuses comes back in the
  form with what was typed, and fields typed and not saved stay while a section is changed.

### Changed

- The generator writes the page in the language edited and speaks to the editor in the language of their back office: the
  reply of the thread, and the list of what was left out, by the model or by the site. Both came in the language of the
  page, or in one the model chose. The language the editor writes in changes neither, and the past replies are not
  translated. A command that asks for a page is answered in the default language of the site.
- The input of the thread is one frame under the last answer, drawn as the next message: a title that says what is sent (the
  brief, a change of the whole page, or of the section aimed at), the text, the file joined, named and taken off in a
  click, and the button. It is held at the foot of the panel when the thread is longer than it.
- The message sent shows in the thread at once, and the input is free for the next one, which is sent once the answer is
  there. A request that is not taken gives the message back with its file and its section. What is being written stays,
  with its file and its section, when the screen is drawn again.
- The help of the back office describes the content screen as it is: the tabs of its panel, the thread, the section aimed at,
  the fields of the template and the language written again from another. It still named buttons and a history that 1.1.0
  replaced.

## [1.2.1] - 2026-12-23

### Fixed

- Where the AI cannot write a page (no connection or model, a usage turned off, a key that cannot be read), the content
  screen says so in the "Writing" tab, with the reason the settings give and, for who may open them, a link to the AI
  settings. It opens on the "Sections" tab, and a button of the "Writing" tab leads there. It showed an empty thread that
  promised a brief, with no button to write one and no way out.
- A profile without the right to use the generator gets the same way out, below its own notice. The "New brief" button, whose
  dialog could not be sent, is no longer drawn for it, and a page without content no longer tells it to write a brief.
- A list in a row of another list can be edited in the form of a section, as TheliaCMS 2.43.5 fixed it. With a list
  nested in the rows of another one (the pictures of each slideshow), the outer list showed no "Add a row" button, and the
  first button of the inner list added a row to both; a row added during the edit could not take rows of its own, rows
  added in a nested list shared one index, and moving a row of a nested list near its end sent it to the outer list. Each
  list now reads its own buttons, a nested list names the rows of its prototype apart (`__name1__`, …) and follows its row
  when the rows of the outer list are moved.

## [1.2.0] - 2026-12-23

### Added

- The content screen writes a language that already holds a draft again from another one, whenever the editor asks: "Write
  this language again from another", with the language to write from, folded above the tabs of the panel. It was offered only
  once the language followed another whose draft had changed since. The replacement is confirmed first, and the draft
  replaced is kept with the previous drafts. Where the type of the page has translated fields, the screen says that their
  values are replaced and not kept.

### Changed

- "Help on this screen" of the content screen is an icon at the end of the toolbar, after "Preview". It had a row of its own
  at the top of the panel, which goes to the thread and the list of sections (#181).

### Fixed

- The dialog that adds a section names six more components of Flexy in the language of the back office, each in its family
  and with its icon: the latest contents, the contents of a folder, the content card, the product card, the reassurance line
  and the rating. They were listed under "Other components" with the English words of the theme
  (thelia-modules/TheliaCMS#272).

## [1.1.2] - 2026-12-22

### Fixed

- "Edit" on a section of the preview opens its form from every tab of the panel. From the thread or the previous drafts,
  the form opened inside the hidden tab of the sections: nothing showed and the screen no longer answered. The panel now
  moves to the sections first.
- A streamed generation (a brief or a change on the content screen, a component of a page, a component of the site) could
  still break once the model had answered, behind a web server: the draft was not saved, or the answer stopped without its
  last event. 1.1.1 kept the session readable up to the end of the call; saving the document and the last message, which
  read the administrator and their language, came after it. The session now stays readable to the last event.
- In the thread of a page, a change by hand on a section with a long name no longer runs out of the panel: the name is cut
  at the width of the note, and shown whole on hover.

## [1.1.1] - 2026-12-11

### Fixed

- A streamed generation (a brief or a change on the content screen, a component of a page, a component of the site) ended
  on « an unexpected error » before any call to the model, seen on the demo served by `php -S`: the stream sent its first
  event, then opened the session Symfony had closed to read it, once the headers were gone. The session is now read before
  the first event. The tests run on the command line, where the stream sends nothing until it ends, and never saw it.

## [1.1.0] - 2026-12-10

A page is written as a conversation (ADR 23). A Thelia site needs `thelia/cms-module` 3.1.0, which adds the two columns
of the ledger: the bundle conflicts with the versions before it, and Composer keeps 1.0.x on a site that has not moved.

### Added

- The ledger of the generator keeps what the model told the editor for a turn of the thread of a page (ADR 23): a nullable
  column `reply` on `cms_page_generation`, after `running_claim`, read and written as `LedgerValues::reply` (last argument of
  its constructor, null by default). Nothing writes it yet. A Symfony host generates a migration for the column; a host that
  replaces `GenerationLedger` stores and gives back the reply, which `GenerationLedgerContract` checks on every write, the
  touch of a running call, its interruption, a retarget and the purge of a prompt.
- The ledger also keeps the ids of the sections a turn changed: a nullable column `changed_sections` (a JSON list), after
  `reply`, read and written as `LedgerValues::changedSections` (last argument of its constructor). Nothing writes it yet.
- `GenerationHistory::thread($target, $locale)` reads the thread of a page in a language (ADR 23): a
  `Generation\Thread\GenerationThread` of `ThreadTurn`s since the latest brief that wrote a draft, oldest first, each with
  what was asked, the section it was about, the reply, what was left out and the sections changed; a change by hand is a
  turn with its note. Translations and texts of a field are not turns. `GenerationHistoryContract` plays it.
- A page is written as a conversation, on the server side (ADR 23): a brief, a change on the whole draft and a change on one
  section ask the model for an optional `reply` (600 characters at most, cut past it), kept in the ledger with the ids of the
  sections the call changed, worked out against the draft it was given (`Generation\Thread\ChangedSections`); a change by
  hand keeps the sections it changed too (`GenerationHistory::recordManual()` takes them as its last argument). A change
  asked sends the earlier requests and replies of the thread before its prompt, as messages of the user and of the
  assistant, 10 turns and 6 000 characters at most, the most recent kept (`Generation\Thread\ThreadHistory`); the prompt
  says the draft prevails over them, and that a file joined belongs to this request alone. The request of a section names
  its section in the JSON of the brief (`section`). The screens show none of it yet.

### Changed

- The content screen of a page is written as a conversation (ADR 23): its panel has three tabs, the thread, the sections
  of the draft and the previous drafts. The thread shows the brief, each request with its author, what the model replied,
  the sections the turn changed (each shows itself in the preview), what was left out, the figures of the call and why a
  turn wrote nothing, with the changes by hand as notes in between, oldest first. Its input, fixed at the foot of the
  panel, is the brief on a draft with no section, then a change of the whole draft, or of one section aimed at from the
  preview ("Ask about it"), which posts to the route of a section; Ctrl+Enter sends. "New brief" opens the brief in a
  dialog. The change form and the history table are gone. The route of a section also reads the form of the thread,
  `cms_change` (`ContentScreen::THREAD_FORM`), as well as the forms named after a section. A section is quoted with its
  blocks apart ("Title Text", no longer "TitleText").
- The judge of a joined file reads the request as the last message of the user, and judges every request whose last message
  is the user's: an earlier turn of a thread before the request is no longer read as a turn the model answered, which
  would have let a file joined to a change go unjudged. A correction of a generation already judged finds the verdict of its
  call (by correlation id and files) and makes no call. `ReferenceFileJudge::judge()` names its second argument
  `$awaitsTheModel`; `ReferenceFileJudge::awaitsTheModel()` says it from the roles of the messages.

### Fixed

- The back office no longer waits for a call to the model. While a brief, a change of a page, a component or the text of a
  field was being written, every other screen the editor opened waited for the end of the call, minutes long with a slow
  model: the call opened the session again, and a session kept in files stays locked until the script ends. The call now
  reads a copy of the session (`Generation\Admin\DetachedSession`, of the class of the host's session), and the session
  itself is closed before the model is called.
- A brief answered without a section is no longer a page written. The model could answer a brief with a document holding
  no section: the history said "Written" and the page stayed empty. The answer is now sent back like any document that
  cannot be stored (`PageGenerator::EMPTY_DOCUMENT`), and the brief fails if the model still writes no section after the
  corrections.

## [1.0.2] - 2026-12-09

The fixes of TheliaCMS 2.43.2 to 2.43.4, merged.

### Fixed

- `PublishedContentSanitizer::html()` refuses markup nested more than 512 levels deep (`MAX_DEPTH`) with an
  `InvalidDocumentException` ("The markup is nested more than %d levels deep.", `openstudio_cms` catalogue), read in one pass
  before the parser runs. Inside the length limit, a deep nest cost the parser more than the square of its depth and could crash
  PHP; browsers stop building a tree at 512 levels, so no page written by hand or by a block comes near it.
- A section saved by its manual form keeps the pictures it already holds. An image or a video that was not tagged for the CMS
  (loaded by an import or another tool) was set to empty on every save, though nothing had changed; an id the section already
  holds is kept, only a new id is checked against the library of the CMS.
- The history of a brief says why a web page could not be read: the HTTP status or the message of the network error, cut to
  200 characters, follows the label, and the failure is written to the log as a warning. `FetchedPage` and `WebPageRead` take an
  optional `detail` (last argument of their constructors), and `WebPageRead::toArray()` writes it only when there is one.

## [1.0.1] - 2026-12-09

The first stable version on Packagist: the same code as `1.0.0`. Require `^1.0`.

### Fixed

- `1.0.0` is a GitHub release only. Under that name Packagist had kept a tag of TheliaCMS, the history this repository comes from (a
  Thelia module, namespace `TheliaCMS\`), and a version name Packagist has indexed once is never indexed again on another commit.
  The version `1.0.0` is removed from Packagist; `1.0.1` carries the code of the stable release.

## [1.0.0] - 2026-12-09

The first stable version: the names, the PHP API, the routes and the payloads follow Semantic Versioning from this release on.
Not on Packagist: install `1.0.1`.

### Changed

- `symfony/ux-icons` and `symfony/ux-twig-component` are accepted in 3.x as well as 2.36 or later: a host on Symfony UX 3 (PHP 8.4) installs the bundle.
- The links of the list of components and of a component in the back office read "See how they render in the showcase" and "See it in the showcase" (`openstudio_cms` catalogue, `en_US` and `fr_FR`), no longer "toolkit": they open the component showcase when the host gives an address for it.

### Fixed

- The role voter of a Symfony host (`CmsRoleVoter`) declares the `?Vote $vote` parameter of `Voter::voteOnAttribute()`: on `symfony/security-core` 8.x, which the bundle accepts, its class no longer fails to load.

## [1.0.0-rc.1] - 2026-12-07

### Changed

- **The service tags of the bundle all start with `openstudio_cms.`.** `thelia_cms.content_kind`, `thelia_cms.section`,
  `thelia_cms.section_provider`, `thelia_cms.partial`, `thelia_cms.place_writer`, `thelia_cms.generator_tool` and
  `thelia_cms.cache_purger` are now `openstudio_cms.content_kind`, `openstudio_cms.section`,
  `openstudio_cms.section_provider`, `openstudio_cms.partial`, `openstudio_cms.place_writer`,
  `openstudio_cms.generator_tool` and `openstudio_cms.cache_purger`; `theliacms.svg_optimization_level` is now
  `openstudio_cms.svg_optimization_level`. A host or a module that tags a service through the interface is not touched;
  one that writes the old string (in a `services.yaml`, an `#[AutoconfigureTag('…')]`, an `#[AutowireIterator('…')]`) must
  write the new one. The names of the constants do not change.

## [1.0.0-alpha.4] - 2026-12-06

### Added

- **The edit button on a Symfony host.** An account that may change pages (`Update` on `admin.cms.page`) sees a button
  in `layout.body.bottom` on a page the bundle serves, on the home page and on the page shown at an unknown address. It
  opens the content screen of the page in the language served (`edit_locale`). The answer that carries it is
  `private, no-store`; the signed preview of a page does not show it. The writer of the place, its template and its
  texts are now in the core; a new port, `Front\EditButtonLinks`, says where the button leads (Thelia: the language by
  its id, as before, and the document of a catalogue item; Symfony: the language by its locale, no item). On Thelia the
  button and its link are unchanged.
- **The purge of the bin on a Symfony host.** `openstudio_cms:maintenance:purge` now deletes for good the pages left in
  the bin longer than `trash_retention_days` (30 by default), with their addresses, their steps of undo and their
  documents, whose files go once the deletion is committed; `--dry-run` counts and deletes nothing. Until now nothing
  deleted a binned page outside Thelia. `thelia_cms:pages:purge-trash` (and its `--dry-run`) runs it on demand on both
  hosts, under the same name.

### Fixed

- **`thelia_cms:component-bench:media` outside a clone.** The media of the bench are in the repository, not in the archive
  Composer installs: run from an installed package, the command now fails with a message that says so (a clone of
  `openstudio-fr/cms-bundle` is needed, or `--dir`), instead of an error about a missing manifest. It reads where it did in a
  clone.
- **`thelia_cms:component-bench:run` and `:check` outside a clone.** Their default folder of cases is in the repository, not
  in the archive: run from an installed package, they now fail with a message that says so (a clone, or `--cases`), instead
  of finding no case.

## [1.0.0-alpha.3] - 2026-12-06

### Fixed

- **The bundle is inert until `openstudio_cms:` is written.** Installed by Composer, the bundle is registered by Symfony
  Flex in `config/bundles.php` (an auto-generated recipe, whatever the `type` of the package), and it used to refuse an
  empty configuration: a fresh Thelia host died at boot, and a Symfony application at `cache:clear` after the install. It
  now registers nothing (no service, no `openstudio_cms.*` parameter) and does nothing at boot until a key is written under
  `openstudio_cms:`; `openstudio_cms: ~` counts as no key. Once a key is written, `sign_in_route` and `media_directory`
  are required, with the same messages. The README and the docs no longer say that Flex does not register the bundle.

## [1.0.0-alpha.2] - 2026-12-06

### Changed

- **The first pre-release on Packagist.** The code is the one of `1.0.0-alpha.1`; only the changelog and the docs
  change. `1.0.0-alpha.1` stays a GitHub release only: Packagist had indexed a version of that name from an old tag of
  the Thelia module, and it never publishes again a version name that a maintainer has deleted.
  `composer require openstudio/cms-bundle:^1.0@alpha` installs this version.

## [1.0.0-alpha.1] - 2026-12-06

### Added

- **A release of the bundle on a tag.** A tag `X.Y.Z` or `X.Y.Z-pre` pushed to the repository runs
  `.github/workflows/bundle-release.yml`, which creates the GitHub release with the notes of its section of this file
  (`.github/scripts/release-notes.sh <tag>`; a tag with a `-` is a pre-release). The two changelogs are separate: this one
  is the bundle's, `thelia-module/CHANGELOG.md` is the Thelia module's.
- **The README at the root is the one of the bundle.** It says what the bundle is, its state (pre-release), what it
  requires, how to install and register it, the two required keys of `openstudio_cms:` and the import of the routes, and
  points to `docs/site/docs/`. The README of TheliaCMS moved to `thelia-module/README.md` (its relative links now go up
  one level to `docs/` and `LICENSE`).

- **The bundle class `OpenStudio\CmsBundle\OpenStudioCmsBundle`.** A Symfony host registers it in `bundles.php`, writes
  its configuration under `openstudio_cms:` (`sign_in_route` and `media_directory` required; `page_controller`,
  `page_document_directory`, `font_directory`, `site_icon_file`, `countries`, `admin_form_themes`, `theme`, `site`
  and `ai` optional, with the defaults the hosts had) and imports the routes by the type `openstudio_cms`
  (`Symfony/Routing/BundleRoutes`, which runs `SymfonyRoutes::configure()`). A value that is not valid is refused when
  the container is built, with the name of its key. `boot()` hands the media library to the sections, so a process with no
  request and no command (a Messenger worker) draws images. The Thelia module registers no bundle and is unchanged. See
  `docs/site/docs/getting-started.md`, `configuration.md` and `upgrading.md`.

- **Two variants of the AI of the demonstration application.** `DEMO_AI=demo` runs a platform that answers what the
  request asks, with no key and no network (a page written from a brief, a change, a section, a text, a component; the
  judge of a joined file answers `reference`), so that a page can be written from a brief in a browser. `DEMO_AI=anthropic`
  runs the bridge of Anthropic on the key of the environment variable `ANTHROPIC_API_KEY` (read when the platform is
  made, written in no file); without it the demonstration starts without the generator and the log says so. `DEMO_AI=mock`
  is unchanged. See `docs/site/docs/ai.md`.
- **`CallCosts::known()` and `AiSettingsWording::documentation()`.** A host that keeps no price for its calls says so, and
  the help pages of the back office name the AI of the host (`cms_ai_documentation()`, `Generation\AiDocumentationPhrase`).
  A host that implements either port itself adds the method (see `docs/site/docs/upgrading.md`).

- **The generation screens on a Symfony host that runs the AI.** The four routes of the generator of the content editor
  of a page (`admin.cms.pages.content.{generate,revise,section,translate}`), the prototype of a component on a page
  (`admin.cms.pages.content.component.{generate,keep}`), the component of the site asked to the generator
  (`admin.cms.components.site.generate`) and the text written from a brief beside a field
  (`admin.cms.text.{generate,outcome}`) are in the core. `SymfonyRoutes::configure()` imports them through the route
  loader `openstudio_cms_generation`, which serves them only where `openstudio_cms.ai` is given: without the AI none of
  the nine exists and no screen draws them. The button that writes a text from a brief is drawn beside the summary and
  description of the settings of a page by `@CmsAdmin/_editor_scripts.html.twig` (`cms_text_brief()`). The sentences
  that say where the AI is set up (the settings card, the refusals of the generator) go through the port
  `AiSettingsWording`: unchanged on Thelia, they name `openstudio_cms.ai` on Symfony (`cms_ai_settings_sentence()`).
  The four routes of the editor of an item of the shop stay on the Thelia adapter (`ItemContentGenerationController`).
  Contracts `GenerationScreensContract`, `AiSettingsWordingContract`, `CatalogueSamplesContract`, and
  `FrontThemeContract` now plays `servesView()`; `JudgedGateway` plays `GatewayContract` on the demonstration host.
- **The AI port on a Symfony host, on `symfony/ai-platform`.** `Symfony\Ai\PlatformGateway` implements the port over the
  `PlatformInterface` service the application names (a suggestion of the bundle, not a requirement), with a model for each
  range of usages (`fast`, `standard`, `advanced`) and optionally one for a usage: `openstudio_cms.ai`
  (`platform`, `models`, `usages`, `prompt_retention_days`, `effort`), given as the new `$ai` argument of
  `SymfonyServices::configure()` through `AiConfiguration::fromArray()`. Every call writes one line of the new table
  `cms_ai_usage_log` (tokens, how it ended, the prompt, the system actor, no price: `CallCosts::of()` answers null); the prompts are emptied
  after `prompt_retention_days` (30 by default) by `openstudio_cms:maintenance:purge`. Untrusted texts go to the model as
  messages of their own, in an envelope with a token drawn for each call. A stream gives a tool call or a thought as
  `StreamProgress`, and a stream that stops before its end is a refusal marked `withoutItsEnd`, as on Thelia. The generator is available where a usage or its
  range has a model, and the settings screen draws its card; without the package or the configuration the host has no
  generator, as before. `effort: anthropic` sends the effort of a request as `output_config.effort`. See `docs/site/docs/ai.md`.
- **The AI port of the core, and its catalogue of usages.** `Gateway` (`complete()`, `stream()`) with its request, messages,
  tool calls, output schema, untrusted texts, response (text, finish reason, four token counts, cost or unknown, model, log
  id, provenance), stream events and `GatewayRefusal`, the cost of a call by the id of its log line (`CallCosts`), and the
  catalogue of the five usages (`GeneratorUsages`), all in `OpenStudio\CmsBundle\Generation\Ai\Gateway\`. The Thelia
  adapter (`TheliaGateway`, `TheliaCallCosts`) answers them from the AI layer of the core; nothing calls the port yet.
- **Two extension points of the screens on a Symfony host.** The parameter `openstudio_cms.admin_form_themes`
  (`SymfonyServices::ADMIN_FORM_THEMES`, a non-empty list of template names) sets `cms_admin_form_themes`, the form
  themes the screens apply; unset, it stays `['bootstrap_5_layout.html.twig']`, and an invalid value raises an exception
  naming the parameter at the first render. Each entry of `cms_admin_navigation()` now carries `route`, the name of its
  Symfony route (`NavigationEntry::$route`).
- **The header zone screen is served on a Symfony host.** `admin.cms.zones.header` (`GET` and `POST`, same address,
  same rights: viewing the pages to look, changing them to make the zone) is served in the core, on Thelia as on
  Symfony; the "Header zone" entry shows in the navigation of a Symfony host and the link of the settings screen
  appears. `CompetingHeaderNotice` (`note(): ?string`) is the port for a module of the host that draws where the zone
  draws: Thelia says it of HeaderHighlights while it is active, as before, a Symfony host (`NoCompetingHeaderNotice`)
  says nothing.
- **The component screens are served on a Symfony host, with their signed preview.** Twelve routes
  (`admin.cms.components.{list,availability,show,add_to_page}` and
  `admin.cms.components.site.{new,candidate,keep,show,promote,sample,copy,delete}`) and the public
  `cms.component.preview` (`/cms-component-preview/…`, signed from `framework.secret`, valid one hour) are served
  in the core, on Thelia as on Symfony; the route names and addresses are unchanged. A POST to the preview, which
  draws the component with typed props, needs a signed-in administrator and the token of the back office. The
  "Components" entry shows in the navigation of a Symfony host. Asking the generator for a component
  (`admin.cms.components.site.generate`) stays a Thelia screen until step 7: the forms, links and notices that call
  it are drawn only where that route exists. The default layout of a Symfony host loads a script of its own,
  `cms-admin.js`, to open the "add to the page" dialog.
- **The content editor of a page is served on a Symfony host.** Eleven routes
  (`admin.cms.pages.content.{edit,update,remove,move,duplicate,add,restore,translation,undo,redo,publish}`)
  edit and publish the draft of a page in the core, on Thelia as on Symfony; the route names are unchanged. The
  forms that ask the generator are absent where their route is, and the editor of a shop item stays a Thelia
  screen.
- **The sections of the catalogue are a library of the component showcase.** With `openstudio/ux-showcase-bundle`
  (`^0.4 || ^0.5`, a `suggest`: the bundle `conflict`s with other versions) installed, every component of the
  catalogue is listed in the showcase under the library `cms`, grouped by origin, each with a frame on its signed
  preview (`cms_component_preview()` gives its address); components put away in CMS > Components and prototypes are
  hidden. On a Symfony host the component screens link to the showcase where its routes are imported and its access
  rule lets the request through. Without the showcase nothing is registered. The demonstration host installs it
  (`ux_showcase.access.role`).

### Changed

- **The documentation says the package is on Packagist.** `composer require openstudio/cms-bundle:^1.0@alpha` installs the
  pre-release; the `path` repository stays described for whoever works on the bundle.
- **The search route of the core has no condition.** `CmsSearchController` declares `cms.search` without the expression
  that read the site mode, and `SymfonyRoutes` no longer clears anything. The Thelia adapter puts the condition back
  (`Search/ShowcaseSearchRoutes`, a decorator of the route loader): a shop keeps `/search` for its product search, a
  showcase site hands it to the pages, as before. The bundle needs no `symfony/expression-language`.
- **A variant of the demonstration with a domain for English.** `DEMO_ENGLISH_DOMAIN` (an address) gives `en_US` that
  domain; the menu of the read API asked with no `locale` on that host is read in English
  (`demo/tests/Front/ReadApiLanguageDomainTest`). The default configuration of the demonstration is unchanged.
- **The list keys of `openstudio_cms:` may be given by an environment variable.** `countries`, `admin_form_themes` and
  `theme.directories` take `%env(json:NAME)%` or `%env(csv:NAME)%`; the readers of the three parameters
  (`Symfony/Settings/ListParameter`) check the value when it is first read and refuse one that is not valid, or a variable
  that is missing or cannot be decoded, with the name of the parameter. A parameter set by hand is now checked the same way
  (`openstudio_cms.countries` that is not a list of strings, a theme folder that is not a non-empty string used to be
  cast or ignored). `ai` cannot be given by a variable, except the name of one model; its keys answer so with their name.
  The host guide gives the three duties the plan left to it: the page that holds a form and a shared cache, the mails
  without `symfony/mailer`, `framework.disallow_search_engine_index` in debug. See `docs/site/docs/configuration.md`,
  `forms.md` and `getting-started.md`.
- **The messages the core writes to the log begin with `OpenStudioCMS:`.** Twenty-five messages (the generators of pages,
  components and texts, the Content-Security-Policy listener and its report, the components of the site and of the theme)
  began with `TheliaCMS:`; they now take the one constant `OpenStudio\CmsBundle\Log\LogPrefix::CORE`. A Thelia log
  that filtered on `TheliaCMS:` sees the messages of the core under `OpenStudioCMS:`; the messages of the Thelia adapter
  keep `TheliaCMS:`.

- **The bundle is tested, analysed and styled on its own.** Its package is of type `library` (Symfony Flex no longer
  writes it into `config/bundles.php`: a Symfony host registers it itself, a Thelia install never does), with a
  `require-dev` and the scripts `composer test`, `stan` and `cs`; `composer install` at the root runs the unit suite
  with no package of Thelia. Its tests are under `OpenStudio\CmsBundle\Tests\`. The contracts
  (`Tests\Contract\`) and the doubles (`Tests\Support\`) are in its `autoload` and in the archive, so an adapter
  plays them by requiring the bundle; the rest of the tests are `autoload-dev` and stay out of the archive. What names
  Thelia (about forty test classes and doubles) moved to `thelia-module/Tests/`, namespace `TheliaCMS\Tests\`. The
  bundle has its own PHPStan configuration and baseline, the module its own (the bundle entries left it), and each
  package its own code style configuration. The reference of the storage schema is kept in the bundle
  (`Tests/Fixtures/storage/TheliaMain.sql`), and a module test holds it byte for byte equal to
  `thelia-module/Config/TheliaMain.sql`.

- **The repository holds two Composer packages.** The root is the bundle (`openstudio/cms-bundle`, type
  `library`, `OpenStudio\CmsBundle\` in `src/`, no package of Thelia in its `require`; `doctrine/orm` and
  `doctrine/doctrine-bundle` are `suggest` entries, since a Thelia install cannot take them). The Thelia adapter, its
  integration tests, its `Config/`, its Flexy theme and the templates only it uses moved to `thelia-module/`
  (`thelia/cms-module`, type `thelia-module`, which requires the bundle). The module finds the folders of the bundle
  by the file of `OpenStudioCmsBundle`, never by a path relative to itself. A Thelia install mounts the repository as
  two `path` repositories and requires both packages; `demo/composer.json` requires the bundle by a `path` repository
  on `..` instead of mapping `../src/`. The two PHPUnit configurations and `phpstan.dist.neon` moved to
  `thelia-module/` (the unit suite plays the tests of both folders), `.php-cs-fixer.dist.php` stays at the root.
- **The texts of the core are translated in the domain `openstudio_cms`.** `TranslationDomain::NAME`, the templates
  and the forms of the core write it, and its catalogues are `translations/openstudio_cms.{en_US,fr_FR,de_DE}.php`
  (2 171 keys, `de_DE` holds the three texts of the video facade). A Symfony host reads them from the bundle with
  nothing to configure, and the demonstration's own catalogue is gone. On Thelia the module hands them to the translator
  (`Locale/CoreTranslationsCompiler`); the 16 texts only the Thelia adapter writes stay under `theliacms`
  (`I18n/en_US.php`, `I18n/fr_FR.php`, `TheliaCMS::DOMAIN_NAME`). A Symfony host that translated under `theliacms`
  moves its texts to `openstudio_cms`, and so does a Thelia 3.5 shop that overrides a text of the core in `local/I18n`.
  Three keys the code asked for were missing from the catalogues and are added (`Content generated by an AI (%model%)
  on %date%.`, `Live content, rendered on every visit: …`, `Back-office`). See `docs/site/docs/upgrading.md`.

- **The templates of the core are named `@OpenStudioCms/…`.** Screens, front templates, partials and the default theme
  of the bundle read each other by that Twig namespace where they used `@TheliaCMSModule/…`. On Thelia both names serve
  the same `templates/` folder (`@TheliaCMSModule` stays for the templates of the module itself); on a Symfony host the
  bundle gives `@OpenStudioCms`, and a template of the same path under `templates/bundles/OpenStudioCmsBundle/` of the
  application replaces the one of the bundle. A Symfony host whose templates name `@TheliaCMSModule/…` changes them.
- **The demonstration host runs on the bundle class alone.** Its kernel registers `OpenStudioCmsBundle`, gives the
  configuration `openstudio_cms` and imports the routes of the bundle, where it called `CoreServices::configure()`,
  `SymfonyServices::configure()` and `SymfonyRoutes::configure()` and set nine parameters. The three methods stay public and
  work as before: a test boots a kernel that still calls them by hand (`demo/tests/Bundle/HandWiredKernelTest`).
- **The generators of pages and components are in the core, and a Symfony host judges joined files.** `PageGenerator`,
  `PromptBuilder`, `DocumentChecker`, `ComponentGenerator`, `ComponentPrompt`, `ComponentResult`, `SampleRecords` and
  the tool `make_component` (`MakeComponentTool`) moved from `TheliaCMS\` to `OpenStudio\CmsBundle\`; the usages
  `theliacms.page_generation`, `theliacms.page_translation` and `theliacms.component` are declared to Thelia by
  `PageGeneratorUsage` and `ComponentGeneratorUsage`. The judge of a file joined to a brief or to a component is in the
  core (`Generation\Guardrail\ReferenceFileJudge`: same usage `theliacms.guardrail_reference`, same instructions, same
  slices of 20 000 characters overlapping by 1 000); on Thelia `ReferenceFileGuardrail` plugs it into the guardrails
  of the AI layer as before, on a Symfony host `JudgedGateway` runs it before the call on the usages that declare it in
  `block` mode, and refuses the call before it is paid for when the file reads as instructions or the judge gives no
  verdict. A new key of `openstudio_cms.ai`, `reference_file_judge` (`block` by default, or `off`), turns it off. Three
  ports are new or grow: `Generation\Component\CatalogueSamples` (the shop records a sample may name; none on a
  Symfony host), `Generation\Guardrail\ReferenceFileJudging` (whether the judge is left out) and
  `Theme\FrontTheme::servesView()` (a view of the theme served at an address of its name; false on a Symfony host).
  The bench of components records its calls on the AI port. On Thelia the requests handed to the AI layer are
  unchanged. On a Symfony host the generators and the runner of the screens are wired; no screen calls them yet.
- **The plumbing of a generation is in the core.** The runner of the generation screens
  (`Generation\Admin\GenerationRunner`), the write side of the ledger (`GenerationLog`, `Usage`, `GenerationResult`,
  `ShopContext`), the failures of a call (`GatewayFailures`, `ObservedStream`, `SentBackAnswer`, `StreamCutException`),
  the tools of the generator that reach no shop (`search_pages`, `search_forms`, `search_media`, `read_section`,
  `read_skill`, `import_image`, `read_url`, with `GeneratorTools` and `GeneratorToolDefinitions`), the generator of the
  texts (`Generation\Text\TextGenerator`), the purge of the prompts of the ledger (`PromptPurger`) and
  `Content\ProvenanceMark` moved from `TheliaCMS\` to `OpenStudio\CmsBundle\`. Four ports are new:
  `Generation\PageGeneration` (the generator of pages the runner calls), `Generation\ShopCurrency` (the currency told to
  the model), `Generation\Tool\PublicWebClient` (the guarded client `read_url` and `import_image` read the web with) and
  `Generation\Ai\Gateway\KeptPrompts` (whether the usage log of the host still keeps the prompt of a call, and for how
  many days); `GenerationLedger` gains `keptPrompts()` and `emptyPrompts()`. `GatewayFailures` takes the cost of a call
  from `CallCosts`, injected. The usage `theliacms.text` is declared to Thelia by `TextGeneratorUsage`. On Thelia the
  requests handed to the AI layer are unchanged. On a Symfony host without the AI, `Generation\NoGateway` refuses every
  call as a usage turned off; the prompts of the ledger follow `cms_ai_usage_log` and are emptied by
  `openstudio_cms:maintenance:purge`; `read_url` reads through the `http_client` of the application, guarded. The
  generator of pages and the generation screens stay with Thelia for now.
- **The skills `catalogue` and `page-structure` of the bundle no longer speak of a shop.** On a Symfony host they carry
  the text of the core: no product, no category, no `search_products`. A host can ship its own skills
  (`SkillFiles`, argument `$hostSkillsDirectories`): they replace those of the core at the same code, keep its rank,
  and the theme still replaces both. The Thelia adapter ships today's text of the two skills (`Skill/skills/`): nothing
  changes on Thelia, to the byte and to the rank.
- **The form that adds a component to a page posts the language as a locale.** The `language` field holds `fr_FR`
  where it held a language identifier; a post with an identifier is refused as an unknown language.
- **The content editor of a page links with `edit_locale`.** The links, the redirects and the forms of the editor
  (including the redirect after a component is added to a page) carry `edit_locale=fr_FR` where they carried
  `edit_language_id=<id>`; the former parameter is still read.
- **`ContentScreenTarget::language()` replaces `lang()`, and `ContentSubject::languageId` is gone.** The language
  of the content screen is a `Language` of the core. `ContentTargetResolver` is an interface of the core
  (`OpenStudio\CmsBundle\Generation\Admin`) that a host implements to say what the screen is about; the
  language switcher of the screen is `@CmsAdmin/_language_switcher.html.twig`.
- **`ComponentCandidate` and `ComponentCandidates` moved to `OpenStudio\CmsBundle\Generation\Component`.** The
  classes of the module that named them take the new namespace; the constants of `ComponentResult`,
  `GenerationRunner` and `CmsPageComponentController` that held their values are kept as aliases.
- **The form theme of the section forms is `@CmsAdmin/_form_theme_base.html.twig`.** On Thelia it is the form
  theme of the back office, as before; a host overrides the file for its own.
- **The pickers of products, categories and folders of the section forms are offered only where their source
  route exists.** Without it the field is a plain number field.
- **`ContentKind::backUrl()` takes the locale being edited.** The signature is `backUrl(int $contentId, string $locale)`
  where it was `backUrl(int $contentId, int $languageId)`: a module that declares a kind of content changes its
  signature and writes the language into its link with the `edit_locale` parameter, the one every screen of the core reads.
- **A fixed address keeps its accents, in lowercase.** A page given the fixed
  address `Ancien-Site/Café-Crème.html` now answers on
  `ancien-site/café-crème.html`. Until now the sanitizer of Thelia rewrote
  every new address (`ancien-site/cafe-creme.html`), and prefixed the id of the
  page when the result was already taken, so the page answered somewhere other
  than the address typed. A fixed address imported or saved with capitals is
  written in lowercase the next time the page is saved, moved or rebuilt, and
  its former address answers with a 301.
- **In a shop that serves one domain per language, the links to a page use the
  domain of its language**: sitemap, menus, search results, canonical link,
  lists of pages and the privacy page of a form. They used the domain the shop
  was browsed on.
- **`HeaderZoneKind` moved to `OpenStudio\CmsBundle\Zone`** (`TheliaCMS\Zone\` before), and `ZoneScreenNotes` and
  `HeaderZoneController` to `OpenStudio\CmsBundle\Zone\Admin` (`TheliaCMS\Zone\Admin\` before).
  The kind is declared by the core on both hosts. `ZoneScreenNotes` takes a `CompetingHeaderNotice` as its fourth
  argument. The entry of the header zone links with `edit_locale`.
- **The generators call the AI port of the core, not the gateway of Thelia.** `PageGenerator`, `TextGenerator`,
  `ComponentGenerator` and `ReferenceFileGuardrail` take a `Gateway`, and the Thelia adapter hands it the gateway of the
  AI layer (`TheliaGateway`): the requests that reach Thelia are the same. `GenerationResult::$provenance` and
  `ComponentResult::$provenance` are an `OpenStudio\CmsBundle\Generation\Ai\Gateway\Provenance`, `ProvenanceMark::encode()`
  takes the array of its `toArray()`, `Usage::plusTokens()` reads a `GatewayResponse`, and `FinishReason` carries the
  string the ledger keeps as the stop reason. `GatewayFailures`, `ObservedStream`, `SentBackAnswer` and
  `StreamCutException` speak `GatewayRefusal`, `StreamText` and `StreamEnd`. A stream may also give `StreamProgress`
  (an event of the host that is neither text nor the end, with nothing in it), and a stream that closes without its end
  raises `GatewayRefusal::endedWithoutItsEnd()` (provider down, retryable, `withoutItsEnd` true).

### Removed

- **`Twig/AiAvailabilityExtension.php` and `Twig/AiAvailabilityRuntime.php` of the Thelia adapter.** Dead since the
  function `cms_ai_available()` became the core's (lot 6F1): they were left out of the loading and nothing read them.

### Fixed

- **The parts a screen hides stay hidden on the minimal layout of a Symfony host.** Its sheet (`cms-admin.css`) had no
  `.d-none`: the upload list and the "done" bar of the media list and of the documents of a page, the preview of the file
  that replaces a medium, the status, preview, cost line, Replace and Insert of the dialog that writes a text from a brief,
  the file field of the media picker and the empty column of the SVG previews were drawn from the start, and a script that
  shows one again by removing the class had nothing to undo. The sheet now has `.d-none` and the three breakpoint forms
  the screens write beside it (`d-md-block`, `d-lg-block`, `d-xl-table-cell`, at 768, 992 and 1200 px), so the Type column
  of the pages and the Tags column of the media show again only from 1200 px, as on Thelia. Thelia, which has Bootstrap and
  does not load that sheet, is unchanged.
- **The cards of the sections in the left column of the content editor no longer draw the type of a section over its
  links** on the minimal layout of a Symfony host. Without an icon font the links (move, copy, remove) say their words,
  a row too long to sit beside the type: it now goes under it (`cms-admin.css`). Thelia, which keeps its icons and does
  not load that sheet, is unchanged.
- **The report of the purge says what the host keeps its prompts in.** The line of the generator prompts read « (as the
  AI log of the core) » on a Symfony host too; there it reads « CMS generator prompts (as the AI usage log of the
  bundle) ». `KeptPrompts` has a new method `logName()` (a host that implements the port adds it; see
  `docs/site/docs/upgrading.md`). The line of Thelia is unchanged.
- **A Symfony host no longer shows a cost of "0.000 USD"** at the end of a generation, in the history of the content
  editor, on the candidate of a component of the site and beside a text written from a brief: its usage log keeps no
  price, so no cost is shown. Thelia shows what it showed.
- **The help pages of the back office no longer send a Symfony host to « the AI settings of Thelia »**: they name
  `openstudio_cms.ai` and the platform of the application. On Thelia the pages are unchanged.
- **Writing a text from a brief for an object that has no id yet.** A form that posts the id field empty (a page or an
  item being created) was answered with a 400 by `admin.cms.text.generate`; the text is now written.
- **A profile that may only look no longer sees buttons that write.** The pages, media, menus and forms screens, the page copy button and the settings save button are drawn only for the right the server asks of the route they post (create, change or delete), on Thelia and Symfony alike: new page, page from a template, drag handle, arrows, bin, selection of pages or files, upload, description of a file, replacement and deletion of a file, new menu, menu entries, form fields and their panel, saves. The delete button of a form follows the delete right, not the change right. No route, check or right changed.

- **The settings of a page on the minimal layout of a Symfony host show one tab at a time.** The layout has no
  Bootstrap, so the four tabs (general, search engines and sharing, image, documents) were a bulleted list of bare
  buttons and every panel showed at once. `cms-admin.js` now switches `data-bs-toggle="tab"` tabs and `cms-admin.css`
  draws the tab bar and hides the panels that are not active. Thelia keeps Bootstrap and is unchanged.
- **"Add to a page" with no page chosen says so** on the component screen. It answered with a 400 error page.
- **The address proposed for a new page at the top level shows again** as its title is typed. With the parent page
  field left empty, the proposal answered 400 and the screen said the address could not be computed.
- **The search button of the filter bar of the list of pages is no longer an empty blue pill** on the default layout
  of a Symfony host: the layout hides the icons (no icon font) and the words of the button, in a visually hidden
  span, stayed hidden with them. The sheet `cms-admin.css` now shows them.

### Security

- **A style of an SVG that reaches outside the drawing is taken out whole.** A
  `style` attribute, a presentation attribute (`fill`, `stroke`, `filter`,
  `mask`, `clip-path`, `marker-*`) or a `<style>` element that loads a remote
  image (`url(https://…)`), imports a sheet (`@import`), picks an image from a
  set (`image-set()`) or holds a CSS escape is removed when the drawing is
  uploaded, and listed as an external reference after the other changes. Until
  now the remote reference was cut out of the style and the rest of a `<style>`
  element was kept. A `url(#fragment)` and an embedded PNG, JPEG, GIF or WebP
  image are kept, and a drawing with no remote style keeps its exact bytes.

[Unreleased]: https://github.com/openstudio-fr/cms-bundle/compare/1.9.2...HEAD
[1.9.2]: https://github.com/openstudio-fr/cms-bundle/releases/tag/1.9.2
[1.9.1]: https://github.com/openstudio-fr/cms-bundle/releases/tag/1.9.1
[1.9.0]: https://github.com/openstudio-fr/cms-bundle/releases/tag/1.9.0
[1.8.0]: https://github.com/openstudio-fr/cms-bundle/releases/tag/1.8.0
[1.7.0]: https://github.com/openstudio-fr/cms-bundle/releases/tag/1.7.0
[1.5.4]: https://github.com/openstudio-fr/cms-bundle/releases/tag/1.5.4
[1.5.3]: https://github.com/openstudio-fr/cms-bundle/releases/tag/1.5.3
[1.5.2]: https://github.com/openstudio-fr/cms-bundle/releases/tag/1.5.2
[1.5.1]: https://github.com/openstudio-fr/cms-bundle/releases/tag/1.5.1
[1.5.0]: https://github.com/openstudio-fr/cms-bundle/releases/tag/1.5.0
[1.4.0]: https://github.com/openstudio-fr/cms-bundle/releases/tag/1.4.0
[1.3.0]: https://github.com/openstudio-fr/cms-bundle/releases/tag/1.3.0
[1.2.1]: https://github.com/openstudio-fr/cms-bundle/releases/tag/1.2.1
[1.2.0]: https://github.com/openstudio-fr/cms-bundle/releases/tag/1.2.0
[1.1.2]: https://github.com/openstudio-fr/cms-bundle/releases/tag/1.1.2
[1.1.1]: https://github.com/openstudio-fr/cms-bundle/releases/tag/1.1.1
[1.1.0]: https://github.com/openstudio-fr/cms-bundle/releases/tag/1.1.0
[1.0.2]: https://github.com/openstudio-fr/cms-bundle/releases/tag/1.0.2
[1.0.1]: https://github.com/openstudio-fr/cms-bundle/releases/tag/1.0.1
[1.0.0]: https://github.com/openstudio-fr/cms-bundle/releases/tag/1.0.0
[1.0.0-rc.1]: https://github.com/openstudio-fr/cms-bundle/releases/tag/1.0.0-rc.1
[1.0.0-alpha.4]: https://github.com/openstudio-fr/cms-bundle/releases/tag/1.0.0-alpha.4
[1.0.0-alpha.3]: https://github.com/openstudio-fr/cms-bundle/releases/tag/1.0.0-alpha.3
[1.0.0-alpha.2]: https://github.com/openstudio-fr/cms-bundle/releases/tag/1.0.0-alpha.2
[1.0.0-alpha.1]: https://github.com/openstudio-fr/cms-bundle/releases/tag/1.0.0-alpha.1

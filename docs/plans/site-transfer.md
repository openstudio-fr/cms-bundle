# Plan: moving a site, on both hosts and from the back office

Status: written 2026-12-28, done. Read on `main` at c93fa87d (bundle 1.5.3). Recorded as
[ADR 26](../adr/0026-a-site-travels-as-one-file-checked-before-it-is-written.md).

## In short

Export and import work today on Thelia only, from the command line, and the images do not travel. This plan brings them
to a Symfony host, adds a screen "Import / export" to the back office of both hosts, and puts the images and the
documents of the pages in the file, which becomes a ZIP. Before an import writes anything, a simulation says what it
would add, replace and leave out.

Reading the code turned up two defects on Thelia. Lot 1 repairs the first and corrects the README on the second, which
the ZIP then settles (lot 5):

- An image chosen in a section is stored in the document by its id, and the import does not translate that id. The page
  looks right until someone publishes it again, then shows another image, or none.
- The import finds images by file name, but both media libraries give each uploaded file a random name. "Upload them
  first, under the same names", as the README says, cannot work.

## Decided

- The file carries the images and the documents of the pages (2026-12-28, by the maintainer).
- An import can be simulated (2026-12-28).
- Export and import are reached from the back office as well as from the command line (2026-12-28).

## Proposed, to confirm in review

| Point | Proposal | Why |
|---|---|---|
| Who may use the screen | One new right, "Import / export" (`admin.cms.transfer`), closed by default for every profile, on both hosts | An import writes pages, menus, forms and settings at once; the file holds drafts and the addresses that receive the forms |
| Embeds and iframes | Kept only if the administrator also has the custom code right | Same rule as in the editor |
| Simulation on the screen | Always shown first; the import is a second click | Nobody replaces a site from a file they have not checked |
| What an import does by default | Adds what is missing and leaves the rest, as today; replacing is a box to tick, off | No content lost by mistake |
| An image already on the site | Recognised by its content, never added twice; its texts here are kept | Importing the same file twice must not double the library |
| Documents of a replaced page | Replaced by those of the file | The page then matches the file |
| Format | Version stays 5; a plain JSON file still imports | An older module ignores the keys it does not know |
| Names of the commands | `openstudio_cms:export` and `openstudio_cms:import`; on Thelia the `thelia_cms:` names stay as aliases | Scripts of existing sites keep working |
| Links to items of the shop inside a section | Not translated; the report names the sections concerned | A Symfony host has no catalogue |

## What the administrator does

To export:

1. Opens CMS > Import / export.
2. Leaves "With images and documents" ticked, or unticks it for a light JSON file.
3. Clicks "Export" and gets `site-2026-12-28.zip`.

To import:

1. Chooses a `.zip` or `.json` file on the same screen. The screen says the largest size this server accepts.
2. Ticks what is wanted: replace what exists, apply the settings, keep the custom code (shown only with that right).
3. Clicks "Check the file". Nothing is written. The screen lists, for each kind of content, how many would be added,
   replaced and left alone, then the warnings.
4. Clicks "Import". With "replace" ticked, a confirmation gives the number of contents about to be overwritten.
5. Reads the report, which has the same layout as the simulation.

Example of a report:

| | Added | Replaced | Left alone |
|---|---|---|---|
| Pages | 12 | 0 | 3 |
| Menus | 1 | 0 | 1 |
| Images and videos | 34 | 0 | 6 |
| Documents of pages | 5 | 0 | 0 |

The same from the command line:

```bash
bin/console openstudio_cms:export site.zip
bin/console openstudio_cms:import site.zip --dry-run
bin/console openstudio_cms:import site.zip --replace --with-settings --allow-custom-code
```

A `.json` name for the export gives the file without images. `--allow-custom-code` is the option of today: it keeps the
iframes, embeds and scripts that the custom code right governs in the editor.

## What is there today

| Part | Where | State |
|---|---|---|
| Format, options, report, images by name | `src/ImportExport/` | In the core |
| Exporter, importer, its steps, two commands | `thelia-module/ImportExport/` | Thelia only |
| Reads and writes of pages, menus, forms, page types, tags | Ports of the core | Written for both hosts, tested by contract |
| Transaction with effects after the commit | `src/Storage/Transactions.php` | In the core, not used by the import |
| Media library, documents of pages | `MediaLibrary`, `PageDocumentWriter`, `PageDocumentStorage` | On both hosts |
| Tests | `thelia-module/Tests/Integration/ImportExport/` | 63 tests, Thelia only |

Four things hold the code to Thelia: the Propel connection handed to every step, the version of the module read by
`ModuleQuery`, the keys of the catalogue items (`CatalogueItemKeys`), and two calls to the shop (does the target of a
menu exist, does the shop follow the showcase mode).

## Design

### The two defects

An image has two forms in a page: an address in the HTML (`/image-library/12/`) and an id in the document of a section
(`"image": 12`). `src/ImportExport/MediaReferences.php` translates the first only, and `mediaOf()` in
`thelia-module/ImportExport/SiteExporter.php` looks for images in the HTML only.

A new class of the core reads a document with the schema of each component, lists of rows included, and gives or replaces
the ids of the properties of type image and video. The exporter, still in the Thelia module at lot 1, collects with it;
the importer translates with it. The fields of a page template hold no image, so they need nothing. The sample of a
component made in the back office does, and follows the same path.

An id of the file that matches no image here is emptied in the document, and the report names the page: left as it is,
it would show an unrelated image.

A component made in the back office is in the file too, under `components`, with its properties: it is imported before
the pages, so its schema is known when they are read. A section whose component is known neither
here nor in the file keeps its content as it is, and the report says its images were not translated.

Files already imported are not repaired: nothing in the database tells a wrong id from a right one. The changelog says
which sites are concerned and how to import again.

### The move to the core

The exporter, the importer and the steps move to `src/ImportExport/`, on the existing ports. `Transactions::run()`
replaces the Propel connection, and the cache purges become effects after the commit.

- Targets of menus: `CatalogueMenuTargets`. A menu cannot point at a store, so its Thelia adapter needs nothing more.
- Showcase mode: `SiteModeHost`.
- Items of the shop: a new port gives the key of an item and finds an item by its key. On Symfony it finds none, and the
  report names the contents of items left out, as it does today for an unknown item.
- Version written in the file: given by each host.

`SiteExporter` and `SiteImporter` keep a deprecated alias under their former name until the next major version. The steps
of the import, which nothing outside called, do not. With the same clock and the same version, the export of a given site is the same before and after the move, byte
for byte.

### The ZIP

```text
site-2026-12-28.zip
├── site.json              the current format
├── media/                 images and videos
└── documents/             documents attached to the pages
```

Each entry of `media` in `site.json` gains the path of its file, its SHA-256, its title and alternative text in each
language, and whether it is decorative. Each page gains its documents: path, SHA-256, original name, order, title and
description in each language.

The importer looks for each image in this order:

1. an image here with the same file name and the same content;
2. an image that came from an earlier import with the same SHA-256;
3. otherwise the file of the ZIP is added to the library.

Step 2 needs a small table, `cms_imported_media` (SHA-256 of the file received, id of the image here), because the
library may change a file when it stores it: an SVG is cleaned, a video may be converted. A line whose image has been
deleted is ignored and replaced. The table also makes a JSON file without images useful on a site that already received
the ZIP. It is created by a migration on Symfony and by an update file on Thelia.

Documents need no such table: a page left alone receives none, and a page replaced has its documents replaced.

Files are outside the database transaction. The importer keeps the list of the files it has written and deletes them if
the import fails. A process killed halfway can leave some: they are in no table, and the maintenance purge does not see
them. Files of replaced documents are deleted after the commit only.

### The simulation

The import runs in full inside the transaction, then rolls back. It therefore reads the file, applies the filters and
writes its report with the same code as the real import. Four things differ:

- the files of the ZIP are checked but not stored. An image to be added is counted, and the places that use it are
  treated as translated, without a warning;
- the effects after the commit (caches, deletion of files) are dropped by the rollback;
- the catalogue of components, held in memory, is rebuilt afterwards;
- no line is added to the activity log.

The report of a simulation can still differ from the import if someone edits the site in between. During the simulation
the rows it writes are locked, so an editor who saves at that moment waits.

### The screen

`/admin/cms/transfer`, one screen for both hosts, with an entry in the navigation just before "Settings". Import and
export are recorded in the activity log with the name of the administrator and the options.

Between the simulation and the import, the uploaded file waits in a private folder outside `public/`, under a random
name, tied to the administrator who sent it. The import deletes it; the maintenance purge deletes what is older than an
hour. The options and the SHA-256 checked are kept with it, so the import applies what the simulation showed. Behind
several servers, this folder has to be shared: the documentation says so.

A file above `post_max_size` reaches PHP as an empty request. The screen recognises this case and gives the limit and
the command to use instead. The import runs inside the request: past the time limit of the server, the transaction is
rolled back and the page may show nothing. The help of the screen says to use the command for a large site.

### The report in the language of the administrator

The report is made of 32 sentences written in English in the code. Each becomes a translatable message with its
parameters, in the domain of the module, in French and in English. The commands keep printing English.

### Safety of the file received

An uploaded file is not trusted.

- Only the files named by `site.json` are read, each through a stream. The archive is never extracted, and a path that
  leaves `media/` or `documents/` is refused.
- The size is counted while reading, not taken from the header of the ZIP. Ceilings: those of the media screen for each
  image and video, and for the archive a total (proposed: 1 GB) and a number of files (proposed: 5,000), both set in the
  configuration.
- Images and videos pass the same checks as in the media screen (type read in the content, pixels, cleaning of SVG), and
  documents the same as an attachment. A file refused is named in the report, and the import goes on without it.
- A SHA-256 that does not match refuses the file concerned.
- The filters of the markup, of the documents and of the forms are those of today.

Reading and writing a ZIP needs the PHP extension `zip`, suggested in `composer.json`. Without it, JSON still works and
the screen says why the ZIP is not offered.

## Lots

| Lot | Content | Days |
|---|---|---|
| 1 | The ids of images and videos in the documents, on Thelia; the README corrected; a patch release | 0.25 |
| 2 | The move to the core, the port of the catalogue keys, the aliases | 0.5 |
| 3 | The commands on Symfony; the tests played on both hosts; a Thelia site imported on Symfony | 0.5 |
| 4 | The simulation (`--dry-run`) | 0.25 |
| 5 | The ZIP: images, documents of pages, the table, the safety of the archive | 0.75 |
| 6 | The screen, the right, the uploaded file kept between the two steps | 0.75 |
| 7 | The report in French and in English | 0.25 |
| 8 | Documentation, help of the back office, changelogs, release of the bundle and of the module | 0.25 |
| | Total | 3.5 |
| | Contingency | 0.75 |

The lots go in this order, one pull request each. Lot 1 can be released alone. The contingency covers the tests that
rely on Thelia tables and have to be rewritten to run on both hosts, and the videos converted when they are stored.

## Acceptance

For the administrator:

- A site exported from Thelia and imported on an empty Symfony site shows the same pages, menus, forms and images. The
  contents of shop items are named as left out.
- A page imported, then published again without a change, keeps its images.
- The simulation of a file changes nothing on the site, and gives the same numbers as the import that follows.
- Importing the same ZIP twice adds no page, image or document the second time.
- Without the right, the entry is absent and the address answers 403.
- A file too large for the server gives a message that names the limit.
- The report is in the language of the administrator.

For the developer:

- The export of the test site is identical before and after lot 2.
- The 63 tests pass on Thelia; those that do not concern the shop also pass on Symfony.
- After a simulation, no row changed and no file was added on disk.
- After an import that fails halfway, no row changed and no file is left behind.
- Archives refused by a test: a path with `..`, a file above its ceiling with a false size in its header, a total above
  the ceiling, a PHP file named `.jpg`, a wrong SHA-256.
- A JSON file of versions 2 to 5 still imports.
- Each new test seen red once.

## Left out

- An import in the background for large sites: about 0.5 day, useful once a real site passes the time limit.
- Choosing which pages to export.
- Links to items of the shop inside a section: they need their reference in the file, as the contents of items have.
- The previous versions of a page, the answers to the forms and the third-party snippets, left out today for reasons
  given in the README.
- The converters from other tools (step 10 of [standalone-bundle.md](standalone-bundle.md)). They will produce this
  format and use this import, simulation included.

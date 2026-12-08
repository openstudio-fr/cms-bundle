# Changelog

All notable changes to the bundle `openstudio/cms-bundle` are documented here. The changes of the Thelia module
(`thelia/cms-module`, folder `thelia-module/`) up to its version 2.43.1 are in `thelia-module/CHANGELOG.md`.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and
this bundle adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Fixed

- The role voter of a Symfony host (`CmsRoleVoter`) declares the `?Vote $vote` parameter of `Voter::voteOnAttribute()`: on `symfony/security-core` 8.x, which the bundle accepts, its class no longer fails to load.

## [1.0.0-rc.1] - 2026-12-07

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

[Unreleased]: https://github.com/openstudio-fr/cms-bundle/compare/1.0.0-rc.1...HEAD
[1.0.0-rc.1]: https://github.com/openstudio-fr/cms-bundle/releases/tag/1.0.0-rc.1
[1.0.0-alpha.4]: https://github.com/openstudio-fr/cms-bundle/releases/tag/1.0.0-alpha.4
[1.0.0-alpha.3]: https://github.com/openstudio-fr/cms-bundle/releases/tag/1.0.0-alpha.3
[1.0.0-alpha.2]: https://github.com/openstudio-fr/cms-bundle/releases/tag/1.0.0-alpha.2
[1.0.0-alpha.1]: https://github.com/openstudio-fr/cms-bundle/releases/tag/1.0.0-alpha.1

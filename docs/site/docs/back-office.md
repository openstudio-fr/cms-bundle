# Back-office screens

The screens of the bundle live in the core and are served under `/admin/cms`. A Symfony host gets the ones listed below today; the others arrive lot by lot (see [Status](status.md#back-office-screens)). They are drawn in a neutral layout, `@CmsAdmin`, that your application can replace with its own back-office.

## Screens served on Symfony

`SymfonyRoutes::configure()` imports the attribute routes of twenty-three controllers of the core, and of four more when the application gives the AI (see [Generation screens](#generation-screens)).

| Screen | Routes | Right to open it |
|---|---|---|
| Pages ([`CmsPageAdminController`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Page/Admin/CmsPageAdminController.php)) | `admin.cms.pages.list` `/admin/cms/pages`, `admin.cms.pages.create` `/admin/cms/pages/new`, `admin.cms.pages.from_type`, `admin.cms.pages.address_proposal`, `admin.cms.pages.fixed_address_check`, `admin.cms.pages.edit` `/admin/cms/pages/{id}`, `admin.cms.pages.publish`, `admin.cms.pages.unpublish`, `admin.cms.pages.remove_ai_mark`, `admin.cms.pages.visibility`, `admin.cms.pages.move`, `admin.cms.pages.place`, `admin.cms.pages.duplicate`, `admin.cms.pages.set_as_home`, `admin.cms.pages.delete`, `admin.cms.pages.trash` `/admin/cms/pages/trash`, `admin.cms.pages.restore` | Pages, view (each gesture asks the create, update, delete or publish level) |
| Bulk actions on pages ([`CmsPageBulkController`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Page/Admin/CmsPageBulkController.php)) | `admin.cms.pages.bulk` `POST /admin/cms/pages/bulk` | Pages, view; each action asks its own level |
| Documents of a page ([`CmsPageDocumentController`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Page/Admin/CmsPageDocumentController.php)) | `admin.cms.pages.documents.add` `/admin/cms/pages/{id}/documents`, `admin.cms.pages.documents.describe`, `admin.cms.pages.documents.order`, `admin.cms.pages.documents.delete` | Pages, view; update to add, describe and order, delete to delete |
| Pages behind a number ([`LinkedPagesController`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Page/Admin/LinkedPagesController.php)) | `admin.cms.linked_pages` `GET /admin/cms/linked-pages/{kind}` (`component`, `tag`, `page-type`, `media`) | The right of the screen the number is on |
| Tags of pages ([`CmsTagAdminController`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Page/Admin/CmsTagAdminController.php)) | `admin.cms.tags.list` `/admin/cms/tags`, `admin.cms.tags.edit` `/admin/cms/tags/{id}`, `admin.cms.tags.delete` | Pages, view |
| Forms ([`CmsFormAdminController`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Form/Admin/CmsFormAdminController.php)) | `admin.cms.forms.list` `/admin/cms/forms`, `admin.cms.forms.create` `/admin/cms/forms/new`, `admin.cms.forms.edit` `/admin/cms/forms/{id}`, `admin.cms.forms.delete`, `admin.cms.forms.field_save`, `admin.cms.forms.field_delete`, `admin.cms.forms.field_move` | Forms, view |
| Answers ([`CmsSubmissionAdminController`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Form/Admin/CmsSubmissionAdminController.php)) | `admin.cms.forms.submissions` `/admin/cms/forms/{id}/submissions`, `admin.cms.forms.submissions_summary`, `admin.cms.forms.submissions_export` (`export.csv`, `export.json`), `admin.cms.forms.submissions_delete`, `admin.cms.forms.submissions_status`, `admin.cms.forms.submissions_bulk` | Answers, view; export needs the export right |
| Skills ([`CmsSkillAdminController`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Skill/Admin/CmsSkillAdminController.php)) | `admin.cms.skills.list` `/admin/cms/skills`, `admin.cms.skills.edit`, `admin.cms.skills.restore`, `admin.cms.skills.move` | Settings, view |
| Settings ([`CmsSettingsController`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Settings/Admin/CmsSettingsController.php)) | `admin.cms.settings.edit` `/admin/cms/settings` | Settings, view (saving: Settings, update) |
| Page templates ([`PageTypeAdminController`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Settings/Admin/PageTypeAdminController.php)) | `admin.cms.settings.page_types.list` `/admin/cms/settings/page-types`, `admin.cms.settings.page_types.edit` `/admin/cms/settings/page-types/{code}`, `admin.cms.settings.page_types.delete`, `admin.cms.settings.page_types.field_save`, `admin.cms.settings.page_types.field_delete`, `admin.cms.settings.page_types.field_move`, `admin.cms.settings.page_types.model` | Settings, view (each gesture asks the create, update or delete level) |
| Media library ([`CmsMediaAdminController`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Media/Admin/CmsMediaAdminController.php)) | `admin.cms.media.list` `/admin/cms/media`, `admin.cms.media.picker` `GET /admin/cms/media/picker`, `admin.cms.media.add` `POST /admin/cms/media`, `admin.cms.media.describe` `/admin/cms/media/describe`, `admin.cms.media.edit` `/admin/cms/media/{id}`, `admin.cms.media.icon_rename`, `admin.cms.media.icon_remove`, `admin.cms.media.bulk`, `admin.cms.media.delete` | Media, view (each gesture asks the create, update or delete level) |
| Preparation of an SVG ([`SvgPreparationController`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Media/Admin/SvgPreparationController.php)) | `admin.cms.media.svg.show` `/admin/cms/media/svg/{token}`, `admin.cms.media.svg.submit`, `admin.cms.media.svg.original`, `admin.cms.media.svg.result` | Media, view; adding the file asks the create level |
| Menus ([`CmsMenuAdminController`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Menu/Admin/CmsMenuAdminController.php)) | `admin.cms.menus.list` `/admin/cms/menus`, `admin.cms.menus.create` `/admin/cms/menus/new`, `admin.cms.menus.edit` `/admin/cms/menus/{id}`, `admin.cms.menus.delete`, `admin.cms.menus.entry_save` `/admin/cms/menus/{id}/entries/{itemId}` (`itemId` or `new`), `admin.cms.menus.entry_delete`, `admin.cms.menus.entry_move`, `admin.cms.menus.entry_place`, `admin.cms.menus.detach`, `admin.cms.menus.realign`, `admin.cms.menus.reattach` | Menus, view (each gesture asks the create, update or delete level; realigning a language and sending it back to the shared menu ask update and delete) |
| Content editor of a page ([`PageContentController`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Generation/Admin/PageContentController.php)) | `admin.cms.pages.content.edit` `GET /admin/cms/pages/{id}/content`, then `POST` on the same address followed by the gesture: `admin.cms.pages.content.update` (`/update`), `admin.cms.pages.content.remove` (`/remove`), `admin.cms.pages.content.move` (`/move`), `admin.cms.pages.content.duplicate` (`/duplicate`), `admin.cms.pages.content.add` (`/add`), `admin.cms.pages.content.restore` (`/restore`), `admin.cms.pages.content.translation` (`/translation`), `admin.cms.pages.content.undo` (`/undo`), `admin.cms.pages.content.redo` (`/redo`), `admin.cms.pages.content.fields` (`/fields`, the fields of the template of the page), `admin.cms.pages.content.publish` (`/publish`) | Pages, view to open; Pages, update for each gesture on the draft; Publishing pages, update for `publish` |
| Components ([`CmsComponentAdminController`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Component/Admin/CmsComponentAdminController.php), [`CmsComponentScreenController`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Component/Admin/CmsComponentScreenController.php)) | `admin.cms.components.list` `/admin/cms/components`, `admin.cms.components.availability` `POST /admin/cms/components/availability`, `admin.cms.components.show` `/admin/cms/components/{name}` | Settings, view; Settings, update for `availability` |
| Components made on the site ([`CmsSiteComponentController`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Component/Admin/CmsSiteComponentController.php)) | `admin.cms.components.site.new` `/admin/cms/components/site/new`, `admin.cms.components.site.candidate` `/admin/cms/components/site/candidates/{id}`, `admin.cms.components.site.keep`, `admin.cms.components.site.show` `/admin/cms/components/site/{component}`, `admin.cms.components.site.promote`, `admin.cms.components.site.sample`, `admin.cms.components.site.copy`, `admin.cms.components.site.variant` `POST /admin/cms/components/site/variant` (a variant of a component of the theme, named by `component`), `admin.cms.components.site.delete` | Settings, view to open; Settings, update and Custom code, update to keep, promote, change the sample, copy, make a variant and delete |
| A component added to a page ([`ComponentToPageController`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Component/Admin/ComponentToPageController.php)) | `admin.cms.components.add_to_page` `POST /admin/cms/components/{name}/add-to-page` | Settings, view (guard); Pages, update |
| The header zone ([`HeaderZoneController`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Zone/Admin/HeaderZoneController.php)) | `admin.cms.zones.header` `GET` and `POST /admin/cms/zones/header` (`edit_locale` names the language the content screen opens in) | Pages, view to look; Pages, update to make the zone |
| Documentation ([`CmsDocumentationController`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Documentation/CmsDocumentationController.php)) | `admin.cms.documentation` `/admin/cms/documentation` | Pages, view |
| Page source of the pickers ([`PageSourceController`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Partial/Admin/PageSourceController.php)) | `admin.cms.partials.sources.pages` `GET /admin/cms/partials/sources/pages` | Pages, menus, forms or settings, view |
| Sources of the pickers ([`CmsPartialController`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Partial/Admin/CmsPartialController.php), [`IconSourceController`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Media/Admin/IconSourceController.php)) | `admin.cms.partials.sources.menus` `GET /admin/cms/partials/sources/menus`, `admin.cms.partials.sources.forms`, `admin.cms.partials.sources.icons`, and `admin.cms.partials.render` `POST /admin/cms/partials/render` | Pages, menus, forms or settings, view, for the sources; Pages, view, and the token of the back office, for the render |
| Import / export ([`SiteTransferController`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/ImportExport/Admin/SiteTransferController.php)) | `admin.cms.transfer.show` `/admin/cms/transfer`, `admin.cms.transfer.export` `GET /admin/cms/transfer/export` (`files=1` for the ZIP), `admin.cms.transfer.check` `POST /admin/cms/transfer/check`, `admin.cms.transfer.report` `GET /admin/cms/transfer/{token}`, `admin.cms.transfer.import` `POST /admin/cms/transfer/{token}/import` | Import / export, view to export; the check and the import ask the update level |
| Scripts ([`CmsScriptAdminController`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Script/Admin/CmsScriptAdminController.php)) | `admin.cms.scripts.list`, `admin.cms.scripts.create`, `admin.cms.scripts.edit`, `admin.cms.scripts.delete`, under `/admin/cms/scripts` | Closed: 404 for everybody |

### Generation screens

The routes of the generator are served where the application gives the AI: `openstudio_cms.ai` passed to `SymfonyServices::configure()` and `symfony/ai-platform` installed (see [AI on a Symfony host](ai.md)). `SymfonyRoutes::configure()` imports them through a route loader of the bundle, `openstudio_cms_generation`, which `SymfonyServices` builds with or without the AI: your application has nothing more to call. Without the AI none of the nine routes exists, and no screen draws a form, a link or a script that calls one.

| Screen | Routes | Right |
|---|---|---|
| The generator of the content editor of a page ([`ContentGenerationController`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Generation/Admin/ContentGenerationController.php)) | `admin.cms.pages.content.generate` (`POST /admin/cms/pages/{id}/content/generate`, a page from a brief), `admin.cms.pages.content.revise` (`/revise`, a change of the draft), `admin.cms.pages.content.section` (`/section`, one section written again), `admin.cms.pages.content.translate` (`/translate`, the language edited written from another) | Pages, view (guard); Generator, update |
| A component prototyped on a page ([`CmsPageComponentController`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Generation/Admin/CmsPageComponentController.php)) | `admin.cms.pages.content.component.generate` (`POST /admin/cms/pages/{id}/content/component/generate`), `admin.cms.pages.content.component.keep` (`/keep`, the candidate kept as a prototype and added at the end of the draft) | Pages, view (guard); Generator, update |
| A component of the site asked to the generator ([`SiteComponentGenerationController`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Generation/Component/Admin/SiteComponentGenerationController.php)) | `admin.cms.components.site.generate` (`POST /admin/cms/components/site/generate`, then the candidate screen `admin.cms.components.site.candidate`) | Generator, Settings and Custom code, update |
| A text written from a brief beside a field ([`TextBriefController`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Generation/Text/Admin/TextBriefController.php)) | `admin.cms.text.generate` (`POST /admin/cms/text/generate`, the text in JSON, nothing saved), `admin.cms.text.outcome` (`POST /admin/cms/text/outcome`, the answer of a call read back by its id) | Pages, view (guard); Generator, update |

Each route answers a POST that carries the token of the screens (`_token`, or the header `X-CSRF-TOKEN` for the two text routes) and refuses an administrator without the right to use the generator with a 403, before any call. A page written, changed or translated goes to the draft: the editor opens again on the outcome (`done=` names the call). A prototyped component opens the editor on the candidate (`component=`). The button that writes a text from a brief is drawn beside the summary and the description of the settings of a page, by `@CmsAdmin/_editor_scripts.html.twig` (see [Layout](#layout)).

The editor of an item of the shop keeps its four routes of the generator (`admin.cms.catalogue.content.*`) on the Thelia adapter.

The page screens link to the content editor of a page. They link to no screen a host does not serve: an item of the shop in a list of pages is named without a link. The page form offers the image picker and the upload field because the media screens are served; the native contents banner of the list is printed on a Thelia shop only.

The media library lists the images and videos in a grid or a table (search, kind, tag, order, pages of 48) and sends the files an editor adds: an image or a video is stored at once, an SVG goes first through its preparation screen (what the cleaning removed, the optimization levels, the use as an icon under a `cms:` name) and enters the library only when the editor accepts it. The images that say nothing in the language being edited are described one after the other, and a sheet keeps one title, alternative text and caption per language. An image a page or an item still shows cannot be deleted. `admin.cms.media.picker` answers the pickers of the editors in JSON (`?kind=image|video|all`, `?id=` for one file); a video still converting, or whose conversion failed, is not offered. A Symfony host has no catalogue: the sheet of an image never lists an item of the shop, and the language is read from `edit_locale` on every screen. The files of an SVG being prepared wait in `var/theliacms/prepared-svg` of the project (created on first use; a file expires after one hour and the screen says so), and the video conversion runs as the media page says.

The menu screens edit one tree per menu: an entry points at a page, at a web address or at nothing (a heading), nests three levels deep and can be hidden with what is under it. A language can be given a menu of its own, a copy of the shared one, then realigned on another menu or sent back. The page of an entry is searched in `admin.cms.partials.sources.pages`. The kinds of the shop (content, folder, category, product) are offered only where the host serves their picker source, so a Symfony host offers three kinds; an entry already stored with a shop kind (written by code) still opens with its kind kept and its number shown without a picker, is marked as missing its target, and cannot be saved unchanged until another kind is picked. The menu an editor writes under the code `footer` or any other is the one `cms_menu()` reads, and the front draws.

The content editor edits the draft of one page in the language `edit_locale` names: sections added, changed, moved, duplicated, removed and restored, undo and redo, a translation of the draft from another language (offered over an existing draft too, which is then kept with the previous drafts), and the publication of the draft (the checks of the headings and of the accessibility, `headingCheckMode` and `accessibilityCheckMode`, run then). A write on a draft that changed since the editor loaded it is refused with a 409. Its panel has three tabs: the thread of the page (the brief, each request to the generator with what the model replied and the sections it changed, and the changes by hand, read from the ledger by `GenerationHistory::thread()`), the sections of the draft, and the previous drafts. Where the generator is served, an input at the foot of the thread posts the brief of a page with no section, then a change of the whole draft (`admin.cms.pages.content.revise`) or of the section the editor aimed at from the preview (`admin.cms.pages.content.section`, form `cms_change` with its field `section`). Its title says which of the three is sent. While the generator answers, the message sent shows in the thread and the input takes the next one, sent once the answer is there; a request that is not taken gives the message back, with its file and its section. On a host without the generator, the thread shows the changes by hand and the screen opens on the sections. The links and the forms of the editor carry `edit_locale`. What the editor needs from the host:

- the image and video pickers of the section forms ask `admin.cms.media.picker`, and the page pickers `admin.cms.partials.sources.pages`: both are served on Symfony;
- the pickers of products, categories and folders (`admin.cms.partials.sources.{products,categories,folders}`) exist where the host serves them. On a host that does not, the field is a plain number field with no picker: a Symfony host has none of the three;
- the scripts of a rich-text editor come from `@CmsAdmin/_editor_scripts.html.twig` and the form theme of the section forms from `@CmsAdmin/_form_theme_base.html.twig` (see [Layout](#layout));
- the link from a section to its component screen is drawn where `admin.cms.components.show` exists, which is the case on Symfony.

The component screens list the components of the theme and those the site made, show one drawn in a frame with the controls of its props, and add it to a page. The frame is the route `cms.component.preview`, signed and drawn by the front output: see [Signed preview of a component](front-output.md#signed-preview-of-a-component). `admin.cms.components.add_to_page` takes the language as a locale (`<select name="language">` holds locales such as `fr_FR`, not language identifiers) and sends the editor to the content screen of the page. A request that names an unknown language is refused. The route `admin.cms.components.site.generate`, which asks the generator for a component, is served where the application gives the AI (see [Generation screens](#generation-screens)): the forms, links and notices of the screens that call a generator are drawn only where that route exists, so a host without the AI sees none.

The default layout opens the dialog of "add to the page" and switches the tabs of the settings of a page with a small script of its own, `cms-admin.js`, because the screens mark them up as Bootstrap modals and tabs and the layout loads no framework. A host that replaces `@CmsAdmin/base.html.twig` loads Bootstrap's modal and tab scripts or its own.

The forms that ask a generator (write the page from a brief, revise it, write or translate a section, ask for a component) are drawn where the application gives the AI, with their routes (see [Generation screens](#generation-screens)); without it the screen is drawn to write by hand and offers none of them. When nothing can be asked of the generator, the screen opens on the tab of the sections and the tab of the thread leads there; where the application gives the AI but no model writes pages, that tab gives the reasons of `Settings\Admin\GeneratorSettingsHost::unavailableReasons()`. The editor of an item of the shop (`admin.cms.catalogue.content.*`, under `/admin/cms/catalogue/{type}/{id}/content`) is a screen of the Thelia adapter and does not exist on Symfony: the routes do not exist there. A page whose template has fields has a "Fields" tab in the editor, the same as the one of its settings: its values are saved apart from the draft, by `CmsPageWriter::saveFields()`, and are online at once on a published page. A publication refused for an empty required field opens that tab on the field. The signed preview link of the draft is built by the editor, and the edit link of the page list and of the settings opens the editor.

The page source answers the page pickers of the settings and forms screens: `?q=` searches pages by title (the answer lists the first 20 and says how many matched in `X-Total-Count`), `?id=` names the page already chosen, `?locale=` picks the language of the titles and `?except=` leaves out a page and the pages under it. It answers a JSON list of `id`, `name`, `label` and `path`.

The menu and form sources list the shared menus and the live forms as `id` and `name` (the title in the language of `?locale=`, the code when there is none; a language's own menu is not listed). The icon source lists the icons of the theme (where the host has a theme folder) and of the media library, as `name`, `label`, `group` (`theme` or `cms`), `set` and `preview`. The render answers the markup of one block for the preview of the editor: `{"name": …, "props": {…}, "locale": …}` gives `{"html": …}`; an unknown block is a 404 with an `error`, and a block with no setting yet gives an empty `html` and a `notice`. A host without a shop serves none of the folder, product, category and content sources.

A page type is a template of pages: its name and description in each language, the brief and the writing instructions its pages are written from, the fields its pages carry, and a model page the new pages are copied from. The brief and the instructions are data of the type, kept and exported on every host. A type that a page still has, the bin included, cannot be deleted; its model goes with it. The model opens on the content editor.

On a host with catalogue items, a type also says what it applies to, and an item follows one of the types that apply to it ([ADR 24](https://github.com/openstudio-fr/cms-bundle/blob/main/docs/adr/0024-a-catalogue-item-follows-a-page-template.md)). A Symfony host has no such items and is asked nothing.

Creating, changing and deleting ask the create, update and delete levels of the same right. The skills are the texts the page generator reads; on a Symfony host they can be edited, and the generator reads them where the application gives the AI. A Symfony host lists the nine skills of the bundle (`accessibility`, `catalogue`, `content-migration`, `copywriting`, `design-system`, `motion`, `page-structure`, `seo`, `translation`); `catalogue` and `page-structure` say nothing of a shop (no product, no category). A host that knows a shop ships its own text for a code, which replaces the bundle's at the same code and keeps its rank; the Thelia adapter does so for these two.

The import / export screen gives the site as a ZIP, with its images and documents, or as a JSON file without them. A file sent there is checked before anything is written: the check runs the import and takes it back, then shows, for each kind of content, what would be added, replaced and left alone, with the warnings, in the language of the back office. The import that follows works on the same file with the same options. When it is about to overwrite contents, the browser asks to confirm their number. The embeds and iframes of the file are kept only for an administrator who also holds the custom code right at the update level.

Between the two steps the file waits in `var/theliacms/transfers` of the project, readable by the server only, under a random name, for one hour, and only the administrator who sent it finds it again. `openstudio_cms:maintenance:purge` deletes what is older. Behind several servers, share this folder between them. The largest file is the lowest of `upload_max_filesize`, `post_max_size` and `openstudio_cms.transfer.max_bytes`, and the screen gives it. The import runs inside the request, under its time limit: for a large site, use the command `openstudio_cms:import`.

The scripts and stylesheets of the screens are served by `cms.admin_asset`, `GET /cms/admin-assets/{path}` ([`AdminAssetController`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Symfony/Http/AdminAssetController.php)), outside `/admin/cms` and without AssetMapper. It serves `js`, `css`, `svg`, `png`, `jpg` and `webp` files of the bundle, cached for a year (`immutable`), to anybody.

## The guard

[`CmsAdminGuard`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Security/CmsAdminGuard.php) listens to `kernel.controller` at priority 128 and acts on every path that is `/admin/cms` or starts with `/admin/cms/`. No `access_control` rule is needed.

| Request | Answer |
|---|---|
| Any request under `/admin/cms/scripts` | 404 |
| Anonymous, opening a screen (GET or HEAD, `text/html`, not XHR) | 302 to your sign-in route, with `_target_path` set to the screen |
| Anonymous, anything else | 403 |
| Signed in, without the view level of the section's right | 403 |
| Signed in, a write (POST and other unsafe methods) without a valid token | 403; JSON `{"error": ...}` for an XHR request |

Then each controller checks the create, update or delete level it needs, and answers 403 when it is missing.

The token of a write is a Symfony CSRF token with the id `openstudio_cms`, sent as the body field `_token` or the header `X-CSRF-Token`. The layout prints it in `<meta name="bo-token">`; templates get it with `cms_admin_token()`.

## Rights and roles

A right of the bundle ([`CmsResources`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Security/CmsResources.php)) at a level (view, create, update, delete) is checked as a Symfony Security attribute, `cms.<right>.<level>` ([`CmsAttributes`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Symfony/Security/CmsAttributes.php)):

| Right | Attributes |
|---|---|
| Pages | `cms.page.view`, `cms.page.create`, `cms.page.update`, `cms.page.delete` |
| Publishing pages | `cms.page.publish.*` |
| Menus | `cms.menu.*` |
| Forms | `cms.form.*` |
| Answers | `cms.form.answers.*` |
| Export of answers | `cms.form.answers.export.*` |
| Media | `cms.media.*` |
| Settings | `cms.settings.*` |
| Custom code | `cms.custom-code.*` |
| Import / export | `cms.transfer.*` |
| Generation | `cms.generate.*` |

The voter of the bundle, [`CmsRoleVoter`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Symfony/Security/CmsRoleVoter.php), grants an attribute to a user who holds, through your role hierarchy:

- `ROLE_CMS_ADMIN`: every attribute;
- `ROLE_CMS_EDITOR`: every attribute but the settings, the custom code and the import / export;
- the role of that one attribute: `ROLE_` and the attribute in capitals, dots and dashes as underscores, such as `ROLE_CMS_FORM_ANSWERS_VIEW` or `ROLE_CMS_CUSTOM_CODE_DELETE`.

It abstains on any other attribute. It is registered by autoconfiguration (no priority): add voters of your own next to it, or remove its service and grant the `cms.*` attributes your way.

Each user who changes something gets an integer id in `cms_administrator`, from their user identifier, written at their first change. That id is what the tables record as the author.

Changes made on a screen are logged through the `ActivityLog` port: on Symfony, [`PsrActivityLog`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Symfony/Http/PsrActivityLog.php) writes them to your PSR-3 logger at `info` level, with `action`, `resource`, `object_id`, `administrator_id` and `path` in the context. No table of the bundle holds them.

## Layout

The screens extend `@CmsAdmin/base.html.twig` and embed `@CmsAdmin/_page_header.html.twig`. On Symfony the namespace `CmsAdmin` points to [`templates/admin/default/`](https://github.com/openstudio-fr/cms-bundle/tree/main/templates/admin/default), through the bundle's Twig loader at priority -10. Five more partials of the namespace are given what the screens need: `_pagination.html.twig` (given `route`, `current_page`, `last_page`, `route_params`, `testid`: previous, the pages around the current one with the first and the last, an ellipsis, next), `_editor_scripts.html.twig` (given `location`: the scripts of a rich-text editor, none by default; the default draws the button that writes a text from a brief, `cms_text_brief(location)`, where the application gives the AI) `_hook_cards.html.twig` (given `hooks` and `parameters`: the cards that modules add to a screen through hooks, none by default) `_language_flag.html.twig` (given `code`: the flag of a language beside its name on the list of menus, nothing by default) and `_form_theme_base.html.twig` (the form theme the section forms of the content editor build on: `bootstrap_5_layout.html.twig` by default). A Twig path of your application for the same namespace wins:

```yaml
# config/packages/twig.yaml
twig:
    paths:
        '%kernel.project_dir%/templates/cms-admin': CmsAdmin
```

Your `templates/cms-admin/base.html.twig` then draws the screens inside your back-office ([`demo/tests/Admin/AdminLayoutTest.php`](https://github.com/openstudio-fr/cms-bundle/blob/main/demo/tests/Admin/AdminLayoutTest.php) proves it). It must offer the blocks the screens fill: `title`, `head_extra`, `body_testid`, `content` and `scripts_extra`. The default layout also has `head`, `stylesheets`, `body`, `side_nav`, `top_nav`, `flash` and `footer`, and prints `cms_admin_token()` in `<meta name="bo-token">`, which the scripts of the screens read.

| Twig name | Kind | Gives |
|---|---|---|
| `cms_admin_form_themes` | global | The form themes of the screens: the parameter `openstudio_cms.admin_form_themes`, `['bootstrap_5_layout.html.twig']` when unset, on Symfony ([`AdminFormThemesExtension`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Symfony/Twig/AdminFormThemesExtension.php)) |
| `cms_asset(path)`, `cms_asset_version(path)` | function | The address and the version of a script or stylesheet of the screens |
| `cms_admin_token()` | function | The token of a write |
| `cms_admin_navigation()` | function | The entries of the CMS menu the user may open and the host serves, each with `key`, `label`, `url`, `route` (the Symfony route name of the entry), `testId` and `active`: on Symfony, pages, page templates, tags, header zone, forms, media, components, skills, settings, documentation |
| `cms_admin_languages(editedLocale)` | function | The entries of the language switcher |
| `cms_route_exists(name)` | function | Whether a route exists on this host |
| `cms_ai_available(usage)` | function | Whether the host can serve a generation for the usage (`theliacms.page_generation`, `theliacms.page_translation`, `theliacms.component`, `theliacms.text`): on Symfony, false for every usage without the AI, so a screen draws no button that calls one; with it, true for a usage that has a model. Registered by [`GeneratorAvailabilityExtension`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Twig/GeneratorAvailabilityExtension.php) |
| `cms_text_brief(location)` | function | The button that writes a text from a brief, with its script, for the screen at `location` (`cms-page-edit-js` for the settings of a page): nothing on a screen it does not serve, without the right to use the generator, or where the generator of texts is not available. Registered by [`GenerationScreensExtension`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Twig/GenerationScreensExtension.php) |
| `cms_ai_settings_sentence(name)` | function | The sentence that says where the AI of the host is set up, by its name in `Generation\AiSettingsSentence` (`SetItUp`, `WhereTheEffortIsSet`, `OpenTheSettings`, `WhatTheCardHolds`, `ComponentsUnavailable`…), to translate in the domain `theliacms`: on Symfony it names `openstudio_cms.ai`. Registered by `GenerationScreensExtension` |
| `cms_ai_documentation(name)` | function | A phrase of the help pages that names the AI of the host (where it is set up, what stands between the module and the provider), by its name in `Generation\AiDocumentationPhrase` (`Place`, `Layer`, `LayerHeading`, `LayerLane`, `LayerDuty`, `LayerDiagramStep`, `SavingDiagramStep`, `MarkKept`, `HistoryNote`), to translate in the domain `theliacms`: on Symfony it names `openstudio_cms.ai` and the platform of the application. Registered by `GenerationScreensExtension` |

These functions are registered by [`AdminTwigExtension`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Http/Admin/AdminTwigExtension.php).

### Form themes of your back office

The screens draw their forms with the themes of `cms_admin_form_themes`. On Symfony the global is the parameter `openstudio_cms.admin_form_themes`, a non-empty list of template names. Unset, it is `['bootstrap_5_layout.html.twig']`. Set it to the themes of your back office, which then draw the fields of every screen:

```php
use OpenStudio\CmsBundle\Symfony\SymfonyServices;

$container->parameters()->set(SymfonyServices::ADMIN_FORM_THEMES, ['form/back_office_theme.html.twig']);
```

A value that is not a list, an empty list, or a list with an element that is not a non-empty string raises an exception naming the parameter the first time a screen is rendered. On Thelia the themes are those of the back office and the parameter does not exist ([`FormThemesTest`](https://github.com/openstudio-fr/cms-bundle/blob/main/demo/tests/Admin/FormThemesTest.php) proves a host's theme is applied).

## Site under a sub-folder

A site served under a sub-folder of its host (`https://example.com/shop/`) keeps its links under that folder. The address of the site, `SiteConfiguration::siteUrl`, should say so (`https://example.com/shop`). When it is empty, the links the screens and the head of a page print (the preview of a page, the public link of the list, the home page of a language, the image shared) are built from the request, with its base path, so they stay under the folder too. A language that has a domain of its own is addressed on that domain.

## Edited language

A screen edits the content of one language, given by the query parameter `edit_locale` ([`EditedLocale`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Locale/EditedLocale.php)). On Symfony, [`ConfiguredLanguages::edited()`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Symfony/Locale/ConfiguredLanguages.php) takes it when it names an active language and keeps it in the session under `openstudio_cms.edit_locale`; otherwise the language kept in the session, otherwise the default language. The switcher `@CmsAdmin/_language_switcher.html.twig` lists the active languages as links to the current screen with `edit_locale` replaced; the forms screens show it.

## Forms and answers

- The forms screen builds a form: settings, fields, their order. Building forms and reading answers are separate rights.
- The answers screen lists the answers of one form, filtered by email, status, dates and choice answers, with a summary by period, status and choice.
- `export.csv` and `export.json` stream the filtered answers as a download (`Content-Disposition: attachment`, `private, no-store`), and log an `EXPORT` action.
- One answer, or a selection, can be deleted or change status.

# Plan: a page template on a catalogue item

Status: written 2026-12-23, lots 1 (storage, deletion, export and import of the link), 2 ("Applies to", choice of the
template, start from the model), 3 (the template in the request of an item), 4 (the fields) and 5 (documentation) done. Read on `main` at 3c296155 (bundle 1.2.0, module 3.1.3).
Recorded as [ADR 24](../adr/0024-a-catalogue-item-follows-a-page-template.md), which amends ADR 9 (a page type is a template of pages) and ADR 11 (a catalogue
item carries a document).

## In short

An editor picks a page template on a product, a category, a content, a folder or a store. The item can start
from the sections of the template's model page, and the generator follows the brief, the writing instructions
and the model of the template each time it writes the item. The link is kept on the item, and so are the
values of the fields of the template, filled in by the editor or by the generator.

## Decided

- The link is stored (2026-12-23, by the maintainer), rather than the model being copied once and forgotten.
- The templates that exist today apply to pages only, until someone ticks another kind of item (2026-12-23).
- The fields of a template are open on items (2026-12-23), where the first version of this plan left them out.
- The values of an item go online when its content is published, not when they are saved (2026-12-23). A page
  keeps its own rule: online once saved.
- A required field left empty blocks the publication of the item, not the saving of a draft (2026-12-23).

## Proposed, to confirm in review

| Point | Proposal | Why |
|---|---|---|
| Scope of the link | One template per item, the same in every language | A page has one type for all its languages |
| Which templates are offered | Each template says what it applies to | A recipe template has no place on a product |
| Changing or removing the template | Never rewrites the content of the item | Only an explicit gesture replaces a draft |
| Where the fields are filled in | A "Fields" panel on the content screen of the item | An item has no settings screen in the CMS |
| A value shared by the languages | Goes online in every language when one language is published, and the screen says so | It is stored once for the item |
| Undo and previous drafts | Cover the sections only, not the values | Same limit as on a page |
| An item with values and no section | Can be published | A template may be there for its fields alone |
| Printing the values | By the theme, with a new Twig function; nothing shows until a theme calls it | The theme decides where they go next to the features of a product |
| The default type | Not offered: "no template" says it | It is a bare code |

## What the editor does

1. In CMS > Page templates, ticks what the template applies to: pages, products, categories, contents,
   folders, stores (stores only while the Dealer module is active).
2. On the content screen of an item, picks a template among those that apply to that kind of item.
   The screen then names the template and links to its settings, as it does for a page.
3. Clicks "Start from the model" to fill the draft with the sections of the model page, in the language being
   edited. On a draft that already has sections, the replacement is confirmed first, the replaced draft goes
   to the previous drafts, and Undo brings it back.
4. Fills in the fields of the template in the "Fields" panel of the same screen. The panel says that the
   values go online with the next publication.
5. Writes a brief, or asks for a change: the generator follows the template and fills in the fields.

## What is there today

- A page names its type in `cms_page.page_type`. The documents of an item are in `cms_item_content`, one row
  per language: there is no row for the item itself, so the link has nowhere to go.
- `GenerationTargets::forItem()` hands the generator an item with no type. `PromptBuilder::typeLines()` would
  already write the brief, the instructions and the model of a type for any target that has one; its sentences
  say "page".
- The model of a type is a hidden page with a draft per language. The documents of a page and of an item have
  the same format and go through the same writer (`ContentWriter`).
- The values of the fields of a page are two JSON objects, `cms_page.fields` for the values shared by the
  languages and `cms_page_i18n.translated_fields` for the others. `PageFields::merged()` already checks and merges
  them from strings, with no page. The form of the fields is a tab of the settings screen of a page.
- `ItemScreenTarget::subject()` passes no `template`; the content screen draws it when there is one.
- `PageTypeWriter::delete()` refuses a type only when a page has it.
- `CatalogueContentsStep` imports the documents of an item, `SiteExporter` writes them.

## Design

**Storage.** A table of the Thelia adapter, `cms_item_template`: `item_type`, `item_id`, `page_type`,
`draft_fields`, `fields`, unique on the item, no foreign key (four core tables can own an item, as in ADR
11). A table `cms_item_template_i18n` holds `draft_translated_fields` and `translated_fields` per language:
a value can exist in a language where the item has no document. A nullable column `applies_to` on
`cms_page_type`, a JSON list; null reads as pages only. The core reads the link through a port next to
`ItemContentRows`; a Symfony host answers none, as it does for the documents of items, and never offers the
item kinds. The column exists on both hosts: a Symfony host generates a migration for it.

**Fields.** The values are read and written through the definition of the template, by the service of the
pages (`PageFields`), so a value its field no longer takes reads as none. Saving writes the draft values.
Publishing a language copies to the published ones, in the same transaction as the document, the translated
values of that language and the shared values, and purges the cached pages of the item. Unpublishing a
language hides its values there with the document. The publication of an item asks for the required fields
as `PageContentTarget` does, with the same message. The panel is the one the content screen of a page gets
first (`content-screen-follow-ups.md`, lot 2), saving to the draft here. A theme reads the values with
`cms_item_fields(type, id)`, which answers what `cms_page_fields(page)` does: code, label, raw value, and
text for a visitor. It reads the published values, and the draft ones on the page opened from the signed
link to the draft, as `cms_item_content()` does.

**Generator.** The target of an item carries the details of its template and the draft of the model in the
language written. `GenerationRequest::fieldsAsked()` then works as for a page: every field for a brief or a
change of the whole document, the translated ones for a translation, none for one section. The values
written are saved with the draft, by the service of the pages. The sentences of `typeLines()` name the item
instead of the page, and the request of a page stays the same to the byte. The console command uses the same
target and follows the template with no option added.

**Start from the model.** Saved through `ContentWriter` as one step of the content screen, with the draft
version check. The provenance mark of the model is copied with it, so generated content stays marked. In a
language where the model has no draft, the button is not offered and the screen says why. The values of the
model fill the empty fields only.

**Life of the link.** Removed with the values when the shop deletes the item. Another template keeps the
values of the codes it also defines, and drops the others at the next save, as on a page. A template held by
an item cannot be deleted: the refusal counts pages and items. A template that no longer applies to a kind
of item stays on the items that have it, and is not offered to others.

**Export and import.** The entry of an item gains the code of its template and the draft and published
values of its fields, and an item with a template and no document is exported too. On import, a link already
set is replaced only with the option that replaces contents. A code the site does not have is left out and
reported.

**Rights.** Picking a template and starting from the model take `admin.cms.page` in UPDATE, like any change
of the draft. No right is added.

## Lots

| Lot | Content | Days |
|---|---|---|
| 1 | Table, column and update file; port and its two adapters; deletion of an item and of a template; export and import | 0.5 |
| 2 | "Applies to" on the template; choice of the template and "Start from the model" on the content screen of an item | 0.5 |
| 3 | The template in the target and the prompt of an item | 0.25 |
| 4 | Fields: draft and published values, languages, the panel of the pages used on an item, required fields at publication, generator, Twig function, export and import | 1.25 |
| 5 | ADR, integrator docs, back-office help, changelogs, release of the bundle and of the module | 0.25 |
| | Total | 2.75 |
| | Contingency | 0.5 |

The contingency covers models written for a whole page: an item already shows its name, pictures and
description above the document, and a section of the model may repeat them. To judge on a real product before
the release.

## Acceptance

For the editor:

- A template ticked for products is offered on a product, not on a category.
- Starting from the model gives the sections of the model, in the same order; Undo gives the previous draft
  back.
- Changing or removing the template leaves the draft and the published content as they were.
- A brief on an item with a template gives a document that follows the sections of the model and the writing
  instructions, and repeats neither the name nor the description of the item.
- A value saved, or written by a brief, on a product online changes nothing on the site before the publication.
- A field published on a product shows where the theme prints it, in the language it was written in.
- Publishing with a required field left empty is refused, and the message names the field.
- Deleting a template held by an item is refused, with the number of pages and items.

For the developer:

- After the update, every existing template applies to pages only and no item has a template.
- The request sent for a page, and for an item without a template, is unchanged to the byte.
- The answer of the model to a brief on an item with fields is checked and corrected as for a page.
- A page and an item with the same template and the same values print the same rows.
- An export imported on another site gives each item its template and its values back.
- Contracts of the port played on both hosts; each new test seen red once.

## Left out

- A default template per kind of item, and setting a template on many items at once: about 0.5 day, useful on
  a large catalogue.
- Lists of items sorted or filtered by the value of a field, as `cms_pages_of_type()` does for pages.
- The call to `cms_item_fields()` in Flexy: a child theme adds it, as for `cms_item_content()` (ADR 11).
- Brands: they carry no document (ADR 11).

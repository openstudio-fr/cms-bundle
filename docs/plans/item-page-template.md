# Plan: a page template on a catalogue item

Status: written 2026-12-23, not started. Read on `main` at 3c296155 (bundle 1.2.0, module 3.1.3).
Will be recorded as an ADR that amends ADR 9 (a page type is a template of pages) and ADR 11 (a catalogue
item carries a document).

## In short

An editor picks a page template on a product, a category, a content, a folder or a store. The item can start
from the sections of the template's model page, and the generator follows the brief, the writing instructions
and the model of the template each time it writes the item. The link is kept on the item. Fields of the
template are not carried by items in this version.

## Decided

- The link is stored (2026-12-23, by the maintainer), rather than the model being copied once and forgotten.

## Proposed, to confirm in review

| Point | Proposal | Why |
|---|---|---|
| Scope of the link | One template per item, the same in every language | A page has one type for all its languages |
| Which templates are offered | Each template says what it applies to; the existing ones apply to pages only | A recipe template has no place on a product, and nothing changes on a site that updates |
| Changing or removing the template | Never rewrites the content of the item | Only an explicit gesture replaces a draft |
| Fields of the template | Neither shown nor asked on an item | They are stored on the page (`cms_page.fields`), and a product already has its features |
| The default type | Not offered: "no template" says it | It is a bare code |

## What the editor does

1. In CMS > Page templates, ticks what the template applies to: pages, products, categories, contents,
   folders, stores (stores only while the Dealer module is active).
2. On the content screen of an item, picks a template among those that apply to that kind of item.
   The screen then names the template and links to its settings, as it does for a page.
3. Clicks "Start from the model" to fill the draft with the sections of the model page, in the language being
   edited. On a draft that already has sections, the replacement is confirmed first, the replaced draft goes
   to the previous drafts, and Undo brings it back.
4. Writes a brief, or asks for a change: the generator follows the template.

## What is there today

- A page names its type in `cms_page.page_type`. The documents of an item are in `cms_item_content`, one row
  per language: there is no row for the item itself, so the link has nowhere to go.
- `GenerationTargets::forItem()` hands the generator an item with no type. `PromptBuilder::typeLines()` would
  already write the brief, the instructions and the model of a type for any target that has one; its sentences
  say "page".
- The model of a type is a hidden page with a draft per language. The documents of a page and of an item have
  the same format and go through the same writer (`ContentWriter`).
- `ItemScreenTarget::subject()` passes no `template`; the content screen draws it when there is one.
- `PageTypeWriter::delete()` refuses a type only when a page has it.
- `CatalogueContentsStep` imports the documents of an item, `SiteExporter` writes them.

## Design

**Storage.** A table of the Thelia adapter, `cms_item_template`: `item_type`, `item_id`, `page_type`, unique on
the item, no foreign key (four core tables can own an item, as in ADR 11). A nullable column `applies_to` on
`cms_page_type`, a JSON list; null reads as pages only. The core reads the link through a port next to
`ItemContentRows`; a Symfony host answers none, as it does for the documents of items, and never offers the
item kinds. The column exists on both hosts: a Symfony host generates a migration for it.

**Generator.** The target of an item carries the details of its template and the draft of the model in the
language written. `GenerationRequest::fieldsAsked()` answers none for an item, whatever the template defines.
The sentences of `typeLines()` name the item instead of the page, and the request of a page stays the same to
the byte. The console command uses the same target and follows the template with no option added.

**Start from the model.** Saved through `ContentWriter` as one step of the content screen, with the draft
version check. The provenance mark of the model is copied with it, so generated content stays marked. In a
language where the model has no draft, the button is not offered and the screen says why.

**Life of the link.** Removed when the shop deletes the item. A template held by an item cannot be deleted:
the refusal counts pages and items. A template that no longer applies to a kind of item stays on the items
that have it, and is not offered to others.

**Export and import.** The entry of an item gains the code of its template, and an item with a template and no
document is exported too. On import, a link already set is replaced only with the option that replaces
contents. A code the site does not have is left out and reported.

**Rights.** Picking a template and starting from the model take `admin.cms.page` in UPDATE, like any change of
the draft. No right is added.

## Lots

| Lot | Content | Days |
|---|---|---|
| 1 | Table, column and update file; port and its two adapters; deletion of an item and of a template; export and import | 0.5 |
| 2 | "Applies to" on the template; choice of the template and "Start from the model" on the content screen of an item | 0.5 |
| 3 | The template in the target and the prompt of an item | 0.25 |
| 4 | ADR, integrator docs, back-office help, changelogs, release of the bundle and of the module | 0.25 |
| | Total | 1.5 |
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
- Deleting a template held by an item is refused, with the number of pages and items.

For the developer:

- After the update, every existing template applies to pages only and no item has a template.
- The request sent for a page, and for an item without a template, is unchanged to the byte.
- A template with required fields asks nothing of an item, and does not block its publication.
- An export imported on another site gives each item its template back.
- Contracts of the port played on both hosts; each new test seen red once.

## Left out

- A default template per kind of item, and setting a template on many items at once: about 0.5 day, useful on
  a large catalogue.
- Fields of a template on items: about 1 day, to confirm once their place next to the features of a product
  is settled.
- Brands: they carry no document (ADR 11).

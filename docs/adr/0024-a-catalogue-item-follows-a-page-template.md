# 24. A catalogue item follows a page template

Date: 2026-12-24. Status: accepted. Amends ADR 9 (a page type is a template of
pages) and ADR 11 (a catalogue item carries a document).

## Context

A page type gives a series of pages its brief, its writing instructions, its
model page and its fields (ADR 9). A product, a category, a content, a folder
and a store carry a document written on the same screen by the same generator
(ADR 11), with none of that: a shop that describes fifty products the same way
types the same brief fifty times, and has nowhere to keep a value the theme
prints apart from the text.

The documents of an item are one row per language. No row stands for the item
itself, so a link the same in every language had nowhere to go.

## Decision

**An item follows one page template, or none**, the same in every language. The
templates are those of the pages: no second kind of template.

- **What a template applies to** is ticked on its settings (`applies_to`):
  pages, products, categories, contents, folders, stores. Every template that
  existed applies to pages only until someone ticks another box. One that no
  longer applies stays on the items that follow it.
- **The link is stored**, in `cms_item_template`, rather than the model being
  copied once and forgotten: the generator follows the brief, the instructions
  and the model of the template at each request. No foreign key, as for the
  documents. A template an item follows cannot be deleted; the shop deleting
  the item deletes the link.
- **Picking, changing or removing the template changes no section.** Only
  "Start from the model" replaces the draft, as one step Undo takes back, with
  the mark that says a model wrote it.
- **The values of the fields wait for the publication**, where those of a page
  are online once saved. An item has a draft and an online copy of each value.
  Publishing a language copies its values and the ones shared by the languages,
  in the transaction of the document; a language that is offline shows none.
- **A required field left empty refuses the publication**, not the saving of the
  draft. An item with values and no section can be published: a template may be
  there for its fields alone.
- **The theme prints the values**, with `cms_item_fields(type, id)`, which gives
  the rows `cms_page_fields(page)` gives for a page.

The core holds the rules (`Catalogue\ItemTemplates`, `Catalogue\ItemFields`) and
reads the storage through the port `Catalogue\Storage\ItemTemplateRows`. A
Symfony host has no catalogue items: it answers none and offers none.

## Consequences

- The same field behaves differently on a page and on an item. The "Fields" tab
  says which rule applies.
- A shared value published from one language changes in every language online.
- Undo and the previous drafts cover the sections, not the values, as on a page.
- Another template keeps the values of the fields it also has. No template at
  all deletes the values, online ones included, without a publication.
- A model is written for a whole page, and the page of an item already shows
  its name, its pictures and its description. The generator is told to leave out
  a section that would only repeat them; "Start from the model" copies them all.
- Nothing shows until a theme calls `cms_item_fields()`; Flexy ships no call.
- Not covered: a default template per kind of item, setting a template on many
  items at once, and lists of items sorted by the value of a field.

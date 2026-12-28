# 26. A site travels as one file, checked before it is written

Date: 2026-12-28. Status: accepted. The plan it was built from is
[docs/plans/site-transfer.md](../plans/site-transfer.md).

## Context

The export and the import of a site ran on Thelia only, from the command line.
The file was a JSON: the images did not travel, and an image chosen in a section,
stored by its id, pointed at another one on the site that received it. Nobody
could know what an import would do before it was done.

## Decision

**One file, JSON or ZIP, read by the same code on both hosts.** The importer, its
steps and the commands are in the core. A host gives the names of its shop items
(`CatalogueItemKeys`) and the version the file carries (`ExportingHost`).

- **The document stays the JSON of before.** In a ZIP it is `site.json`, beside
  `media/` and `documents/`. An older file still imports.
- **An image is recognised by its content**, by the SHA-256 the export wrote. The
  library may change a file it stores (an SVG is cleaned, a video converted), so
  the table `cms_imported_media` keeps which image each file became. Importing the
  same file twice adds nothing.
- **The simulation is the import, taken back.** The same code runs in the same
  transaction, which is then rolled back. A second reader of the file, written to
  predict the first, would end up saying something else.
- **The screen always checks first.** The file waits on the server for one hour,
  for the administrator who sent it, and the import applies the options of the
  check. Its right, `admin.cms.transfer`, is given to no profile by default: the
  file holds the drafts and the addresses of the forms, and an import may replace
  the site.
- **The archive is not trusted.** It is never extracted. A file is read when the
  document names it, its bytes counted as they come, and goes through the checks
  of the screen it would be sent on.
- **The report is made of templates and values**, translated when it is read. The
  commands stay in English.

## Consequences

- The import runs inside the request. A large site goes through the command,
  which has no time limit; an import in the background is left for the day a real
  site needs it.
- A simulation must be called outside any transaction: the rows of an outer one
  would be rolled back with it.
- A file written by a step of the import is taken back when the import fails, and
  is kept once the rows are committed.
- A Symfony host has no shop: the contents of shop items are left out and named.
- Not covered: choosing the pages to export, and the links to shop items inside a
  section.

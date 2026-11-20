# 1. One product: a core, and an adapter per host

Date: 2026-11-16. Status: accepted.

The records of the standalone bundle live in `docs/adr/bundle/` and are numbered
on their own. The records inherited from TheliaCMS stay in `docs/adr/`: a number
taken there while this work is under way never collides with one of these.

## Context

TheliaCMS is a Thelia 3 module: page tree, pages made of sections, menus, forms,
media, and pages written from a brief. It is now wanted in Symfony applications
that are not Thelia shops, starting with the ones whose back-office is built on
Phoenix (`openstudio/phoenix-twig`).

Read on `main` at `d6c936f` (2.32.0), tests left out:

- 719 PHP files, 90 610 lines. 412 of them import nothing from Thelia, Propel or
  TheliaLibrary.
- 163 files import Thelia, 27 import TheliaLibrary, 29 use the AI layer of the
  Thelia core.
- 208 files touch Propel: the 58 files of `Model/`, and 150 others. Outside
  `Model/`, 96 files call `Query::create()` 351 times.
- The controllers, the forms and the commands are plain Symfony classes already.

A Phoenix back-office runs on Doctrine: `phoenix-twig` requires `doctrine/orm`.
The module cannot be installed there as it is.

Two facts weigh on how the work is done:

- TheliaCMS runs on production sites.
- It ships often: 42 releases and 232 merged pull requests in the 30 days before
  this record.

## Decision

1. **One product, named OpenStudioCMS.** Package `openstudio/cms-bundle`,
   namespace `OpenStudio\CmsBundle\`, repository
   `openstudio-fr/cms-bundle`, licence LGPL-3.0-or-later, as TheliaCMS today.
2. **A core that names no class of a host.** It holds the document of a page,
   the sections, the catalogue, the menus, the forms, the media and the
   generation. Whatever it needs from a host, it asks through a port: storage,
   languages, access rights, settings, addresses, media library, AI, theme,
   head of a page (title, canonical, alternates, share tags, sitemap).
3. **An adapter per host.**
   - Thelia: the module (package `thelia/cms-module`, repository TheliaCMS)
     keeps its name, its module code, its
     tables and the `theliacms.yaml` file of the themes. It becomes the adapter
     that plugs the core into Thelia (Propel, hooks, Flexy, TheliaLibrary, the AI
     layer of the core, the catalogue of the shop).
   - Symfony: a bundle with a Doctrine adapter, shipped in the same package, with
     Doctrine as an optional dependency.
   - Phoenix: a bridge in a package of its own, since `phoenix-twig` is not
     distributed on Packagist.
4. **Generic first.** The first target is the bundle and a demonstration host,
   not the migration of a given project. What a project brings of its own
   (several sites, files on a CDN, form answers sent to a CRM) is an extension
   point, without an implementation in the bundle.
5. **The TheliaCMS repository is left as it is until the work is finished.** The
   work is done in the new repository, which starts from the history of
   TheliaCMS and takes its changes in as they are released. Meanwhile TheliaCMS
   takes fixes only. It is changed once, at the end, by the release that turns
   it into the Thelia adapter.
6. **What is stored or exposed keeps its name.** The 22 tables (`cms_*`), the
   Twig functions (`cms_*`), the routes (`cms.*`, `admin.cms.*`) are neutral
   already. A site that updates changes no data and no template.

## Consequences

- A change to the core serves both hosts. A feature that only one host can have
  (the catalogue of a shop, for instance) lives in its adapter.
- Propel leaves the 150 files outside `Model/` before the bundle can ship: it is
  the largest part of the work, done one aggregate at a time.
- Each port gets contract tests, run against the Thelia adapter and against the
  Symfony one. The suite of TheliaCMS keeps running in a Thelia host throughout,
  and is the proof that installed sites are not affected.
- TheliaLibrary stays a Thelia module, behind the media port of the Thelia
  adapter. It is under GPL-3.0-or-later and other modules require it: none of
  its code enters the bundle. The Symfony adapter carries a media library of its
  own.
- The core takes its directory and its namespace at the start. TheliaCMS takes
  fixes only during the work, so what has to be merged after the move stays
  small. A new feature is built on the core and reaches Thelia sites at the
  cutover.
- The rule of ADR 12 (a PHPStan rule that reads every name of a file) is the
  model for the boundary between the core and a host.
- The page builder based on GrapesJS (`openstudio/page-builder-bundle`) and the
  file manager of `phoenix-twig` are what OpenStudioCMS replaces in a Phoenix
  back-office. Their removal belongs to each host.

## Rejected

- **Two products**, the bundle starting as a copy ported to Doctrine. It ships
  sooner, and the two diverge from the first day, at the pace given above.
- **Extracting the core inside the TheliaCMS repository first.** It keeps one
  repository during the heaviest refactoring, and puts that refactoring in the
  releases installed on production sites.

The steps, their exit criteria and the open points are in
`docs/plans/standalone-bundle.md`.

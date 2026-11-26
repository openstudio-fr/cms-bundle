# 2. The toolkit of components is a package of its own

Date: 2026-11-26. Status: accepted.

## Context

Step 6 of `docs/plans/standalone-bundle.md` adds one new screen, the toolkit of
components: the catalogue as an integrator browses it, with for each component
its examples (stories written by hand), the table of its props, the preview at
each width and its code. The first decision (2026-11-16, "Decided") put it in
the bundle, written on top of the catalogue and shipped with the screens.

Most of that screen does not depend on the CMS. A story, the props of a Twig
component, a preview at several widths and the code of an example hold for any
library of Twig components. Two such libraries exist outside the CMS already:
the components of a Phoenix back-office (`openstudio/phoenix-twig`) and the
toolkits of components built from a Figma design system. The toolkit of Flexy
is under GPL-3.0-or-later and stays Flexy's: nothing is copied from it.

## Decision

1. **A package of its own** holds the generic part: the interface of a story,
   the table of the props of a Twig component, the preview at each width, the
   code of an example, and the screen that browses them.
2. **The bundle plugs into it as one provider among others**: it gives the
   components of its catalogue, the signed preview of one component drawn
   through the theme, and leaves out the components switched off. What the
   generator is offered stays in the bundle.
3. **The bundle does not require it to run.** Without the package, the screens
   of the CMS work and the toolkit is absent, as the Flexy toolkit is optional
   for TheliaCMS today. In a Thelia host the adapter keeps giving its two
   stories to the toolkit of Flexy.

To settle at step 6, before the package is written: its name, its licence (not
GPL, so that a Phoenix host and a Thelia host can both use it) and its registry;
whether an existing Symfony package already does this; whether the reader of
props of TheliaCMS follows a convention of Flexy (`@prop`, `theliacms.yaml`)
that the package cannot assume.

## Consequences

- Step 6 is split: the package first (its screen proved on a library of
  components with no CMS), then the provider of the bundle.
- One more package to version and release; its interface stays free of any
  notion of the CMS, or the CMS leaks into it.

## Rejected

- **The toolkit inside the bundle** (the decision of 2026-11-16): a Phoenix
  back-office or a toolkit built from Figma would have to install the CMS to
  browse its components.
- **Inside the bundle under a neutral namespace, extracted later**: the same
  work, with an extraction to do after the screens are written.

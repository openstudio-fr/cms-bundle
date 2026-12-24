# 25. A variant of a component of the theme draws it, and does not copy it

Date: 2026-12-24. Status: accepted. Builds on ADR 15 (a component of the site
draws another by its code) and ADR 16 (a called component reads the stored
values of its caller).

## Context

An editor could copy a component of the site to change its look. A component of
the theme had no such gesture: the reviews on a dark background meant changing
the theme, or asking the generator for a new component that resembles it.

Its template cannot be copied. A component of the site runs in a sandbox, and
each of the 14 templates Flexy offers uses something the sandbox refuses: at
least `attributes`, and for most of them functions, filters or other components
of the theme.

## Decision

**A variant is a component of the site that calls the one of the theme**, with
`cms_component()`, and hands it every prop. It gets a stylesheet of its own, and
markup around the call if asked. The theme keeps what is inside.

- **Making it calls no model.** `Content\Site\ThemeComponentVariants` turns the
  schema of the theme into props of the site, with the same example. The result
  is a prototype, validated like any component of the site.
- **The props are copied when the variant is made.** One the theme adds later
  does not reach it.
- **All the props or no variant.** A component with a prop a component of the site
  cannot hold (a JSON value, a list of plain texts, a list of more than 24 rows)
  gets none, whether that prop is required or not. The screen names the prop, by
  the label its form shows.
- **A variant takes the place of the original.** While its template is the call
  and nothing else, its element also carries `cms-site-bare`: it gives up the
  width of the components of the site, and a page that holds only components of
  the theme keeps the layout it has with the original. Once something is written
  around the call, the variant is as wide as the other components of the site.
- **The generator is shown what the theme draws** when it changes a variant: the
  markup of the example, bounded, given as data and not as instructions. It could
  not write a rule for classes it has never seen.
- **The generator may decline.** A change that needs the inside is answered
  `impossible`, with the reason. An answer whose example leaves the place of the
  component of the theme empty is sent back for correction.

## Consequences

- When the theme changes its component, the variants follow. When it renames a
  class, the rules that name it stop applying, and the component is still drawn.
- The rules of a variant are held to its class, and win over those of the theme
  in a layer or outside.
- A component of the theme that is no longer offered is drawn by none of its
  variants. The list names them before it is switched off.
- A variant draws another component, so no other component can draw it (one
  level, ADR 15). It is placed on a page.
- With Flexy, 13 of the 14 components offered can have a variant;
  `Layouts:Subheader:Base` cannot, for its breadcrumb.
- Not covered: a component rewritten for the site with its inside changed, and
  bringing a variant the props the theme has added since.

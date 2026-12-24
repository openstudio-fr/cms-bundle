# Plan: a variant of a component of the theme

Status: done on 2026-12-24, in three lots, recorded as [ADR 25](../adr/0025-a-variant-of-a-component-of-the-theme-draws-it.md). Written 2026-12-23 on `main` at 3c296155 (bundle 1.2.0, module 3.1.3).
The ADR builds on ADR 15 (a component of the site draws another by its code) and
ADR 16 (a called component reads the stored values of its caller).

## In short

An editor makes a variant of a component of the theme from its screen, as they already do for a component of
the site. The variant is a component of the site that draws the one of the theme and adds its own styles, and
markup around it if asked. The theme keeps the inside of the component: a variant changes how it looks, not
how it is built.

## Decided

- The variant wraps the component of the theme and does not copy it (2026-12-23, by the maintainer).
- The props of the variant are those of the theme component, copied when it is made: a prop the theme adds
  later does not reach it (2026-12-23).
- A component with a prop that cannot be carried whole gets no variant, whether the prop is required or not
  (2026-12-23). Read on Flexy: 13 of the 14 components offered can have one, and `Layouts:Subheader:Base`
  cannot, for its breadcrumb.

A copy cannot work today. The templates of the 14 components Flexy offers all use what the sandbox of the site
components refuses: at least `attributes`, and for most of them functions, filters or other components of the
theme.

## Proposed, to confirm in review

| Point | Proposal | Why |
|---|---|---|
| Making the variant | No call to the generator: it is ready at once, as a prototype | Same gesture and same cost as for a component of the site |
| A component refused | The button is shown disabled, with the prop that prevents it | The editor knows why before typing a name |

## What the editor does

1. In CMS > Components, opens a component of the theme and clicks "Make a variant", then gives a code and a
   label. The form is the one of the components of the site.
2. Gets a prototype that looks like the original, with the same props and the same example.
3. Asks for a change ("dark background, larger title, a frame around the cards"), compares, and keeps it for
   the whole site.

Example, a variant `RatingDark` of `Molecules:Rating:Base` as it is made, before any change:

```twig
{{ cms_component('Molecules:Rating:Base', {average: props.average, count: props.count, max_score: props.max_score}) }}
```

A change then adds rules to its stylesheet, which is confined to `.cms-site--RatingDark` and reaches the
markup of the theme inside it.

## What a variant can and cannot change

| Asked | Possible |
|---|---|
| Colours, spacing, sizes, borders, hiding an element | Yes, by its stylesheet |
| A heading, a text or a frame around the component | Yes, in its template |
| Fixing the value of a prop so that editors no longer choose it | Yes, in its template |
| Reordering the elements inside | Only when the stylesheet can do it |
| Adding an element inside, changing a tag or a behaviour | No: that is a new component, or a change of the theme |

## What is there today

- `CmsSiteComponentController::copy()` copies a component of the site as a prototype. The form is drawn in
  `components/show.html.twig` for the components of the site only.
- A component of the site can already draw one of the theme with `cms_component()`. `SiteComponentCallFit`
  checks what the call passes, and `CatalogueDrawableSections` finds the component if the catalogue offers it.
- `ThemeComponentSection` gives the schema, the example (`sample()`) and the drawn example
  (`renderExample()`).
- `SitePropReader` sets what a component of the site can hold: 20 props, lists of 24 rows at most, no JSON
  value, no list in a list, choices and names in lowercase.
- The generator is told the name and the props of the theme components, not their markup. It would write
  styles without knowing the classes.

## Design

**Making the variant.** A service turns a `ThemeComponentSection` into a `SiteComponent`: props, example, the
one-line template above, no stylesheet. The result goes through `SiteComponentValidator` like any other. A
new route takes the name of the theme component; rights, code, label and messages are those of `copy()`.

**Props.** Each prop of the theme becomes a prop of the site of the same type, under the name the catalogue
already gives it. An object (the button of `Layouts:Review:Base`) stays a list of one row, as the theme
schema stores it. A component is refused when one of its props is a JSON value, a list of plain texts, or a
list that may hold more than 24 rows. A list of ids becomes a list with one reference per row, as the theme
schema already stores it. A picture of the theme shown in an example is not carried: `sample()` already
leaves it empty.

**Asking for a change.** When the component being changed draws one of the theme, the request to the generator
carries the example of that component as HTML, bounded in size and marked as data, not instructions. It says
that this markup cannot be edited, that the styles must target its classes, and that a request the wrapper
cannot meet is to be answered by saying so. The request for any other component stays the same to the byte.

**On the screen.** The variant names the component it comes from, with a link. The screen of the theme
component lists its variants, from the callers already known (`callers`).

**Tried with a real model** (2026-12-24, `claude-opus-5-5`, three changes in French, USD 0.07 to 0.13 each, no correction):

- Review card and reviews, dark background: every selector names a class of the markup, the texts, the dates and the stars are
  given a colour that reads, and the page does not scroll sideways at 390 px.
- Rating, a button between the stars and the score: made with markup around the component and `display: contents`, which the
  table above did not foresee. Its example wrote `4,5`, which left the rating empty: such an answer is now sent back.
- The answer that a change cannot be made is covered by tests; no real request has led to it yet.

**Styles.** Flexy puts most of its component styles in `@layer components`, and rules outside any layer win
over them. Confirmed in Chromium on 2026-12-24 at 1440 and 390 px, on the review card, the reviews and the rating: a variant
is drawn with the same colours, sizes and positions as its source, and its rules win over those of the theme, inside a layer
or outside, since they are held to the class of the variant as well. Every component Flexy offers has its rules in a layer,
except two rules of `Layouts:Subheader:Base`, which has no variant.

## Known limits

- One level: a component that draws another cannot be drawn by a third one. A variant can be placed on a
  page, not inside another component of the site.
- If the theme renames a class, the styles that target it stop applying. The component is still drawn.
- If the catalogue no longer offers the component of the theme, its variants draw nothing in its place. The
  screen that switches a component off must name its variants first.

## Lots

| Lot | Content | Days |
|---|---|---|
| 1 | Conversion of the props, route, button, links between the variant and its source, warning when the source is switched off; check of the styles in a browser | 0.5 |
| 2 | Markup of the theme component in the request for a change, with a real call on three components | 0.5 |
| 3 | ADR, integrator docs, back-office help, changelogs, release of the bundle and of the module | 0.25 |
| | Total | 1.25 |
| | Contingency | 0.25 |

The contingency covers the order of the styles: if some components of the theme win over the variant, the
stylesheet of a variant needs a stronger selector.

## Acceptance

For the editor:

- "Make a variant" is offered on a component of the theme to whoever may make components.
- Before any change, the variant looks like the original with the same values, on desktop and on mobile.
- A change of colour or spacing shows on the variant and leaves the original as it was.
- A request the variant cannot meet is answered with the reason, not with a component that ignores it.
- On `Layouts:Subheader:Base` the button is disabled and names the breadcrumb.

For the developer:

- 13 of the 14 components offered by Flexy give a variant that validates and draws the same markup inside its
  wrapper; the last one is refused, on the server too.
- The request for a component that draws nothing of the theme is unchanged to the byte.
- Making a variant makes no call to the model.
- Tests played on both hosts; each new test seen red once.

## Left out

- A real copy, rewritten by the generator as a component of the site: possible later for the purely visual
  components, where the inside must change. The copy would no longer follow the theme.
- Refreshing the props of a variant when the theme adds some.

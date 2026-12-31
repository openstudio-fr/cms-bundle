# Plan: the colours and the typography of the site, set from the back office

Status: written 2026-12-30, done on `feat/site-styles`. Read on `main` at 255284f4 (bundle 1.7.0, module 3.5.0),
with Flexy 1.6.2. What was decided is in [ADR 27](../adr/0027-the-site-changes-the-variables-of-its-theme.md).

## In short

An administrator opens CMS > Site styles, changes a colour, a font or the size of a heading, and sees a real page of
the site change as they go. Nothing changes for the visitors until they click Publish. The version that was online
before comes back in one click.

## Decided

- The screen shows the settings on the left and a page of the site on the right (2026-12-30). The administrator picks
  the page and the width: mobile, tablet or desktop.
- Colours: those the theme declares, grouped as in the toolkit of Flexy (brand, neutrals, states), with a warning
  when a text becomes hard to read on its background.
- Typography: the fonts, then the size, weight and line height of the headings and the paragraphs. Headings are set
  apart for mobile and desktop.
- Published at once, with no saved draft. Leaving the screen loses what was not published, and the browser says so.
  A saved draft can come later without undoing anything here.
- Only what differs from the theme is stored, so an update of the theme reaches everything else.
- Fonts: those of the theme, stacks of fonts the visitors already have, and `.woff2` files uploaded by the site. No
  catalogue of Google Fonts.
- A right of its own, `admin.cms.styles`, given to no profile. View opens the screen, update publishes.
- The settings follow the export and the import of a site, and so do the uploaded fonts in a ZIP.
- Left out: e-mails, PDF, spacing, radii.

## How it works

The theme declares its colours and its typography as CSS variables, in `assets/styles/variables.css` (Flexy declares
its main font in `components/Atoms/Typography/Typography.css`). The compiled stylesheet of Flexy reads them through
`var()`, in a cascade layer. A `:root` rule outside any layer wins over it, with no build of the theme.

| Step | Where |
|---|---|
| Read what the theme lets change | `Settings\Style\ThemeSettings`, from the two files, the theme first, then its parents |
| Keep the choices | `site_styles` in the settings, the version before in `site_styles_previous` |
| Serve them | A `:root` rule at the top of `/cms/site-styles.css`, linked on every page |
| Preview them | The script of the screen sets the same variables on the page in the frame |

A value that is not a plain colour, length, weight or list of fonts once its `var()` are followed is not offered: the
screen could not show it.

## Points to know

- **The sizes of the buttons depend on the version of Flexy.** Flexy declares `--font-size-button-l`, `-m` and `-s`, and
  before 1.5.2, and from 1.6.0 to 1.6.2, its buttons do not read them: changing them moves nothing. They are corrected in
  [flexy#437](https://github.com/thelia-templates/flexy/pull/437). The screen reads the stylesheet of the button and
  offers the three sizes only when it uses them, so an older Flexy shows no setting without effect.
- **Paragraphs have no weight.** Flexy has no variable for it.
- **The line height follows the size.** Flexy writes it as a length, so a heading made larger would overlap its own
  lines. The screen shows it as a ratio and stores the length that goes with the size.
- **Three small icons of Flexy keep their colour**: it is written inside the image.
- The last administrator to publish wins. The version they replaced is the one that comes back in one click.

## Lots

1. Read the theme, keep the choices, serve them.
2. The screen, its right, its entry in the menu, the preview.
3. The uploaded fonts.
4. The export and the import.
5. The help, the integrator documentation, ADR 27.

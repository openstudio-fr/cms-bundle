# 27. The site changes the variables of its theme, and publishes at once

Date: 2026-12-30. Status: accepted. The plan it was built from is
[docs/plans/site-styles.md](../plans/site-styles.md).

## Context

Changing a colour or a font of the site took a developer, a build of the theme and
a deployment. A typography setting existed in the core, with no screen: it aimed at
the tags (`h1`, `p`, `a`, `button`), which the components of a theme style by class,
so most of the page did not follow.

## Decision

**The settings are the CSS variables the theme declares.** Its components read them
already, so a change reaches the whole site, shop pages included, with no build. The
screen lists what it finds in the theme and holds no list of its own beyond the
labels.

- **Only what differs from the theme is stored.** An update of the theme reaches
  everything the site did not touch.
- **A `:root` rule outside any cascade layer** carries the choices, in the stylesheet
  the site had already. It wins over the layered rules of Tailwind without
  `!important`.
- **The trial lives in the browser.** The script of the screen sets the same
  variables on a real page of the site, in a frame. Nothing is stored before the
  publication, which is whole or is not.
- **The version before is kept, and only that one.** Going back swaps the two, so a
  second click undoes the first.
- **A value is checked by its shape, never escaped.** It ends in a stylesheet every
  visitor reads: a colour is six hexadecimal digits, a font is a name the server
  knows.
- **A right of its own**, `admin.cms.styles`, given to no profile: a click changes the
  whole site.

## Consequences

- A theme that declares no variable, such as the default theme of the bundle, has
  nothing to offer, and the screen says so.
- A variable the components do not read must not be offered. The buttons of Flexy
  before 1.5.2, and from 1.6.0 to 1.6.2, ignore the sizes it declares for them: these sizes are offered only when the
  stylesheet of the button, in the nearest theme that has one, reads them.
- The line height is shown as a ratio and stored as a length, because Flexy declares a
  length. It is written again when the size changes.
- Two administrators who publish one after the other: the last one wins, and the
  first version comes back in one click.
- Not covered: a draft kept on the server, a history of the versions, a catalogue of
  online fonts, e-mails, PDF, spacing and rounded corners.

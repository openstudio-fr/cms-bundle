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
   components of its catalogue, its own address for the preview of one
   component drawn through the theme (replacing the signed preview the package
   gives by default), and leaves out the components switched off. What the
   generator is offered stays in the bundle.
3. **The bundle does not require it to run.** Without the package, the screens
   of the CMS work and the toolkit is absent, as the Flexy toolkit is optional
   for TheliaCMS today. In a Thelia host the adapter keeps giving its two
   stories to the toolkit of Flexy.

## Settled on 2026-11-26

- **Name, licence, registry**: `openstudio/ux-showcase-bundle`, LGPL-3.0-or-later,
  on Packagist.
- **No existing package does it.** `symfony/ux-toolkit` (MIT) installs kits of
  components into an application; the browsing screens live in the
  ux.symfony.com application, not in the package. Its 3.x line needs PHP 8.4
  and `symfony/ux-twig-component` 3.5, and every class we would call is
  `@internal`. `sensiolabs/storybook-bundle` needs Storybook on Node. The
  package depends on neither.
- **Borrowed from `symfony/ux-toolkit`**: the documentation of props as
  `## <type> <description>` comments inside `{% props %}`, the default read
  from the tag; an example as a Twig snippet; a preview URL a host can
  generate in place of the package's own; the preview widths (responsive, 375,
  768, 1280, configurable). A reader of the examples of its kits is left for a
  later version.
- **Symfony UX 2.36 and later.** Every UX 3.x package needs PHP 8.4, which
  Thelia 3.4, Flexy 1.3 and 1.4 and the current Phoenix do not require. The
  package reads the `##` comments itself through Twig 3.29 or later
  (`Token::getDocumentation()`, an experimental API of Twig), which
  TwigComponent 2.36 leaves unread without error, and keeps reading the older
  `{# @prop #}` comments. On 2.36 a `<twig:` tag written inside a `##` line
  breaks the rendering (fixed in 3.6): the descriptions must not contain one
  while the 2.x line is supported.
- **Live editing of props in the first version.** The package gives a simple
  form built from the table of props (text, boolean, list, JSON for an object
  or a list) and a preview posted to a signed URL; the values posted are
  denormalised to the types the component declares (Symfony Serializer). The
  bundle plugs in the richer fields of its page of a
  component (TheliaCMS pull request 238: the fields of the content screen,
  pictures picked in the library), "Keep as the example" and "Add to a page".
- **The reader of props of TheliaCMS** (`Content/Theme/ComponentPropsReader.php`)
  does not move as it is: it names the `@Flexy/` namespace and returns a schema
  of the CMS (types, routes of the pickers). Its `{# @prop #}` syntax is not a
  convention of Flexy: it is the one of `symfony/ux-toolkit` up to 3.4. The
  generic reading moves to the package, the CMS adds its own reader on top.
- **Replacing Storybook.** Projects built on the Symfony skeleton of the agency
  use Storybook with `sensiolabs/storybook-bundle`. Beyond the screens above,
  replacing it needs a static export (the Storybook site its team browses), a
  command that renders every story for the CI, options of the preview page
  (background, body class) and stories fed from fixtures. A client project of
  the skeleton, application-base, with 67 story files and 114 stories, is the
  pilot.

Settled on 2026-11-26 with the specification of the first version:

- **Examples** are written in both forms: one Twig file per component for
  examples with fixed values, a PHP class for examples fed by data (JSON
  fixtures).
- **Flexy** gets an adapter: its own toolkit stays next to the showcase for one
  version, then goes. Until then the CMS keeps giving its two stories to it.
- **Thelia**: the core registers the package when a project installs it, as
  it registers its MCP server in `TheliaKernel::registerBundles()`, imports its
  routes and gives the access of the administrators of the back office, so
  that the showcase does not depend on Flexy. `config/bundles.php` of
  `thelia/thelia`, first chosen, only serves the development repository: shops
  start from the `thelia/thelia-project` skeleton, whose file is written once.
- **Access**: debug only by default; as an option, a configured Symfony role or
  the administrators of the back office, through a replaceable access service
  (Thelia has no Symfony firewall on `/admin`).
- **Phoenix** gets its library in the first version, inside `phoenix-twig`. It
  is not the Phoenix bridge of step 6, which lays out the screens of the CMS in
  a Phoenix back office.
- **No static export** in the first version: a project deploys the showcase as
  part of its PHP application.
- **Order with the plan**: the first version of the package is published before
  step 6, which only plugs the catalogue of the CMS into it. The repository
  turns public with a 0.1 on Packagist once the package itself is written,
  before the pilot, Flexy, Phoenix and Thelia, which install it from there.

Corrected on 2026-11-26, after the specification was checked against the code
of the five repositories: the figures of the pilot, the purpose of its
Storybook site, the way Thelia loads the package, the default signed preview
and the denormalisation of the values tried.

Outline of the interfaces, to confirm when the package is written:
`ComponentLibraryInterface` (a library and its components), `ComponentReference`,
`PropsReaderInterface` (readers in a chain), `ComponentDoc`, `PropDoc`,
`BlockDoc`, `StoryInterface`, `StoryProviderInterface`,
`PreviewUrlGeneratorInterface` (given by the package, replaceable by the
host), `PreviewLayoutInterface` (given by the library, overridable by the host), `ViewportPresets`, and the screens of the showcase.

## Consequences

- Step 6 is split: the package first (its screen proved on a library of
  components with no CMS), then the provider of the bundle.
- One more package to version and release; its interface stays free of any
  notion of the CMS, or the CMS leaks into it.
- Moving Symfony UX to 3.x, which Thelia, Flexy and Phoenix have to do anyway,
  is not a prerequisite of the package. It starts with a PHP floor of 8.4 for
  Thelia 3.5 (decided on 2026-11-26), then Flexy `main` and the Twig back-office
  in one switch to UX 3.5; Flexy 1.3 and 1.4 stay on UX 2.36.

## Rejected

- **The toolkit inside the bundle** (the decision of 2026-11-16): a Phoenix
  back-office or a toolkit built from Figma would have to install the CMS to
  browse its components.
- **Inside the bundle under a neutral namespace, extracted later**: the same
  work, with an extraction to do after the screens are written.

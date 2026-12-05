# Contributing to these docs

This site describes `main` for the developers who integrate the bundle. A pull request that changes something they see updates the pages it touches, and the [Status](status.md) page, in the same pull request.

## Which change touches which page

| Change in the pull request | Pages to update |
|---|---|
| A key of the tree `openstudio_cms:` (`OpenStudioCmsBundle::configure()`), a parameter `openstudio_cms.*`, a value of `SiteConfiguration`, an argument of `SymfonyServices::configure()`, a setting read from `cms_setting` | [Configuration reference](configuration.md), [Getting started](getting-started.md) when it is required, [Upgrading](upgrading.md) when a host must act |
| A route added, renamed or removed by `SymfonyRoutes::configure()` | The page of the route: [Read API](read-api.md) (`cms.api.*`), [Back-office screens](back-office.md) (`admin.*`, `cms.admin_*`), [Media library](media-library.md) (`openstudio_cms_media_*`), [Front output](front-output.md) (the others) |
| A screen served on Symfony, a right, a role, the layout `@CmsAdmin`, a Twig function of the screens | [Back-office screens](back-office.md) |
| A payload, status code or header of the read API | [Read API](read-api.md) |
| A template, a place, a Twig function of the theme, the head of a page, a status code or cache header of a page | [Front output](front-output.md) |
| The submission rule, the mails, `FormSubmitted`, `SubmissionCheckEvent` | [Forms](forms.md) |
| A skill of `skills/`, a skill folder an adapter ships (`SkillFiles`) | [Back-office screens](back-office.md), [Status](status.md) |
| The media addresses, the accepted files, the variants | [Media library](media-library.md) |
| The AI gateway of the Symfony adapter, `openstudio_cms.ai`, the usage log, the way an untrusted text is sent | [AI on a Symfony host](ai.md) |
| A port, its Symfony implementation, its contract, an event, an autoconfigured interface, the AI gateway or its catalogue of usages | [Extending](extending.md) |
| A part of the generator moved to the core, or what it does on a Symfony host with and without the AI | [AI on a Symfony host](ai.md), [Extending](extending.md), [Status](status.md) |
| The generation screens, their routes, or the sentences that say where the AI of the host is set up (`AiSettingsWording`) | [Back-office screens](back-office.md), [AI on a Symfony host](ai.md), [Status](status.md) |
| A guardrail of the product the core runs on a Symfony host (the judge of joined files) or its setting | [AI on a Symfony host](ai.md), [Configuration reference](configuration.md), [Status](status.md) |
| A package required or suggested, a bundle to register, a table | [Getting started](getting-started.md) |
| Anything an integrator must act on | An entry under "Unreleased" in [Upgrading](upgrading.md) |
| Anything that works now and did not, or a lot merged | [Status](status.md) |

## The check against the code

[`Tests/Unit/Docs/IntegratorDocsTest.php`](https://github.com/openstudio-fr/cms-bundle/blob/main/Tests/Unit/Docs/IntegratorDocsTest.php) runs with the unit suite (`composer test` at the root of the repository, which installs no package of Thelia). It reads the source files and fails when:

- a parameter declared by `SymfonyServices` or autowired as `%openstudio_cms.*%` is not written, between backquotes, on the configuration page;
- a constructor value of `SiteConfiguration` is not written there;
- a key of the tree `openstudio_cms:` declared by `OpenStudioCmsBundle::configure()` is not written there;
- a key of `openstudio_cms.ai` or the `$ai` argument of `SymfonyServices::configure()` is not written there;
- a route that `SymfonyRoutes::configure()` adds or imports is not written on its page (table above).

It does not check the meaning of what is written, the payloads, the Twig functions or the ports: those rest on the review.

## Building

The CI workflow `.github/workflows/docs.yml` builds the site with `--strict` on each pull request that touches `docs/site/`, `src/`, `demo/` or `composer.json`. A warning fails the build: a broken link, a page missing from the navigation, an unknown anchor.

Build locally from the root of the repository:

```shell
docker run --rm -v "$PWD":/docs squidfunk/mkdocs-material:9.5.50 build --strict -f docs/site/mkdocs.yml -d /tmp/site
```

Nothing publishes the site yet.

## Style

- The essential first on each page. Short sentences, one idea per paragraph.
- Name things as the code does: class names, parameters, routes. Link a class to its file on `main`, with an absolute GitHub address (a relative link out of `docs/site/docs/` fails the strict build).
- Code blocks (PHP, YAML, Twig, JSON, shell) must work as written against `main`. When a JSON example has made-up values, say so.
- What `main` does not do says so, with the step or lot that brings it. Never describe the plan as done.
- Lot names (6B2, 6C) appear on the Status page and in "planned with lot ..." notes only, never as history.
- A page or a section that cannot be written from the code yet is a short "To be written" note listing what goes there.
- No marketing, no "simply", no emoji, no em dash. No mention of the people or of how the code was written.

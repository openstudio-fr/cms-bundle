# OpenStudioCMS

OpenStudioCMS is a CMS you plug into a PHP application: a page tree, pages built from sections and components, menus, forms with their answers, a media library, a front output and a JSON read API. It runs inside a Symfony application or inside a Thelia 3 shop.

!!! warning "Release candidate"
    The bundle has no stable version yet. It is on Packagist as a release candidate (`1.0.0-rc.1`, and `dev-main`): its names are final, and its PHP API, routes and payloads change before 1.0.0 only to fix what the candidate shows. This site describes the `main` branch as it is today. What is not there yet is marked as such, with the step that brings it: see [Status and roadmap](status.md).

## Who this site is for

Developers who integrate the bundle into their own application: a Symfony application first, then a Thelia shop or a Phoenix back-office. It tells you what to install, what to configure, what your application must provide and what you get.

It is not a guide for the people who edit a site, nor for the contributors to the bundle. Contributors read `docs/developing.md`, `docs/adr/` and `docs/plans/` in the repository.

## The three parts

| Part | Where | Namespace | Role |
|---|---|---|---|
| Core | [`src/`](https://github.com/openstudio-fr/cms-bundle/tree/main/src) | `OpenStudio\CmsBundle\` | The rules of the product. It names no class of a host: it reaches the host through interfaces, the ports. Its services are declared by [`CoreServices::configure()`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/CoreServices.php) |
| Symfony adapter | [`src/Symfony/`](https://github.com/openstudio-fr/cms-bundle/tree/main/src/Symfony) | `OpenStudio\CmsBundle\Symfony\` | Answers the ports with Symfony Security, Doctrine DBAL tables and Twig. Declared by [`SymfonyServices::configure()`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Symfony/SymfonyServices.php), routed by [`SymfonyRoutes::configure()`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Symfony/SymfonyRoutes.php) |
| Thelia adapter | [`thelia-module/`](https://github.com/openstudio-fr/cms-bundle/tree/main/thelia-module) | `TheliaCMS\` | The Thelia module TheliaCMS. It answers the same ports with Thelia and Propel. See [Thelia module](thelia-module.md) |

A Symfony application loads the core and the Symfony adapter. A Thelia shop loads the core and the Thelia adapter. The two adapters are held to the same behaviour by shared contract tests (see [Extending](extending.md)).

## Where to start

1. Read [Status and roadmap](status.md) to see what works on a Symfony host today.
2. Follow [Getting started](getting-started.md) to wire the bundle into a Symfony 7.4 application.
3. Keep the [Configuration reference](configuration.md) at hand.

The reference integration is the demonstration host in [`demo/`](https://github.com/openstudio-fr/cms-bundle/tree/main/demo): a Symfony 7.4 application with Doctrine and Security, and no Thelia. Its kernel is [`demo/src/Kernel.php`](https://github.com/openstudio-fr/cms-bundle/blob/main/demo/src/Kernel.php), and each test under [`demo/tests/`](https://github.com/openstudio-fr/cms-bundle/tree/main/demo/tests) shows one behaviour through that kernel.

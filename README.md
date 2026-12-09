# OpenStudioCMS bundle

All-in-one CMS for Symfony applications: page tree, pages written from a brief through an AI platform, menus, forms and media.

The Composer package is `openstudio/cms-bundle`.

## Status

Stable. `1.0.1` is the first stable version on Packagist: the names, the PHP API, the routes and the payloads follow Semantic Versioning. `1.0.0`, the same code, is a GitHub release only. The pre-releases `1.0.0-alpha.2` to `1.0.0-rc.1` came before it on Packagist (`1.0.0-alpha.1`, the same code as `alpha.2`, is a GitHub release only).

What works today, and what does not yet, is listed in [Status and roadmap](docs/site/docs/status.md).

## Requirements

- PHP 8.3 or later.
- Symfony 7.4.
- MySQL or MariaDB.
- `doctrine/dbal` ^4.5, installed with the bundle.
- `doctrine/orm` ^3.6.8 and `doctrine/doctrine-bundle` ^2.13: a Symfony application requires them itself, the bundle only suggests them.

The other packages a host needs are listed in [Getting started](docs/site/docs/getting-started.md#requirements).

## Installation

```shell
composer require openstudio/cms-bundle:^1.0
```

The package is on Packagist (the stable `1.0.1`, and `dev-main`, which follows the branch). To work on the bundle itself, check the repository out and declare it as a `path` repository: see [Getting the code](docs/site/docs/getting-started.md#getting-the-code).

Symfony Flex registers the bundle in `config/bundles.php` when it installs the package (an auto-generated recipe, whatever the type of the package); a hand-written kernel adds it itself:

```php
return [
    // ...
    OpenStudio\CmsBundle\OpenStudioCmsBundle::class => ['all' => true],
];
```

The bundle registers nothing, and does nothing at boot, until a key is written under `openstudio_cms:` (`openstudio_cms: ~` counts as none), so the application starts right after the install. Once a key is written, two of them are required, the route of your sign-in page and the directory of the media library. In `config/packages/openstudio_cms.yaml`:

```yaml
openstudio_cms:
    sign_in_route: app_login
    media_directory: '%kernel.project_dir%/var/cms-media'
```

Import the routes of the bundle after your own, in `config/routes/openstudio_cms.yaml`:

```yaml
openstudio_cms:
    resource: .
    type: openstudio_cms
```

The rest of the wiring (framework settings, database tables, security) is in [Getting started](docs/site/docs/getting-started.md). Every key is in the [Configuration reference](docs/site/docs/configuration.md).

## Documentation

The documentation for integrators is Markdown under [`docs/site/docs/`](docs/site/docs/):

- [Overview](docs/site/docs/index.md)
- [Getting started](docs/site/docs/getting-started.md)
- [Configuration reference](docs/site/docs/configuration.md)
- [Status and roadmap](docs/site/docs/status.md)

[`demo/`](demo/) is a Symfony application that integrates the bundle, with its tests.

## Thelia module

The Thelia 3 adapter is in [`thelia-module/`](thelia-module/): the package `thelia/cms-module`, which requires the bundle. Its own README is [`thelia-module/README.md`](thelia-module/README.md).

## Licence

LGPL-3.0-or-later. See [LICENSE](LICENSE) and [LICENSE.GPL](LICENSE.GPL).

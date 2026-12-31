# Getting started on a Symfony host

This page wires the bundle into a Symfony 7.4 application, the way the demonstration host [`demo/src/Kernel.php`](https://github.com/openstudio-fr/cms-bundle/blob/main/demo/src/Kernel.php) does. The bundle is a Symfony bundle, [`OpenStudioCmsBundle`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/OpenStudioCmsBundle.php): you register it in `config/bundles.php`, configure it under `openstudio_cms:` and import its routes.

## Requirements

| What | Version | Source |
|---|---|---|
| PHP | 8.3 or later | `demo/composer.json`, root `composer.json` |
| Symfony | 7.4 | `demo/composer.json` (every `symfony/*` package at `7.4.*`) |
| Symfony UX | `symfony/ux-icons` and `symfony/ux-twig-component` 2.36 or later, or 3.x (UX 3 needs PHP 8.4). On UX 3, a host that registers `TwigComponentBundle` sets `twig_component.defaults` and `twig_component.anonymous_template_directory`, as the recipe of the package writes them | Root `composer.json`, `demo/src/Kernel.php` |
| Database | MySQL or MariaDB | The storage uses `INSERT ... ON DUPLICATE KEY UPDATE`; the demo runs on MariaDB 10.11 |
| Doctrine | `doctrine/dbal` ^4.5, `doctrine/orm` ^3.6.8, `doctrine/doctrine-bundle` ^2.13 | `demo/composer.json` |
| PHP extensions | `intl` for the country list of the forms (empty without it); GD or Imagick for the image variants | [`ConfiguredCountries`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Symfony/Form/ConfiguredCountries.php), `liip_imagine.driver` |

The packages the demonstration host requires, which a host needs as well:

```json
{
    "require": {
        "php": ">=8.3",
        "doctrine/dbal": "^4.5",
        "doctrine/doctrine-bundle": "^2.13",
        "doctrine/orm": "^3.6.8",
        "liip/imagine-bundle": "^2.13",
        "mathiasreker/php-svg-optimizer": "^10.0",
        "smalot/pdfparser": "^2.13",
        "symfony/cache": "7.4.*",
        "symfony/clock": "7.4.*",
        "symfony/console": "7.4.*",
        "symfony/filesystem": "7.4.*",
        "symfony/form": "7.4.*",
        "symfony/framework-bundle": "7.4.*",
        "symfony/html-sanitizer": "7.4.*",
        "symfony/mailer": "7.4.*",
        "symfony/process": "7.4.*",
        "symfony/security-bundle": "7.4.*",
        "symfony/security-csrf": "7.4.*",
        "symfony/string": "7.4.*",
        "symfony/translation": "7.4.*",
        "symfony/twig-bundle": "7.4.*",
        "symfony/validator": "7.4.*"
    },
    "require-dev": {
        "doctrine/doctrine-migrations-bundle": "^3.7"
    }
}
```

- `symfony/validator` is required: the forms of the screens use its constraints.
- `symfony/mailer` is optional for the bundle (a `suggest` of the root `composer.json`). Without it, the mails of a form are skipped and logged: see [Forms](forms.md).
- `openstudio/ux-showcase-bundle` is optional too (a `suggest`, `^0.4 || ^0.5`): with it the sections of the catalogue are listed in the component showcase. See [Component showcase](component-showcase.md).
- `doctrine/doctrine-migrations-bundle` is what generates the tables (below). The demo keeps it in `require-dev`, but registers it in every environment.

## Getting the code

The bundle is on Packagist as `openstudio/cms-bundle`: `composer require openstudio/cms-bundle:^1.0` installs the latest stable version (`1.9.0` today; `1.0.0` and `1.5.0`, the code of `1.0.1` and `1.5.1`, are GitHub releases only), and `dev-main` follows the branch. The root `composer.json` is its manifest (type `library`, no package of Thelia); the Thelia module is the folder `thelia-module/` with a manifest of its own, which you do not install on a Symfony application.

To work on the bundle itself, check the repository out next to your application, then declare it as a `path` repository, as `demo/composer.json` does with `..`. The branch name of a `path` repository does not say its version, so give it:

```json
{
    "repositories": [
        {
            "type": "path",
            "url": "../cms-bundle",
            "options": {
                "versions": {
                    "openstudio/cms-bundle": "1.9.x-dev"
                }
            }
        }
    ],
    "require": {
        "openstudio/cms-bundle": "1.9.x-dev"
    }
}
```

Then run `composer update openstudio/cms-bundle`. Composer links the checkout into `vendor/openstudio/cms-bundle` and maps `OpenStudio\CmsBundle\` to its `src/`. The root of the checkout is the path of the bundle (`getPath()` is the parent of the folder `src/` that holds the bundle class).

!!! warning "Keep the whole checkout"
    The code reads files outside `src/`, relative to its own folder: `templates/` (the page templates, the default theme, the layout of the screens), `assets/` (`blocks.css`, `embed.js`), `skills/` and `templates/backOffice/default-twig/` (the screens and their scripts). Install the whole repository, never a copy of `src/` alone.

A Symfony application must require `doctrine/orm` and `doctrine/doctrine-bundle` itself, as in the list above: the bundle does not install them for you. They are only `suggest` entries of the root `composer.json`, because a Thelia install mounts the same package and cannot take them (the shop locks `doctrine/collections` 1.8, which `doctrine/orm` refuses), and only the Symfony adapter under `src/Symfony/` uses them. Without them the container does not build on a Symfony host.

## Bundles to register

Symfony Flex registers the bundle in `config/bundles.php` when `composer require` installs it (an auto-generated recipe: Flex registers any `<Name>Bundle` class that extends `AbstractBundle`, whatever the `type` of the package). The bundle registers no service and no parameter, and does nothing at boot, until a key is written under `openstudio_cms:` (`openstudio_cms: ~` counts as none): the application starts right after the install, and the container fails only once you write a key without the two required ones.

In `config/bundles.php`, the bundles to have:

```php
return [
    Symfony\Bundle\FrameworkBundle\FrameworkBundle::class => ['all' => true],
    Symfony\Bundle\TwigBundle\TwigBundle::class => ['all' => true],
    Doctrine\Bundle\DoctrineBundle\DoctrineBundle::class => ['all' => true],
    Doctrine\Bundle\MigrationsBundle\DoctrineMigrationsBundle::class => ['all' => true],
    Symfony\Bundle\SecurityBundle\SecurityBundle::class => ['all' => true],
    Liip\ImagineBundle\LiipImagineBundle::class => ['all' => true],
    OpenStudio\CmsBundle\OpenStudioCmsBundle::class => ['all' => true],
];
```

An application with a hand-written kernel yields `new \OpenStudio\CmsBundle\OpenStudioCmsBundle()` from `registerBundles()` instead.

LiipImagineBundle draws the image variants of the media library. It expects the public directory of the application (`public/`) to exist.

## Configuration

The bundle loads its services from its configuration, `config/packages/openstudio_cms.yaml`. Two keys are required, the sign-in route and the media directory; every other one has a default:

```yaml
openstudio_cms:
    sign_in_route: app_login
    media_directory: '%kernel.project_dir%/var/cms-media'
    site:
        name: My site
        sender_address: cms@example.com
        url: 'https://www.example.com'
        languages:
            - { locale: fr_FR, code: fr, title: Français }
            - { locale: en_US, code: en, title: English }
```

| Key | Meaning |
|---|---|
| `sign_in_route` | The name of your sign-in route. An anonymous visitor who opens a screen is sent there, with `_target_path` set to the screen |
| `media_directory` | The directory that holds the files of the media library. It has no default |
| `site` | The name, addresses and languages of the site, and six settings no screen writes |
| `page_controller` | The controller that serves a page. Defaults to the bundle's [`PageController`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Symfony/Front/PageController.php); `null` leaves the page to your application (see [Front output](front-output.md)) |
| `ai` | The AI of the generator. Absent, the host has no generator (see [AI on a Symfony host](ai.md)) |

A value that is not valid is refused when the container is built, with the name of its key. Every key is listed in the [Configuration reference](configuration.md); `php bin/console config:dump-reference openstudio_cms` prints the tree with its comments (in YAML with `symfony/yaml`, else add `--format=xml`).

An application whose configuration depends on its environment gives the same tree from PHP, as the demonstration host does from `configureContainer()`: `$container->extension('openstudio_cms', [...])`.

## Framework configuration

What the demonstration host sets, and why:

```php
$container->extension('framework', [
    'secret' => '%env(APP_SECRET)%',
    'http_method_override' => false,
    'handle_all_throwables' => true,
    // Let the pages write their own robots header (see below).
    'disallow_search_engine_index' => false,
    'form' => true,             // the screens use Symfony forms
    'session' => true,          // the CSRF tokens of the screens live in the session
    'csrf_protection' => true,  // every write on a screen carries a token
]);
$container->extension('framework', ['mailer' => ['dsn' => '%env(MAILER_DSN)%']]);
$container->extension('liip_imagine', ['driver' => 'gd']);
```

`kernel.secret` also signs the stamp that each form carries and keys the hash of the throttle counters.

!!! note "Robots header in debug"
    `framework.disallow_search_engine_index` defaults to `kernel.debug` (`FrameworkBundle` `Configuration`). When it is true, Symfony's `DisallowRobotsIndexingListener` adds `X-Robots-Tag: noindex` to every response that has none, so every page of the site is `noindex` in `dev` and `test`, including the ones that should be indexed. Set it to `false` there, as the demonstration host does. The production environment (debug off) does not add the header. Held by [`PageServingContract::testTheRobotsHeaderOfANoindexPageAndNoneOtherwise`](https://github.com/openstudio-fr/cms-bundle/blob/main/Tests/Contract/Front/PageServingContract.php), played by the demonstration host: with the option left on, an ordinary page answers `noindex` and the test fails.

!!! note "Mails of the forms need `symfony/mailer`"
    `symfony/mailer` (with `symfony/mime`) is a `suggest` of the bundle, not a requirement. Install it and set `framework.mailer.dsn` for the mails of a form to leave; the sender is `site.sender_address`. Without it nothing fails: the message is kept, the visitor is told it was sent, each mail is skipped and a `warning` naming the mail ("no mailer") is logged. Watch the log of a new site for that word. Held by [`demo/tests/Form/WithoutMailerTest`](https://github.com/openstudio-fr/cms-bundle/blob/main/demo/tests/Form/WithoutMailerTest.php). See [Forms](forms.md#mails).

## Database

The bundle declares its tables with Doctrine schema listeners (`postGenerateSchema`); it has no entity. The ORM must be enabled, even empty, for the listeners to run:

```php
$container->extension('doctrine', [
    'dbal' => ['url' => '%env(DATABASE_URL)%'],
    'orm' => [],
]);
$container->extension('doctrine_migrations', [
    'migrations_paths' => ['DoctrineMigrations' => '%kernel.project_dir%/migrations'],
]);
```

The bundle ships no migration before step 8. Generate one from the listeners, then play it:

```shell
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

On an empty database the diff creates 37 tables; a second diff finds no change ([`demo/tests/Storage/MigrationsFromNothingTest.php`](https://github.com/openstudio-fr/cms-bundle/blob/main/demo/tests/Storage/MigrationsFromNothingTest.php)). The listeners:

| Listener | Tables |
|---|---|
| [`StorageTableListener`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Symfony/Storage/StorageTableListener.php) | 28 tables shared with the Thelia module: `cms_page` and its translations, contents, revisions, documents, types, tags, search; menus; forms, fields, answers and throttle; scripts, components, skills; icons, video conversions, the images received by an import, the generation ledger. It also adds `cms_ai_usage_log`, the usage log of the AI, which a Thelia shop does not have: its AI layer keeps its own (see [AI on a Symfony host](ai.md#the-usage-log)) |
| [`MediaTableListener`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Symfony/Media/MediaTableListener.php) | `cms_media`, `cms_media_text`, `cms_media_tag`, `cms_media_tag_title`, `cms_media_tag_link` |
| [`SettingTableListener`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Symfony/Settings/SettingTableListener.php) | `cms_setting` |
| [`AddressTableListener`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Symfony/Address/AddressTableListener.php) | `cms_address` |
| [`AdministratorTableListener`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Symfony/Security/AdministratorTableListener.php) | `cms_administrator`: an integer id per user identifier, written the first time a user changes something |

Tables use InnoDB, `utf8mb4` and `utf8mb4_general_ci` ([`CmsTables`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Symfony/Storage/CmsTables.php)).

## Security

The screens live under `/admin/cms`. A guard of the bundle ([`CmsAdminGuard`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Security/CmsAdminGuard.php)) protects every route there: you do not write an `access_control` rule for it. Your application provides:

1. A firewall that covers `/admin/cms`, so that the signed-in user is known there.
2. A sign-in route, whose name you give as `sign_in_route`. The guard redirects to it with `_target_path`.
3. Users holding the roles of the bundle: `ROLE_CMS_ADMIN` (every right), `ROLE_CMS_EDITOR` (every right but the settings, the site styles, the custom code and the import / export), or one role per right and level such as `ROLE_CMS_FORM_VIEW`. Your role hierarchy is honoured.

The details are on [Back-office screens](back-office.md#rights-and-roles).

```php
$container->extension('security', [
    'providers' => ['users' => ['memory' => ['users' => [
        'admin' => ['password' => '...', 'roles' => ['ROLE_CMS_ADMIN']],
    ]]]],
    'firewalls' => [
        'main' => [
            'lazy' => true,
            'provider' => 'users',
            'form_login' => ['login_path' => 'app_login', 'check_path' => 'app_login'],
            'logout' => ['path' => 'app_logout'],
        ],
    ],
]);
```

## Routes

Import the routes of the bundle after your own, in `config/routes/openstudio_cms.yaml`:

```yaml
openstudio_cms:
    resource: .
    type: openstudio_cms
```

A kernel that declares its routes in PHP imports them in `configureRoutes()`:

```php
use OpenStudio\CmsBundle\Symfony\Routing\BundleRoutes;

protected function configureRoutes(RoutingConfigurator $routes): void
{
    $routes->add('app_login', '/login')->controller(SignInController::class);
    $routes->add('app_logout', '/logout')->methods(['GET']);
    $routes->import('.', BundleRoutes::TYPE);
}
```

The import adds what [`SymfonyRoutes::configure()`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Symfony/SymfonyRoutes.php) adds: the media addresses, the stylesheets, fonts, documents and icon of the site, `/sitemap.xml`, the search page, the form post, the read API and the screens. The type `openstudio_cms` is a route loader ([`BundleRoutes`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Symfony/Routing/BundleRoutes.php)) rather than a routes file at a path of the bundle: the host needs nothing but the type, whatever the layout of the repository. Pages have no route: a request listener answers the address of a page (see [Front output](front-output.md#how-a-page-is-served)). The first path segments `admin` and `api` are never page addresses.

## A minimal kernel

Put together, with a sign-in controller of your own (the demo's is [`demo/src/Controller/SignInController.php`](https://github.com/openstudio-fr/cms-bundle/blob/main/demo/src/Controller/SignInController.php)). The kernel of the demonstration host is the model; this one gives the bundle its configuration from PHP:

```php
<?php

declare(strict_types=1);

namespace App;

use App\Controller\SignInController;
use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Doctrine\Bundle\MigrationsBundle\DoctrineMigrationsBundle;
use Liip\ImagineBundle\LiipImagineBundle;
use OpenStudio\CmsBundle\OpenStudioCmsBundle;
use OpenStudio\CmsBundle\Symfony\Routing\BundleRoutes;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

final class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    private const string SIGN_IN_ROUTE = 'app_login';

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new TwigBundle();
        yield new DoctrineBundle();
        yield new DoctrineMigrationsBundle();
        yield new SecurityBundle();
        yield new LiipImagineBundle();
        yield new OpenStudioCmsBundle();
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('openstudio_cms', [
            'sign_in_route' => self::SIGN_IN_ROUTE,
            'media_directory' => '%kernel.project_dir%/var/cms-media',
            'site' => [
                'name' => 'My site',
                'sender_address' => 'cms@example.com',
                'url' => 'https://www.example.com',
                'languages' => [['locale' => 'en_US', 'code' => 'en', 'title' => 'English']],
            ],
        ]);

        $container->extension('framework', [
            'secret' => '%env(APP_SECRET)%',
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'disallow_search_engine_index' => false,
            'form' => true,
            'session' => true,
            'csrf_protection' => true,
            'mailer' => ['dsn' => '%env(MAILER_DSN)%'],
        ]);
        $container->extension('liip_imagine', ['driver' => 'gd']);
        $container->extension('doctrine', [
            'dbal' => ['url' => '%env(DATABASE_URL)%'],
            'orm' => [],
        ]);
        $container->extension('doctrine_migrations', [
            'migrations_paths' => ['DoctrineMigrations' => '%kernel.project_dir%/migrations'],
        ]);
        $container->extension('security', [
            'providers' => ['users' => ['memory' => ['users' => [
                'admin' => ['password' => '%env(CMS_ADMIN_PASSWORD_HASH)%', 'roles' => ['ROLE_CMS_ADMIN']],
            ]]]],
            'password_hashers' => [\Symfony\Component\Security\Core\User\InMemoryUser::class => 'auto'],
            'firewalls' => [
                'main' => [
                    'lazy' => true,
                    'provider' => 'users',
                    'form_login' => ['login_path' => self::SIGN_IN_ROUTE, 'check_path' => self::SIGN_IN_ROUTE],
                    'logout' => ['path' => 'app_logout'],
                ],
            ],
        ]);

        $container->services()
            ->set(SignInController::class)->autowire()->tag('controller.service_arguments');
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->add(self::SIGN_IN_ROUTE, '/login')->controller(SignInController::class);
        $routes->add('app_logout', '/logout')->methods(['GET']);
        $routes->import('.', BundleRoutes::TYPE);
    }
}
```

The front controller is an ordinary Symfony one ([`demo/public/index.php`](https://github.com/openstudio-fr/cms-bundle/blob/main/demo/public/index.php)). After the migration, check the container with `php bin/console lint:container`.

## What you have then

- Pages, once they exist, served on their addresses with the default theme. No screen creates a page on a Symfony host yet (lot 6C): see [Status](status.md#back-office-screens).
- The read API under `/api/cms/`.
- The screens served so far under `/admin/cms`: tags, forms and answers, skills, documentation.
- The site settings that have no screen yet (home page, 404 page, maintenance, HTTP cache lifetime) sit in `cms_setting`: see [Configuration reference](configuration.md#settings-stored-in-the-database).

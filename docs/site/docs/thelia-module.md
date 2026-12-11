# Thelia module

On a Thelia 3 shop, OpenStudioCMS is the module TheliaCMS. The Thelia adapter is the folder `thelia-module/` of this repository (namespace `TheliaCMS\`, module class [`TheliaCMS.php`](https://github.com/openstudio-fr/cms-bundle/blob/main/thelia-module/TheliaCMS.php)); it loads the same core as a Symfony host and answers the ports with Thelia and Propel. Its Composer package, `thelia/cms-module`, requires the bundle (`openstudio/cms-bundle`, the root of the repository), which holds the core.

## What an existing TheliaCMS site gets

Nothing changes for it before the cutover:

- Sites keep installing TheliaCMS from its own repository, [`thelia-modules/TheliaCMS`](https://github.com/thelia-modules/TheliaCMS), which takes fixes only while the bundle is built. Those fixes are merged into this repository.
- This repository publishes no release of the module before step 8.
- At the cutover (step 9), `openstudio/cms-bundle` 1.0.0 is published, then a major release of TheliaCMS requires it and holds the Thelia adapter. The module keeps its name, its module code, its tables and `theliacms.yaml`.

A Thelia shop needs `thelia/core` ^3.4.2 and PHP 8.3 or later ([`thelia-module/composer.json`](https://github.com/openstudio-fr/cms-bundle/blob/main/thelia-module/composer.json)).

## Documentation of the module

The documentation written for Thelia users stays in the repository:

- [`thelia-module/README.md`](https://github.com/openstudio-fr/cms-bundle/blob/main/thelia-module/README.md): installation, pages, addresses, media, menus, forms, permissions, theme integration on Flexy.
- [`docs/creating-a-component.md`](https://github.com/openstudio-fr/cms-bundle/blob/main/docs/creating-a-component.md) and [`docs/sections.md`](https://github.com/openstudio-fr/cms-bundle/blob/main/docs/sections.md): components and sections.
- [`docs/icons.md`](https://github.com/openstudio-fr/cms-bundle/blob/main/docs/icons.md), [`docs/webhooks.md`](https://github.com/openstudio-fr/cms-bundle/blob/main/docs/webhooks.md), [`docs/shared-cache.md`](https://github.com/openstudio-fr/cms-bundle/blob/main/docs/shared-cache.md), [`docs/generator.md`](https://github.com/openstudio-fr/cms-bundle/blob/main/docs/generator.md), [`docs/using-the-ai.md`](https://github.com/openstudio-fr/cms-bundle/blob/main/docs/using-the-ai.md).

Those pages describe the Thelia module and may name classes by their former `TheliaCMS\` namespace where they now live in `OpenStudio\CmsBundle\`.

!!! note "To be written"
    What differs for a Thelia shop between the module as released today and `main`: the classes moved to `OpenStudio\CmsBundle\`, the two packages a host installs (the module requires the bundle as `^1.0`; until the module is published from the repository of TheliaCMS (step 9), a Thelia install mounts this repository as two Composer `path` repositories, `packages/cms-bundle/thelia-module` and `packages/cms-bundle` with `"options": {"versions": {"openstudio/cms-bundle": "1.1.x-dev"}}`, and requires both `*@dev`), and the upgrade notes of the cutover release. Written with step 8.

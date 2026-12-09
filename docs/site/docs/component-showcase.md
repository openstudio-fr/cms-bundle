# Component showcase

The bundle lists the sections of its catalogue in the component showcase, [`openstudio/ux-showcase-bundle`](https://packagist.org/packages/openstudio/ux-showcase-bundle), as a library named `cms`. The showcase is a suggestion: without it the bundle works as before, and nothing of what follows is registered.

## Install

Versions `0.4` and `0.5` of the showcase are supported: the bundle declares `conflict: <0.4 || >=0.6` and only `suggest`s it, so Composer picks the version your application allows.

```shell
composer require openstudio/ux-showcase-bundle symfony/ux-twig-component
```

Then register the two bundles, import the routes of the showcase and open its screen to your administrators. In `config/bundles.php`:

```php
Symfony\UX\TwigComponent\TwigComponentBundle::class => ['all' => true],
OpenStudio\UxShowcaseBundle\OpenStudioUxShowcaseBundle::class => ['all' => true],
```

In `config/routes/ux_showcase.php`:

```php
return static function (RoutingConfigurator $routes): void {
    $routes->import('@OpenStudioUxShowcaseBundle/config/routes.php')->prefix('/_showcase');
};
```

In `config/packages/ux_showcase.yaml`, the showcase answers in debug only unless a rule opens it; give it to the role of your administrators (the demonstration uses the role of its administrator):

```yaml
ux_showcase:
    access:
        role: ROLE_CMS_ADMIN
```

Nothing else is configured: the library, its examples and the toolkit link are registered by the bundle as soon as the showcase is installed (`ShowcaseServices`, from `CoreServices` and from `SymfonyServices`). A kernel that has the package in `vendor/` and has not registered its bundle (an environment that leaves it out) boots all the same: the screens of the CMS draw no link to it.

## What the showcase shows

| Showcase | What it shows of the CMS |
|---|---|
| The library `cms` ([`CmsComponentLibrary`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Showcase/CmsComponentLibrary.php)) | Every component of the catalogue under the name the catalogue gives it (`cms:richtext`, `Site:PriceTable`, `Layouts:Subheader:Base`, `Partial:cms-form`), with the label of the CMS screens. A component put away in CMS > Components, and a prototype, are hidden |
| The groups | The origin of the component: sections of the module, components of the theme, components of the site, partials |
| The example ([`CmsExampleProvider`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Showcase/CmsExampleProvider.php)) | One per component: a frame on the signed preview of the bundle (`cms.component.preview`), which draws the section alone in the theme of the site, with its sample props |

The screens of the CMS link to the showcase on a Symfony host: the list of the components to its home, the page of a component to its own page. A link is drawn only where the showcase answers the request in hand (its routes are imported and its access rule lets it through).

## The frame and its Twig function

The code the showcase prints under an example is its source:

```twig
<iframe src="{{ cms_component_preview('cms:richtext') }}" title="cms:richtext" loading="lazy" style="display: block; width: 100%; height: 480px; border: 0" onload="try{this.style.height=this.contentDocument.documentElement.scrollHeight+'px'}catch(e){}"></iframe>
```

The frame is 480 pixels high until the preview has loaded, then takes the height of the section, so a tall one (a highlights band, a long form) is not cut. The preview is served by the host of the showcase, which makes its document readable; if it is not (another origin, a content security policy that forbids the inline handler), the frame stays at 480 pixels and scrolls.

`cms_component_preview(name)` gives the address of the signed preview of a component, in the default language of the site; it is signed when the page is drawn and valid one hour (see [Back-office screens](back-office.md)).

The examples are *free* examples: the showcase draws an example of a component with `{{ component(name, props) }}`, which knows only Twig components, and its bare page carries none of the styles of the theme.

## What is missing

- **"Try other values"**: the form the showcase draws beside an example is not offered for the library `cms`. A free example has none; the sections are tried on the page of a component in the CMS screens, with the controls of their props.
- **The table of props**: the showcase reads the props of a component through the readers of Twig components, and asks none for a name that is not one. The props of a section are on its page in the CMS screens.
- **The two toolkit pages of the Thelia module** (all sections, CMS icons) stay with the toolkit of the Flexy theme while it has one. Once the theme has none, and with the showcase `0.5`, the Thelia module gives them to the library `flexy` itself (see [Extending](extending.md#on-thelia-the-flexy-theme-and-its-toolkit)).

## Versions

The bundle uses only the interfaces of the showcase that are the same in `0.4` and `0.5`: `ComponentLibraryInterface`, `ExampleProviderInterface`, `ComponentReference`, `Example`. Thelia is tested on `0.4`, the demonstration on `0.5`. The bundle does not use a documentation page shared between libraries (`Example::$library`, `0.5`); the Thelia module does, only where it is there (see above).

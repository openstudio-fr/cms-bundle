<?php

declare(strict_types=1);

/*
 * This file is part of the Thelia package.
 * http://www.thelia.net
 *
 * (c) OpenStudio <info@thelia.net>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace OpenStudio\CmsBundle\Symfony;

use OpenStudio\CmsBundle\Component\Admin\CmsComponentAdminController;
use OpenStudio\CmsBundle\Component\Admin\CmsComponentScreenController;
use OpenStudio\CmsBundle\Component\Admin\CmsSiteComponentController;
use OpenStudio\CmsBundle\Component\Admin\ComponentToPageController;
use OpenStudio\CmsBundle\Documentation\CmsDocumentationController;
use OpenStudio\CmsBundle\Form\Admin\CmsFormAdminController;
use OpenStudio\CmsBundle\Form\Admin\CmsSubmissionAdminController;
use OpenStudio\CmsBundle\Form\Front\CmsFormSubmitController;
use OpenStudio\CmsBundle\Front\ContentSecurityPolicyReportController;
use OpenStudio\CmsBundle\Front\EmbedScriptController;
use OpenStudio\CmsBundle\Front\PageDocumentController;
use OpenStudio\CmsBundle\Front\SiteIconController;
use OpenStudio\CmsBundle\Front\SiteStylesController;
use OpenStudio\CmsBundle\Generation\Admin\PageContentController;
use OpenStudio\CmsBundle\Media\Admin\CmsMediaAdminController;
use OpenStudio\CmsBundle\Media\Admin\IconSourceController;
use OpenStudio\CmsBundle\Media\Admin\SvgPreparationController;
use OpenStudio\CmsBundle\Menu\Admin\CmsMenuAdminController;
use OpenStudio\CmsBundle\Page\Admin\CmsPageAdminController;
use OpenStudio\CmsBundle\Page\Admin\CmsPageBulkController;
use OpenStudio\CmsBundle\Page\Admin\CmsPageDocumentController;
use OpenStudio\CmsBundle\Page\Admin\CmsTagAdminController;
use OpenStudio\CmsBundle\Page\Admin\LinkedPagesController;
use OpenStudio\CmsBundle\Partial\Admin\CmsPartialController;
use OpenStudio\CmsBundle\Partial\Admin\PageSourceController;
use OpenStudio\CmsBundle\Preview\CmsPagePreviewController;
use OpenStudio\CmsBundle\Preview\ComponentPreviewController;
use OpenStudio\CmsBundle\Script\Admin\CmsScriptAdminController;
use OpenStudio\CmsBundle\Search\Front\CmsSearchController;
use OpenStudio\CmsBundle\Settings\Admin\CmsSettingsController;
use OpenStudio\CmsBundle\Settings\Admin\PageTypeAdminController;
use OpenStudio\CmsBundle\Skill\Admin\CmsSkillAdminController;
use OpenStudio\CmsBundle\Symfony\Http\AdminAssetController;
use OpenStudio\CmsBundle\Symfony\Http\SymfonyAdminAssets;
use OpenStudio\CmsBundle\Symfony\Media\MediaController;
use OpenStudio\CmsBundle\Symfony\ReadApi\FormApiController;
use OpenStudio\CmsBundle\Symfony\ReadApi\MenuApiController;
use OpenStudio\CmsBundle\Symfony\ReadApi\PageApiController;
use OpenStudio\CmsBundle\Symfony\Routing\GenerationRoutes;
use OpenStudio\CmsBundle\Symfony\Sitemap\SitemapController;
use OpenStudio\CmsBundle\Zone\Admin\HeaderZoneController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/**
 * The routes of the Symfony adapter, which the application adds to its own:
 * the addresses of `MediaAddresses`, served by `MediaController`; the stylesheets, fonts, documents,
 * icon, policy report and embed script of the core, whose attribute routes are imported (one source with Thelia,
 * same names and paths); `/sitemap.xml`, the form post of the core (`cms.form.submit`), the read API (a page by its path, a menu, a form posted as JSON),
 * the screens, and those that call the generator where the host has the AI (`GenerationRoutes`).
 */
final class SymfonyRoutes
{
    public static function configure(RoutingConfigurator $routes): void
    {
        $routes->add('openstudio_cms_media_image', '/image-library/{id}/{region}/{size}/{rotation}/{quality}.{format}')
            ->controller([MediaController::class, 'image'])
            ->methods(['GET', 'HEAD'])
            ->requirements(['id' => '\d{1,18}', 'region' => '[^/]+', 'size' => '[^/]+', 'rotation' => '[^/]+', 'quality' => '[^/.]+', 'format' => '[A-Za-z0-9]+']);

        $routes->add('openstudio_cms_media_video', '/video-library/{id}.mp4')
            ->controller([MediaController::class, 'video'])
            ->methods(['GET', 'HEAD'])
            ->requirements(['id' => '\d{1,18}']);

        foreach ([SiteStylesController::class, PageDocumentController::class, SiteIconController::class, ContentSecurityPolicyReportController::class, EmbedScriptController::class, CmsFormSubmitController::class, CmsPagePreviewController::class, ComponentPreviewController::class] as $controller) {
            $routes->import($controller, 'attribute');
        }

        // The screens that reached this host, under `/admin/cms` (the guard of the core asks the rights there): the tags, the
        // forms and their answers, the skills, the documentation, the settings, the sources of the pickers (pages, menus, forms, icons) and the render of a block, the media library with the preparation of its SVG files, the menus, the content editor of a page (by hand), the components (their list, their page, the components made on the site and a component added to a page), and the scripts, which the guard keeps closed (404) for everybody.
        foreach ([CmsTagAdminController::class, CmsPageAdminController::class, CmsPageBulkController::class, CmsPageDocumentController::class, LinkedPagesController::class, CmsFormAdminController::class, CmsSubmissionAdminController::class, CmsSkillAdminController::class, CmsDocumentationController::class, CmsScriptAdminController::class, CmsSettingsController::class, PageTypeAdminController::class, PageSourceController::class, CmsPartialController::class, IconSourceController::class, CmsMediaAdminController::class, SvgPreparationController::class, CmsMenuAdminController::class, PageContentController::class, CmsComponentAdminController::class, CmsSiteComponentController::class, ComponentToPageController::class, CmsComponentScreenController::class, HeaderZoneController::class] as $controller) {
            $routes->import($controller, 'attribute');
        }

        // The screens that call the generator (a page written from a brief, changed, a section, a translation, a component asked
        // on a page or for the site, a text from a brief), where the host has the AI; none otherwise (`GenerationRoutes`).
        $routes->import('.', GenerationRoutes::TYPE);

        // The scripts and stylesheets of the screens, outside `/admin/cms`: the guard asks a right per section, a file is no screen.
        $routes->add(SymfonyAdminAssets::ROUTE, '/cms/admin-assets/{path}')
            ->controller(AdminAssetController::class)
            ->methods(['GET', 'HEAD'])
            ->requirements(['path' => '.+']);

        // The search page. Thelia keeps `/search` for the product search of a shop and hands it to the pages on a showcase site
        // (a condition on the route, which a Symfony host would need `symfony/expression-language` to compile): a Symfony host
        // has no shop, so the condition is cleared. A route of the application on the same path wins by its priority (0, above -100).
        $routes->import(CmsSearchController::class, 'attribute')->condition('');

        $routes->add('openstudio_cms_sitemap', '/sitemap.xml')
            ->controller(SitemapController::class)
            ->methods(['GET', 'HEAD']);

        // The read API, under the first segment `api` that no page can take (`ReservedPaths`). No route on Thelia.
        $routes->add('cms.api.page', '/api/cms/page')
            ->controller(PageApiController::class)
            ->methods(['GET', 'HEAD']);

        $routes->add('cms.api.menu', '/api/cms/menus/{code}')
            ->controller(MenuApiController::class)
            ->methods(['GET', 'HEAD'])
            ->requirements(['code' => '[^/]+']);

        // The form posted as JSON: the same rule as the HTML post `cms.form.submit`, imported above.
        $routes->add('cms.api.form', '/api/cms/forms/{code}')
            ->controller(FormApiController::class)
            ->methods(['POST'])
            ->requirements(['code' => '[a-z0-9-]+']);
    }
}

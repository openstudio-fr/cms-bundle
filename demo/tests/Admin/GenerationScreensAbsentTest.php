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

namespace App\Tests\Admin;

use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Content\Section;
use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Page\Admin\PageDraft;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageContentRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageRows;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\RouterInterface;

/**
 * A Symfony application that gives no AI (no `openstudio_cms.ai`): none of the nine routes of the generator is
 * served, and no screen draws a form, a link or a script of the generator. The application has nothing to do for it.
 */
final class GenerationScreensAbsentTest extends WebTestCase
{
    use ScreenHost;

    private const array ROUTES = [
        'admin.cms.pages.content.generate' => ['id' => 1],
        'admin.cms.pages.content.revise' => ['id' => 1],
        'admin.cms.pages.content.section' => ['id' => 1],
        'admin.cms.pages.content.translate' => ['id' => 1],
        'admin.cms.pages.content.component.generate' => ['id' => 1],
        'admin.cms.pages.content.component.keep' => ['id' => 1],
        'admin.cms.components.site.generate' => [],
        'admin.cms.text.generate' => [],
        'admin.cms.text.outcome' => [],
    ];

    private const array PATHS = ['/content/generate', '/content/revise', '/content/section', '/content/translate', '/content/component/', '/components/site/generate', '/admin/cms/text/'];

    protected function setUp(): void
    {
        $this->startScreenHost();
        $this->clean();
    }

    protected function tearDown(): void
    {
        $this->clean();

        parent::tearDown();
    }

    public function testNoneOfTheNineRoutesIsServed(): void
    {
        $router = self::getContainer()->get('router');
        self::assertInstanceOf(RouterInterface::class, $router);

        foreach (self::ROUTES as $name => $parameters) {
            try {
                $router->generate($name, $parameters);
                self::fail($name.' is served.');
            } catch (RouteNotFoundException) {
                $this->addToAssertionCount(1);
            }
        }

        $id = $this->givenAWrittenPage();
        $token = (string) $this->openScreen(\sprintf('/admin/cms/pages/%d/content?edit_locale=fr_FR', $id))->filterXPath('//meta[@name="bo-token"]')->attr('content');

        foreach (['generate', 'revise', 'section', 'translate', 'component/generate', 'component/keep'] as $action) {
            self::assertSame(404, $this->sendRequest('POST', \sprintf('/admin/cms/pages/%d/content/%s', $id, $action), ['_token' => $token]), $action);
        }

        foreach (['/admin/cms/components/site/generate', '/admin/cms/text/generate', '/admin/cms/text/outcome'] as $path) {
            self::assertSame(404, $this->sendRequest('POST', $path, ['_token' => $token], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_SEC_FETCH_SITE' => 'same-origin', 'HTTP_X_CSRF_TOKEN' => $token]), $path);
        }
    }

    public function testNoScreenDrawsAFormALinkOrAScriptOfTheGenerator(): void
    {
        $id = $this->givenAWrittenPage();
        $towards = implode(' or ', array_map(static fn (string $path): string => \sprintf('contains(@action, "%1$s") or contains(@href, "%1$s") or contains(@formaction, "%1$s")', $path), self::PATHS));

        foreach ([\sprintf('/admin/cms/pages/%d/content?edit_locale=fr_FR', $id), \sprintf('/admin/cms/pages/%d?edit_locale=fr_FR', $id), '/admin/cms/pages?edit_locale=fr_FR', '/admin/cms/components', '/admin/cms/components/site/new', '/admin/cms/settings'] as $url) {
            $screen = $this->openScreen($url);

            self::assertSame(0, $screen->filterXPath(\sprintf('//*[%s]', $towards))->count(), $url.' sends to the generator.');
            self::assertSame(0, $screen->filterXPath('//script[@data-cms-text-brief-config] | //script[contains(@src, "rich-text-brief.js")]')->count(), $url.' offers to write a text from a brief.');
            self::assertSame(0, $screen->filterXPath('//*[@data-testid="cms-settings-generator"] | //*[@data-testid="cms-content-brief"] | //*[@data-testid="cms-content-prototype-request"] | //*[@data-testid="cms-site-component-request"]')->count(), $url.' draws the generator.');
            self::assertStringNotContainsString('of Thelia', $this->lastBody(), $url);
        }
    }

    private function givenAWrittenPage(): int
    {
        $writer = $this->service('test.'.CmsPageWriter::class);
        self::assertInstanceOf(CmsPageWriter::class, $writer);
        $id = $writer->saveDraft(null, 'fr_FR', new PageDraft(title: 'Écrite à la main'));
        $writer->saveContent($id, 'fr_FR', new Document([new Section('intro', 'cms:richtext', ['html' => '<h2>Intro</h2><p>Un texte.</p>'])]));

        return $id;
    }

    private function clean(): void
    {
        foreach (['cms_content_step', 'cms_page_revision', DbalPageContentRows::TABLE, DbalPageRows::TEXTS, DbalPageRows::TABLE, 'cms_address'] as $table) {
            $this->connection()->executeStatement('DELETE FROM '.$table);
        }
    }
}

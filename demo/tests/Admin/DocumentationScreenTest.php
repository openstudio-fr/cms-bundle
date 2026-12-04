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

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The documentation on a Symfony application: the text in the language of the screen, the summary, and its images
 * served by the assets port (`cms_asset()`), whatever folder they are under.
 */
final class DocumentationScreenTest extends WebTestCase
{
    use ScreenHost;

    protected function setUp(): void
    {
        $this->startScreenHost();
    }

    public function testTheSummaryListsEverySectionOfTheText(): void
    {
        $screen = $this->openScreen('/admin/cms/documentation');

        $sections = $screen->filterXPath('//*[@data-testid="cms-documentation-text"]//section[@id]');
        $links = $screen->filterXPath('//*[@data-testid="cms-documentation-summary"]//a');

        self::assertGreaterThanOrEqual(5, $sections->count());
        self::assertSame($sections->count(), $links->count(), 'One entry of the summary per section.');

        foreach (['pages', 'page-templates', 'components', 'skills', 'settings'] as $topic) {
            self::assertSame(1, $screen->filterXPath(\sprintf('//section[@id="%s"]', $topic))->count(), $topic.' is documented.');
        }
    }

    public function testEveryImageOfTheDocumentationIsServedByTheAssetsRoute(): void
    {
        $screen = $this->openScreen('/admin/cms/documentation');
        $images = $screen->filterXPath('//*[@data-testid="cms-documentation-text"]//img');
        self::assertGreaterThanOrEqual(4, $images->count());

        foreach ($images as $image) {
            $source = $image->getAttribute('src');
            self::assertMatchesRegularExpression('#^/cms/admin-assets/documentation/[a-z-]+\.[a-z]{2}_[A-Z]{2}\.png(\?v=[0-9a-f]{12})?$#', $source);

            $this->client->request('GET', $source);

            self::assertSame(200, $this->client->getResponse()->getStatusCode(), $source);
            self::assertSame('image/png', $this->client->getResponse()->headers->get('Content-Type'), $source);
        }
    }

    public function testTheNavigationOffersItAndMarksItActive(): void
    {
        $entry = $this->openScreen('/admin/cms/documentation')->filterXPath('//*[@data-testid="bo-nav-cms-documentation"]');

        self::assertSame(1, $entry->count());
        self::assertStringContainsString('active', (string) $entry->attr('class'));
    }

    public function testThePageNamesTheAiOfTheApplicationAndNeverTheAiOfThelia(): void
    {
        $this->openScreen('/admin/cms/documentation');
        $body = $this->lastBody();

        self::assertStringNotContainsString('of Thelia', $body);
        self::assertStringNotContainsString('Thelia AI layer', $body);
        self::assertStringContainsString('openstudio_cms.ai', $body);
        self::assertStringContainsString('The AI platform of the application', $body, 'The step of the request that the platform serves.');
        self::assertStringContainsString('the history notes the duration and the turns.', $body, 'No cost: a Symfony application does not know it.');
    }
}

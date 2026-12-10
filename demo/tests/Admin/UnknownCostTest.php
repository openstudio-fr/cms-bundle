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

use OpenStudio\CmsBundle\Content\SectionCatalog;
use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Page\Admin\PageDraft;
use OpenStudio\CmsBundle\Symfony\Content\DbalComponentRows;
use OpenStudio\CmsBundle\Symfony\Generation\DbalGenerationLedger;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageContentRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageRows;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * A Symfony application does not know what a call to the model costs (its usage log keeps tokens, no price): no screen of
 * the generator shows a cost of "0.000 USD", where a Thelia shop shows the cost its AI layer logged.
 */
final class UnknownCostTest extends WebTestCase
{
    use ScreenHost;

    protected function setUp(): void
    {
        self::ensureKernelShutdown();
        $_SERVER['DEMO_AI'] = $_ENV['DEMO_AI'] = 'demo';
        putenv('DEMO_AI=demo');
        $this->startScreenHost();
        $this->client->disableReboot();
        $this->clean();
        $catalog = $this->service('test.'.SectionCatalog::class);
        self::assertInstanceOf(SectionCatalog::class, $catalog);
        $catalog->reset();
    }

    protected function tearDown(): void
    {
        $this->clean();
        unset($_SERVER['DEMO_AI'], $_ENV['DEMO_AI']);
        putenv('DEMO_AI');

        parent::tearDown();
    }

    public function testTheEndOfAGenerationAndTheThreadOfTheEditorSayNoCost(): void
    {
        $writer = $this->service('test.'.CmsPageWriter::class);
        self::assertInstanceOf(CmsPageWriter::class, $writer);
        $id = $writer->saveDraft(null, 'fr_FR', new PageDraft(title: 'Sans coût'));

        $form = $this->openScreen(\sprintf('/admin/cms/pages/%d/content?edit_locale=fr_FR', $id))->filterXPath('//*[@data-testid="cms-content-brief"]//form[@data-cms-generate]')->form();
        $form['cms_brief[text]'] = 'Une page sur les abeilles.';
        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));

        $screen = $this->openScreen($this->lastLocation());
        $message = $screen->filterXPath('//*[contains(text(), "The draft is written")]');
        self::assertGreaterThan(0, $message->count(), 'The outcome is said.');
        self::assertMatchesRegularExpression('/\(\d+ turn\(s\), [\d.]+ s\)/', $message->text(), 'The turns and the duration, no cost.');
        // Words, not substrings: the page holds random CSRF tokens, in which `USD` can come up by chance.
        self::assertDoesNotMatchRegularExpression('/\bUSD\b/', $this->lastBody(), 'No cost anywhere on the screen.');
        self::assertDoesNotMatchRegularExpression('/\b0\.000/', $this->lastBody());

        $figures = $screen->filterXPath('//*[@data-testid="cms-content-thread"]//*[starts-with(@data-testid, "cms-thread-cost-")]');
        self::assertSame(1, $figures->count(), 'The call is in the thread.');
        self::assertMatchesRegularExpression('/^\d+ turn\(s\), [\d.]+ s$/', trim($figures->text()), 'Its figures say no cost.');
    }

    public function testTheCandidateOfAComponentOfTheSiteSaysNoCost(): void
    {
        $form = $this->openScreen('/admin/cms/components/site/new')->filterXPath('//form[contains(@action, "/admin/cms/components/site/generate")]')->form();
        $form['request'] = 'Un encart.';
        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));

        $screen = $this->openScreen($this->lastLocation());
        $outcome = $screen->filterXPath('//*[@data-testid="cms-site-component-outcome"]')->first();

        self::assertMatchesRegularExpression('/\d+ turn\(s\), [\d.]+ s$/', trim((string) preg_replace('/\s+/', ' ', $outcome->filterXPath('.//div[contains(@class, "text-muted")]')->text())));
        self::assertDoesNotMatchRegularExpression('/\bUSD\b/', $outcome->text());
    }

    public function testTheTextWrittenFromABriefAnswersWithoutACost(): void
    {
        $writer = $this->service('test.'.CmsPageWriter::class);
        self::assertInstanceOf(CmsPageWriter::class, $writer);
        $id = $writer->saveDraft(null, 'fr_FR', new PageDraft(title: 'Atelier'));
        $meta = $this->openScreen(\sprintf('/admin/cms/pages/%d/content?edit_locale=fr_FR', $id))->filterXPath('//meta[@name="bo-token"]');
        $headers = ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_SEC_FETCH_SITE' => 'same-origin', 'HTTP_X_CSRF_TOKEN' => (string) $meta->attr('content')];

        self::assertSame(200, $this->sendRequest('POST', '/admin/cms/text/generate', ['type' => 'page', 'id' => (string) $id, 'locale' => 'fr_FR', 'field' => 'summary', 'title' => 'Atelier', 'brief' => 'Deux phrases.', 'request' => 'f0e1d2c3-b4a5-4968-8776-655443322110'], $headers));
        $answer = json_decode($this->lastBody(), true, 512, \JSON_THROW_ON_ERROR);

        self::assertArrayHasKey('cost', $answer);
        self::assertNull($answer['cost'], 'An unknown cost is null, not "0.000".');
    }

    private function clean(): void
    {
        foreach (['cms_content_step', 'cms_page_revision', DbalPageContentRows::TABLE, DbalPageRows::TEXTS, DbalPageRows::TABLE, 'cms_address', DbalComponentRows::TABLE, DbalGenerationLedger::TABLE, 'cms_ai_usage_log'] as $table) {
            $this->connection()->executeStatement('DELETE FROM '.$table);
        }
    }
}

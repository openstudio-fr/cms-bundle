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

use App\Ai\SimulatedPlatform;
use OpenStudio\CmsBundle\Content\SectionCatalog;
use OpenStudio\CmsBundle\Content\Site\SiteComponentRepository;
use OpenStudio\CmsBundle\Page\Admin\CmsPageAdminRepository;
use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Symfony\Content\DbalComponentRows;
use OpenStudio\CmsBundle\Symfony\Generation\DbalGenerationLedger;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageContentRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageRows;
use OpenStudio\CmsBundle\Symfony\Security\CmsAttributes;
use OpenStudio\CmsBundle\Tests\Contract\Generation\GenerationScreensContract;
use Symfony\AI\Platform\Message\MessageBag;
use Symfony\AI\Platform\Result\TextResult;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * The screens of the generator on a Symfony application that runs the AI (`DEMO_AI=mock`, the simulated platform), in
 * the minimal layout of the bundle: the contract, and what is this host's own: the card of the settings sends to
 * `openstudio_cms.ai`, never to the AI settings of Thelia.
 */
final class GenerationScreensTest extends WebTestCase
{
    use GenerationScreensContract;
    use ScreenHost;

    private string $backOfficeLocale = '';

    protected function setUp(): void
    {
        self::ensureKernelShutdown();
        $_SERVER['DEMO_AI'] = $_ENV['DEMO_AI'] = 'mock';
        putenv('DEMO_AI=mock');
        $this->startScreenHost();
        // The answers given to the platform live in the container of this kernel: no other one between two requests.
        $this->client->disableReboot();
        $this->platform()->reset();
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

    public function testTheCardOfTheSettingsSendsToTheConfigurationOfTheApplication(): void
    {
        $screen = $this->openScreen('/admin/cms/settings');
        $help = $screen->filterXPath('//*[@data-testid="cms-settings-generator"]');

        self::assertSame(1, $help->count());
        self::assertStringContainsString('openstudio_cms.ai', $help->text());
        self::assertStringNotContainsString('of Thelia', $this->lastBody());
    }

    protected function signInWithoutTheGenerator(): void
    {
        $this->client->loginUser(new InMemoryUser('editor-pages', 'editor', ['ROLE_CMS_PAGE_VIEW', 'ROLE_CMS_PAGE_UPDATE']), 'main');
    }

    protected function signInWithEveryRightBut(string $right): void
    {
        // A user of the provider of the kernel: the firewall reads its roles again at every request.
        $name = 'editor-but-'.substr($right, \strlen('admin.cms.'));
        $roles = array_map(CmsAttributes::role(...), array_keys(array_filter(CmsAttributes::rights(), static fn (string $of): bool => $of !== $right)));

        $this->client->loginUser(new InMemoryUser($name, 'editor', $roles), 'main');
    }

    protected function modelAnswers(string ...$texts): void
    {
        $this->platform()->script(...array_map(static fn (string $text): TextResult => new TextResult($text), $texts));
    }

    protected function callsToTheModel(): int
    {
        return \count($this->platform()->calls());
    }

    protected function latestPromptToTheModel(): string
    {
        $calls = $this->platform()->calls();
        $input = $calls[array_key_last($calls)]['input'];
        self::assertInstanceOf(MessageBag::class, $input);

        return (string) $input->getUserMessage()?->asText();
    }

    protected function readTheBackOfficeIn(string $locale): void
    {
        // What an application does for the language of its back office: the locale of the request, before the translator reads it.
        $this->backOfficeLocale = $locale;
        $dispatcher = $this->service('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $dispatcher->addListener(KernelEvents::REQUEST, function (RequestEvent $event): void {
            $event->getRequest()->setLocale($this->backOfficeLocale);
        }, 50);
    }

    protected function pageWriter(): CmsPageWriter
    {
        $writer = $this->service('test.'.CmsPageWriter::class);
        self::assertInstanceOf(CmsPageWriter::class, $writer);

        return $writer;
    }

    protected function adminPages(): CmsPageAdminRepository
    {
        $pages = $this->service('test.'.CmsPageAdminRepository::class);
        self::assertInstanceOf(CmsPageAdminRepository::class, $pages);

        return $pages;
    }

    protected function siteComponents(): SiteComponentRepository
    {
        $components = $this->service('test.'.SiteComponentRepository::class);
        self::assertInstanceOf(SiteComponentRepository::class, $components);

        return $components;
    }

    protected function locale(): string
    {
        return 'fr_FR';
    }

    private function platform(): SimulatedPlatform
    {
        $platform = $this->service(SimulatedPlatform::class);
        self::assertInstanceOf(SimulatedPlatform::class, $platform);

        return $platform;
    }

    private function clean(): void
    {
        foreach (['cms_content_step', 'cms_page_revision', DbalPageContentRows::TABLE, DbalPageRows::TEXTS, DbalPageRows::TABLE, 'cms_address', DbalComponentRows::TABLE, DbalGenerationLedger::TABLE, 'cms_ai_usage_log'] as $table) {
            $this->connection()->executeStatement('DELETE FROM '.$table);
        }
    }
}

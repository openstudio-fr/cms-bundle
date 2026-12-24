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

namespace App\Tests\Generation;

use App\Tests\Ai\RunsOnTheSimulatedPlatform;
use OpenStudio\CmsBundle\Catalogue\ItemFields;
use OpenStudio\CmsBundle\Catalogue\ItemTemplates;
use OpenStudio\CmsBundle\Generation\Brief;
use OpenStudio\CmsBundle\Generation\GenerationRequest;
use OpenStudio\CmsBundle\Generation\GenerationResult;
use OpenStudio\CmsBundle\Generation\GenerationTargets;
use OpenStudio\CmsBundle\Generation\PageGeneration;
use OpenStudio\CmsBundle\Http\Admin\ActivityLog;
use OpenStudio\CmsBundle\Http\CachePurger;
use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Page\Field\PageFields;
use OpenStudio\CmsBundle\Page\PageTypeRepository;
use OpenStudio\CmsBundle\Page\PageTypeWriter;
use OpenStudio\CmsBundle\Page\Storage\PageContentRows;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Storage\TransactionBoundary;
use OpenStudio\CmsBundle\Storage\Transactions;
use OpenStudio\CmsBundle\Symfony\Catalogue\NoItemContentRows;
use OpenStudio\CmsBundle\Symfony\Catalogue\NoItemTemplateRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageContentRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageTypeRows;
use OpenStudio\CmsBundle\Tests\Contract\Generation\PageGenerationContract;
use Psr\Log\NullLogger;
use Symfony\AI\Platform\Message\UserMessage;
use Symfony\AI\Platform\Result\TextResult;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The generator of pages of a typed page, on a Symfony host: the contract of the core, with the generator of the
 * container on the simulated platform, which answers what the case scripts and keeps what it was sent (no key, no
 * network, no call to a provider).
 */
final class TypedPageGenerationTest extends KernelTestCase
{
    use PageGenerationContract;
    use RunsOnTheSimulatedPlatform;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->clean();
    }

    protected function tearDown(): void
    {
        $this->clean();
        $this->stopTheSimulatedPlatform();

        parent::tearDown();
    }

    protected function pageTypeWriter(): PageTypeWriter
    {
        return $this->testService(PageTypeWriter::class);
    }

    protected function pageWriter(): CmsPageWriter
    {
        return $this->testService(CmsPageWriter::class);
    }

    protected function locale(): string
    {
        return 'fr_FR';
    }

    protected function startTheGenerator(): void
    {
        $this->startTheSimulatedPlatform();
    }

    protected function scriptTheModelToAnswer(string $text): void
    {
        $this->platform()->script(new TextResult($text));
    }

    protected function generateThePage(int $pageId, Brief $brief): GenerationResult
    {
        $types = $this->testService(PageTypeRepository::class);
        $contents = $this->testService(PageContentRows::class);
        $pages = $this->testService(PageRows::class);
        $fields = new PageFields($types);
        $activityLog = self::createStub(ActivityLog::class);
        $itemTemplates = new ItemTemplates(new NoItemTemplateRows(), $types, $contents, $pages, $fields, $activityLog, new CachePurger([], new NullLogger()));
        $itemFields = new ItemFields($itemTemplates, new NoItemTemplateRows(), new NoItemContentRows(), $fields, new Transactions(self::createStub(TransactionBoundary::class)), $activityLog);
        $targets = new GenerationTargets($types, $fields, $pages, $contents, $itemTemplates, $itemFields);

        return $this->testService(PageGeneration::class)->generate(GenerationRequest::fromBrief($targets->forPage($pageId, $this->locale()), $this->locale(), $brief));
    }

    protected function firstMessageSentToTheModel(): string
    {
        $input = $this->platform()->calls()[0]['input'];
        self::assertIsObject($input);

        foreach ($input->getMessages() as $message) {
            if ($message instanceof UserMessage && true !== $message->getMetadata()->get('openstudio_cms.untrusted')) {
                return (string) $message->asText();
            }
        }

        self::fail('The first call carries no message of the generator.');
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function testService(string $class): object
    {
        $service = self::getContainer()->get('test.'.$class);
        self::assertInstanceOf($class, $service);

        return $service;
    }

    private function clean(): void
    {
        foreach (['cms_page_generation', 'cms_setting', DbalPageContentRows::TABLE, DbalPageRows::TEXTS, DbalPageRows::TABLE, DbalPageTypeRows::TEXTS, DbalPageTypeRows::TABLE, 'cms_address'] as $table) {
            $this->connection()->executeStatement('DELETE FROM '.$table);
        }
    }
}

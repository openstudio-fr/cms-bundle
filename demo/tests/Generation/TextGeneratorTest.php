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
use OpenStudio\CmsBundle\Generation\Ai\Gateway\GeneratorUsages;
use OpenStudio\CmsBundle\Generation\Brief;
use OpenStudio\CmsBundle\Generation\GenerationLog;
use OpenStudio\CmsBundle\Generation\GenerationRequest;
use OpenStudio\CmsBundle\Generation\GenerationTarget;
use OpenStudio\CmsBundle\Generation\GenerationUnavailableException;
use OpenStudio\CmsBundle\Generation\Ledger\GenerationLedger;
use OpenStudio\CmsBundle\Generation\Text\TextField;
use OpenStudio\CmsBundle\Generation\Text\TextGenerator;
use OpenStudio\CmsBundle\Generation\Text\TextRequest;
use OpenStudio\CmsBundle\Locale\TranslationDomain;
use Symfony\AI\Platform\Result\TextResult;
use Symfony\AI\Platform\Result\ToolCall;
use Symfony\AI\Platform\Result\ToolCallResult;
use Symfony\AI\Platform\Tool\Tool;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The generator of the texts of the core on a Symfony application: refused as turned off when the application gives
 * no AI, and on the simulated platform a text written, with the tools the core holds, under a row of the ledger and a
 * line of the usage log.
 */
final class TextGeneratorTest extends KernelTestCase
{
    use RunsOnTheSimulatedPlatform;

    protected function tearDown(): void
    {
        $this->stopTheSimulatedPlatform();

        parent::tearDown();
    }

    public function testWithoutTheAiEveryTextIsRefusedAsTurnedOffAndTheRowSaysWhy(): void
    {
        $translator = self::getContainer()->get('translator');
        $sentence = $translator->trans('The generator is turned off, or no AI platform and model is set up for it. Set them under openstudio_cms.ai, in the configuration of the application.', [], TranslationDomain::NAME);

        try {
            $this->generator()->generate($this->request('Présente le bol.'));
            self::fail('The text was written without an AI.');
        } catch (GenerationUnavailableException $exception) {
            self::assertSame($sentence, $exception->getMessage());
            self::assertNotNull($exception->logId);
        }

        $row = $this->ledger()->find($exception->logId);
        self::assertNotNull($row);
        self::assertSame([GenerationRequest::KIND_TEXT, GenerationLog::STATUS_FAILED, $sentence, null], [$row->values->kind, $row->values->status, $row->values->error, $row->values->logId], 'No call, no line of the usage log.');
    }

    public function testOnTheSimulatedPlatformATextIsWrittenWithTheToolsOfTheCore(): void
    {
        $this->startTheSimulatedPlatform();
        $this->platform()->script(
            new ToolCallResult([new ToolCall('call_1', 'search_pages', ['query' => 'bol'])]),
            new TextResult('{"html":"<p>Un <strong>bol</strong> en grès.</p><script>x</script>"}'),
        );

        $result = $this->generator()->generate($this->request('Présente le bol.'));

        self::assertSame('<p>Un <strong>bol</strong> en grès.</p>', $result->html, 'The text is filtered down to formatted text.');
        self::assertSame(2, $result->turns);
        self::assertSame('mock-standard', $result->model);
        $calls = $this->platform()->calls();
        self::assertCount(2, $calls);
        self::assertSame(['read_skill', 'search_pages'], array_map(static fn (Tool $tool): string => $tool->getName(), $calls[0]['options']['tools']), 'The tools of the core: the catalogue is the one of a shop.');

        $row = $this->ledger()->find($result->logId);
        self::assertNotNull($row);
        self::assertSame([GenerationRequest::KIND_TEXT, GenerationLog::STATUS_DONE, $result->html, 2], [$row->values->kind, $row->values->status, $row->values->document, $row->values->turns]);
        $lines = $this->connection()->fetchAllAssociative('SELECT `id`, `usage`, `status` FROM `cms_ai_usage_log` ORDER BY `id`');
        self::assertSame([GeneratorUsages::TEXT, GeneratorUsages::TEXT], array_column($lines, 'usage'), 'One line of the usage log for each turn, under the usage of the texts.');
        self::assertSame((int) $lines[1]['id'], $row->values->logId, 'The row names the line of its last call.');
    }

    private function generator(): TextGenerator
    {
        $generator = self::getContainer()->get('test.'.TextGenerator::class);
        self::assertInstanceOf(TextGenerator::class, $generator);

        return $generator;
    }

    private function ledger(): GenerationLedger
    {
        $ledger = self::getContainer()->get('test.'.GenerationLedger::class);
        self::assertInstanceOf(GenerationLedger::class, $ledger);

        return $ledger;
    }

    private function request(string $brief): TextRequest
    {
        return new TextRequest(GenerationRequest::text(GenerationTarget::field('product', 42, 'Bol en grès', 'fr_FR'), 'fr_FR', new Brief($brief)), TextField::Description);
    }
}

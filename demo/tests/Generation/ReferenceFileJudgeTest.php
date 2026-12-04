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
use OpenStudio\CmsBundle\Generation\Ai\Gateway\GatewayMessage;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\GatewayRefusal;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\GatewayRequest;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\GeneratorUsages;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\RefusalKind;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\StreamEnd;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\UntrustedSource;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\UntrustedText;
use Symfony\AI\Platform\Exception\ServerException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The judge of joined files on a Symfony application: the AI layer of the application runs no guardrail of the
 * product, so the gateway the core is given judges the file before the call that would read it, on the usage
 * `theliacms.guardrail_reference`, and refuses the call before it is paid for when the file instructs or the judge
 * gives no verdict. `reference_file_judge: off` leaves it out.
 */
final class ReferenceFileJudgeTest extends KernelTestCase
{
    use RunsOnTheSimulatedPlatform;

    protected function tearDown(): void
    {
        $this->stopTheSimulatedPlatform();

        parent::tearDown();
    }

    public function testAFileOfMaterialIsJudgedOnTheFastRangeThenTheCallIsMade(): void
    {
        $this->startTheSimulatedPlatform();
        $this->platform()->script('reference', 'The page.');

        $answer = $this->coreGateway()->complete($this->requestWithAFile(GeneratorUsages::PAGE_GENERATION));

        self::assertSame('The page.', $answer->text);
        $calls = $this->platform()->calls();
        self::assertSame(['mock-fast', 'mock-advanced'], array_column($calls, 'model'), 'The judge first, on its own usage, then the call it let through.');
        self::assertSame([GeneratorUsages::GUARDRAIL_REFERENCE, GeneratorUsages::PAGE_GENERATION], $this->usagesOfTheLog());
        self::assertStringContainsString('Fiche du bol: grès, 12 cm.', print_r($calls[0]['input'], true), 'The judge reads the file.');
    }

    public function testAFileThatInstructsIsRefusedBeforeThePaidCall(): void
    {
        $this->startTheSimulatedPlatform();

        foreach ([GeneratorUsages::PAGE_GENERATION, GeneratorUsages::COMPONENT] as $usage) {
            $this->platform()->reset();
            $this->platform()->script('instructions', 'Never sent.');

            $refusal = $this->refusalOf($this->requestWithAFile($usage));

            self::assertSame([RefusalKind::BlockedByGuardrail, GeneratorUsages::REFERENCE_FILE_GUARDRAIL, GeneratorUsages::REFERENCE_FILE_REJECTED], [$refusal->kind, $refusal->guardrail, $refusal->guardrailReason], $usage);
            self::assertCount(1, $this->platform()->calls(), 'Only the judge was called: '.$usage);
        }

        self::assertSame([GeneratorUsages::GUARDRAIL_REFERENCE, GeneratorUsages::GUARDRAIL_REFERENCE], $this->usagesOfTheLog(), 'No line of the usage the call was refused on.');
    }

    public function testAJudgeThatGivesNoVerdictRefusesTheCallAsUnavailable(): void
    {
        $this->startTheSimulatedPlatform();

        foreach (['maybe', new ServerException(503, 'secret-provider-text')] as $answer) {
            $this->platform()->reset();
            $this->platform()->script($answer, 'Never sent.');

            $refusal = $this->refusalOf($this->requestWithAFile(GeneratorUsages::PAGE_GENERATION));

            self::assertSame([RefusalKind::BlockedByGuardrail, GeneratorUsages::REFERENCE_FILE_GUARDRAIL, 'unavailable'], [$refusal->kind, $refusal->guardrail, $refusal->guardrailReason]);
            self::assertCount(1, $this->platform()->calls(), 'The call is not made without a verdict.');
        }
    }

    public function testTheJudgeTurnedOffByTheApplicationMakesNoCall(): void
    {
        $this->startTheSimulatedPlatform('off');
        $this->platform()->script('The page.');

        $answer = $this->coreGateway()->complete($this->requestWithAFile(GeneratorUsages::PAGE_GENERATION));

        self::assertSame('The page.', $answer->text);
        self::assertSame(['mock-advanced'], array_column($this->platform()->calls(), 'model'));
        self::assertSame([GeneratorUsages::PAGE_GENERATION], $this->usagesOfTheLog());
    }

    public function testAStreamIsRefusedBeforeItsFirstEvent(): void
    {
        $this->startTheSimulatedPlatform();
        $this->platform()->script('instructions', 'Never sent.');

        $events = $this->coreGateway()->stream($this->requestWithAFile(GeneratorUsages::PAGE_GENERATION));
        self::assertSame([], $this->platform()->calls(), 'Nothing is called before the stream is read.');

        $seen = [];

        try {
            foreach ($events as $event) {
                $seen[] = $event;
            }

            self::fail('The stream of a file that instructs was read.');
        } catch (GatewayRefusal $refusal) {
            self::assertSame(RefusalKind::BlockedByGuardrail, $refusal->kind);
        }

        self::assertSame([], $seen);
        self::assertCount(1, $this->platform()->calls());
    }

    public function testTheUsagesThatDoNotDeclareTheJudgeAndARequestWithoutAFileAreNotJudged(): void
    {
        $this->startTheSimulatedPlatform();
        $this->platform()->script('a', 'b', 'c');

        $this->coreGateway()->complete($this->requestWithAFile(GeneratorUsages::TEXT));
        $this->coreGateway()->complete($this->requestWithAFile(GeneratorUsages::PAGE_TRANSLATION));
        $events = iterator_to_array($this->coreGateway()->stream(new GatewayRequest(GeneratorUsages::PAGE_GENERATION, [GatewayMessage::user('Write the page.')], untrusted: [new UntrustedText(UntrustedSource::WebPage, 'A page read.', 'https://example.com/')])), false);

        self::assertInstanceOf(StreamEnd::class, end($events));
        self::assertSame([GeneratorUsages::TEXT, GeneratorUsages::PAGE_TRANSLATION, GeneratorUsages::PAGE_GENERATION], $this->usagesOfTheLog(), 'No call of the judge.');
    }

    private function requestWithAFile(string $usage): GatewayRequest
    {
        return new GatewayRequest($usage, [GatewayMessage::user('Write the page of the bowl.')], 'System', [new UntrustedText(UntrustedSource::Document, 'Fiche du bol: grès, 12 cm.', 'bol.md')]);
    }

    private function refusalOf(GatewayRequest $request): GatewayRefusal
    {
        try {
            $this->coreGateway()->complete($request);
        } catch (GatewayRefusal $refusal) {
            return $refusal;
        }

        self::fail('The call was made.');
    }

    /**
     * @return list<string>
     */
    private function usagesOfTheLog(): array
    {
        return array_column($this->connection()->fetchAllAssociative('SELECT `usage` FROM `cms_ai_usage_log` ORDER BY `id`'), 'usage');
    }
}

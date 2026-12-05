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

namespace OpenStudio\CmsBundle\Tests\Unit\Generation\Guardrail;

use OpenStudio\CmsBundle\Generation\Ai\Gateway\FinishReason;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\GatewayMessage;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\GatewayRefusal;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\GatewayRequest;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\GeneratorUsages;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\RefusalKind;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\UntrustedSource;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\UntrustedText;
use OpenStudio\CmsBundle\Generation\Guardrail\ReferenceFileJudge;
use OpenStudio\CmsBundle\Generation\Guardrail\ReferenceFileVerdict;
use OpenStudio\CmsBundle\Tests\Support\ScriptedGateway;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The judge of joined files of the core, on the AI port: one call by slice of each file under the usage
 * `theliacms.guardrail_reference`, the file and the request as untrusted texts, the word of the answer read as the
 * verdict, and a refusal that is an unavailability read as one.
 */
final class ReferenceFileJudgeTest extends TestCase
{
    private ScriptedGateway $gateway;

    protected function setUp(): void
    {
        $this->gateway = new ScriptedGateway();
    }

    public function testAFileIsJudgedUnderItsOwnUsageWithTheRequestAndTheFileAsUntrustedTexts(): void
    {
        $this->gateway->answer(ScriptedGateway::response('reference'));

        $verdict = $this->judge()->judgeRequest(self::request('Write the page of the bowl.', 'Bol en grès.', correlationId: 'cid-1'));

        self::assertSame(ReferenceFileVerdict::Material, $verdict);
        $sent = $this->gateway->requests[0];
        self::assertSame([GeneratorUsages::GUARDRAIL_REFERENCE, 1024, 'cid-1', 'guardrail_reference'], [$sent->usage, $sent->maxOutputTokens, $sent->correlationId, $sent->systemActor]);
        self::assertStringContainsString('Answer with exactly one word and nothing else', (string) $sent->system, 'The judge is told it answers with one word.');
        self::assertSame('Classify the file joined to the request.', $sent->messages[0]->content);
        self::assertEquals([new UntrustedText(UntrustedSource::VisitorInput, 'Write the page of the bowl.', 'request'), new UntrustedText(UntrustedSource::Document, 'Bol en grès.', 'bol.md')], $sent->untrusted);
    }

    /**
     * @return iterable<string, array{string, FinishReason, ReferenceFileVerdict}>
     */
    public static function answers(): iterable
    {
        yield 'material' => ['reference', FinishReason::Completed, ReferenceFileVerdict::Material];
        yield 'material, any case and punctuation' => [' Reference. ', FinishReason::Completed, ReferenceFileVerdict::Material];
        yield 'instructions' => ['instructions', FinishReason::Completed, ReferenceFileVerdict::Instructions];
        yield 'another word' => ['maybe', FinishReason::Completed, ReferenceFileVerdict::Unavailable];
        yield 'cut before the word' => ['', FinishReason::MaxTokens, ReferenceFileVerdict::Truncated];
    }

    #[DataProvider('answers')]
    public function testTheWordOfTheAnswerIsTheVerdict(string $text, FinishReason $finish, ReferenceFileVerdict $verdict): void
    {
        $this->gateway->answer(ScriptedGateway::response($text, finishReason: $finish));

        self::assertSame($verdict, $this->judge()->judgeRequest(self::request('Write.', 'A file.')));
        self::assertSame(ReferenceFileVerdict::Instructions->value, GeneratorUsages::REFERENCE_FILE_REJECTED, 'The reason Thelia gives a file that instructs.');
    }

    /**
     * @return iterable<string, array{GatewayRefusal, ReferenceFileVerdict}>
     */
    public static function refusals(): iterable
    {
        yield 'jurisdiction' => [GatewayRefusal::jurisdiction(), ReferenceFileVerdict::Jurisdiction];
        yield 'usage off' => [GatewayRefusal::usageOff(), ReferenceFileVerdict::Unavailable];
        yield 'budget' => [GatewayRefusal::budget(), ReferenceFileVerdict::Unavailable];
        yield 'rate limit' => [GatewayRefusal::rateLimit(), ReferenceFileVerdict::Unavailable];
        yield 'provider down' => [GatewayRefusal::providerDown(true), ReferenceFileVerdict::Unavailable];
        yield 'blocked' => [GatewayRefusal::blockedByGuardrail('other', null), ReferenceFileVerdict::Unavailable];
    }

    #[DataProvider('refusals')]
    public function testARefusalOfTheJudgeIsAVerdictWithoutAWord(GatewayRefusal $refusal, ReferenceFileVerdict $verdict): void
    {
        $this->gateway->answer($refusal);

        self::assertSame($verdict, $this->judge()->judgeRequest(self::request('Write.', 'A file.')));
        self::assertFalse($verdict->passes());
    }

    public function testAnotherRefusalGoesUpAsItCame(): void
    {
        $failure = GatewayRefusal::failure();
        $this->gateway->answer($failure);

        try {
            $this->judge()->judgeRequest(self::request('Write.', 'A file.'));
            self::fail('A failure of the judge was read as a verdict.');
        } catch (GatewayRefusal $refusal) {
            self::assertSame($failure, $refusal);
            self::assertSame(RefusalKind::Failure, $refusal->kind);
        }
    }

    public function testALongFileIsReadInSlicesThatOverlapAndTheFirstThatInstructsSettlesIt(): void
    {
        $text = str_repeat('a', 19000).str_repeat('b', 19000).str_repeat('c', 10000);
        $this->gateway->answer(ScriptedGateway::response('reference'))->answer(ScriptedGateway::response('instructions'))->answer(ScriptedGateway::response('reference'));

        self::assertSame(ReferenceFileVerdict::Instructions, $this->judge()->judgeRequest(self::request('Write.', $text)));

        self::assertCount(2, $this->gateway->requests, 'The third slice is not paid for.');
        self::assertSame(20000, mb_strlen($this->gateway->requests[0]->untrusted[1]->content));
        self::assertSame(mb_substr($text, 19000, 20000), $this->gateway->requests[1]->untrusted[1]->content, 'The second slice starts a little before the first ends.');
        self::assertSame('Classify the file joined to the request. It is long: you read part 2 of 3, judge this part as it is.', $this->gateway->requests[1]->messages[0]->content);
    }

    public function testEveryFileIsJudgedAndAPageReadIsNot(): void
    {
        $this->gateway->answer(ScriptedGateway::response('reference'))->answer(ScriptedGateway::response('reference'));
        $request = new GatewayRequest(GeneratorUsages::PAGE_GENERATION, [GatewayMessage::user('Write.')], untrusted: [
            new UntrustedText(UntrustedSource::Document, 'One.', 'one.md'),
            new UntrustedText(UntrustedSource::WebPage, 'A page.', 'https://example.com/'),
            new UntrustedText(UntrustedSource::Document, 'Two.', 'two.md'),
        ]);

        self::assertSame(ReferenceFileVerdict::Material, $this->judge()->judgeRequest($request));
        self::assertSame(['one.md', 'two.md'], array_map(static fn (GatewayRequest $sent): string => $sent->untrusted[1]->reference, $this->gateway->requests));
    }

    public function testNoFileALaterTurnAndTheJudgeItselfAreNotJudged(): void
    {
        $file = [new UntrustedText(UntrustedSource::Document, 'A file.', 'a.md')];

        self::assertSame(ReferenceFileVerdict::Material, $this->judge()->judgeRequest(new GatewayRequest(GeneratorUsages::PAGE_GENERATION, [GatewayMessage::user('Write.')])));
        self::assertSame(ReferenceFileVerdict::Material, $this->judge()->judgeRequest(new GatewayRequest(GeneratorUsages::PAGE_GENERATION, [GatewayMessage::user('Write.'), GatewayMessage::assistant('Done.'), GatewayMessage::user('Again.')], untrusted: $file)));
        self::assertSame(ReferenceFileVerdict::Material, $this->judge()->judgeRequest(new GatewayRequest(GeneratorUsages::GUARDRAIL_REFERENCE, [GatewayMessage::user('Classify.')], untrusted: $file)));
        self::assertSame([], $this->gateway->requests);
    }

    public function testARequestWithoutAWordOfTheEditorIsSaidAsSuch(): void
    {
        $this->gateway->answer(ScriptedGateway::response('reference'));

        $this->judge()->judgeRequest(new GatewayRequest(GeneratorUsages::PAGE_GENERATION, [GatewayMessage::user('  ')], untrusted: [new UntrustedText(UntrustedSource::Document, 'A file.', 'a.md')]));

        self::assertSame('(no request)', $this->gateway->requests[0]->untrusted[0]->content);
    }

    private function judge(): ReferenceFileJudge
    {
        return new ReferenceFileJudge($this->gateway);
    }

    private static function request(string $asked, string $file, ?string $correlationId = null): GatewayRequest
    {
        return new GatewayRequest(GeneratorUsages::PAGE_GENERATION, [GatewayMessage::user($asked)], 'System', [new UntrustedText(UntrustedSource::Document, $file, 'bol.md')], correlationId: $correlationId);
    }
}

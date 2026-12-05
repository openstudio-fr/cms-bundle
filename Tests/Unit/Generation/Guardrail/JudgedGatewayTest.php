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

use OpenStudio\CmsBundle\Generation\Ai\Gateway\GatewayMessage;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\GatewayRefusal;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\GatewayRequest;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\GeneratorUsages;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\RefusalKind;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\StreamEnd;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\UntrustedSource;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\UntrustedText;
use OpenStudio\CmsBundle\Generation\Guardrail\JudgedGateway;
use OpenStudio\CmsBundle\Generation\Guardrail\ReferenceFileJudge;
use OpenStudio\CmsBundle\Symfony\Ai\AiConfiguration;
use OpenStudio\CmsBundle\Symfony\Generation\ConfiguredReferenceFileJudging;
use OpenStudio\CmsBundle\Tests\Support\ScriptedGateway;
use PHPUnit\Framework\TestCase;

/**
 * The gateway a Symfony host gives the core: the judge of joined files before the call, on the usages the catalogue
 * declares it on in `block` mode, unless the host turns it off; a verdict that is not material refuses the call
 * before it is made, as a guardrail.
 */
final class JudgedGatewayTest extends TestCase
{
    private ScriptedGateway $judgeCalls;

    private ScriptedGateway $calls;

    protected function setUp(): void
    {
        $this->judgeCalls = new ScriptedGateway();
        $this->calls = new ScriptedGateway();
    }

    public function testTheCatalogueDeclaresTheJudgeOnThePagesAndTheComponentsOnly(): void
    {
        $judged = array_values(array_map(static fn ($usage): string => $usage->id, array_filter(GeneratorUsages::all(), static fn ($usage): bool => 'block' === ($usage->guardrails[ReferenceFileJudge::NAME] ?? null))));

        self::assertSame([GeneratorUsages::PAGE_GENERATION, GeneratorUsages::COMPONENT], $judged);
    }

    public function testAFileOfMaterialLetsTheCallThrough(): void
    {
        $this->judgeCalls->answer(ScriptedGateway::response('reference'));
        $this->calls->answer(ScriptedGateway::response('The page.'));

        self::assertSame('The page.', $this->gateway()->complete(self::withAFile(GeneratorUsages::PAGE_GENERATION))->text);
        self::assertCount(1, $this->judgeCalls->requests);
        self::assertSame(GeneratorUsages::GUARDRAIL_REFERENCE, $this->judgeCalls->requests[0]->usage);
        self::assertEquals(self::withAFile(GeneratorUsages::PAGE_GENERATION), $this->calls->requests[0], 'The call goes on as it was asked.');
    }

    public function testAFileThatInstructsOrAJudgeWithoutAVerdictRefusesTheCallBeforeItIsMade(): void
    {
        foreach (['instructions' => 'reference_rejected', 'maybe' => 'unavailable'] as $word => $reason) {
            $this->judgeCalls->answer(ScriptedGateway::response($word));

            try {
                $this->gateway()->complete(self::withAFile(GeneratorUsages::COMPONENT));
                self::fail('The call was made.');
            } catch (GatewayRefusal $refusal) {
                self::assertSame([RefusalKind::BlockedByGuardrail, 'reference_file', $reason], [$refusal->kind, $refusal->guardrail, $refusal->guardrailReason]);
            }
        }

        self::assertSame([], $this->calls->requests);
    }

    public function testAStreamIsJudgedAtItsFirstIteration(): void
    {
        $this->judgeCalls->answer(ScriptedGateway::response('instructions'));

        $events = $this->gateway()->stream(self::withAFile(GeneratorUsages::PAGE_GENERATION));
        self::assertSame([], $this->judgeCalls->requests, 'Nothing is called before the stream is read.');

        try {
            iterator_to_array($events, false);
            self::fail('The stream was read.');
        } catch (GatewayRefusal $refusal) {
            self::assertSame(RefusalKind::BlockedByGuardrail, $refusal->kind);
        }

        self::assertSame([], $this->calls->requests);

        $this->judgeCalls->answer(ScriptedGateway::response('reference'));
        $this->calls->answer(ScriptedGateway::response('The page.'));
        $events = iterator_to_array($this->gateway()->stream(self::withAFile(GeneratorUsages::PAGE_GENERATION)), false);
        self::assertInstanceOf(StreamEnd::class, end($events));
        self::assertSame('The page.', end($events)->response->text);
    }

    public function testTheJudgeTurnedOffOrAUsageWithoutItOrAnUnknownOneMakesNoCallOfTheJudge(): void
    {
        $this->calls->answer(ScriptedGateway::response('a'))->answer(ScriptedGateway::response('b'))->answer(ScriptedGateway::response('c'));

        $this->gateway(AiConfiguration::REFERENCE_FILE_JUDGE_OFF)->complete(self::withAFile(GeneratorUsages::PAGE_GENERATION));
        $this->gateway()->complete(self::withAFile(GeneratorUsages::TEXT));
        $this->gateway()->complete(self::withAFile('theliacms.nothing'));

        self::assertSame([], $this->judgeCalls->requests);
        self::assertCount(3, $this->calls->requests);
    }

    public function testTheSettingOfTheHostIsReadAsBlockUnlessItSaysOff(): void
    {
        self::assertFalse((new ConfiguredReferenceFileJudging())->leavesTheJudgeOut());
        self::assertFalse((new ConfiguredReferenceFileJudging('block'))->leavesTheJudgeOut(GeneratorUsages::COMPONENT));
        self::assertTrue((new ConfiguredReferenceFileJudging('off'))->leavesTheJudgeOut());
        self::assertTrue((new ConfiguredReferenceFileJudging('off'))->leavesTheJudgeOut(GeneratorUsages::COMPONENT));
    }

    private function gateway(string $mode = AiConfiguration::REFERENCE_FILE_JUDGE_BLOCK): JudgedGateway
    {
        return new JudgedGateway($this->calls, new ReferenceFileJudge($this->judgeCalls), new ConfiguredReferenceFileJudging($mode));
    }

    private static function withAFile(string $usage): GatewayRequest
    {
        return new GatewayRequest($usage, [GatewayMessage::user('Write.')], untrusted: [new UntrustedText(UntrustedSource::Document, 'A file.', 'a.md')]);
    }
}

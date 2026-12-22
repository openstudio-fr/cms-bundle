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

namespace OpenStudio\CmsBundle\Tests\Contract\Generation;

use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Generation\Admin\GenerationRunner;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\Provenance;
use OpenStudio\CmsBundle\Generation\Alongside;
use OpenStudio\CmsBundle\Generation\Brief;
use OpenStudio\CmsBundle\Generation\GenerationException;
use OpenStudio\CmsBundle\Generation\GenerationRequest;
use OpenStudio\CmsBundle\Generation\GenerationTarget;
use OpenStudio\CmsBundle\Generation\HeaderOutcome;
use OpenStudio\CmsBundle\Locale\TranslationDomain;
use OpenStudio\CmsBundle\Tests\Support\LineLogger;
use OpenStudio\CmsBundle\Tests\Support\ScriptedPageGeneration;
use OpenStudio\CmsBundle\Tests\Support\SessionClosedOnceStreamed;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The contract of what a screen answers once the generator of pages has run, on the translator of the host: the editor
 * sent back to the outcome of the line of the ledger, a failure told in a flash or in the stream, nothing of an
 * unexpected error shown but a sentence.
 */
trait GenerationRunnerContract
{
    /** The translator of the host, as the runner of its screens gets it. */
    abstract protected function hostTranslator(): TranslatorInterface;

    /** The errors the runners of a test logged. */
    private ?LineLogger $runnerLog = null;

    public function testADocumentWrittenAndSavedSendsTheEditorBackToItsOutcome(): void
    {
        $saved = [];
        $save = static function (Document $document, ?Provenance $provenance, Alongside $alongside) use (&$saved): ?HeaderOutcome {
            $saved[] = $document;

            return null;
        };

        $response = $this->runner(new ScriptedPageGeneration(logId: 7))->respond($this->request(), $this->generation(), $save, '/screen?tab=1');

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame('/screen?tab=1&'.GenerationRunner::OUTCOME.'=7', $response->getTargetUrl());
        self::assertCount(1, $saved, 'The document is saved once.');
        self::assertSame([], $this->errorsLogged());
    }

    public function testAFailureWithALineSendsBackToItsOutcomeAndOneWithoutIsTold(): void
    {
        $logged = GenerationException::because('The model gave up.');
        $logged->logId = 9;
        $request = $this->request();

        $withLine = $this->runner(new ScriptedPageGeneration(failure: $logged))->respond($request, $this->generation(), self::noSave(), '/screen');
        self::assertInstanceOf(RedirectResponse::class, $withLine);
        self::assertSame('/screen?'.GenerationRunner::OUTCOME.'=9', $withLine->getTargetUrl());
        self::assertSame([], $this->flashes($request), 'The outcome tells it.');

        $withoutLine = $this->runner(new ScriptedPageGeneration(failure: GenerationException::because('A generation is already running.')))->respond($request, $this->generation(), self::noSave(), '/screen');
        self::assertInstanceOf(RedirectResponse::class, $withoutLine);
        self::assertSame('/screen', $withoutLine->getTargetUrl());
        self::assertSame(['A generation is already running.'], $this->flashes($request));
    }

    public function testAnUnexpectedErrorIsASentenceForTheEditorAndTheDetailIsForTheLog(): void
    {
        $request = $this->request();

        $response = $this->runner(new ScriptedPageGeneration(failure: new \RuntimeException('secret detail of the database')))->respond($request, $this->generation(), self::noSave(), '/screen');

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame('/screen', $response->getTargetUrl());
        self::assertSame([$this->say('The generation stopped on an unexpected error. Try again, and tell the person who looks after the site if it lasts.')], $this->flashes($request));
        self::assertCount(1, $this->errorsLogged());
        self::assertStringContainsString('secret detail of the database', $this->errorsLogged()[0]);
    }

    public function testAStreamTellsEachStepAndEndsOnTheOutcome(): void
    {
        $pages = new ScriptedPageGeneration(logId: 7);

        $output = $this->sent($this->runner($pages)->respond($this->request(stream: true), $this->generation(), self::noSave(), '/screen'));

        self::assertNotNull($pages->observer, 'The stream observes the generation.');
        self::assertSame(['start', 'turn', 'done'], $this->events($output));
        self::assertStringContainsString(json_encode($this->say('The generator is reading the brief.'), \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR), $output);
        self::assertStringContainsString('"redirect":"/screen?'.GenerationRunner::OUTCOME.'=7"', $output);
        self::assertStringContainsString(json_encode($this->say('The document is written.'), \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR), $output);
    }

    public function testAStreamReadsTheSessionBeforeItWritesAnything(): void
    {
        // As Symfony leaves it before a streamed answer: written and closed.
        $session = new Session(new SessionClosedOnceStreamed());
        $session->set('administrator', 'admin-7');
        $session->save();
        $request = $this->request(stream: true);
        $request->setSession($session);

        $output = $this->sent($this->runner(new ScriptedPageGeneration(logId: 7))->respond($request, $this->generation(), self::noSave(), '/screen'));

        self::assertSame(['start', 'turn', 'done'], $this->events($output), 'A session opened again once the stream has written cannot start: the headers are gone.');
        self::assertSame([], $this->errorsLogged());
    }

    public function testAStreamSavesTheDocumentWithTheSessionStillReadable(): void
    {
        $session = new Session(new SessionClosedOnceStreamed());
        $session->set('administrator', 'admin-7');
        $session->save();
        $request = $this->request(stream: true);
        $request->setSession($session);
        $administrator = null;
        $save = static function () use ($request, &$administrator): null {
            $administrator = $request->getSession()->get('administrator');

            return null;
        };

        $output = $this->sent($this->runner(new ScriptedPageGeneration(logId: 7))->respond($request, $this->generation(), $save, '/screen'));

        self::assertSame(['start', 'turn', 'done'], $this->events($output), 'What saves the document reads the administrator after the events of the generation.');
        self::assertSame('admin-7', $administrator);
        self::assertSame([], $this->errorsLogged());
        self::assertSame($session, $request->getSession(), 'The request has its own session back.');
    }

    public function testAFailureInAStreamIsAnErrorEventWithItsOutcome(): void
    {
        $logged = GenerationException::because('The model gave up.');
        $logged->logId = 9;

        $withLine = $this->sent($this->runner(new ScriptedPageGeneration(failure: $logged))->respond($this->request(stream: true), $this->generation(), self::noSave(), '/screen'));
        self::assertSame(['start', 'turn', 'error'], $this->events($withLine));
        self::assertStringContainsString('"message":"The model gave up.","redirect":"/screen?'.GenerationRunner::OUTCOME.'=9"', $withLine);

        $unexpected = $this->sent($this->runner(new ScriptedPageGeneration(failure: new \RuntimeException('secret detail')))->respond($this->request(stream: true), $this->generation(), self::noSave(), '/screen'));
        self::assertSame(['start', 'turn', 'error'], $this->events($unexpected));
        self::assertStringNotContainsString('secret detail', $unexpected);
        self::assertCount(1, $this->errorsLogged());
    }

    public function testARefusalIsAFlashOrAnErrorEvent(): void
    {
        $request = $this->request();
        $plain = $this->runner(new ScriptedPageGeneration())->refuse($request, 'The page is held by another editor.', '/screen');

        self::assertInstanceOf(RedirectResponse::class, $plain);
        self::assertSame('/screen', $plain->getTargetUrl());
        self::assertSame(['The page is held by another editor.'], $this->flashes($request));

        $stream = $this->sent($this->runner(new ScriptedPageGeneration())->refuse($this->request(stream: true), 'The page is held by another editor.', '/screen'));
        self::assertSame(['error'], $this->events($stream));
        self::assertStringContainsString('"message":"The page is held by another editor."', $stream);
    }

    private function runner(ScriptedPageGeneration $pages): GenerationRunner
    {
        return new GenerationRunner($pages, $this->hostTranslator(), $this->runnerLog ??= new LineLogger());
    }

    /**
     * @return list<string>
     */
    private function errorsLogged(): array
    {
        // The runner logs nothing but its errors.
        return $this->runnerLog->lines ?? [];
    }

    private function request(bool $stream = false): Request
    {
        $request = Request::create('/generate', 'POST', server: $stream ? ['HTTP_ACCEPT' => 'text/event-stream'] : []);
        $request->setSession(new Session(new MockArraySessionStorage()));

        return $request;
    }

    private function generation(): GenerationRequest
    {
        return GenerationRequest::fromBrief(GenerationTarget::field('page', 1, 'Our services', 'en_US'), 'en_US', new Brief('A page on our services.'));
    }

    private static function noSave(): \Closure
    {
        return static function (): void {
        };
    }

    /**
     * @return list<string>
     */
    private function flashes(Request $request): array
    {
        $session = $request->getSession();
        self::assertInstanceOf(Session::class, $session);

        return $session->getFlashBag()->get('danger');
    }

    private function sent(Response $response): string
    {
        self::assertInstanceOf(StreamedResponse::class, $response);
        self::assertSame('text/event-stream; charset=UTF-8', $response->headers->get('Content-Type'));
        ob_start();
        $response->sendContent();

        return (string) ob_get_clean();
    }

    /**
     * @return list<string>
     */
    private function events(string $output): array
    {
        preg_match_all('/^event: (\w+)$/m', $output, $matches);

        return $matches[1];
    }

    private function say(string $sentence): string
    {
        return $this->hostTranslator()->trans($sentence, [], TranslationDomain::NAME);
    }
}

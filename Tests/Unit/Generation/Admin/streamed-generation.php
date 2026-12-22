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

use OpenStudio\CmsBundle\Generation\Admin\GenerationRunner;
use OpenStudio\CmsBundle\Generation\Brief;
use OpenStudio\CmsBundle\Generation\GenerationException;
use OpenStudio\CmsBundle\Generation\GenerationRequest;
use OpenStudio\CmsBundle\Generation\GenerationTarget;
use OpenStudio\CmsBundle\Tests\Support\LineLogger;
use OpenStudio\CmsBundle\Tests\Support\ScriptedPageGeneration;
use OpenStudio\CmsBundle\Tests\Support\SessionReadingTranslator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\Handler\NativeFileSessionHandler;
use Symfony\Component\HttpFoundation\Session\Storage\NativeSessionStorage;

/*
 * The router script of the server `StreamedGenerationOverHttpTest` starts: one streamed generation, with the session of
 * PHP written and closed before the answer as Symfony does, and a translator that reads the language from the session
 * as the one of Thelia does. `?end=` says how the generation ends: `saved`, `refused` or `broken`.
 *
 * Environment: STREAM_AUTOLOAD, the autoloader of Composer the tests run on; STREAM_SESSIONS, the folder of the sessions.
 */
$root = dirname(__DIR__, 4);
$loader = require (string) getenv('STREAM_AUTOLOAD');
$loader->addPsr4('OpenStudio\\CmsBundle\\', $root.'/src/', true);
$loader->addPsr4('OpenStudio\\CmsBundle\\Tests\\', $root.'/Tests/', true);

$session = new Session(new NativeSessionStorage([], new NativeFileSessionHandler((string) getenv('STREAM_SESSIONS'))));
$session->set('administrator', 'admin-7');
$session->set('language', 'fr');

$request = Request::createFromGlobals();
$request->headers->set('Accept', 'text/event-stream');
$request->setSession($session);

$refusal = GenerationException::because('The model gave up.');
$refusal->logId = 9;
$pages = match ($request->query->get('end')) {
    'refused' => new ScriptedPageGeneration(failure: $refusal),
    'broken' => new ScriptedPageGeneration(failure: new RuntimeException('secret detail')),
    default => new ScriptedPageGeneration(logId: 7),
};
$saved = $request->query->get('end').'.saved';

$response = (new GenerationRunner($pages, new SessionReadingTranslator($request), new LineLogger()))->respond(
    $request,
    GenerationRequest::fromBrief(GenerationTarget::field('page', 1, 'Our services', 'en_US'), 'en_US', new Brief('A page on our services.')),
    static function () use ($request, $saved): null {
        file_put_contents(getenv('STREAM_SESSIONS').'/'.$saved, (string) $request->getSession()->get('administrator'));

        return null;
    },
    '/screen',
);

$session->save();
$response->send();

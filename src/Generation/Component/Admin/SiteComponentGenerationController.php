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

namespace OpenStudio\CmsBundle\Generation\Component\Admin;

use OpenStudio\CmsBundle\Content\Site\SiteComponentPermission;
use OpenStudio\CmsBundle\Content\Site\SiteComponentRepository;
use OpenStudio\CmsBundle\Generation\Admin\DetachedSession;
use OpenStudio\CmsBundle\Generation\Admin\GenerationStream;
use OpenStudio\CmsBundle\Generation\Component\ComponentCandidates;
use OpenStudio\CmsBundle\Generation\Component\ComponentGenerator;
use OpenStudio\CmsBundle\Generation\Component\ComponentRequest;
use OpenStudio\CmsBundle\Generation\GenerationException;
use OpenStudio\CmsBundle\Http\Admin\AdminControllerSupport;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The generator asked for a component of the site, or for a change of one: the call of the components screens that
 * needs the AI of the host. Every other gesture on a component of the site is `CmsSiteComponentController`'s. Served on
 * a Symfony host only where it has the AI (`SymfonyRoutes`); a host without this route draws no form that posts to it
 * (`cms_route_exists()` in the templates).
 */
#[Route('/admin/cms/components/site', name: 'admin.cms.components.site.')]
final readonly class SiteComponentGenerationController
{
    public function __construct(
        private UrlGeneratorInterface $urls,
        private AdminControllerSupport $support,
        private ComponentGenerator $generator,
        private ComponentCandidates $candidates,
        private SiteComponentRepository $components,
        private SiteComponentPermission $permission,
    ) {
    }

    /**
     * A new component, a change of a candidate (`candidate`, the id of its
     * row of the ledger) or a change of a kept component (`component`, its
     * code). Every call ends on the screen of its candidate, which reads the
     * outcome from the ledger, a failure included.
     */
    #[Route('/generate', name: 'generate', methods: ['POST'])]
    public function generate(Request $request): Response
    {
        if (!$this->permission->mayAsk()) {
            throw new AccessDeniedHttpException($this->support->translate('Asking the generator for a component takes the generator, the settings and the custom code permissions.'));
        }

        $text = trim((string) $request->request->get('request', ''));
        $back = $this->backTo($request);

        if ('' === $text) {
            $this->support->flash($request, 'danger', $this->support->translate('Say what the component is for.'));

            return $back;
        }

        $generation = $this->requestFor($request, $text);

        // A call is as long as the model takes; the limit of a request of the
        // back office is not meant for it.
        set_time_limit(0);

        if (str_contains((string) $request->headers->get('Accept'), 'text/event-stream')) {
            return $this->stream($request, $generation);
        }

        try {
            $result = DetachedSession::run($request, fn () => $this->generator->generate($generation));
        } catch (GenerationException $exception) {
            if (null === $exception->logId) {
                $this->support->flash($request, 'danger', $exception->getMessage());

                return $back;
            }

            return $this->support->redirect('admin.cms.components.site.candidate', ['id' => $exception->logId]);
        }

        return $this->support->redirect('admin.cms.components.site.candidate', ['id' => $result->logId]);
    }

    /**
     * The call as server-sent events, for the script of the screen: the
     * same events as a page being written, then the address of the
     * candidate, where the outcome is read from the ledger.
     */
    private function stream(Request $request, ComponentRequest $generation): StreamedResponse
    {
        $events = new GenerationStream(
            fn (string $message, array $parameters): string => $this->support->translate($message, $parameters),
            [
                'answered' => 'The model answered: the site is checking the component.',
                'refused' => 'The component was refused by the site and sent back for correction.',
            ],
        );

        return new StreamedResponse(function () use ($request, $events, $generation): void {
            // The editor closing the tab must not kill a call the site pays
            // for: it runs to its end and is written to the ledger.
            ignore_user_abort(true);

            // The session is copied before the first event, and the copy
            // stays to the last one: once the stream has written, the headers
            // are gone and a closed session can no longer be opened, neither
            // by what saves the answer nor by the translator.
            DetachedSession::run($request, function () use ($events, $generation): void {
                try {
                    $events->start($this->support->translate('The generator is reading the request.'));
                    $result = $this->generator->generate($generation, $events);
                } catch (GenerationException $exception) {
                    $events->error($exception->getMessage(), null === $exception->logId ? null : $this->urls->generate('admin.cms.components.site.candidate', ['id' => $exception->logId]));

                    return;
                }

                $events->done(
                    $this->urls->generate('admin.cms.components.site.candidate', ['id' => $result->logId]),
                    $this->support->translate(null === $result->component ? 'The site already has a component that does this.' : 'The component is written.'),
                );
            });
        }, Response::HTTP_OK, [
            'Content-Type' => 'text/event-stream; charset=UTF-8',
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    private function requestFor(Request $request, string $text): ComponentRequest
    {
        $locale = $request->getLocale();
        $code = (string) $request->request->get('component', '');

        if ('' !== $code) {
            $component = $this->components->find($code) ?? throw new NotFoundHttpException();

            return new ComponentRequest($text, $locale, $component, $this->components->idOf($code));
        }

        $candidateId = (int) $request->request->get('candidate', 0);

        if ($candidateId > 0) {
            $candidate = $this->candidates->find($candidateId);

            if (null === $candidate?->component) {
                throw new NotFoundHttpException();
            }

            return new ComponentRequest($text, $locale, $candidate->component, $candidate->componentId > 0 ? $candidate->componentId : null);
        }

        return new ComponentRequest($text, $locale);
    }

    /**
     * Where a request that cannot run sends the editor back: the screen it
     * came from.
     */
    private function backTo(Request $request): RedirectResponse
    {
        $code = (string) $request->request->get('component', '');
        $candidateId = (int) $request->request->get('candidate', 0);

        return match (true) {
            1 === preg_match('/^[A-Z][A-Za-z0-9]{1,39}$/', $code) => $this->support->redirect('admin.cms.components.show', ['name' => 'Site:'.$code]),
            $candidateId > 0 => $this->support->redirect('admin.cms.components.site.candidate', ['id' => $candidateId]),
            default => $this->support->redirect('admin.cms.components.site.new'),
        };
    }
}

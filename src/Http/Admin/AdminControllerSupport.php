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

namespace OpenStudio\CmsBundle\Http\Admin;

use OpenStudio\CmsBundle\Locale\EditedLocale;
use OpenStudio\CmsBundle\Locale\TranslatableText;
use OpenStudio\CmsBundle\Locale\TranslationDomain;
use OpenStudio\CmsBundle\Security\AccessLevel;
use OpenStudio\CmsBundle\Security\AdministratorAccess;
use OpenStudio\CmsBundle\Security\CmsResources;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * What every back-office screen of the module does the same way: translate a
 * message in the module's domain, leave a flash message, check a permission,
 * send the editor back to a screen.
 *
 * Injected into the controllers rather than inherited, so a controller keeps
 * its own constructor and states what it depends on.
 */
final readonly class AdminControllerSupport
{
    public function __construct(
        private TranslatorInterface $translator,
        private AdministratorAccess $access,
        private UrlGeneratorInterface $urls,
    ) {
    }

    /**
     * @param array<string, mixed> $parameters those of a string; a text holds its own
     */
    public function translate(string|TranslatableText $message, array $parameters = []): string
    {
        return $message instanceof TranslatableText ? $message->trans($this->translator) : $this->translator->trans($message, $parameters, TranslationDomain::NAME);
    }

    /** The language the back office is shown in, for whoever reads the screen. */
    public function screenLocale(): string
    {
        return $this->translator->getLocale();
    }

    /**
     * A request without a session (a test client, the console) loses the
     * message instead of failing the action that produced it.
     */
    public function flash(Request $request, string $type, string $message): void
    {
        $session = $request->hasSession() ? $request->getSession() : null;

        if ($session instanceof FlashBagAwareSessionInterface) {
            $session->getFlashBag()->add($type, $message);
        }
    }

    /**
     * Every error of the form, one flash message each, as the form already
     * translated it; a form that was not sent at all says so.
     */
    public function flashFormErrors(Request $request, FormInterface $form): void
    {
        foreach ($form->getErrors(true) as $error) {
            if ($error instanceof FormError) {
                $this->flash($request, 'danger', $error->getMessage());
            }
        }

        if (!$form->isSubmitted()) {
            $this->flash($request, 'danger', $this->translate('Nothing was sent.'));
        }
    }

    public function isGranted(string $resource, AccessLevel $access): bool
    {
        return $this->access->isGranted($resource, $access);
    }

    /**
     * @param string $refusal the English message, translated in the module's domain
     */
    public function denyUnless(string $resource, AccessLevel $access, string $refusal): void
    {
        if (!$this->isGranted($resource, $access)) {
            throw new AccessDeniedHttpException($this->translate($refusal));
        }
    }

    /**
     * Whether the administrator may decide what shows on the site: publish,
     * take offline, show, hide, restore from the bin, set the home page.
     */
    public function mayPublish(): bool
    {
        return $this->isGranted(CmsResources::PAGE_PUBLISH, AccessLevel::Update);
    }

    public function denyUnlessMayPublish(): void
    {
        $this->denyUnless(CmsResources::PAGE_PUBLISH, AccessLevel::Update, 'You are not allowed to publish CMS pages.');
    }

    /**
     * @param array<string, mixed> $parameters those of a string; a text holds its own
     * @param string|null          $fragment   the anchor of the screen to open, without its "#"
     */
    public function redirect(string $route, array $parameters = [], ?string $fragment = null): RedirectResponse
    {
        $url = $this->urls->generate($route, $parameters);

        return new RedirectResponse(null === $fragment ? $url : $url.'#'.$fragment);
    }

    /**
     * Back to a screen in the language the editor was working in.
     *
     * @param string               $locale     the locale of the edited language, as the host resolved it
     * @param array<string, mixed> $parameters those of a string; a text holds its own
     */
    public function redirectInLanguage(string $route, string $locale, array $parameters = [], ?string $fragment = null): RedirectResponse
    {
        return $this->redirect($route, [...$parameters, EditedLocale::PARAMETER => $locale], $fragment);
    }
}

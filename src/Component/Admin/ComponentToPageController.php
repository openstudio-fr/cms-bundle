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

namespace OpenStudio\CmsBundle\Component\Admin;

use OpenStudio\CmsBundle\Content\Editing\ContentSteps;
use OpenStudio\CmsBundle\Content\Editing\StaleDraftException;
use OpenStudio\CmsBundle\Content\InvalidDocumentException;
use OpenStudio\CmsBundle\Content\SectionCatalog;
use OpenStudio\CmsBundle\Generation\Admin\ContentScreenActions;
use OpenStudio\CmsBundle\Generation\Admin\ContentTargetResolver;
use OpenStudio\CmsBundle\Generation\Admin\SectionUpdate;
use OpenStudio\CmsBundle\Generation\Admin\TypedComponentProps;
use OpenStudio\CmsBundle\Http\Admin\AdminControllerSupport;
use OpenStudio\CmsBundle\Locale\EditedLocale;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * A component put in a page from its own page: the props typed in its
 * controls, a page chosen in the list and a language, named by its locale.
 * The section goes at the end of the draft of that page in that language, as
 * the one added from the content screen does, with the same right (to change
 * pages) and the same step for Undo; nothing is published. The editor lands
 * on the content screen of the page; a refusal brings them back to the page
 * of the component.
 */
final readonly class ComponentToPageController
{
    public function __construct(
        private AdminControllerSupport $support,
        private ContentTargetResolver $resolver,
        private ContentScreenActions $actions,
        private ContentSteps $steps,
        private SectionUpdate $sectionUpdate,
        private TypedComponentProps $typedProps,
        private SectionCatalog $catalog,
        private TranslatorInterface $translator,
    ) {
    }

    #[Route('/admin/cms/components/{name}/add-to-page', name: 'admin.cms.components.add_to_page', methods: ['POST'], requirements: ['name' => '[A-Za-z0-9:_-]+'])]
    public function addComponentToPage(Request $request, string $name): Response
    {
        $this->actions->denyUnlessMayChange();

        $definition = $this->catalog->find($name) ?? throw new NotFoundHttpException();

        try {
            $props = $this->typedProps->read($request, $definition);
        } catch (InvalidDocumentException $exception) {
            return $this->backToComponent($request, $name, $exception->translated($this->translator));
        }

        // The language of the edit is a parameter of the address of the content
        // screen: the page is looked up as if the request carried it. None
        // posted is the language being edited.
        $locale = $request->request->getString('language');
        // The button posts without the browser's checks: a page left empty, or anything but a number, is no page
        // (`getInt()` would answer 400).
        $page = $request->request->getString('page');

        try {
            $target = $this->resolver->resolve($request->duplicate(query: '' !== $locale ? [EditedLocale::PARAMETER => $locale] : []), ctype_digit($page) ? (int) $page : 0);
        } catch (NotFoundHttpException) {
            return $this->backToComponent($request, $name, [$this->support->translate('This page does not exist: choose one in the list.')]);
        }

        // A locale the host does not have, or has switched off, is not the language edited: the screen fell back on another.
        if ('' !== $locale && $locale !== $target->locale()) {
            return $this->backToComponent($request, $name, [$this->support->translate('This language is not active on the shop.')]);
        }

        // The page of the component shows no draft: the version checked is the
        // one read here with the draft the section is added to, so that a save
        // made in between is refused rather than written over.
        $subject = $target->subject();

        try {
            $problems = $this->steps->record($target->contentTarget(), 'add', null, fn (): array => $this->sectionUpdate->addComponent($name, $subject, $target->draftDocument(), $this->actions->saver($target, $subject->draftVersion), $props));
        } catch (StaleDraftException) {
            // Not the refusal of the content screen: nothing typed here is
            // kept in a form of that page, and nothing was read there.
            return $this->backToComponent($request, $name, [$this->support->translate('The page changed while the section was being added, so nothing was added: add it again.')]);
        }

        if ([] !== $problems) {
            return $this->backToComponent($request, $name, $problems);
        }

        $this->support->flash($request, 'success', $this->support->translate('The section is added at the end of the draft of the page, with the values typed here. Nothing is published.'));

        return $this->actions->back($target);
    }

    /**
     * @param list<string> $problems
     */
    private function backToComponent(Request $request, string $name, array $problems): RedirectResponse
    {
        foreach ($problems as $problem) {
            $this->support->flash($request, 'danger', $problem);
        }

        return $this->support->redirect('admin.cms.components.show', ['name' => $name]);
    }
}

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

namespace OpenStudio\CmsBundle\Generation\Admin;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The content of a page, on one screen (`/admin/cms/pages/{id}/content`): changed by hand, its steps undone and
 * played again, a kept draft put back, published. Opening the screen takes nothing beyond the guard of the bundle
 * (the page right to view); every change takes the right to change pages, the publication the right to publish.
 *
 * Asking the generator for it (a brief, a change, a section, a translation) is `ContentGenerationController`'s, served
 * where the host has the AI; a host that does not serve those routes gets a screen to write by hand.
 */
final readonly class PageContentController
{
    private const string PAGE = '/admin/cms/pages/{id}/content';
    private const array REQUIREMENTS = ['id' => '\d+'];

    public function __construct(
        private PageTargetResolver $resolver,
        private ContentScreenActions $actions,
    ) {
    }

    #[Route(self::PAGE, name: 'admin.cms.pages.content.edit', methods: ['GET'], requirements: self::REQUIREMENTS)]
    public function edit(Request $request, int $id): Response
    {
        return $this->actions->edit($request, $this->resolver->page($request, $id));
    }

    /**
     * A section changed by hand: a word corrected costs no generation, and
     * takes the right to change pages, not the right to generate.
     */
    #[Route(self::PAGE.'/update', name: 'admin.cms.pages.content.update', methods: ['POST'], requirements: self::REQUIREMENTS)]
    public function update(Request $request, int $id): Response
    {
        return $this->actions->byHand($request, $this->resolver->page($request, $id), 'apply', 'The section is saved in the draft.');
    }

    #[Route(self::PAGE.'/remove', name: 'admin.cms.pages.content.remove', methods: ['POST'], requirements: self::REQUIREMENTS)]
    public function remove(Request $request, int $id): Response
    {
        return $this->actions->byHand($request, $this->resolver->page($request, $id), 'remove', 'The section is removed from the draft.');
    }

    #[Route(self::PAGE.'/move', name: 'admin.cms.pages.content.move', methods: ['POST'], requirements: self::REQUIREMENTS)]
    public function move(Request $request, int $id): Response
    {
        return $this->actions->byHand($request, $this->resolver->page($request, $id), 'move', 'The order of the sections is saved in the draft.');
    }

    #[Route(self::PAGE.'/duplicate', name: 'admin.cms.pages.content.duplicate', methods: ['POST'], requirements: self::REQUIREMENTS)]
    public function duplicate(Request $request, int $id): Response
    {
        return $this->actions->byHand($request, $this->resolver->page($request, $id), 'duplicate', 'The section is duplicated in the draft, right after the original.');
    }

    #[Route(self::PAGE.'/add', name: 'admin.cms.pages.content.add', methods: ['POST'], requirements: self::REQUIREMENTS)]
    public function add(Request $request, int $id): Response
    {
        return $this->actions->add($request, $this->resolver->page($request, $id));
    }

    #[Route(self::PAGE.'/restore', name: 'admin.cms.pages.content.restore', methods: ['POST'], requirements: self::REQUIREMENTS)]
    public function restore(Request $request, int $id): Response
    {
        return $this->actions->restore($request, $this->resolver->page($request, $id));
    }

    #[Route(self::PAGE.'/translation', name: 'admin.cms.pages.content.translation', methods: ['POST'], requirements: self::REQUIREMENTS)]
    public function followTranslation(Request $request, int $id): Response
    {
        return $this->actions->followTranslation($request, $this->resolver->page($request, $id));
    }

    #[Route(self::PAGE.'/undo', name: 'admin.cms.pages.content.undo', methods: ['POST'], requirements: self::REQUIREMENTS)]
    public function undo(Request $request, int $id): Response
    {
        return $this->actions->playStep($request, $this->resolver->page($request, $id), false);
    }

    #[Route(self::PAGE.'/redo', name: 'admin.cms.pages.content.redo', methods: ['POST'], requirements: self::REQUIREMENTS)]
    public function redo(Request $request, int $id): Response
    {
        return $this->actions->playStep($request, $this->resolver->page($request, $id), true);
    }

    /**
     * The fields of the template: settings of the page, changed from here without leaving its content.
     */
    #[Route(self::PAGE.'/fields', name: 'admin.cms.pages.content.fields', methods: ['POST'], requirements: self::REQUIREMENTS)]
    public function fields(Request $request, int $id): Response
    {
        return $this->actions->saveFields($request, $this->resolver->page($request, $id));
    }

    #[Route(self::PAGE.'/publish', name: 'admin.cms.pages.content.publish', methods: ['POST'], requirements: self::REQUIREMENTS)]
    public function publish(Request $request, int $id): Response
    {
        return $this->actions->publish($request, $this->resolver->page($request, $id));
    }
}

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

namespace TheliaCMS\Page\Admin;

use OpenStudio\CmsBundle\Page\Admin\PageTagType;
use OpenStudio\CmsBundle\Page\PageTagColor;
use OpenStudio\CmsBundle\Page\PageTagExistsException;
use OpenStudio\CmsBundle\Page\PageTagName;
use OpenStudio\CmsBundle\Page\PageTagRepository;
use OpenStudio\CmsBundle\Page\Storage\StoredTag;
use OpenStudio\CmsBundle\Security\AccessLevel;
use OpenStudio\CmsBundle\Security\CmsResources;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use TheliaCMS\Http\Admin\AdminControllerSupport;
use TheliaCMS\Page\PageTagWriter;
use Twig\Environment;

/**
 * The tags of the site: the labels a page may carry, one each.
 *
 * Under /admin/cms/tags, which CmsAdminGuard holds to the page permission:
 * whoever may edit a page may manage its labels.
 */
#[Route('/admin/cms/tags', name: 'admin.cms.tags.')]
final readonly class CmsTagAdminController
{
    private const string LIST_TEMPLATE = '@TheliaCMSModule/backOffice/default-twig/tags/list.html.twig';
    private const string EDIT_TEMPLATE = '@TheliaCMSModule/backOffice/default-twig/tags/edit.html.twig';

    public function __construct(
        private Environment $twig,
        private FormFactoryInterface $forms,
        private UrlGeneratorInterface $urls,
        private AdminControllerSupport $support,
        private PageTagRepository $tags,
        private PageTagWriter $writer,
    ) {
    }

    #[Route('', name: 'list', methods: ['GET', 'POST'])]
    public function list(Request $request): Response
    {
        $form = $this->forms->create(PageTagType::class, null, [
            'action' => $this->urls->generate('admin.cms.tags.list'),
        ]);

        $form->handleRequest($request);

        // The right is checked on any submission, before the form is read: a
        // profile that may only look gets a refusal, not a validation error.
        if ($form->isSubmitted()) {
            $this->denyUnless(AccessLevel::Create);
        }

        if ($form->isSubmitted() && $form->isValid()) {
            $added = $this->add($request, $form);

            if (null !== $added) {
                return $added;
            }
        }

        $rows = [];
        $pageCounts = $this->tags->pageCountsByTag();

        foreach ($this->tags->all() as $tag) {
            $color = PageTagColor::fromStored($tag->color, $tag->textColor);
            $rows[] = [
                'id' => $tag->id,
                'name' => $tag->name,
                'badge' => PageTagColor::badgeClassOf($color),
                'badge_style' => PageTagColor::badgeStyleOf($color),
                'pages' => $pageCounts[$tag->id] ?? 0,
            ];
        }

        return new Response($this->twig->render(self::LIST_TEMPLATE, [
            'tags' => $rows,
            'form' => $form->createView(),
            'may_create' => $this->support->isGranted(CmsResources::PAGE, AccessLevel::Create),
            'may_update' => $this->support->isGranted(CmsResources::PAGE, AccessLevel::Update),
            'may_delete' => $this->support->isGranted(CmsResources::PAGE, AccessLevel::Delete),
        ]));
    }

    #[Route('/{id}', name: 'edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(Request $request, int $id): Response
    {
        $tag = $this->tagOrFail($id);

        $form = $this->forms->create(PageTagType::class, ['name' => $tag->name, 'color' => PageTagColor::fromStored($tag->color, $tag->textColor)], [
            'action' => $this->urls->generate('admin.cms.tags.edit', ['id' => $id]),
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted()) {
            $this->denyUnless(AccessLevel::Update);
        }

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->writer->rename($tag, (string) $form->get('name')->getData());
                $this->writer->recolor($tag, $form->get('color')->getData());
                $this->support->flash($request, 'success', $this->support->translate('The tag has been saved.'));

                return $this->backToList();
            } catch (PageTagExistsException) {
                $form->get('name')->addError(new FormError($this->support->translate('A tag with this name exists already.')));
            }
        }

        return new Response($this->twig->render(self::EDIT_TEMPLATE, [
            'tag' => ['id' => $id, 'name' => $tag->name, 'pages' => $this->tags->countPagesOf($tag)],
            'form' => $form->createView(),
        ]));
    }

    #[Route('/{id}/delete', name: 'delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(Request $request, int $id): Response
    {
        $this->denyUnless(AccessLevel::Delete);

        $detached = $this->writer->delete($this->tagOrFail($id));

        $this->support->flash($request, 'success', 0 === $detached
            ? $this->support->translate('The tag has been deleted.')
            : $this->support->translate('The tag has been deleted; %count% page(s) no longer carry one.', ['%count%' => $detached]));

        return $this->backToList();
    }

    private function add(Request $request, FormInterface $form): ?RedirectResponse
    {
        $name = PageTagName::normalize((string) $form->get('name')->getData());

        if (null !== $this->tags->findByName($name)) {
            $form->get('name')->addError(new FormError($this->support->translate('A tag with this name exists already.')));

            return null;
        }

        $this->writer->add($name, $form->get('color')->getData());
        $this->support->flash($request, 'success', $this->support->translate('The tag has been added.'));

        return $this->backToList();
    }

    private function tagOrFail(int $id): StoredTag
    {
        $tag = $this->tags->find($id);

        if (!$tag instanceof StoredTag) {
            throw new NotFoundHttpException();
        }

        return $tag;
    }

    private function backToList(): RedirectResponse
    {
        return $this->support->redirect('admin.cms.tags.list');
    }

    private function denyUnless(AccessLevel $access): void
    {
        $this->support->denyUnless(CmsResources::PAGE, $access, 'You are not allowed to change CMS pages.');
    }
}

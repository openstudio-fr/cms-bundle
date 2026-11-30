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

namespace TheliaCMS\Script\Admin;

use OpenStudio\CmsBundle\Consent\ConsentSettings;
use OpenStudio\CmsBundle\Http\Admin\AdminControllerSupport;
use OpenStudio\CmsBundle\Script\Admin\CmsScriptRepository;
use OpenStudio\CmsBundle\Script\Admin\CmsScriptType;
use OpenStudio\CmsBundle\Script\Admin\ConsentSettingsType;
use OpenStudio\CmsBundle\Script\ScriptPlacement;
use OpenStudio\CmsBundle\Script\Storage\ScriptRows;
use OpenStudio\CmsBundle\Script\Storage\ScriptValues;
use OpenStudio\CmsBundle\Script\Storage\StoredScript;
use OpenStudio\CmsBundle\Security\AccessLevel;
use OpenStudio\CmsBundle\Security\AdministratorAccess;
use OpenStudio\CmsBundle\Security\CmsResources;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use TheliaCMS\Page\Admin\CmsActivityLog;
use Twig\Environment;

/**
 * Third-party snippets and the consent platform that gates them.
 *
 * Behind the custom-code permission rather than the settings one: whoever can
 * paste a script tag onto every page of the site can do anything a visitor's
 * browser can do, which is not a permission an editor of pages needs.
 */
#[Route('/admin/cms/scripts', name: 'admin.cms.scripts.')]
final readonly class CmsScriptAdminController
{
    private const string LIST_TEMPLATE = '@TheliaCMSModule/backOffice/default-twig/scripts/list.html.twig';
    private const string EDIT_TEMPLATE = '@TheliaCMSModule/backOffice/default-twig/scripts/edit.html.twig';

    public function __construct(
        private Environment $twig,
        private FormFactoryInterface $forms,
        private UrlGeneratorInterface $urls,
        private AdministratorAccess $access,
        private AdminControllerSupport $support,
        private CmsScriptRepository $scripts,
        private ScriptRows $rows,
        private ConsentSettings $consent,
        private CmsActivityLog $activityLog,
    ) {
    }

    #[Route('', name: 'list', methods: ['GET', 'POST'])]
    public function list(Request $request): Response
    {
        $form = $this->forms->create(ConsentSettingsType::class, [
            'clientId' => $this->consent->clientId(),
            'cookiesVersion' => $this->consent->cookiesVersion(),
            'consentMap' => json_encode($this->consent->consentMap(), \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES),
        ], ['action' => $this->urls->generate('admin.cms.scripts.list')]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->denyUnless(AccessLevel::Update);

            $data = $form->getData();
            $this->consent->save($data['clientId'], $data['cookiesVersion'], $data['consentMap']);
            $this->activityLog->record('UPDATE', 0, 'CMS consent settings saved', CmsResources::CUSTOM_CODE);
            $this->flash($request, 'success', 'Settings saved.');

            return $this->support->redirect('admin.cms.scripts.list');
        }

        $labels = [];
        $help = [];

        foreach (ScriptPlacement::cases() as $placement) {
            $labels[$placement->value] = $placement->label();
            $help[$placement->value] = $placement->help();
        }

        return new Response($this->twig->render(self::LIST_TEMPLATE, [
            'scripts' => $this->scripts->byPlacement(),
            'placement_labels' => $labels,
            'placement_help' => $help,
            'consent_form' => $form->createView(),
            'consent_configured' => $this->consent->isConfigured(),
            'may_write' => $this->support->isGranted(CmsResources::CUSTOM_CODE, AccessLevel::Update),
        ]));
    }

    #[Route('/new', name: 'create', methods: ['GET', 'POST'], priority: 1)]
    public function create(Request $request): Response
    {
        $this->denyUnless(AccessLevel::Create);

        return $this->editScript($request, null);
    }

    #[Route('/{id}', name: 'edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(Request $request, int $id): Response
    {
        return $this->editScript($request, $this->scriptOrFail($id));
    }

    #[Route('/{id}/delete', name: 'delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(Request $request, int $id): Response
    {
        $this->denyUnless(AccessLevel::Delete);

        $script = $this->scriptOrFail($id);
        $title = $script->title;
        $this->rows->remove($id);

        $this->activityLog->record('DELETE', $id, \sprintf('CMS script "%s" deleted', $title), CmsResources::CUSTOM_CODE);
        $this->flash($request, 'success', 'The snippet has been removed.');

        return $this->support->redirect('admin.cms.scripts.list');
    }

    private function editScript(Request $request, ?StoredScript $script): Response
    {
        $isNew = null === $script;

        $form = $this->forms->create(CmsScriptType::class, [
            'title' => $script?->title,
            'placement' => $script->placement ?? ScriptPlacement::Head->value,
            'consentCategory' => $script?->consentCategory,
            'content' => $script?->content,
            'note' => $script?->note,
            'active' => $script->active ?? false,
        ], [
            'action' => null === $script
                ? $this->urls->generate('admin.cms.scripts.create')
                : $this->urls->generate('admin.cms.scripts.edit', ['id' => $script->id]),
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->denyUnless($isNew ? AccessLevel::Create : AccessLevel::Update);
            $data = $form->getData();
            $id = $this->save($script, $data);

            $this->activityLog->record(
                $isNew ? 'CREATE' : 'UPDATE',
                $id,
                \sprintf('CMS script "%s" saved', (string) $data['title']),
                CmsResources::CUSTOM_CODE,
            );
            $this->flash($request, 'success', 'The snippet has been saved.');

            return $this->support->redirect('admin.cms.scripts.list');
        }

        return new Response($this->twig->render(self::EDIT_TEMPLATE, [
            'script' => $isNew ? null : $script,
            'form' => $form->createView(),
            'consent_configured' => $this->consent->isConfigured(),
            'known_vendors' => array_keys($this->consent->consentMap()),
            'may_write' => $this->support->isGranted(CmsResources::CUSTOM_CODE, $isNew ? AccessLevel::Create : AccessLevel::Update),
        ]));
    }

    /**
     * @param array<string, mixed> $data
     */
    private function save(?StoredScript $script, array $data): int
    {
        $adminId = $this->access->administratorId();
        $values = new ScriptValues(
            (string) $data['title'],
            ScriptPlacement::fromStorage($data['placement'])->value,
            trim((string) $data['consentCategory']) ?: null,
            (bool) $data['active'],
            (string) $data['content'],
            trim((string) $data['note']) ?: null,
        );

        if (null === $script) {
            return $this->rows->add($values, $adminId);
        }

        $this->rows->change($script->id, $values, $adminId);

        return $script->id;
    }

    private function scriptOrFail(int $id): StoredScript
    {
        $script = $this->scripts->find($id);

        if (!$script instanceof StoredScript) {
            throw new NotFoundHttpException();
        }

        return $script;
    }

    private function denyUnless(AccessLevel $access): void
    {
        $this->support->denyUnless(CmsResources::CUSTOM_CODE, $access, 'You are not allowed to change the scripts of this site.');
    }

    private function flash(Request $request, string $type, string $message): void
    {
        $this->support->flash($request, $type, $this->support->translate($message));
    }
}

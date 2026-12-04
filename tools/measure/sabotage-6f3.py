#!/usr/bin/env python3
"""Sabotage campaign of lot 6F3 (the component screens and the component preview on both hosts).

Each mutation: (id, file, old text, new text, label, sides). Applied alone, the filtered suite of each side run, the file
restored (a `.keep` copy is made first and put back in a `finally`, at exit and on a signal).

  sabotage-6f3.py --check                       every old text exists exactly once, no .keep is left
  sabotage-6f3.py --side thelia|demo|unit [--set narrow|wide] [--only id,id] [--tag second]
                                                result lines in var/measure/sabotage-6f3-<side>[.wide][.<tag>].out

The suites run through `ddev exec` in the host directory, given by `--host <dir>` or the environment variable
CMS_HOST_DIR (needed by `--side`, not by `--check`).

One suite at a time: never run two sides at once (they share the test database and the caches).
"""
import argparse
import atexit
import glob
import os
import re
import shlex
import signal
import subprocess
import sys
import time

ROOT = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
# The Thelia install that runs the suites (the bundle sits in its local/modules/TheliaCMS): --host or CMS_HOST_DIR.
HOST = os.environ.get('CMS_HOST_DIR', '')
OUT = os.path.join(ROOT, 'var/measure')

THELIA = {
    'narrow': 'ComponentScreenContractTest|ComponentPreviewContractTest|EditorScreensBytesTest|ComponentSaveTest',
    'wide': 'ComponentScreenContractTest|ComponentPreviewContractTest|EditorScreensBytesTest|ComponentSaveTest|ComponentScreenTest|SiteComponentScreenTest|ComponentPrototypeScreenTest|ComponentCompositionTest|ComponentPreviewTest|AiDegradedModeScreenTest|ContentScreenContractTest',
}
DEMO = {
    'narrow': 'ComponentScreenTest|ComponentPreviewTest',
    'wide': 'Admin|Preview',
}
UNIT = {
    'narrow': 'ComponentPreviewFrameTest',
    'wide': 'ComponentPreviewFrameTest|ComponentPreviewLinkTest',
}

CA = 'src/Component/Admin/CmsComponentAdminController.php'
CS = 'src/Component/Admin/CmsComponentScreenController.php'
SC = 'src/Component/Admin/CmsSiteComponentController.php'
TP = 'src/Component/Admin/ComponentToPageController.php'
PV = 'src/Preview/ComponentPreviewController.php'
SG = 'Generation/Component/Admin/SiteComponentGenerationController.php'
TL = 'templates/backOffice/default-twig/components/list.html.twig'
TS = 'templates/backOffice/default-twig/components/show.html.twig'
TN = 'templates/backOffice/default-twig/components/site/new.html.twig'
TC = 'templates/backOffice/default-twig/components/site/candidate.html.twig'
ROUTES = 'src/Symfony/SymfonyRoutes.php'
SERVICES = 'src/Symfony/SymfonyServices.php'

T, D, U = 'thelia', 'demo', 'unit'
TD = (T, D)

M = []


def m(id, file, old, new, label, sides=TD):
    M.append((id, file, old, new, label, tuple(sides)))


GUARD = "cms_route_exists('admin.cms.components.site.generate')"

# ---- CmsComponentAdminController: the list and the switch
m('CA-right', CA, "        $this->support->denyUnless(CmsResources::SETTINGS, AccessLevel::Update, 'You are not allowed to change the components offered to the generator.');\n", '', 'putting a component away takes no right')
m('CA-right-view', CA, "$this->support->denyUnless(CmsResources::SETTINGS, AccessLevel::Update, 'You are not allowed to change", "$this->support->denyUnless(CmsResources::SETTINGS, AccessLevel::View, 'You are not allowed to change", 'putting a component away asks only the view')
m('CA-404', CA, "        if (null === $definition) {\n            throw new NotFoundHttpException();\n        }\n", '', 'a name the catalogue does not hold can be put away')
m('CA-400', CA, "        if (!$this->availability->canBeDisabled($name)) {\n            throw new BadRequestHttpException", "        if (false) {\n            throw new BadRequestHttpException", 'free text can be put away')
m('CA-flip', CA, "$offered = '1' === (string) $request->request->get('offered', '');", "$offered = '1' !== (string) $request->request->get('offered', '');", 'the switch writes the opposite')
m('CA-write', CA, "        $this->availability->setOffered($name, $offered);\n", '', 'the switch writes nothing')
m('CA-redirect', CA, "        return $this->support->redirect('admin.cms.components.list');\n    }\n\n    private static function origin", "        return $this->support->redirect('admin.cms.components.show', ['name' => $name]);\n    }\n\n    private static function origin", 'the switch answers to the page of the component')
m('CA-flash', CA, "$this->support->flash($request, 'success', $this->support->translate(\n            $offered ?", "$this->support->flash($request, 'info', $this->support->translate(\n            $offered ?", 'the switch flashes info')
m('CA-flash-text', CA, "$offered ? '\"%label%\" is offered to the generator again.' : '\"%label%\" is no longer", "$offered ? '\"%label%\" is no longer offered to the generator.' : '\"%label%\" is no longer", 'the switch says the wrong thing when it is switched on')
m('CA-may-update', CA, "'may_update' => $this->support->isGranted(CmsResources::SETTINGS, AccessLevel::Update),", "'may_update' => true,", 'the list offers the switch to whoever only reads')
m('CA-offered', CA, "'offered' => !$prototype && ($this->availability->isOffered($name) || !$this->availability->canBeDisabled($name)),", "'offered' => true,", 'every component is listed as offered')
m('CA-may-disable', CA, "'may_disable' => !$prototype && $this->availability->canBeDisabled($name),", "'may_disable' => true,", 'free text has a live switch')
m('CA-prototype', CA, "$prototype = $definition instanceof SiteComponentSection && $definition->prototype;", "$prototype = false;", 'a prototype is listed as offered')
m('CA-pages', CA, "'pages' => $pageCounts[$name] ?? 0,", "'pages' => 0,", 'no component is held by a page')
m('CA-sort', CA, "        usort($components, static fn (array $left, array $right): int => $rank[$left['origin']] <=> $rank[$right['origin']]);\n", '', 'the rows keep the order of the catalogue')
m('CA-origin-site', CA, "            $definition instanceof SiteComponentSection => 'site',\n", "            $definition instanceof SiteComponentSection => 'module',\n", 'a component of the site is listed as a module one')
m('CA-origin-theme', CA, "            $definition instanceof ThemeComponentSection => 'theme',\n", "            $definition instanceof ThemeComponentSection => 'module',\n", 'a component of the theme is listed as a module one')
m('CA-origin-partial', CA, "            $definition instanceof PartialSection => 'partial',\n", "            $definition instanceof PartialSection => 'module',\n", 'a partial is listed as a module component')
m('CA-counts', CA, "            $originCounts[$origin] = $counts[$origin] ?? 0;", "            $originCounts[$origin] = 0;", 'the filter buttons count nothing')
m('CA-route-prefix', CA, "#[Route('/admin/cms/components', name: 'admin.cms.components.')]\nfinal readonly class CmsComponentAdminController", "#[Route('/admin/cms/componentz', name: 'admin.cms.components.')]\nfinal readonly class CmsComponentAdminController", 'the list is at another address')
m('CA-switch-get', CA, "#[Route('/availability', name: 'availability', methods: ['POST'])]", "#[Route('/availability', name: 'availability', methods: ['GET', 'POST'])]", 'the switch answers a GET')
m('CA-toolkit', CA, "'toolkit_url' => $this->toolkit->url(),", "'toolkit_url' => null,", 'the list offers no toolkit')

# ---- CmsComponentScreenController: the page of a component
m('CS-404', CS, "$definition = $this->catalog->find($name) ?? throw new NotFoundHttpException();", "$definition = $this->catalog->find($name) ?? $this->catalog->find('cms:richtext') ?? throw new NotFoundHttpException();", 'a name the catalogue does not hold shows free text')
m('CS-locale-request', CS, "$locale = 1 === preg_match('/^[a-z]{2}_[A-Z]{2}$/', $request->getLocale()) ? $request->getLocale() : $this->languages->edited($request)->locale;", "$locale = $request->getLocale();", 'the frame is drawn in the bare language of a Symfony request')
m('CS-locale-edited', CS, "$locale = 1 === preg_match('/^[a-z]{2}_[A-Z]{2}$/', $request->getLocale()) ? $request->getLocale() : $this->languages->edited($request)->locale;", "$locale = $this->languages->edited($request)->locale;", 'the frame is always drawn in the language being edited')
m('CS-offered-pages', CS, "$offeredToPages = isset($this->catalog->offered()[$name]);", "$offeredToPages = true;", 'a component put away is offered to pages')
m('CS-default-language', CS, "$defaultLanguage = \\in_array($locale, array_column($languages, 'locale'), true) ? $locale : ($languages[0]['locale'] ?? null);", "$defaultLanguage = $languages[0]['locale'] ?? null;", 'the first language is chosen, not the one of the frame')
m('CS-default-language-always', CS, "$defaultLanguage = \\in_array($locale, array_column($languages, 'locale'), true) ? $locale : ($languages[0]['locale'] ?? null);", "$defaultLanguage = $locale;", 'the language of the frame is chosen even when the site does not have it')
m('CS-languages-active', CS, "$this->languages->active());", "$this->languages->all());", 'the switched off languages are offered')
m('CS-may-add', CS, "'may_add_to_page' => null !== $controls && $offeredToPages && $this->support->isGranted(CmsResources::PAGE, AccessLevel::Update),", "'may_add_to_page' => null !== $controls && $offeredToPages,", 'the form that adds to a page is offered to whoever may not change pages')
m('CS-may-add-offered', CS, "'may_add_to_page' => null !== $controls && $offeredToPages &&", "'may_add_to_page' => null !== $controls &&", 'the form that adds to a page is offered for a component not offered to pages')
m('CS-may-add-controls', CS, "'may_add_to_page' => null !== $controls && $offeredToPages &&", "'may_add_to_page' => $offeredToPages &&", 'the form that adds to a page is offered without controls')
m('CS-frame-locale', CS, "'frame_locale' => $locale,", "'frame_locale' => 'en',", 'the pickers name the pages in a bare language')
m('CS-pages', CS, "$pages = $this->usage->pageCounts()[$name] ?? 0;", "$pages = 0;", 'a component a page holds is not counted on its page')
m('CS-prototype', CS, "$prototype = SiteComponentRepository::STATUS_DRAFT === $this->components->status($code);", "$prototype = false;", 'a prototype is not told')
m('CS-offered', CS, "'offered' => !$prototype && $this->availability->isOffered($name),", "'offered' => true,", 'a site component put away is told offered')
m('CS-may-make', CS, "                'may_make' => $this->permission->mayMake(),\n", "                'may_make' => true,\n", 'the gestures on a component are offered to whoever may not make one')
m('CS-may-ask', CS, "                'may_ask' => $this->permission->mayAsk(),\n            ] + $parameters;", "                'may_ask' => true,\n            ] + $parameters;", 'the generator is offered on a component to whoever may not ask it')
m('CS-in-place', CS, "'in_place' => $this->components->generationOf($code),", "'in_place' => null,", 'the version in place is not marked')
m('CS-history', CS, "'history' => $this->candidates->history($this->components->idOf($code)),", "'history' => [],", 'the history of a component is empty')
m('CS-callers', CS, "'callers' => $this->callers->of($code),", "'callers' => [],", 'nobody draws the component')
m('CS-preview-url', CS, "'preview_url' => $this->previews->section($name, $locale),", "'preview_url' => $this->previews->section($name, 'en_US'),", 'the frame is signed for another language')
m('CS-catch', CS, "        } catch (InvalidDocumentException) {\n            $controls = null;", "        } catch (InvalidDocumentException $exception) {\n            throw $exception;", 'a sample the component refuses is a 500')
m('CS-route-colon', CS, "requirements: ['name' => '[A-Za-z0-9:_-]+']", "requirements: ['name' => '[A-Za-z0-9_-]+']", 'a component of the module has no page (the colon leaves the pattern)')

# ---- CmsSiteComponentController
m('SC-new-ask', SC, "            'may_ask' => $this->permission->mayAsk(),\n        ]);\n    }\n\n    #[Route('/candidates/{id}', name: 'candidate'", "            'may_ask' => true,\n        ]);\n    }\n\n    #[Route('/candidates/{id}', name: 'candidate'", 'the screen of a new component offers the generator to whoever may not ask it')
m('SC-candidate-404', SC, "        $candidate = $this->candidates->find($id) ?? throw new NotFoundHttpException();\n        $kept = $candidate->componentId", "        $candidate = $this->candidates->find($id) ?? $this->candidates->find(1) ?? throw new NotFoundHttpException();\n        $kept = $candidate->componentId", 'an unknown candidate shows another')
m('SC-frame-locale', SC, "return 1 === preg_match('/^[a-z]{2}_[A-Z]{2}$/', $request->getLocale()) ? $request->getLocale() : $this->languages->edited($request)->locale;", "return $request->getLocale();", 'a candidate is drawn in the bare language of a Symfony request')
m('SC-candidate-preview', SC, "'preview_url' => null === $candidate->component ? null : $this->previews->candidate($candidate->logId, $this->frameLocale($request)),", "'preview_url' => null,", 'a candidate has no preview')
m('SC-kept-code', SC, "            'kept_code' => $kept,\n", "            'kept_code' => null,\n", 'a candidate does not know the component it was kept as')
m('SC-in-place', SC, "'in_place' => null !== $kept && $this->components->generationOf($kept) === $candidate->logId,", "'in_place' => false,", 'the candidate in place is not told')
m('SC-pages', SC, "'pages' => null === $kept ? 0 : ($this->usage->pageCounts()['Site:'.$kept] ?? 0),", "'pages' => 0,", 'a candidate does not count the pages of its component')
m('SC-may-make-candidate', SC, "            'may_make' => $this->mayMake(),\n            'may_ask' => $this->permission->mayAsk(),\n            'failed'", "            'may_make' => true,\n            'may_ask' => $this->permission->mayAsk(),\n            'failed'", 'the candidate offers keeping to whoever may not make a component')
m('SC-failed', SC, "'failed' => GenerationHistory::STATUS_DONE !== $candidate->status,", "'failed' => false,", 'a call that failed is not told')
m('SC-existing-link', SC, "'existing_code' => null !== $existingCode && null !== $this->components->find($existingCode) ? $existingCode : null,", "'existing_code' => $existingCode,", 'a link to a component that is gone')
m('SC-keep-right', SC, "    public function keep(int $id, Request $request): Response\n    {\n        $this->denyUnlessMayMake();\n", "    public function keep(int $id, Request $request): Response\n    {\n", 'keeping a version takes no right')
m('SC-keep-404', SC, "        $candidate = $this->candidates->find($id) ?? throw new NotFoundHttpException();\n        $screen", "        $candidate = $this->candidates->find($id) ?? $this->candidates->find(1) ?? throw new NotFoundHttpException();\n        $screen", 'an unknown candidate is kept as another')
m('SC-keep-nocomponent', SC, "        if (null === $candidate->component) {\n            throw new NotFoundHttpException();\n        }\n\n        $replacing", "        $replacing", 'a call that wrote no component is kept')
m('SC-keep-breakage', SC, "if ([] !== $breakages = [...$this->pagesUsing->breakages($component, $schema), ...$this->callers->breakages($component, $schema)]) {", "if (false) {", 'a version that breaks a page is kept')
m('SC-keep-callers', SC, "[...$this->pagesUsing->breakages($component, $schema), ...$this->callers->breakages($component, $schema)]", "[...$this->pagesUsing->breakages($component, $schema)]", 'a version that breaks a component that draws it is kept')
m('SC-keep-pages-breakage', SC, "[...$this->pagesUsing->breakages($component, $schema), ...$this->callers->breakages($component, $schema)]", "[...$this->callers->breakages($component, $schema)]", 'a version that breaks a page is kept when no component draws it')
m('SC-keep-new-check', SC, "            if (null !== $replacing) {\n                $schema = $this->props->read($component->props);", "            if (false) {\n                $schema = $this->props->read($component->props);", 'the pages are not checked when a version is kept')
m('SC-keep-status', SC, "$this->components->save($component, SiteComponentRepository::STATUS_READY, $replacing, $candidate->logId);", "$this->components->save($component, SiteComponentRepository::STATUS_DRAFT, $replacing, $candidate->logId);", 'a kept version is a prototype')
m('SC-keep-generation', SC, "$this->components->save($component, SiteComponentRepository::STATUS_READY, $replacing, $candidate->logId);", "$this->components->save($component, SiteComponentRepository::STATUS_READY, $replacing, null);", 'the call a version came from is not kept')
m('SC-keep-reset', SC, "            $this->catalog->reset();\n        } catch (InvalidSiteComponentException $exception) {\n            $this->support->flash($request, 'danger', implode(' ', $exception->problems));\n\n            return $screen;", "        } catch (InvalidSiteComponentException $exception) {\n            $this->support->flash($request, 'danger', implode(' ', $exception->problems));\n\n            return $screen;", 'the catalogue is not reset after a version is kept')
m('SC-keep-attach', SC, "            $this->candidates->attach([$candidate->logId], $componentId);\n", "", 'the call of a new component is not filed under it')
m('SC-keep-redraw', SC, "[$rendered, $left] = $this->renderDraftsUsing($component->name());", "[$rendered, $left] = [0, []];", 'the drafts are not drawn again with the version kept')
m('SC-keep-left', SC, "            if ([] !== $left) {\n                $this->support->flash($request, 'warning'", "            if (false) {\n                $this->support->flash($request, 'warning'", 'the drafts left as they were are not named')
m('SC-keep-danger', SC, "        } catch (InvalidSiteComponentException $exception) {\n            $this->support->flash($request, 'danger', implode(' ', $exception->problems));\n\n            return $screen;", "        } catch (InvalidSiteComponentException $exception) {\n            return $screen;", 'a refused version says nothing')
m('SC-keep-redirect', SC, "        return $this->support->redirect('admin.cms.components.show', ['name' => 'Site:'.$component->code]);", "        return $this->support->redirect('admin.cms.components.list');", 'keeping a version answers to the list')
m('SC-old-address', SC, "Response::HTTP_MOVED_PERMANENTLY);", "Response::HTTP_FOUND);", 'the old address redirects for a while')
m('SC-old-target', SC, "['name' => 'Site:'.$component]), Response::HTTP_MOVED_PERMANENTLY", "['name' => $component]), Response::HTTP_MOVED_PERMANENTLY", 'the old address leads to a name with no prefix')
m('SC-promote-right', SC, "    public function promote(string $component, Request $request): Response\n    {\n        $this->denyUnlessMayMake();\n", "    public function promote(string $component, Request $request): Response\n    {\n", 'promoting takes no right')
m('SC-promote-404', SC, "        $kept = $this->components->find($component) ?? throw new NotFoundHttpException();\n\n        if (SiteComponentRepository::STATUS_DRAFT", "        $kept = $this->components->find($component);\n\n        if (SiteComponentRepository::STATUS_DRAFT", 'promoting an unknown code is accepted')
m('SC-promote-write', SC, "            $this->components->promote($component);\n", '', 'promoting writes nothing')
m('SC-promote-ready', SC, "        if (SiteComponentRepository::STATUS_DRAFT === $this->components->status($component)) {\n            $this->components->promote", "        if (true) {\n            $this->components->promote", 'promoting a kept component says it again')
m('SC-sample-right', SC, "    public function sample(string $component, Request $request): Response\n    {\n        $this->denyUnlessMayMake();\n", "    public function sample(string $component, Request $request): Response\n    {\n", 'rewriting the example takes no right')
m('SC-sample-404', SC, "        $kept = $this->components->find($component) ?? throw new NotFoundHttpException();\n        $status", "        $kept = $this->components->find($component);\n        $status", 'an unknown code has its example rewritten')
m('SC-sample-read', SC, "$sample = $this->typedProps->read($request, $definition);", "$sample = $kept->sample;", 'the example is not the props typed')
m('SC-sample-catch', SC, "} catch (InvalidDocumentException|InvalidSiteComponentException $exception) {", "} catch (InvalidSiteComponentException $exception) {", 'props the component refuses are a 500')
m('SC-sample-status', SC, "$this->components->save($changed, $status, $kept->code, $this->components->generationOf($kept->code));", "$this->components->save($changed, SiteComponentRepository::STATUS_READY, $kept->code, $this->components->generationOf($kept->code));", 'a prototype stops being one when its example changes')
m('SC-sample-generation', SC, "$this->components->save($changed, $status, $kept->code, $this->components->generationOf($kept->code));", "$this->components->save($changed, $status, $kept->code, null);", 'the call in place is forgotten when the example changes')
m('SC-sample-reset', SC, "        $this->catalog->reset();\n        $this->support->flash($request, 'success', $this->support->translate('The values typed are now", "        $this->support->flash($request, 'success', $this->support->translate('The values typed are now", 'the catalogue keeps the old example')
m('SC-sample-redirect', SC, "        return $this->support->redirect('admin.cms.components.show', ['name' => $kept->name()]);\n    }\n\n    /**\n     * A component copied", "        return $this->support->redirect('admin.cms.components.list');\n    }\n\n    /**\n     * A component copied", 'the example answers to the list')
m('SC-copy-right', SC, "    public function copy(string $component, Request $request): Response\n    {\n        $this->denyUnlessMayMake();\n", "    public function copy(string $component, Request $request): Response\n    {\n", 'copying takes no right')
m('SC-copy-404', SC, "        $source = $this->components->find($component) ?? throw new NotFoundHttpException();\n        $code", "        $source = $this->components->find($component);\n        $code", 'copying an unknown code is accepted')
m('SC-copy-status', SC, "$this->components->save($copy, SiteComponentRepository::STATUS_DRAFT);", "$this->components->save($copy, SiteComponentRepository::STATUS_READY);", 'a copy is offered to everybody')
m('SC-copy-css', SC, "$source->sample, $source->template, $source->css, $source->provenance));\n            $this->components->save($copy", "$source->sample, $source->template, '', $source->provenance));\n            $this->components->save($copy", 'a copy loses the stylesheet')
m('SC-copy-template', SC, "$source->sample, $source->template, $source->css, $source->provenance));\n            $this->components->save($copy", "$source->sample, '<p></p>', $source->css, $source->provenance));\n            $this->components->save($copy", 'a copy loses the template')
m('SC-copy-sample', SC, "$source->props, $source->sample, $source->template, $source->css, $source->provenance));\n            $this->components->save($copy", "$source->props, [], $source->template, $source->css, $source->provenance));\n            $this->components->save($copy", 'a copy loses the example')
m('SC-copy-danger', SC, "            $this->support->flash($request, 'danger', implode(' ', $exception->problems));\n\n            return $this->support->redirect('admin.cms.components.show', ['name' => 'Site:'.$source->code]);", "            return $this->support->redirect('admin.cms.components.show', ['name' => 'Site:'.$source->code]);", 'a refused copy says nothing')
m('SC-copy-redirect', SC, "        return $this->support->redirect('admin.cms.components.show', ['name' => 'Site:'.$copy->code]);", "        return $this->support->redirect('admin.cms.components.show', ['name' => 'Site:'.$source->code]);", 'a copy answers to its source')
m('SC-delete-right', SC, "    public function delete(string $component, Request $request): Response\n    {\n        $this->denyUnlessMayMake();\n", "    public function delete(string $component, Request $request): Response\n    {\n", 'deleting takes no right')
m('SC-delete-404', SC, "        $kept = $this->components->find($component) ?? throw new NotFoundHttpException();\n        $pages", "        $kept = $this->components->find($component);\n        $pages", 'deleting an unknown code is accepted')
m('SC-delete-pages', SC, "        if ($pages > 0) {\n            $this->support->flash", "        if (false) {\n            $this->support->flash", 'a component a page holds is deleted')
m('SC-delete-callers', SC, "if ([] !== $callers = $this->callers->of($component)) {", "if (false) {", 'a component another draws is deleted')
m('SC-delete-write', SC, "        $this->components->delete($component);\n", '', 'deleting deletes nothing')
m('SC-delete-offered', SC, "        $this->availability->setOffered($kept->name(), true);\n", '', 'a component put away and deleted leaves its name in the list')
m('SC-delete-redirect', SC, "'\"%label%\" is deleted.', ['%label%' => $kept->label]));\n\n        return $this->support->redirect('admin.cms.components.list');", "'\"%label%\" is deleted.', ['%label%' => $kept->label]));\n\n        return $this->support->redirect('admin.cms.components.show', ['name' => 'Site:'.$component]);", 'deleting answers to a page that is gone')
m('SC-delete-pages-redirect', SC, "'%count%' => $pages]));\n\n            return $this->support->redirect('admin.cms.components.show', ['name' => 'Site:'.$component]);", "'%count%' => $pages]));\n\n            return $this->support->redirect('admin.cms.components.list');", 'a refused deletion answers to the list')
m('SC-make-guard', SC, "        if (!$this->mayMake()) {\n            throw new AccessDeniedHttpException", "        if (false) {\n            throw new AccessDeniedHttpException", 'no gesture takes the right to make a component')
m('SC-make-permission', SC, "        return $this->permission->mayMake();\n    }", "        return true;\n    }", 'every gesture and the candidate screen take it that the right is held')
m('SC-route-prefix', SC, "#[Route('/admin/cms/components/site', name: 'admin.cms.components.site.')]\nfinal readonly class CmsSiteComponentController", "#[Route('/admin/cms/components/sites', name: 'admin.cms.components.site.')]\nfinal readonly class CmsSiteComponentController", 'the gestures are at another address')

# ---- ComponentToPageController
m('TP-right', TP, "        $this->actions->denyUnlessMayChange();\n\n        $definition", "        $definition", 'adding to a page takes no right')
m('TP-404', TP, "$definition = $this->catalog->find($name) ?? throw new NotFoundHttpException();", "$definition = $this->catalog->find($name) ?? $this->catalog->find('cms:richtext') ?? throw new NotFoundHttpException();", 'an unknown component is added as free text')
m('TP-props-catch', TP, "        } catch (InvalidDocumentException $exception) {\n            return $this->backToComponent($request, $name, $exception->translated($this->translator));", "        } catch (InvalidDocumentException $exception) {\n            throw $exception;", 'props the component refuses are a 500')
m('TP-props-read', TP, "$props = $this->typedProps->read($request, $definition);", "$props = $definition->normalizeProps($definition->sample());", 'the section is added with the sample, not the props typed')
m('TP-locale-read', TP, "$locale = $request->request->getString('language');", "$locale = '';", 'the language posted is ignored')
m('TP-locale-query', TP, "$request->duplicate(query: '' !== $locale ? [EditedLocale::PARAMETER => $locale] : [])", "$request->duplicate(query: [])", 'the language is not given to the lookup of the page')
m('TP-page-id', TP, "ctype_digit($page) ? (int) $page : 0)", "0)", 'the page posted is ignored')
m('TP-empty-page', TP, "$page = $request->request->getString('page');", "$page = (string) $request->request->getInt('page');", 'a page left empty answers 400 again (the fix undone)')
m('TP-resolve-catch', TP, "        } catch (NotFoundHttpException) {\n            return $this->backToComponent", "        } catch (\\DomainException) {\n            return $this->backToComponent", 'a page that does not exist is a 404')
m('TP-resolve-message', TP, "[$this->support->translate('This page does not exist: choose one in the list.')]", "[]", 'a page that does not exist is refused without a word')
m('TP-locale-check', TP, "if ('' !== $locale && $locale !== $target->locale()) {", "if (false) {", 'a language the host has not is written in the one it fell back on')
m('TP-locale-check-empty', TP, "if ('' !== $locale && $locale !== $target->locale()) {", "if ($locale !== $target->locale()) {", 'no language posted is an error')
m('TP-locale-message', TP, "[$this->support->translate('This language is not active on the shop.')]", "[]", 'a language not active is refused without a word')
m('TP-version', TP, "$this->actions->saver($target, $subject->draftVersion)", "$this->actions->saver($target, null)", 'the version of the draft read is not checked at the write')
m('TP-stale-catch', TP, "        } catch (StaleDraftException) {", "        } catch (\\DomainException) {", 'a stale draft is a 500')
m('TP-stale-message', TP, "[$this->support->translate('The page changed while the section was being added, so nothing was added: add it again.')]", "[]", 'a stale draft is refused without a word')
m('TP-step', TP, "$this->steps->record($target->contentTarget(), 'add', null, fn (): array =>", "(static fn (mixed $a, string $b, mixed $c, callable $do): array => $do())($target->contentTarget(), 'add', null, fn (): array =>", 'the addition is not a step to undo')
m('TP-problems', TP, "        if ([] !== $problems) {\n            return $this->backToComponent", "        if (false) {\n            return $this->backToComponent", 'a component not offered to pages is added without a word')
m('TP-success', TP, "$this->support->flash($request, 'success', $this->support->translate('The section is added", "$this->support->flash($request, 'info', $this->support->translate('The section is added", 'the success is told as an info')
m('TP-back', TP, "        return $this->actions->back($target);", "        return $this->support->redirect('admin.cms.components.list');", 'the addition leads to the list of components')
m('TP-back-component', TP, "        return $this->support->redirect('admin.cms.components.show', ['name' => $name]);\n    }\n}", "        return $this->support->redirect('admin.cms.components.list');\n    }\n}", 'a refusal leads to the list')
m('TP-problem-flash', TP, "            $this->support->flash($request, 'danger', $problem);", "            $this->support->flash($request, 'info', $problem);", 'a refusal is told as an info')
m('TP-route-get', TP, "name: 'admin.cms.components.add_to_page', methods: ['POST']", "name: 'admin.cms.components.add_to_page', methods: ['GET', 'POST']", 'adding to a page answers a GET')
m('TP-route-colon', TP, "requirements: ['name' => '[A-Za-z0-9:_-]+']", "requirements: ['name' => '[A-Za-z0-9_-]+']", 'a component of the module cannot be added (the colon leaves the pattern)')

# ---- ComponentPreviewController
m('PV-signature', PV, "if (!$this->links->isValid($subject, $locale, $expires, $signature)) {", "if (false) {", 'the frame opens without its signature')
m('PV-post-guard', PV, "        if ($typed) {\n            $this->denyUnlessTheBackOfficeSent($request);\n        }", "", 'typed props are drawn for anybody')
m('PV-signed-in', PV, "        if (!$this->access->isSignedIn()) {", "        if (false) {", 'typed props are drawn for a visitor with the token')
m('PV-genuine', PV, "        if (!$this->access->isWriteGenuine($request)) {", "        if (false) {", 'typed props are drawn without the token of the back office')
m('PV-404', PV, "$definition = $this->definition($subject) ?? throw new NotFoundHttpException();", "$definition = $this->definition($subject) ?? $this->catalog->find('cms:richtext') ?? throw new NotFoundHttpException();", 'an unknown component is drawn as free text')
m('PV-typed', PV, "$props = $typed ? $this->typedProps->read($request, $definition) : $definition->normalizeProps($definition->sample());", "$props = $definition->normalizeProps($definition->sample());", 'the frame draws the sample, not the props typed')
m('PV-typed-always', PV, "$props = $typed ? $this->typedProps->read($request, $definition) : $definition->normalizeProps($definition->sample());", "$props = $this->typedProps->read($request, $definition);", 'a frame opened by a GET reads props from the body')
m('PV-catch', PV, "        } catch (InvalidDocumentException $exception) {\n            return $this->refusal($request, $exception, $locale);", "        } catch (InvalidDocumentException $exception) {\n            throw $exception;", 'props the component refuses are a 500')
m('PV-422', PV, "]), Response::HTTP_UNPROCESSABLE_ENTITY);", "]), Response::HTTP_OK);", 'the refusal answers 200')
m('PV-refusal-protect', PV, "        return $this->protect($request, $response);\n    }\n\n    private function protect", "        return $response;\n    }\n\n    private function protect", 'the refusal page has no headers of the frame')
m('PV-content-only', PV, "$request->query->getBoolean(PreviewLink::CONTENT_ONLY)", "false", 'the component alone is drawn with its page')
m('PV-robots', PV, "$response->headers->set('X-Robots-Tag', 'noindex, nofollow');", "$response->headers->set('X-Robots-Tag', 'all');", 'the frame may be indexed')
m('PV-referrer', PV, "$response->headers->set('Referrer-Policy', 'no-referrer');", "$response->headers->set('Referrer-Policy', 'origin');", 'the frame gives its address away')
m('PV-cache', PV, "$response->headers->set('Cache-Control', 'private, no-store, max-age=0');", "$response->headers->set('Cache-Control', 'public, max-age=60');", 'the frame is kept by the caches')
m('PV-policy', PV, "        ContentSecurityPolicyListener::mark($request);\n", '', 'the frame is not marked for the policy of the site')
m('PV-noindex', PV, "            noindex: true,\n            nofollow: true,\n", "            noindex: false,\n            nofollow: false,\n", 'the page of the frame has no robots meta')
m('PV-stylesheet', PV, "        if (!$definition instanceof SiteComponentSection) {\n            return '';\n        }", "        if (true) {\n            return '';\n        }", 'the styles of a component of the site are not printed')
m('PV-styles-called', PV, "fn (SiteComponentCall $call): string => null === ($called = $this->components->kept($call->code)) ? '' : $this->styles->scoped($called),", "fn (SiteComponentCall $call): string => '',", 'the styles of the components it draws are not printed')
m('PV-styles-escape', PV, "str_replace('<', '\\\\3c ', ", "(", 'the stylesheet is not escaped')
m('PV-candidate', PV, "$component = $this->candidates->find((int) substr($subject, \\strlen('candidate-')))?->component;", "$component = null;", 'a candidate is not drawn')
m('PV-section', PV, "        if (str_starts_with($subject, 'section-')) {", "        if (false) {", 'a component of the catalogue is not drawn')
m('PV-methods', PV, "        methods: ['GET', 'POST'],\n    )]", "        methods: ['GET'],\n    )]", 'the frame takes no post')
m('PV-pattern', PV, "'locale' => '[a-z]{2}_[A-Z]{2}'", "'locale' => '[a-z]{2}'", 'the frame is signed for a bare language')

# ---- the generator route kept in the adapter
m('SG-right', SG, "        if (!$this->permission->mayAsk()) {", "        if (false) {", 'asking the generator takes no right', (T,))
m('SG-empty', SG, "        if ('' === $text) {", "        if (false) {", 'an empty request is sent to the generator', (T,))
m('SG-route', SG, "#[Route('/generate', name: 'generate', methods: ['POST'])]", "#[Route('/generate', name: 'generate', methods: ['GET', 'POST'])]", 'the generator answers a GET', (T,))

# ---- the templates: the generator forms are guarded by its route
m('TM-list-new', TL, "{% if may_ask and cms_ai_available('theliacms.component') and " + GUARD + " %}", "{% if may_ask and cms_ai_available('theliacms.component') %}", 'the list offers a new component where no route makes it')
m('TM-new-form', TN, "{% if may_ask and cms_ai_available('theliacms.component') and " + GUARD + " %}", "{% if may_ask and cms_ai_available('theliacms.component') %}", 'the screen of a new component draws the form where no route serves it')
m('TM-new-unavailable', TN, "{% elseif may_ask and " + GUARD + " %}", "{% elseif may_ask %}", 'the screen of a new component names the AI settings where there is no generator')
m('TM-new-notallowed', TN, "{% elseif " + GUARD + " %}", "{% else %}", 'the screen of a new component says the right is missing where there is no generator')
m('TM-show-change', TS, "{% if may_ask and cms_ai_available('theliacms.component') and " + GUARD + " %}", "{% if may_ask and cms_ai_available('theliacms.component') %}", 'the page of a component offers to change it where no route does')
m('TM-show-unavailable', TS, "{% elseif may_ask and " + GUARD + " %}", "{% elseif may_ask %}", 'the page of a component names the AI settings where there is no generator')
m('TM-candidate-change', TC, "{% if may_ask and cms_ai_available('theliacms.component') and " + GUARD + " %}\n                        <section", "{% if may_ask and cms_ai_available('theliacms.component') %}\n                        <section", 'a candidate offers to change it where no route does')
m('TM-candidate-request', TC, "{% if may_ask and cms_ai_available('theliacms.component') and " + GUARD + " %}\n        <div class=\"card\">", "{% if may_ask and cms_ai_available('theliacms.component') %}\n        <div class=\"card\">", 'a candidate offers to ask again where no route does')
m('TM-list-hidden', TL, "{% if may_ask and cms_ai_available('theliacms.component') and " + GUARD + " %}", "{% if may_ask and cms_ai_available('theliacms.component') and not " + GUARD + " %}", 'the list hides the generator where its route exists', (T,))
m('TM-picker', TS, "data-cms-picker=\"{{ path('admin.cms.partials.sources.pages', { locale: frame_locale }) }}\"", "data-cms-picker=\"{{ path('admin.cms.partials.sources.pages', { locale: 'en' }) }}\"", 'the picker of the page names the pages in a bare language')
m('TM-picker-modal', TS, "<div class=\"modal-content\" data-cms-picker-locale=\"{{ frame_locale }}\"", "<div class=\"modal-content\" data-cms-picker-locale=\"en\"", 'the modal names the pages in a bare language')
m('TM-picker-props', TS, "<div data-cms-props-pane=\"edit\" data-cms-picker-locale=\"{{ frame_locale }}\"", "<div data-cms-props-pane=\"edit\" data-cms-picker-locale=\"en\"", 'the pickers of the values name the records in a bare language')
m('TM-selected', TS, "{{ language.locale == default_language ? ' selected' }}", "{{ loop.first ? ' selected' }}", 'the first language is selected, not the default')
m('TM-language-value', TS, "<option value=\"{{ language.locale }}\"", "<option value=\"{{ language.title }}\"", 'the language is posted by its title')
m('TM-language-field', TS, "id=\"cms-component-language\" name=\"language\"", "id=\"cms-component-language\" name=\"lang\"", 'the language is posted under another name')
m('TM-language-form', TS, "name=\"language\" form=\"cms-component-controls\"", "name=\"language\"", 'the language is not posted with the values typed')
m('TM-page-form', TS, "name=\"page\" form=\"cms-component-controls\"", "name=\"page\"", 'the page is not posted with the values typed')
m('TM-action', TS, "formaction=\"{{ path('admin.cms.components.add_to_page', { name: name }) }}\"", "formaction=\"{{ path('admin.cms.components.list') }}\"", 'the button posts to the list')
m('TM-sandbox', TS, 'sandbox="allow-scripts allow-popups allow-popups-to-escape-sandbox"></iframe>', 'sandbox="allow-scripts allow-same-origin allow-popups allow-popups-to-escape-sandbox"></iframe>', 'the frame of a component page shares the origin of the back office', (U, T, D))
m('TM-admin-script', 'templates/admin/default/base.html.twig', "        <script src=\"{{ cms_asset('assets/cms-admin.js') }}?v={{ cms_asset_version('assets/cms-admin.js') }}\" defer></script>\n", "", 'the Symfony layout does not load the script of the modals', (D,))

# ---- the Symfony wiring and the navigation
m('W-routes-list', ROUTES, "PageContentController::class, CmsComponentAdminController::class, CmsSiteComponentController::class", "PageContentController::class, CmsSiteComponentController::class", 'the list of components is not imported', (D,))
m('W-routes-site', ROUTES, "CmsComponentAdminController::class, CmsSiteComponentController::class, ComponentToPageController::class", "CmsComponentAdminController::class, ComponentToPageController::class", 'the gestures on a component of the site are not imported', (D,))
m('W-routes-add', ROUTES, "CmsSiteComponentController::class, ComponentToPageController::class, CmsComponentScreenController::class] as", "CmsSiteComponentController::class, CmsComponentScreenController::class] as", 'the addition to a page is not imported', (D,))
m('W-routes-show', ROUTES, "ComponentToPageController::class, CmsComponentScreenController::class] as", "ComponentToPageController::class] as", 'the page of a component is not imported', (D,))
m('W-routes-preview', ROUTES, "CmsPagePreviewController::class, ComponentPreviewController::class] as", "CmsPagePreviewController::class] as", 'the frame of a component is not imported', (D,))
m('W-tag-list', SERVICES, "PageContentController::class, CmsComponentAdminController::class, CmsComponentScreenController::class", "PageContentController::class, CmsComponentScreenController::class", 'the controller of the list is not tagged', (D,))
m('W-tag-show', SERVICES, "CmsComponentAdminController::class, CmsComponentScreenController::class, CmsSiteComponentController::class", "CmsComponentAdminController::class, CmsSiteComponentController::class", 'the controller of the page is not tagged', (D,))
m('W-tag-site', SERVICES, "CmsComponentScreenController::class, CmsSiteComponentController::class, ComponentToPageController::class] as", "CmsComponentScreenController::class, ComponentToPageController::class] as", 'the controller of the gestures is not tagged', (D,))
m('W-tag-add', SERVICES, "CmsSiteComponentController::class, ComponentToPageController::class] as", "CmsSiteComponentController::class] as", 'the controller of the addition is not tagged', (D,))
m('W-tag-preview', SERVICES, "CmsPagePreviewController::class, ComponentPreviewController::class, CmsTagAdminController::class", "CmsPagePreviewController::class, CmsTagAdminController::class", 'the controller of the frame is not tagged', (D,))
m('W-nav', 'src/Http/Admin/AdminNavigation.php', "        ['components', CmsResources::SETTINGS, 'admin.cms.components.list', 'Components', 'bo-nav-cms-components'],\n", "", 'the navigation has no entry for the components')

# ---------------------------------------------------------------------------------------------------------------------
# Machinery
# ---------------------------------------------------------------------------------------------------------------------
ANSI = re.compile(r'\x1b\[[0-9;]*m')
APPLIED = []


def path(rel):
    return os.path.join(ROOT, rel)


def restore_all(*_):
    for file in list(APPLIED):
        keep = file + '.keep'
        if os.path.exists(keep):
            os.replace(keep, file)
        APPLIED.remove(file)


atexit.register(restore_all)
for sig in (signal.SIGINT, signal.SIGTERM, signal.SIGHUP):
    signal.signal(sig, lambda *a: (restore_all(), sys.exit(130)))


def apply(mutation):
    _, rel, old, new, _, _ = mutation
    file = path(rel)
    text = open(file, encoding='utf-8').read()
    if text.count(old) != 1:
        raise RuntimeError('%s: old text found %d times' % (mutation[0], text.count(old)))
    keep = file + '.keep'
    if os.path.exists(keep):
        raise RuntimeError(keep + ' already exists')
    with open(keep, 'w', encoding='utf-8') as handle:
        handle.write(text)
    APPLIED.append(file)
    with open(file, 'w', encoding='utf-8') as handle:
        handle.write(text.replace(old, new))


def check():
    bad = 0
    for mutation in M:
        text = open(path(mutation[1]), encoding='utf-8').read()
        count = text.count(mutation[2])
        if count != 1:
            bad += 1
            print('NOT APPLYING %s: %d occurrences in %s' % (mutation[0], count, mutation[1]))
    keeps = [k for k in glob.glob(ROOT + '/**/*.keep', recursive=True) if '/vendor/' not in k and '/node_modules/' not in k]
    ids = [x[0] for x in M]
    dup = len(ids) - len(set(ids))
    per_side = {s: sum(1 for x in M if s in x[5]) for s in (T, D, U)}
    print('mutations: %d (thelia %d, demo %d, unit %d), duplicate ids: %d' % (len(M), per_side[T], per_side[D], per_side[U], dup))
    print('not applying: %d .keep left: %d' % (bad, len(keeps)))
    for k in keeps:
        print('  ' + k)
    return 0 if bad == 0 and not keeps and dup == 0 else 1


def sh(command, timeout=1500):
    return subprocess.run(command, shell=True, cwd=HOST, capture_output=True, text=True, timeout=timeout)


def clear_caches(side):
    if side == THELIA_SIDE:
        sh('mv var/cache/test var/cache/test-sab-%d 2>/dev/null; rm -rf var/cache/test-sab-* ; true' % time.time_ns())
    elif side == DEMO_SIDE:
        sh("ddev exec 'for d in /tmp/openstudio-cms-demo/cache/test /tmp/openstudio-cms-demo/cache/test-* /tmp/openstudio-cms-demo/media; do [ -e \"$d\" ] && mv \"$d\" \"$d.sab.$(date +%s%N)\"; done; rm -rf /tmp/openstudio-cms-demo/cache/*.sab.* /tmp/openstudio-cms-demo/*.sab.* ; true'")


THELIA_SIDE, DEMO_SIDE, UNIT_SIDE = T, D, U


def command(side, filter_):
    if side == T:
        env = '-u DATABASE_HOST -u DATABASE_PORT -u DATABASE_NAME -u DATABASE_USER -u DATABASE_PASSWORD -u MESSENGER_TRANSPORT_DSN -u MESSENGER_FAILURE_TRANSPORT_DSN'
        inner = "env %s php -d post_max_size=20M vendor/bin/phpunit -c local/modules/TheliaCMS/phpunit.integration.xml.dist --filter '%s'" % (env, filter_)
        return 'ddev exec ' + shlex.quote(inner)
    if side == D:
        inner = 'DATABASE_URL="mysql://root:root@db:3306/cms_demo_test?serverVersion=10.11.0-MariaDB" vendor/bin/phpunit --filter \'%s\'' % filter_
        return 'ddev exec -d /var/www/html/local/modules/TheliaCMS/demo ' + shlex.quote(inner)
    inner = "vendor/bin/phpunit -c local/modules/TheliaCMS/phpunit.xml.dist --filter '%s'" % filter_
    return 'ddev exec ' + shlex.quote(inner)


def verdict(output):
    text = ANSI.sub('', output)
    failed = re.findall(r'^\d+\) (\S+)', text, re.M)
    summary = re.search(r'^(OK[^\n]*|Tests: [^\n]*)', text, re.M)
    if re.search(r'^OK \(', text, re.M) or re.search(r'^OK, but', text, re.M):
        return 'GREEN', [], summary.group(1) if summary else ''
    if failed:
        return 'RED', failed, summary.group(1) if summary else ''
    if summary and summary.group(1).startswith('Tests:'):
        return 'RED', failed, summary.group(1)
    return 'RED(no summary)', [], text.strip()[-200:].replace('\n', ' ')


def run_side(side, suite_name, only, tag):
    suites = {T: THELIA, D: DEMO, U: UNIT}[side]
    filter_ = suites[suite_name]
    name = 'sabotage-6f3-%s%s%s.out' % (side, '' if suite_name == 'narrow' else '.' + suite_name, '.' + tag if tag else '')
    selected = [x for x in M if side in x[5] and (not only or x[0] in only)]
    # The baseline: the suite is green before any mutation, or the campaign proves nothing.
    clear_caches(side)
    base = sh(command(side, filter_))
    state, failed, summary = verdict(base.stdout + base.stderr)
    lines = ['# side=%s set=%s filter=%s' % (side, suite_name, filter_), 'BASELINE\t%s\t%s' % (state, summary)]
    open(os.path.join(OUT, name), 'w').write('\n'.join(lines) + '\n')
    if state != 'GREEN':
        print('baseline is not green: ' + summary)
        return 1
    reds = greens = 0
    for mutation in selected:
        started = time.time()
        apply(mutation)
        try:
            clear_caches(side)
            result = sh(command(side, filter_))
        except subprocess.TimeoutExpired:
            result = None
        finally:
            restore_all()
        if result is None:
            state, failed, summary = 'RED(timeout)', [], ''
        else:
            state, failed, summary = verdict(result.stdout + result.stderr)
        if state.startswith('RED'):
            reds += 1
        else:
            greens += 1
        line = '%s\t%s\t%s\t%s\t%s\t%ds' % (mutation[0], state, mutation[4], ' ; '.join(f.split('::')[-1] for f in failed[:8]), summary, time.time() - started)
        with open(os.path.join(OUT, name), 'a') as handle:
            handle.write(line + '\n')
        print(line, flush=True)
    with open(os.path.join(OUT, name), 'a') as handle:
        handle.write('TOTAL\tmutations=%d\tred=%d\tgreen=%d\n' % (len(selected), reds, greens))
    print('TOTAL %s: mutations=%d red=%d green=%d' % (side, len(selected), reds, greens))
    return 0


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('--check', action='store_true')
    parser.add_argument('--side', choices=[T, D, U])
    parser.add_argument('--set', default='narrow', choices=['narrow', 'wide'])
    parser.add_argument('--only', default='')
    parser.add_argument('--tag', default='')
    parser.add_argument('--host', default='', help='directory of the Thelia install that runs the suites (or CMS_HOST_DIR)')
    args = parser.parse_args()
    global HOST
    HOST = args.host or HOST
    if args.check:
        sys.exit(check())
    if not args.side:
        parser.error('--side or --check')
    if not HOST or not os.path.isdir(HOST):
        parser.error('--side needs the directory of the host: --host <dir> or CMS_HOST_DIR (got %r)' % HOST)
    sys.exit(run_side(args.side, args.set, [x for x in args.only.split(',') if x], args.tag))


if __name__ == '__main__':
    main()

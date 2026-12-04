#!/usr/bin/env python3
"""Sabotage campaign of lot 6F2 (the content editor of a page on both hosts).

Each mutation: (id, file, old text, new text, label, sides). Applied alone, the filtered suite of each side run, the file
restored (a `.keep` copy is made first and put back in a `finally`, at exit and on a signal).

  sabotage-6f2.py --check                       every old text exists exactly once, no .keep is left
  sabotage-6f2.py --side thelia|demo|unit [--set narrow|wide] [--only id,id] [--tag second]
                                                result lines in var/measure/sabotage-6f2-<side>[.<tag>].out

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

# ---------------------------------------------------------------------------------------------------------------------
# Suites
# ---------------------------------------------------------------------------------------------------------------------
THELIA = {
    'narrow': 'ContentScreenContractTest|EditorScreensBytesTest',
    'wide': 'ContentScreenContractTest|EditorScreensBytesTest|SectionEditScreenTest|ContentUndoTest|StaleTranslationTest|ConcurrentEditScreenTest|ContentScreenTest|ContentRoutesTest|ComponentPrototypeScreenTest|PageScreenTest|PageOpenedByIdTest|KindScreenTest|ComponentSaveTest|ContentMessagesTest|ContentPublishHeaderTest|TranslationSourcesTest',
}
DEMO = {
    'narrow': 'ContentScreenTest|PageScreenTest',
    'wide': 'Admin',
}
UNIT = {
    'narrow': 'ContentScreenAssetsVersionTest|NoItemRevisionRowsTest|PageTargetResolverTest|SitePropReaderTest|ComponentPropsReaderTest',
    'wide': 'ContentScreenAssetsVersionTest|NoItemRevisionRowsTest|PageTargetResolverTest|SitePropReaderTest|ComponentPropsReaderTest',
}

A = 'src/Generation/Admin/ContentScreenActions.php'
C = 'src/Generation/Admin/PageContentController.php'
R = 'src/Generation/Admin/PageTargetResolver.php'
P = 'src/Generation/Admin/PageScreenTarget.php'
S = 'src/Generation/Admin/ContentScreen.php'
E = 'templates/backOffice/default-twig/content/edit.html.twig'
I = 'Generation/Admin/ItemContentController.php'

T, D, U = 'thelia', 'demo', 'unit'
TD = (T, D)

M = []


def m(id, file, old, new, label, sides=TD):
    M.append((id, file, old, new, label, tuple(sides)))


# ---- ContentScreenActions: the right of each gesture --------------------------------------------------------------
for name, sig in [
    ('byHand', 'public function byHand(Request $request, ContentScreenTarget $target, string $change, string $done): Response'),
    ('add', 'public function add(Request $request, ContentScreenTarget $target): Response'),
    ('restore', 'public function restore(Request $request, ContentScreenTarget $target): Response'),
    ('followTranslation', 'public function followTranslation(Request $request, ContentScreenTarget $target): Response'),
    ('playStep', 'public function playStep(Request $request, ContentScreenTarget $target, bool $redo): Response'),
]:
    m('A-right-' + name, A, '    ' + sig + '\n    {\n        $this->denyUnlessMayChange();\n', '    ' + sig + '\n    {\n', name + ' takes no right to change')
m('A-right-publish', A, 'public function publish(Request $request, ContentScreenTarget $target): Response\n    {\n        $this->support->denyUnlessMayPublish();\n', 'public function publish(Request $request, ContentScreenTarget $target): Response\n    {\n', 'publish takes no right to publish')
m('A-right-unpublish', A, 'public function unpublish(Request $request, ContentScreenTarget $target): Response\n    {\n        $this->support->denyUnlessMayPublish();\n', 'public function unpublish(Request $request, ContentScreenTarget $target): Response\n    {\n', 'unpublish takes no right to publish', (T,))
m('A-right-level', A, "AccessLevel::Update, 'You are not allowed to change CMS pages.'", "AccessLevel::View, 'You are not allowed to change CMS pages.'", 'the right to change asks only the view')

# ---- ContentScreenActions: the write -----------------------------------------------------------------------------
for change in ['apply', 'remove', 'move', 'duplicate']:
    m('A-skip-' + change, A, "'%s' => $this->sectionUpdate->%s($request, $subject, $current, $save)," % (change, change), "'%s' => []," % change, 'the %s gesture writes nothing and says it did' % change)
m('A-skip-add', A, '$this->sectionUpdate->add($request, $target->subject(), $target->draftDocument(), $this->saver(', '[] ?? $this->sectionUpdate->add($request, $target->subject(), $target->draftDocument(), $this->saver(', 'add writes nothing')
m('A-skip-restore', A, 'fn () => $this->writer->restoreDraft(', 'fn () => false && $this->writer->restoreDraft(', 'restore writes nothing')
m('A-restore-revision', A, "$request->request->getInt('revision')", '0', 'restore reads another revision')
m('A-follow-skip', A, '|| !$target->followTranslation($sourceLocale)', '|| false', 'following a translation ties nothing')
m('A-follow-source', A, "!\\in_array($sourceLocale, array_column($target->translationSources(), 'locale'), true) ||", 'false ||', 'any source is accepted by the action')
m('A-playstep-swap', A, '$redo ? $this->steps->redo($target->contentTarget(), $read) : $this->steps->undo($target->contentTarget(), $read)', '$redo ? $this->steps->undo($target->contentTarget(), $read) : $this->steps->redo($target->contentTarget(), $read)', 'undo plays redo and redo undo')
m('A-stale-status', A, 'Response::HTTP_CONFLICT', 'Response::HTTP_OK', 'a stale write answers 200')
m('A-stale-flash', A, "$this->support->flash($request, 'danger', $this->notice->refused($stale));", '', 'a stale write says nothing')
m('A-stale-read', A, '$save = $this->saver($target, DraftNotice::posted($request));', '$save = $this->saver($target, $target->subject()->draftVersion);', 'a change by hand reads the version at write time, not the one posted')
m('A-saver-version', A, '$document, null, $readVersion)', '$document, null, null)', 'the saver checks no version')
m('A-publish-version', A, '$warnings = $this->writer->publish($target->contentTarget(), DraftNotice::posted($request));', '$warnings = $this->writer->publish($target->contentTarget(), $target->subject()->draftVersion);', 'publishing reads the version at write time')
m('A-publish-flash', A, "$this->support->flash($request, 'success', $target->online());", "$this->support->flash($request, 'info', $target->online());", 'publication flashes info, not success')
m('A-back', A, 'return new RedirectResponse($target->screenUrl());', "return new RedirectResponse('/admin/cms/pages');", 'every gesture answers to the list')
m('A-nodoc-redirect', A, 'if (!$current instanceof Document) {\n            return $this->back($target);\n        }', 'if (false) {\n            return $this->back($target);\n        }', 'a page holding nothing is changed anyway')
m('A-nodoc-flash', A, "$this->support->flash($request, 'danger', $target->nothingToChange());", '', 'nothing to change is not told')
m('A-problems-flip', A, 'if ([] === $problems) {', 'if ([] !== $problems) {', 'success told when there are problems, none when it worked')
m('A-problems-flash', A, "foreach ($problems as $problem) {\n            $this->support->flash($request, 'danger', $problem);", "foreach ($problems as $problem) {\n            $this->support->flash($request, 'warning', $problem);", 'the problems are warnings')

# ---- PageContentController ---------------------------------------------------------------------------------------
m('C-undo', C, "$this->resolver->page($request, $id), false);", "$this->resolver->page($request, $id), true);", 'the undo route plays redo')
m('C-redo', C, "$this->resolver->page($request, $id), true);", "$this->resolver->page($request, $id), false);", 'the redo route plays undo')
m('C-update', C, "'apply', 'The section is saved in the draft.'", "'duplicate', 'The section is saved in the draft.'", 'the update route duplicates')
m('C-remove', C, "'remove', 'The section is removed from the draft.'", "'duplicate', 'The section is removed from the draft.'", 'the remove route duplicates')
m('C-move', C, "'move', 'The order of the sections is saved in the draft.'", "'remove', 'The order of the sections is saved in the draft.'", 'the move route removes')
m('C-duplicate', C, "'duplicate', 'The section is duplicated in the draft, right after the original.'", "'move', 'The section is duplicated in the draft, right after the original.'", 'the duplicate route moves')
m('C-restore-method', C, "'/restore', name: 'admin.cms.pages.content.restore', methods: ['POST']", "'/restore', name: 'admin.cms.pages.content.restore', methods: ['GET']", 'the restore route is a GET')
m('C-publish', C, 'return $this->actions->publish($request, $this->resolver->page($request, $id));', 'return $this->actions->unpublish($request, $this->resolver->page($request, $id));', 'the publish route withdraws')
m('C-translation', C, 'return $this->actions->followTranslation(', 'return $this->actions->restore(', 'the translation route restores')
m('C-add', C, 'return $this->actions->add($request, $this->resolver->page($request, $id));', 'return $this->actions->edit($request, $this->resolver->page($request, $id));', 'the add route shows the screen')
m('C-redo-path', C, "self::PAGE.'/redo'", "self::PAGE.'/redo-again'", 'the redo route has another address')
m('C-translation-path', C, "self::PAGE.'/translation'", "self::PAGE.'/translations'", 'the translation route has another address')

# ---- PageTargetResolver ------------------------------------------------------------------------------------------
m('R-404', R, '$page = $this->pages->findLive($id) ?? throw new NotFoundHttpException();', '$page = $this->pages->findDeleted($id) ?? throw new NotFoundHttpException();', 'only a page of the bin has an editor')
m('R-404-bin', R, '$page = $this->pages->findLive($id) ?? throw new NotFoundHttpException();', '$page = ($this->pages->findLive($id) ?? $this->pages->findDeleted($id)) ?? throw new NotFoundHttpException();', 'a page of the bin has an editor')
m('R-order', R, '$page = $this->pages->findLive($id) ?? throw new NotFoundHttpException();', '$this->languages->edited($request);\n        $page = $this->pages->findLive($id) ?? throw new NotFoundHttpException();', 'the language is resolved before the page', (T,))
m('R-language', R, '            $this->languages->edited($request),\n', '            $this->languages->default(),\n', 'the editor ignores the language asked')
m('R-resolve-type', R, 'return null === $type ? $this->page($request, $id) : throw new NotFoundHttpException();', 'return $this->page($request, $id);', 'a host without a catalogue accepts an item type', (U,))
m('R-resolve-null', R, 'return null === $type ? $this->page($request, $id) : throw new NotFoundHttpException();', 'return throw new NotFoundHttpException();', 'a host without a catalogue has no page either', (U,))

# ---- PageScreenTarget --------------------------------------------------------------------------------------------
m('P-catch-always', P, 'if (!\\in_array($action, self::GENERATOR_ROUTES, true)) {', 'if (true) {', 'a missing route of the generator is an error')
m('P-catch-never', P, 'if (!\\in_array($action, self::GENERATOR_ROUTES, true)) {', 'if (false) {', 'a missing route of the screen is swallowed')
for route in ['generate', 'revise', 'section', 'translate', 'component_generate', 'component_keep']:
    lst = ['generate', 'revise', 'section', 'translate', 'component_generate', 'component_keep']
    old = 'private const array GENERATOR_ROUTES = [' + ', '.join("'%s'" % r for r in lst) + '];'
    new = 'private const array GENERATOR_ROUTES = [' + ', '.join("'%s'" % r for r in lst if r != route) + '];'
    m('P-generator-' + route, P, old, new, 'the route %s is no longer one the host may lack' % route, (D,))
m('P-locale-swap', P, 'EditedLocale::PARAMETER => $this->language->locale, ...$this->returnQuery]', "EditedLocale::PARAMETER => 'fr_FR' === $this->language->locale ? 'en_US' : 'fr_FR', ...$this->returnQuery]", 'every address of the screen names the other language')
m('P-locale-drop', P, 'EditedLocale::PARAMETER => $this->language->locale, ...$this->returnQuery]', '...$this->returnQuery]', 'no address of the screen names a language')
m('P-return-drop', P, 'EditedLocale::PARAMETER => $this->language->locale, ...$this->returnQuery]', 'EditedLocale::PARAMETER => $this->language->locale]', 'the list the editor came from is dropped')

# ---- ContentSubject and ContentScreen ----------------------------------------------------------------------------
m('Sub-offered', 'src/Generation/Admin/ContentSubject.php', 'return $this->routes[$action] ?? null;', "return $this->routes[$action] ?? '';", 'a missing route of the generator is the empty address')
m('S-brief', S, "null === $subject->offered('generate') ? null :", 'false ? null :', 'the brief form is built without its route')
m('S-change', S, "null === $subject->offered('revise') ? null :", 'false ? null :', 'the change form is built without its route')
m('S-section', S, "null === $subject->offered('section') ? null : $this->forms", 'false ? null : $this->forms', 'the rewrite form of a section is built without its route')
m('S-translate-form', S, 'if (null === $action || $subject->hasContent() ||', 'if ($subject->hasContent() ||', 'the translate form is built without its route')
m('S-retranslate', S, '$retranslate = null !== $action && $link->isStale()', '$retranslate = $link->isStale()', 'the retranslate form is built without its route')
m('S-assets-path', S, "$assets = \\dirname(__DIR__, 3).'/templates/backOffice/default-twig/assets/';", "$assets = \\dirname(__DIR__, 2).'/templates/backOffice/default-twig/assets/';", 'the assets path is one level off', (U, T, D))

# ---- the template ------------------------------------------------------------------------------------------------
m('E-brief-body', E, '{% set brief_body %}{% if brief_form %}', '{% set brief_body %}{% if true %}', 'the brief form is drawn without being built')
m('E-brief-section', E, '{% if brief_form and (ai_page or last_brief) %}', '{% if (ai_page or last_brief) %}', 'the brief section is drawn without its form')
m('E-change', E, '{% if may_generate and ai_page and change_form %}', '{% if may_generate and ai_page %}', 'the change section is drawn without its form')
m('E-rewrite', E, '{% if may_generate and ai_page and section.form %}', '{% if may_generate and ai_page %}', 'the rewrite of a section is drawn without its form')
m('E-switcher', E, "{{ include('@CmsAdmin/_language_switcher.html.twig', { edit_locale: subject.locale }) }}", "{{ include('@CmsAdmin/_language_switcher.html.twig', { edit_locale: '' }) }}", 'the switcher marks no language')
m('E-scripts', E, "{{ include('@CmsAdmin/_editor_scripts.html.twig', { location: 'cms-content-js' }) }}", '', 'the editor scripts of the host are not included')
m('E-proto-existing', 'templates/backOffice/default-twig/content/_prototype.html.twig', "{% if prototype.existing_code and cms_route_exists('admin.cms.components.show') %}", '{% if prototype.existing_code %}', 'the existing component is linked without its route')
m('E-proto-based', 'templates/backOffice/default-twig/content/_prototype.html.twig', "{% if prototype.based_on_code and cms_route_exists('admin.cms.components.show') %}", '{% if prototype.based_on_code %}', 'the base component is linked without its route')
m('E-theme-use', 'templates/backOffice/default-twig/content/_section_form_theme.html.twig', "{% use '@CmsAdmin/_form_theme_base.html.twig' %}", "{% use 'form_div_layout.html.twig' %}", 'the rows of a section form build on no theme of the host')
m('E-relay-thelia', 'templates/cms-admin/_form_theme_base.html.twig', "@BackOfficeDefaultTwigForm/bo_form_theme.html.twig", 'form_div_layout.html.twig', 'the Thelia relay of the form theme is plain Symfony', (T,))
m('E-relay-demo', 'templates/admin/default/_form_theme_base.html.twig', 'bootstrap_5_layout.html.twig', 'form_div_layout.html.twig', 'the Symfony relay of the form theme is plain Symfony', (D,))

# ---- pickers -----------------------------------------------------------------------------------------------------
m('K-picker-component', 'src/Content/Theme/ComponentPropsReader.php', 'catch (RouteNotFoundException) {\n            return null;', 'catch (\\OutOfBoundsException) {\n            return null;', 'a picker without its route fails (theme components)', (U,))
m('K-picker-component-direct', 'src/Content/Theme/ComponentPropsReader.php', '$this->pickerAddress(PickedRecord::from($record)),', '$this->urls->generate(PickedRecord::from($record)->pickerRoute()),', 'the picker of a theme component is not guarded', (U,))
m('K-picker-site', 'src/Content/Site/SitePropReader.php', 'catch (RouteNotFoundException) {\n            return null;', 'catch (\\OutOfBoundsException) {\n            return null;', 'a picker without its route fails (site components)', (U,))
m('K-picker-site-direct', 'src/Content/Site/SitePropReader.php', '$help, $this->pickerAddress($record), $record->isSearched());', '$help, $this->urls?->generate($record->pickerRoute()), $record->isSearched());', 'the picker of a site component is not guarded', (U,))

# ---- Symfony wiring ----------------------------------------------------------------------------------------------
m('W-routes', 'src/Symfony/SymfonyRoutes.php', 'CmsMenuAdminController::class, PageContentController::class] as $controller) {', 'CmsMenuAdminController::class] as $controller) {', 'the Symfony routes do not import the controller of the editor', (D,))
m('W-tag', 'src/Symfony/SymfonyServices.php', 'CmsMenuAdminController::class, PageContentController::class] as $controller) {', 'CmsMenuAdminController::class] as $controller) {', 'the controller of the editor is not tagged for service arguments (equivalent: its actions take a Request and a route value only)', (D,))
m('W-core-exclude', 'src/CoreServices.php', "                // Built per request by the resolver of the content screen, around the page it serves.\n                __DIR__.'/Generation/Admin/PageScreenTarget.php',\n", '', 'the loader registers the target built per request')
m('W-noitem-find', 'src/Symfony/Catalogue/NoItemRevisionRows.php', 'public function find(ContentKey $key, ?string $label, int $revisionId): ?Revision\n    {\n        return null;', 'public function find(ContentKey $key, ?string $label, int $revisionId): ?Revision\n    {\n        throw self::refused();', 'reading one version of an item fails', (U, D))
m('W-noitem-revisions', 'src/Symfony/Catalogue/NoItemRevisionRows.php', 'public function revisions(ContentKey $key, ?string $label, int $offset = 0, ?int $limit = null): array\n    {\n        return [];', 'public function revisions(ContentKey $key, ?string $label, int $offset = 0, ?int $limit = null): array\n    {\n        throw self::refused();', 'reading the versions of an item fails', (U, D))
m('W-noitem-add', 'src/Symfony/Catalogue/NoItemRevisionRows.php', 'public function add(ContentKey $key, ContentSnapshot $snapshot, ?string $label, ?int $createdBy): void\n    {\n        throw self::refused();', 'public function add(ContentKey $key, ContentSnapshot $snapshot, ?string $label, ?int $createdBy): void\n    {', 'writing a version of an item is accepted', (U,))
m('W-noitem-remove', 'src/Symfony/Catalogue/NoItemRevisionRows.php', 'public function remove(ContentKey $key, int $revisionId): void\n    {\n        throw self::refused();', 'public function remove(ContentKey $key, int $revisionId): void\n    {', 'removing a version of an item is accepted', (U,))
m('W-noitem-purge', 'src/Symfony/Catalogue/NoItemRevisionRows.php', 'public function removeOfItem(string $itemType, int $itemId): void\n    {\n        throw self::refused();', 'public function removeOfItem(string $itemType, int $itemId): void\n    {', 'removing the versions of an item is accepted', (U,))
m('W-alias-noitem', 'src/Symfony/SymfonyServices.php', '        $services->alias(ItemRevisionRows::class, NoItemRevisionRows::class);\n', '', 'the alias of the item revisions is removed (equivalent: one implementation under the loaded folder)', (D,))

# ---- the Thelia adapter ------------------------------------------------------------------------------------------
m('H-alias', 'TheliaCMS.php', '$servicesConfigurator->alias(ContentTargetResolver::class, TheliaContentTargetResolver::class);', '$servicesConfigurator->alias(ContentTargetResolver::class, \\OpenStudio\\CmsBundle\\Generation\\Admin\\PageTargetResolver::class);', 'the item editor is served by the resolver of the pages', (T,))
m('H-item-404', 'Generation/Admin/TheliaContentTargetResolver.php', 'if (!$item instanceof CatalogueItem) {', 'if (false) {', 'an item that does not exist has an editor', (T,))
m('H-resolve-page', 'Generation/Admin/TheliaContentTargetResolver.php', 'return null === $type ? $this->pages->page($request, $id) : $this->item(', 'return null !== $type ? $this->pages->page($request, $id) : $this->item(', 'the resolver swaps pages and items', (T,))
m('H-item-undo', I, "$this->resolver->resolve($request, $id, $type), false);", "$this->resolver->resolve($request, $id, $type), true);", 'the undo route of an item plays redo', (T,))
m('H-item-remove', I, "'remove', 'The section is removed from the draft.'", "'duplicate', 'The section is removed from the draft.'", 'the remove route of an item duplicates', (T,))
m('H-item-update', I, "'apply', 'The section is saved in the draft.'", "'remove', 'The section is saved in the draft.'", 'the update route of an item removes', (T,))
m('H-item-publish', I, 'return $this->actions->publish($request, $this->resolver->resolve($request, $id, $type));', 'return $this->actions->unpublish($request, $this->resolver->resolve($request, $id, $type));', 'the publish route of an item withdraws', (T,))
m('H-item-unpublish', I, 'return $this->actions->unpublish($request, $this->resolver->resolve($request, $id, $type));', 'return $this->actions->publish($request, $this->resolver->resolve($request, $id, $type));', 'the unpublish route of an item publishes', (T,))
m('H-item-add', I, 'return $this->actions->add($request, $this->resolver->resolve($request, $id, $type));', 'return $this->actions->edit($request, $this->resolver->resolve($request, $id, $type));', 'the add route of an item shows the screen', (T,))
m('H-lang-id', 'Generation/Admin/ContentGenerationController.php', '$language > 0 && $language !== $this->languageIds->idOf($target->locale())', 'false', 'the language of a component added to a page is not checked', (T,))
m('H-legacy', 'Page/Admin/EditLanguage.php', '$id = $request->query->getInt(self::PARAMETER);', '$id = 0;', 'the old parameter is no longer read', (T,))

# ---- what the contract's subject writes and guards ---------------------------------------------------------------
m('G-log-edit', 'src/Page/Admin/PageContentTarget.php', "$this->activityLog->record('UPDATE', $this->id(), \\sprintf('CMS page #%d content edited in %s', $this->id(), $this->locale));", '', 'a change of the content is not logged')
m('G-log-action', 'src/Page/Admin/PageContentTarget.php', "$this->activityLog->record('UPDATE', $this->id(), \\sprintf('CMS page #%d content edited in %s'", "$this->activityLog->record('DELETE', $this->id(), \\sprintf('CMS page #%d content edited in %s'", 'a change of the content is logged as a deletion')
m('G-token', 'src/Security/CmsAdminGuard.php', '!$event->getRequest()->isMethodSafe() && !$this->access->isWriteGenuine($event->getRequest())', 'false', 'a write needs no token')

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
    name = 'sabotage-6f2-%s%s.out' % (side, '.' + tag if tag else '')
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

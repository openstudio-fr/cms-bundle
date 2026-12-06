#!/usr/bin/env python3
"""Sabotage campaign of lot 7D (the generation screens on a Symfony host: the routes of pages, components and texts in
the core, loaded only with the AI; the words of each host for where its AI is set up; the hook of the brief of a text; the
remainders of 7B2: the judge against the contract of the gateway, the samples of a catalogue, the views of a theme).

Each mutation: (id, file, old text, new text, label, sides). Applied alone, the filtered suite of each side run, the file
restored (a `.keep` copy is made first and put back in a `finally`, at exit and on a signal).

  sabotage-7d.py --check
  sabotage-7d.py --side unit|demo|thelia [--only id,id] [--tag second]

Every suite waits for the lock shared by the lots; the caches are renamed, never deleted.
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
HOST = os.environ.get('CMS_HOST_DIR', '')
LOCK = 'flock %s/var/suites.lock ' % HOST
ANSI = re.compile(r'\x1b\[[0-9;]*m')

SS = 'src/Symfony/SymfonyServices.php'
SR = 'src/Symfony/SymfonyRoutes.php'
GR = 'src/Symfony/Routing/GenerationRoutes.php'
CGC = 'src/Generation/Admin/ContentGenerationController.php'
CPC = 'src/Generation/Admin/CmsPageComponentController.php'
SCG = 'src/Generation/Component/Admin/SiteComponentGenerationController.php'
TBC = 'src/Generation/Text/Admin/TextBriefController.php'
TBS = 'src/Generation/Text/Admin/TextBriefScripts.php'
TBH = 'thelia-module/Generation/Text/Admin/TextBriefHook.php'
ICG = 'thelia-module/Generation/Admin/ItemContentGenerationController.php'
GUARD = 'src/Security/CmsAdminGuard.php'
CW = 'src/Symfony/Generation/ConfiguredAiSettingsWording.php'
TW = 'thelia-module/Generation/TheliaAiSettingsWording.php'
GF = 'src/Generation/Ai/GatewayFailures.php'
RFR = 'src/Generation/ReferenceFileRefusal.php'
CST = 'src/Settings/Admin/CmsSettingsType.php'
SET = 'templates/backOffice/default-twig/settings/edit.html.twig'
EDS = 'templates/admin/default/_editor_scripts.html.twig'
TCS = 'thelia-module/Generation/Component/TheliaCatalogueSamples.php'
NCS = 'src/Symfony/Generation/NoCatalogueSamples.php'
TFT = 'src/Symfony/Theme/TwigFrontTheme.php'
THT = 'thelia-module/Theme/TheliaFrontTheme.php'
JG = 'src/Generation/Guardrail/JudgedGateway.php'

U, D, T = 'unit', 'demo', 'thelia'
FILTERS = {
    U: 'TheliaAiSettingsWordingTest|GatewayFailuresTest|InMemoryFrontThemeTest|IntegratorDocsTest',
    D: 'GenerationScreens|AiSettingsWordingTest|PageGeneratorTest|TextGeneratorTest|NoCatalogueSamplesTest|TwigFrontThemeTest|GatewayContractTest|ContentScreenTest|ComponentScreenTest|SettingsScreenTest',
    T: 'GenerationScreensContractTest|TextBriefScreenTest|ContentRoutesTest|ContentScreenTest|ContentScreenContractTest|ComponentPrototypeScreenTest|SiteComponentScreenTest|SettingsScreen|EditorScreensBytesTest|AiDegradedModeScreenTest|TheliaCatalogueSamplesTest|TheliaFrontThemeTest',
}
M = []


def m(id, file, old, new, label, sides):
    M.append((id, file, old, new, label, tuple(sides)))


THELIA_USAGE_OFF = 'The generator is turned off, or no AI connection and model is set up for it. Turn it on and check the connection in the AI settings of Thelia.'
THELIA_CARD = 'The AI provider, its key, the model, the budget and the limits of the generator are set in the AI settings of Thelia, not here. This card only holds how the generator asks.'

# The routes of the generation screens on a Symfony host: loaded only with the AI.
m('SS-served-always', SS, "->args(['$served' => self::hasAi($ai)])", "->args(['$served' => true])", 'Symfony: the routes are served without the AI', (D,))
m('SS-served-never', SS, "->args(['$served' => self::hasAi($ai)])", "->args(['$served' => false])", 'Symfony: the routes are never served', (D,))
m('GR-load', GR, 'if (!$this->served) {', 'if ($this->served) {', 'the loader serves the routes the other way round', (D,))
m('SR-import', SR, "        $routes->import('.', GenerationRoutes::TYPE);\n", '', 'Symfony: the routes of the generator are not imported', (D,))
m('SS-resolver-alias', SS, '        $services->alias(ContentTargetResolver::class, PageTargetResolver::class);\n', '', 'Symfony: the resolver of the content screen is not aliased', (D,))
m('SS-wording-alias', SS, '        $services->alias(AiSettingsWording::class, ConfiguredAiSettingsWording::class);\n', '', 'Symfony: the wording of the host is not aliased', (D,))
# The rights and the token.
m('CGC-right', CGC, "        $this->support->denyUnless(CmsResources::GENERATE, AccessLevel::Update, 'You are not allowed to use the generator.');\n", '', 'a page is generated without the right to generate', (D, T))
m('CPC-right', CPC, "        $this->support->denyUnless(CmsResources::GENERATE, AccessLevel::Update, 'You are not allowed to use the generator.');\n\n        if (!$this->permission->mayMake()) {", "        if (!$this->permission->mayMake()) {", 'a component is prototyped without the right to generate', (D, T))
m('CPC-make', CPC, 'if (!$this->permission->mayMake()) {', 'if (false) {', 'a component is prototyped without the right to make one', (D, T))
m('SCG-right', SCG, 'if (!$this->permission->mayAsk()) {', 'if (false) {', 'a component of the site is asked without the rights', (D, T))
m('TBC-right', TBC, "        $this->support->denyUnless(CmsResources::GENERATE, AccessLevel::Update, 'You are not allowed to use the generator.');\n", '', 'a text is written without the right to generate', (D, T))
m('GUARD-token', GUARD, '&& !$this->access->isWriteGenuine($event->getRequest())', '&& false', 'a write without the token is let through', (D, T))
# The id of an object that has none yet.
m('TBC-getint', TBC, "$id = '' === $request->request->getString('id') ? 0 : $request->request->getInt('id');", "$id = $request->request->getInt('id');", 'an empty id is a bad request', (D, T))
# The words of each host for where its AI is set up.
m('CW-usage-off', CW, "AiSettingsSentence::UsageOff => 'The generator is turned off, or no AI platform and model is set up for it. Set them under openstudio_cms.ai, in the configuration of the application.',", "AiSettingsSentence::UsageOff => '" + THELIA_USAGE_OFF + "',", 'Symfony: a usage turned off sends to the AI settings of Thelia', (D,))
m('CW-cut', CW, 'The answer was cut at %written% tokens, below the %limit% asked: the platform', 'The answer was cut at %written% tokens, below the limit asked: the platform', 'Symfony: the cut answer loses the limit', (D,))
m('GF-wording', GF, '$this->say($this->wording->sentence(AiSettingsSentence::UsageOff))', "$this->say('" + THELIA_USAGE_OFF + "')", 'the failures say the sentence of Thelia on every host', (D,))
m('SET-card', SET, "{{ cms_ai_settings_sentence('WhatTheCardHolds')|trans({}, 'theliacms') }}", "{{ '" + THELIA_CARD + "'|trans({}, 'theliacms') }}", 'the card says the sentence of Thelia on every host', (D, T))
m('CST-help', CST, "'help' => $this->wording->sentence(AiSettingsSentence::GeneratedPageSentenceHelp),", "'help' => 'Off by default. When on, a page written by the generator ends with \"Content generated by an AI (model) on date.\", in the language of the page. The mark machines read (AI Act, article 50(2)) does not depend on it: it is turned on usage by usage in the AI settings of Thelia. A sentence for the reader is only asked of a text published to inform the public on matters of public interest that no person reviewed (article 50(4)).',", 'the help of the label says the sentence of Thelia on every host', (D, T))
m('TW-set-it-up', TW, "AiSettingsSentence::SetItUp => 'Set it up in the AI settings of Thelia.',", "AiSettingsSentence::SetItUp => 'Set it up in the AI settings.',", 'Thelia: a sentence of the card changes', (U, T))
m('TW-cut', TW, 'The answer was cut at %written% tokens, below the %limit% asked: the AI settings', 'The answer was cut at %written% tokens, below the limit asked: the AI settings', 'Thelia: the cut answer loses the limit', (U, T))
m('RFR-told', RFR, '            self::JudgeLeftOut => $wording->sentence(AiSettingsSentence::JudgeLeftOutOfPages),\n', '', 'a judge left out of the pages says the sentence without a host', (U, T))
# The brief of a text beside a field.
m('TBH-delegate', TBH, '            $event->add($html);\n', '', 'Thelia: the hook draws nothing', (T,))
m('TBS-right', TBS, 'null === $screen || !$this->access->isGranted(CmsResources::GENERATE, AccessLevel::Update)', 'null === $screen', 'the button is drawn without the right to generate', (D, T))
m('TBS-available', TBS, 'if (!$this->availability->isAvailable(TextGenerator::USAGE)) {', 'if (false) {', 'the button is drawn where the generator of texts is not available', (D, T))
m('TBS-page', TBS, "public const string PAGE_LOCATION = 'cms-page-edit-js';", "public const string PAGE_LOCATION = 'cms-page-edit';", 'the settings of a page lose the button', (D, T))
m('EDS-default', EDS, '{{ cms_text_brief(location) }}', '', 'Symfony: the default relay draws no button', (D,))
# Pages to the core, items to the adapter of Thelia.
m('CGC-page-path', CGC, "#[Route(self::PAGE.'/generate', name: 'admin.cms.pages.content.generate'", "#[Route(self::PAGE.'/generated', name: 'admin.cms.pages.content.generate'", 'the brief of a page posts to another address', (D, T))
m('ICG-path', ICG, "#[Route(self::ITEM.'/generate', name: 'admin.cms.catalogue.content.generate'", "#[Route(self::ITEM.'/generated', name: 'admin.cms.catalogue.content.generate'", 'Thelia: the brief of an item posts to another address', (T,))
m('ICG-delegate', ICG, 'return $this->generation->generate($request, $id, $type);', 'return $this->generation->revise($request, $id, $type);', 'Thelia: the brief of an item revises it', (T,))
m('CPC-url', CPC, "['id' => $page->id, EditedLocale::PARAMETER => $language->locale]", "['id' => $page->id]", 'the prototype opens the editor without its language', (D, T))
# The remainders of 7B2.
m('TCS-order', TCS, '->orderByCreatedAt(Criteria::DESC)', '->orderByCreatedAt(Criteria::ASC)', 'Thelia: the oldest record first', (T,))
m('TCS-category-visible', TCS, 'PickedRecord::Category => CategoryQuery::create()->filterByVisible(1),', 'PickedRecord::Category => CategoryQuery::create(),', 'Thelia: a hidden category is offered', (T,))
m('TCS-locales', TCS, '        foreach ($locales as $locale) {', '        foreach (\\array_slice($locales, 0, 1) as $locale) {', 'Thelia: a record is named in the first locale only', (T,))
m('NCS-offered', NCS, "    public function offered(PickedRecord $kind, int $limit, array $locales): array\n    {\n        return [];", "    public function offered(PickedRecord $kind, int $limit, array $locales): array\n    {\n        return [new \\OpenStudio\\CmsBundle\\Generation\\Component\\SampleRecord($kind, 1, 'x')];", 'Symfony: a record is offered without a shop', (D,))
m('TFT-view', TFT, "    public function servesView(string $view): bool\n    {\n        return false;", "    public function servesView(string $view): bool\n    {\n        return true;", 'Symfony: every view is served', (D,))
m('THT-served', THT, "            $this->parserResolver->getParser($theme->getAbsolutePath(), $view);\n\n            return true;", "            $this->parserResolver->getParser($theme->getAbsolutePath(), $view);\n\n            return false;", 'Thelia: no view is served', (T,))
m('JG-guard', JG, 'if (!$verdict->passes()) {', 'if (false) {', 'Symfony: a file that instructs reaches the model', (D,))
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
    ids = [x[0] for x in M]
    dup = len(ids) - len(set(ids))
    for mutation in M:
        count = open(path(mutation[1]), encoding='utf-8').read().count(mutation[2])
        if count != 1:
            bad += 1
            print('NOT APPLYING %s: %d occurrences in %s' % (mutation[0], count, mutation[1]))
    keeps = [k for k in glob.glob(ROOT + '/**/*.keep', recursive=True) if '/vendor/' not in k]
    per_side = {s: sum(1 for x in M if s in x[5]) for s in (U, D, T)}
    print('mutations: %d (unit %d, demo %d, thelia %d), duplicate ids: %d, not applying: %d .keep left: %d' % (len(M), per_side[U], per_side[D], per_side[T], dup, bad, len(keeps)))
    return 0 if bad == 0 and not keeps and dup == 0 else 1


def sh(command, timeout=1500):
    return subprocess.run(LOCK + command, shell=True, cwd=HOST, capture_output=True, text=True, timeout=timeout)


def command(side):
    if side == U:
        return 'ddev exec ' + shlex.quote("vendor/bin/phpunit -c local/modules/TheliaCMS/phpunit.xml.dist --colors=never --filter '%s'" % FILTERS[U])
    if side == T:
        return 'ddev exec ' + shlex.quote("env -u DATABASE_NAME -u DATABASE_USER -u DATABASE_PORT -u DATABASE_PASSWORD -u DATABASE_HOST php -d post_max_size=20M vendor/bin/phpunit -c local/modules/TheliaCMS/phpunit.integration.xml.dist --colors=never --filter '%s'" % FILTERS[T])
    return "ddev exec -d /var/www/html/local/modules/TheliaCMS/demo 'DATABASE_URL=\"mysql://root:root@db:3306/cms_demo_test?serverVersion=10.11.0-MariaDB\" vendor/bin/phpunit --colors=never --filter \"%s\"'" % FILTERS[D]


def rename_cache(side):
    stamp = time.time_ns()
    if side == D:
        # Only the live caches (`test`, `test-<variant>`): a renamed one holds a dot and is left as it is.
        sh("ddev exec 'for d in /tmp/openstudio-cms-demo/cache/test /tmp/openstudio-cms-demo/cache/test-*; do case \"${d##*/}\" in *.*) continue;; esac; [ -e \"$d\" ] && mv \"$d\" \"$d.sab7d-%d\"; done; true'" % stamp)
    if side == T:
        sh('[ -e var/cache/test ] && mv var/cache/test var/cache/test.sab7d-%d; true' % stamp)


def verdict(output):
    text = ANSI.sub('', output)
    failed = re.findall(r'^\d+\) (\S+)', text, re.M)
    summary = re.search(r'^(OK[^\n]*|Tests: [^\n]*)', text, re.M)
    if re.search(r'^OK \(', text, re.M) or re.search(r'^OK, but', text, re.M):
        return 'GREEN', [], summary.group(1) if summary else ''
    if failed or (summary and summary.group(1).startswith('Tests:')):
        return 'RED', failed, summary.group(1) if summary else ''
    return 'RED(no summary)', [], text.strip()[-200:].replace('\n', ' ')


def run_side(side, only, tag):
    name = os.path.join(ROOT, 'var/measure', 'sabotage-7d-%s%s.out' % (side, '.' + tag if tag else ''))
    selected = [x for x in M if side in x[5] and (not only or x[0] in only)]
    rename_cache(side)
    base = sh(command(side))
    state, _, summary = verdict(base.stdout + base.stderr)
    open(name, 'w').write('# side=%s filter=%s\nBASELINE\t%s\t%s\n' % (side, FILTERS[side], state, summary))
    if state != 'GREEN':
        print('baseline is not green: ' + summary + ' ' + (base.stdout + base.stderr)[-300:])
        return 1
    reds = greens = 0
    for mutation in selected:
        started = time.time()
        # Both hosts build their container, their routes and their templates from the files of the bundle: renamed around every mutation.
        renamed = side in (D, T)
        apply(mutation)
        try:
            if renamed:
                rename_cache(side)
            result = sh(command(side))
        except subprocess.TimeoutExpired:
            result = None
        finally:
            restore_all()
            if renamed:
                rename_cache(side)
        state, failed, summary = ('RED(timeout)', [], '') if result is None else verdict(result.stdout + result.stderr)
        reds += state.startswith('RED')
        greens += not state.startswith('RED')
        line = '%s\t%s\t%s\t%s\t%s\t%ds' % (mutation[0], state, mutation[4], ' ; '.join(f.split('::')[-1] for f in failed[:6]), summary, time.time() - started)
        open(name, 'a').write(line + '\n')
        print(line, flush=True)
    open(name, 'a').write('TOTAL\tmutations=%d\tred=%d\tgreen=%d\n' % (len(selected), reds, greens))
    print('TOTAL %s: mutations=%d red=%d green=%d' % (side, len(selected), reds, greens))
    return 0


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('--check', action='store_true')
    parser.add_argument('--side', choices=[U, D, T])
    parser.add_argument('--only', default='')
    parser.add_argument('--tag', default='')
    args = parser.parse_args()
    if args.check:
        sys.exit(check())
    if not args.side:
        parser.error('--side or --check')
    if not HOST or not os.path.isdir(HOST):
        parser.error('the suites run in the Thelia host: set CMS_HOST_DIR to its directory (got %r)' % HOST)
    sys.exit(run_side(args.side, [x for x in args.only.split(',') if x], args.tag))


if __name__ == '__main__':
    main()

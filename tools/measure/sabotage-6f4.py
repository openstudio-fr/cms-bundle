#!/usr/bin/env python3
"""Sabotage campaign of lot 6F4 (the screen of the header zone in the core, served on both hosts).

Each mutation: (id, file, old text, new text, label, sides). Applied alone, the filtered suite of each side run, the file
restored (a `.keep` copy is made first and put back in a `finally`, at exit and on a signal).

  sabotage-6f4.py --check                       every old text exists exactly once, no .keep is left
  sabotage-6f4.py --side thelia|demo|unit [--set narrow|wide] [--only id,id] [--tag second]
                                                result lines in var/measure/sabotage-6f4-<side>[.wide][.<tag>].out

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
    'narrow': 'HeaderZoneScreenTest|EditorScreensBytesTest|KindScreenTest|KindContentsTest|SettingsScreenTest',
    'wide': 'HeaderZoneScreenTest|EditorScreensBytesTest|KindScreenTest|KindContentsTest|SettingsScreenTest|HeaderZoneTest|HeaderHighlightsImportTest|PageScreenTest|ContentScreenContractTest|WriteRoutesTest|KindGuardsTest|PlacesWrittenTest',
}
DEMO = {
    'narrow': 'HeaderZoneScreenTest|SettingsScreenTest|TagScreenTest|PageTypeScreenTest',
    'wide': 'Admin|Theme',
}
UNIT = {
    'narrow': 'ZoneScreenNotesTest|NoCompetingHeaderNoticeTest|AdminNavigationTest',
    'wide': 'Zone|AdminNavigationTest|Kind',
}

Z = 'src/Zone/Admin/HeaderZoneController.php'
N = 'src/Zone/Admin/ZoneScreenNotes.php'
K = 'src/Zone/HeaderZoneKind.php'
HH = 'Zone/Admin/HeaderHighlightsNotice.php'
NS = 'src/Symfony/Zone/NoCompetingHeaderNotice.php'
TZ = 'templates/backOffice/default-twig/zones/header.html.twig'
CSS = 'templates/backOffice/default-twig/assets/cms-admin.css'
ROUTES = 'src/Symfony/SymfonyRoutes.php'
SERVICES = 'src/Symfony/SymfonyServices.php'
THELIA_MODULE = 'TheliaCMS.php'

T, D, U = 'thelia', 'demo', 'unit'
TD = (T, D)

M = []


def m(id, file, old, new, label, sides=TD):
    M.append((id, file, old, new, label, tuple(sides)))


# ---- HeaderZoneController: the entry
m('Z-post-right', Z, "denyUnless(CmsResources::PAGE, AccessLevel::Update, 'You are not allowed to change CMS pages.');", "denyUnless(CmsResources::PAGE, AccessLevel::View, 'You are not allowed to change CMS pages.');", 'making the zone takes the right to see pages only')
m('Z-view-right', Z, "        $this->support->denyUnless(CmsResources::PAGE, AccessLevel::View, 'You are not allowed to see CMS pages.');\n", "", 'the entry asks no right to see pages')
m('Z-never-found', Z, "        $zone = $this->zones->find();\n", "        $zone = null;\n", 'the entry never sees the zone made: it shows the button again')
m('Z-make-on-get', Z, "        $zone = $this->zones->find();\n", "        $zone = $this->zones->ensure();\n", 'looking at the entry makes the zone')
m('Z-make-twice', Z, "return $this->open($this->zones->ensure(), $locale);", "return $this->open($this->zones->find() ?? $this->zones->ensure(), $locale);", 'equivalent check: find before ensure (ensure finds first)')
m('Z-locale', Z, "$locale = $this->languages->edited($request)->locale;", "$locale = $this->languages->edited(Request::create('/'))->locale;", 'the entry forgets the language given to it')
m('Z-may-create', Z, "'may_create' => $this->support->isGranted(CmsResources::PAGE, AccessLevel::Update),", "'may_create' => true,", 'a reader is shown the button')
m('Z-open-route', Z, "redirectInLanguage('admin.cms.pages.content.edit', $locale", "redirectInLanguage('admin.cms.pages.edit', $locale", 'the entry opens the settings of the zone, not its content screen')
m('Z-open-locale', Z, "return $this->support->redirectInLanguage('admin.cms.pages.content.edit', $locale, ['id' => $zone->id]);", "return $this->support->redirect('admin.cms.pages.content.edit', ['id' => $zone->id]);", 'the content screen opens without the language')

# ---- the template of the entry
m('TZ-back-locale', TZ, "path('admin.cms.pages.list', { edit_locale: edit_locale })", "path('admin.cms.pages.list')", 'the back link loses the language')
m('TZ-form-locale', TZ, "path('admin.cms.zones.header', { edit_locale: edit_locale })", "path('admin.cms.zones.header')", 'the form loses the language')
m('TZ-token', TZ, "                    <input type=\"hidden\" name=\"_token\" value=\"{{ cms_admin_token() }}\">\n", "", 'the form posts no token')
m('TZ-may-create', TZ, "{% if may_create %}", "{% if true %}", 'the button is drawn for a reader')

# ---- ZoneScreenNotes
m('N-competing-dropped', N, "            $notes[] = $competing;\n", "", 'the note of the module of the host is dropped', (T, D, U))
m('N-competing-first', N, "        $notes = [\n", "        $notes = array_filter([$this->competing->note()]);\n        $notes = [...$notes, \n", 'the note of the module of the host comes first', (T, U))
m('N-names', N, "implode(', ', $this->languageNames($locales))", "implode(', ', $locales)", 'the languages are named by their locale', (T, D, U))
m('N-none', N, "$notes[] = [] === $locales", "$notes[] = [] !== $locales", 'online and offline swapped', (T, D, U))

# ---- the Thelia adapter of the notice
m('HH-never', HH, "if (0 === ModuleQuery::create()->filterByCode(self::HEADER_HIGHLIGHTS)->filterByActivate(1)->count()) {", "if (true) {", 'HeaderHighlights active is never told', (T,))
m('HH-always', HH, "if (0 === ModuleQuery::create()->filterByCode(self::HEADER_HIGHLIGHTS)->filterByActivate(1)->count()) {", "if (false) {", 'HeaderHighlights is told even when inactive', (T,))
m('HH-code', HH, "private const string HEADER_HIGHLIGHTS = 'HeaderHighlights';", "private const string HEADER_HIGHLIGHTS = 'HeaderHighlightz';", 'the notice looks at another module', (T,))
m('HH-alias', THELIA_MODULE, "        $servicesConfigurator->alias(CompetingHeaderNotice::class, HeaderHighlightsNotice::class);\n", "", 'Thelia aliases no notice', (T,))

# ---- the Symfony adapter of the notice
m('NS-speaks', NS, "        return null;", "        return 'A module of the host draws here.';", 'Symfony tells of a module it does not have', (D, U))
m('NS-alias', SERVICES, "        $services->alias(CompetingHeaderNotice::class, NoCompetingHeaderNotice::class);\n", "", 'Symfony aliases no notice (single implementation: expected equivalent)', (D,))

# ---- wiring on Symfony
m('W-route', ROUTES, "CmsComponentScreenController::class, HeaderZoneController::class] as $controller) {\n            $routes->import", "CmsComponentScreenController::class] as $controller) {\n            $routes->import", 'the entry is not imported on Symfony', (D,))
m('W-tag', SERVICES, "ComponentToPageController::class, HeaderZoneController::class] as $controller) {\n            $services->set", "ComponentToPageController::class] as $controller) {\n            $services->set", 'the controller is not tagged (expected equivalent, as in 6F2 and 6F3)', (D,))
m('W-nav', 'src/Http/Admin/AdminNavigation.php', "        ['header-zone', CmsResources::PAGE, 'admin.cms.zones.header', 'Header zone', 'bo-nav-cms-header-zone'],\n", "", 'the navigation has no entry for the zone', (T, D, U))

# ---- HeaderZoneKind, now in the core: served on both hosts
m('K-back', K, "return $this->urls->generate('admin.cms.pages.list', [EditedLocale::PARAMETER => $locale]);", "return $this->urls->generate('admin.cms.menus.list', [EditedLocale::PARAMETER => $locale]);", 'the back link of the content screen leads elsewhere')
m('K-back-locale', K, "return $this->urls->generate('admin.cms.pages.list', [EditedLocale::PARAMETER => $locale]);", "return $this->urls->generate('admin.cms.pages.list');", 'the back link loses the language')
m('K-cache', K, "        return [CacheTags::SITE];", "        return [];", 'a publication of the zone drops no shared cache')
m('K-notes', K, "        return $this->notes->for($contentId);", "        return [];", 'the content screen of the zone says nothing')
m('K-code', K, "        return HeaderZone::KIND;", "        return 'headerz';", 'the kind declares another code: the zone is an orphan')

# ---- the empty pill of the filter bar (Symfony layout only)
m('CSS-pill', CSS, ".btn > i.bi:first-child + .visually-hidden:last-child { position: static; width: auto; height: auto; overflow: visible; clip: auto; white-space: normal; }\n", "", 'the search button is an empty pill again', (D,))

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
    name = 'sabotage-6f4-%s%s%s.out' % (side, '' if suite_name == 'narrow' else '.' + suite_name, '.' + tag if tag else '')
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

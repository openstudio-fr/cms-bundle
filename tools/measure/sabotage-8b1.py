#!/usr/bin/env python3
"""Sabotage campaign of lot 8B1 (the Twig namespace `@OpenStudioCms` of the core).

Each mutation: (id, file, old text, new text, label, sides). Applied alone, the filtered suite of each side run, the file
restored (a `.keep` copy is made first and put back in a `finally`, at exit and on a signal).

  sabotage-8b1.py --check
  sabotage-8b1.py --side unit|int|demo [--only id,id] [--tag second]

`unit` is the unit suite of the module, `int` the integration suite of the Thelia host, `demo` the demonstration host. Every
suite waits for the lock shared by the lots; the caches are renamed, never deleted. No suite calls a network.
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

U, I, D = 'unit', 'int', 'demo'
FILTERS = {
    U: 'PageTemplateResolverTest',
    I: 'OpenStudioCmsNamespaceTest|TheliaFrontThemeTest|PageHeadRenderingTest|TwigFunctionsWrittenTest|TagScreenTest|MenuScreenTest',
    D: 'ThemeLoaderTest|HandWiredKernelTest|DefaultPageTest|TagScreenTest|MenuScreenTest|SettingsScreenTest|MediaScreenTest',
}
M = []


def m(id, file, old, new, label, sides=(D,)):
    M.append((id, file, old, new, label, tuple(sides)))


TC = 'thelia-module/TheliaCMS.php'
CP = 'thelia-module/Theme/OpenStudioCmsTemplatesCompiler.php'
TL = 'src/Symfony/Theme/ThemeLoader.php'
TA = 'src/Page/Admin/CmsTagAdminController.php'
PR = 'src/Page/PageTemplateResolver.php'
CC = 'src/Consent/ConsentPlaceWriter.php'
BASE = 'templates/default-theme/base.html.twig'
MENU = 'templates/backOffice/default-twig/menus/edit.html.twig'
SET = 'templates/backOffice/default-twig/settings/edit.html.twig'
MEDIA = 'templates/backOffice/default-twig/media/list.html.twig'
TLT = 'demo/tests/Theme/ThemeLoaderTest.php'

# 1. The compiler pass of the Thelia adapter.
m('CP-removed', TC, ', new OpenStudioCmsTemplatesCompiler()];', '];', 'the compiler pass is not registered', (I,))
m('CP-namespace', CP, "public const string NAMESPACE = 'OpenStudioCms';", "public const string NAMESPACE = 'OpenStudioCmsX';", 'the pass names another namespace', (I,))
m('CP-folder', CP, "\\dirname(__DIR__).'/templates'", "\\dirname(__DIR__).'/templates/front'", 'the pass names the front folder only', (I,))
# 2. The loader of the bundle.
m('TL-name', TL, "MODULE_NAMESPACE = 'OpenStudioCms';", "MODULE_NAMESPACE = 'TheliaCMSModule';", 'the loader of the bundle names the old namespace', (D,))
# 3. A constant of a screen controller, of the page resolver, of a place writer.
m('TA-const', TA, "'@OpenStudioCms/backOffice/default-twig/tags/list.html.twig'", "'@TheliaCMSModule/backOffice/default-twig/tags/list.html.twig'", 'a screen controller names the old namespace', (D,))
m('PR-const', PR, "'@OpenStudioCms/front/'", "'@TheliaCMSModule/front/'", 'the page template resolver names the old namespace', (U, D))
m('CC-const', CC, "'@OpenStudioCms/front/consent.html.twig'", "'@TheliaCMSModule/front/consent.html.twig'", 'the consent writer names the old namespace', (D,))
# 4. An include of a template of the core.
m('TPL-admin', MENU, "include('@OpenStudioCms/backOffice/default-twig/_record_picker.html.twig')", "include('@TheliaCMSModule/backOffice/default-twig/_record_picker.html.twig')", 'an administration screen includes with the old namespace', (D,))
m('TPL-admin-settings', SET, "include('@OpenStudioCms/backOffice/default-twig/_record_picker.html.twig')", "include('@TheliaCMSModule/backOffice/default-twig/_record_picker.html.twig')", 'the settings screen includes with the old namespace', (D,))
m('TPL-front', BASE, "{% include '@OpenStudioCms/front/partials/page-head.html.twig'", "{% include '@TheliaCMSModule/front/partials/page-head.html.twig'", 'the default layout includes with the old namespace', (D,))
# 5. The override of the application.
m('OVR-prepend', TLT, "            $native->prependPath($override, 'OpenStudioCms');\n", '', 'the folder of the application is not put before the bundle', (D,))
m('OVR-file', TLT, "file_put_contents($override.'/front/consent.html.twig'", "file_put_contents($override.'/front/other.html.twig'", 'the application folder holds no template of that path', (D,))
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
    per_side = {s: sum(1 for x in M if s in x[5]) for s in (U, I, D)}
    print('mutations: %d (unit %d, int %d, demo %d), duplicate ids: %d, not applying: %d .keep left: %d' % (len(M), per_side[U], per_side[I], per_side[D], dup, bad, len(keeps)))
    return 0 if bad == 0 and not keeps and dup == 0 else 1


def sh(command, timeout=1500):
    return subprocess.run(LOCK + command, shell=True, cwd=HOST, capture_output=True, text=True, timeout=timeout)


def command(side):
    if side == U:
        return 'ddev exec ' + shlex.quote("vendor/bin/phpunit -c local/modules/TheliaCMS/phpunit.xml.dist --colors=never --filter '%s'" % FILTERS[U])
    if side == I:
        return 'ddev exec ' + shlex.quote("env -u DATABASE_NAME -u DATABASE_USER -u DATABASE_PORT -u DATABASE_PASSWORD -u DATABASE_HOST php -d post_max_size=20M vendor/bin/phpunit -c local/modules/TheliaCMS/phpunit.integration.xml.dist --colors=never --filter '%s'" % FILTERS[I])
    return "ddev exec -d /var/www/html/local/modules/TheliaCMS/demo 'DATABASE_URL=\"mysql://root:root@db:3306/cms_demo_test?serverVersion=10.11.0-MariaDB\" vendor/bin/phpunit --colors=never --filter \"%s\"'" % FILTERS[D]


def rename_cache(side):
    stamp = time.time_ns()
    if side == I:
        subprocess.run('[ -e var/cache/test ] && mv var/cache/test var/cache/test.sab8b1-%d; true' % stamp, shell=True, cwd=HOST)
    if side == D:
        # Only the live caches (`test`, `test-<variant>`): a renamed one holds a dot and is left as it is.
        sh("ddev exec 'for d in /tmp/openstudio-cms-demo/cache/test /tmp/openstudio-cms-demo/cache/test-* /tmp/openstudio-cms-demo/cache/hand-wired-test /tmp/openstudio-cms-demo/media; do case \"${d##*/}\" in *.*) continue;; esac; [ -e \"$d\" ] && mv \"$d\" \"$d.sab8b1-%d\"; done; true'" % stamp)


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
    name = os.path.join(ROOT, 'var/measure', 'sabotage-8b1-%s%s.out' % (side, '.' + tag if tag else ''))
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
        renamed = side in (I, D)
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
    parser.add_argument('--side', choices=[U, I, D])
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

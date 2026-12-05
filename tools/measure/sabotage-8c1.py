#!/usr/bin/env python3
"""Sabotage campaign of lot 8C1 (the physical split: the bundle at the root, the Thelia module in `thelia-module/`).

Each mutation: (id, file, old text, new text, label, sides). Applied alone, the filtered suite of each side run, the file
restored (a `.keep` copy is made first and put back in a `finally`, at exit and on a signal). A mutation whose old text is
None renames the folder `file` to `new` and puts it back.

  sabotage-8c1.py --check
  sabotage-8c1.py --side unit|int|demo [--only id,id] [--tag second]

`unit` is the unit suite (bundle and module: `thelia-module/phpunit.xml.dist`), `int` the integration suite of the Thelia
host, `demo` the demonstration host (`packages/cms-bundle/demo`). Every suite waits for the lock shared by the lots; the
caches are renamed, never deleted. No suite calls a network.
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
MODULE = '/var/www/html/packages/cms-bundle/thelia-module'
DEMO = '/var/www/html/packages/cms-bundle/demo'

U, I, D = 'unit', 'int', 'demo'
FILTERS = {
    U: 'PackageManifestsTest|GatewayFailuresTest|TheliaAiSettingsWordingTest|ContentDoesNotDependOnGenerationRuleTest|CoreNamesNoHostClassRuleTest',
    I: 'OpenStudioCmsNamespaceTest|CoreTranslationsTest|BackOfficeAssetTest|PageTypeTest|TheliaAdminAssetsTest',
    D: 'StorageSchemaTest',
}
M = []


def m(id, file, old, new, label, sides=(D,)):
    M.append((id, file, old, new, label, tuple(sides)))


OT = 'thelia-module/Theme/OpenStudioCmsTemplatesCompiler.php'
CT = 'thelia-module/Locale/CoreTranslationsCompiler.php'
MC = 'thelia-module/composer.json'
BC = 'composer.json'
SS = 'demo/tests/Storage/StorageSchemaTest.php'
BA = 'thelia-module/Tests/Integration/Twig/BackOfficeAssetTest.php'
GF = 'thelia-module/Tests/Unit/Generation/Ai/GatewayFailuresTest.php'
PT = 'thelia-module/Tests/Integration/Page/PageTypeTest.php'
BF = 'Tests/Support/BundleFiles.php'
CS = 'thelia-module/Tests/Unit/PHPStan/CoreNamesNoHostClassRuleTest.php'

# 1. The compiler pass of `@OpenStudioCms` goes back to a path relative to the module.
m('OT-relative', OT, "\\dirname((new \\ReflectionClass(OpenStudioCmsBundle::class))->getFileName(), 2).'/templates', self::NAMESPACE]", "\\dirname(__DIR__).'/templates', self::NAMESPACE]", 'the namespace of the core names the templates folder of the module', (I,))
# 2. The compiler pass of the catalogue of the core goes back to a path relative to the module.
m('CT-relative', CT, "\\dirname((new \\ReflectionClass(OpenStudioCmsBundle::class))->getFileName(), 2).'/translations/'", "\\dirname(__DIR__).'/translations/'", 'the catalogue of the core is looked for in the module', (I,))
# 3. The requirement of the bundle by the module.
m('MC-no-bundle', MC, '        "openstudio/cms-bundle": "^1.0@dev",\n', '', 'the module no longer requires the bundle', (U,))
m('MC-src-autoload', MC, '"TheliaCMS\\\\": ""\n        },\n        "exclude', '"TheliaCMS\\\\": "",\n            "OpenStudio\\\\CmsBundle\\\\": "src/"\n        },\n        "exclude', 'the module maps a src/ of its own again', (U,))
m('BC-thelia-package', BC, '"liip/imagine-bundle": "^2.13",', '"thelia/core": "^3.4",\n        "liip/imagine-bundle": "^2.13",', 'the bundle requires a package of Thelia', (U,))
m('BC-type', BC, '"type": "symfony-bundle",', '"type": "thelia-module",', 'the bundle is typed as a Thelia module', (U,))
# 4. The demonstration host reads the schema of the module from its old place.
m('SS-old-path', SS, "'/thelia-module/Config/TheliaMain.sql'", "'/Config/TheliaMain.sql'", 'the storage schema test reads the file where it was before the split', (D,))
# 5. A test of the module that reads a file of the bundle by a path relative to itself.
m('BA-relative', BA, "BundleFiles::path('templates/backOffice/default-twig/'.self::SCRIPT)", "\\dirname(__DIR__, 3).'/templates/backOffice/default-twig/'.self::SCRIPT", 'a test of the module reads the script of the bundle in the module', (I,))
m('GF-relative', GF, "$messages = require BundleFiles::path('translations/openstudio_cms.'.$locale.'.php');", "$messages = require \\dirname(__DIR__, 4).'/translations/openstudio_cms.'.$locale.'.php';", 'a unit test of the module reads the catalogue of the bundle in the module', (U,))
m('PT-relative', PT, "BundleFiles::path('templates/front').'/cmspage-'", "\\dirname(__DIR__, 3).'/templates/front/cmspage-'", 'a page type test writes its template in the module and not where the bundle reads it', (I,))
# 6. The helper itself.
m('BF-root', BF, "return \\dirname((new \\ReflectionClass(OpenStudioCmsBundle::class))->getFileName(), 2);", "return \\dirname(__DIR__, 3).'/thelia-module';", 'the helper of the tests points at the module', (U, I))
m('CS-data', CS, "BundleFiles::path('Tests/PHPStan/data/core-names-host.php')", "__DIR__.'/../../PHPStan/data/core-names-host.php'", 'a rule test reads its data next to the module', (U,))
# 7. The adapter of the assets no longer copies the script of the bundle under the public folder.
TA = 'thelia-module/Http/Admin/TheliaAdminAssets.php'
m('TA-no-copy', TA, "            $filesystem->copy($source, $served, true);\n        } catch", "        } catch", 'the adapter of the assets installs no first copy', (I,))
APPLIED = []


def path(rel):
    return os.path.join(ROOT, rel)


def restore_all(*_):
    for entry in list(APPLIED):
        if entry[0] == 'file':
            keep = entry[1] + '.keep'
            if os.path.exists(keep):
                os.replace(keep, entry[1])
        else:
            if os.path.exists(entry[2]) and not os.path.exists(entry[1]):
                os.rename(entry[2], entry[1])
        APPLIED.remove(entry)


atexit.register(restore_all)
for sig in (signal.SIGINT, signal.SIGTERM, signal.SIGHUP):
    signal.signal(sig, lambda *a: (restore_all(), sys.exit(130)))


def apply(mutation):
    _, rel, old, new, _, _ = mutation
    file = path(rel)
    if old is None:
        target = path(new)
        if not os.path.isdir(file) or os.path.exists(target):
            raise RuntimeError('%s: cannot rename %s' % (mutation[0], rel))
        APPLIED.append(('dir', file, target))
        os.rename(file, target)
        return
    text = open(file, encoding='utf-8').read()
    if text.count(old) != 1:
        raise RuntimeError('%s: old text found %d times' % (mutation[0], text.count(old)))
    keep = file + '.keep'
    if os.path.exists(keep):
        raise RuntimeError(keep + ' already exists')
    with open(keep, 'w', encoding='utf-8') as handle:
        handle.write(text)
    APPLIED.append(('file', file))
    with open(file, 'w', encoding='utf-8') as handle:
        handle.write(text.replace(old, new))


def check():
    bad = 0
    ids = [x[0] for x in M]
    dup = len(ids) - len(set(ids))
    for mutation in M:
        if mutation[2] is None:
            if not os.path.isdir(path(mutation[1])) or os.path.exists(path(mutation[3])):
                bad += 1
                print('NOT APPLYING %s: %s' % (mutation[0], mutation[1]))
            continue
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
        return 'ddev exec ' + shlex.quote("vendor/bin/phpunit -c packages/cms-bundle/thelia-module/phpunit.xml.dist --colors=never --filter '%s'" % FILTERS[U])
    if side == I:
        return 'ddev exec ' + shlex.quote("env -u DATABASE_NAME -u DATABASE_USER -u DATABASE_PORT -u DATABASE_PASSWORD -u DATABASE_HOST php -d post_max_size=20M vendor/bin/phpunit -c packages/cms-bundle/thelia-module/phpunit.integration.xml.dist --colors=never --filter '%s'" % FILTERS[I])
    return "ddev exec -d %s 'DATABASE_URL=\"mysql://root:root@db:3306/cms_demo_test?serverVersion=10.11.0-MariaDB\" vendor/bin/phpunit --colors=never --filter \"%s\"'" % (DEMO, FILTERS[D])


def rename_cache(side):
    stamp = time.time_ns()
    if side == I:
        subprocess.run('[ -e var/cache/test ] && mv var/cache/test var/cache/test.sab8c1-%d; true' % stamp, shell=True, cwd=HOST)
    if side == D:
        # Only the live caches (`test`, `test-<variant>`): a renamed one holds a dot and is left as it is.
        sh("ddev exec 'for d in /tmp/openstudio-cms-demo/cache/test /tmp/openstudio-cms-demo/cache/test-* /tmp/openstudio-cms-demo/cache/hand-wired-test /tmp/openstudio-cms-demo/media; do case \"${d##*/}\" in *.*) continue;; esac; [ -e \"$d\" ] && mv \"$d\" \"$d.sab8c1-%d\"; done; true'" % stamp)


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
    name = os.path.join(ROOT, 'var/measure', 'sabotage-8c1-%s%s.out' % (side, '.' + tag if tag else ''))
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

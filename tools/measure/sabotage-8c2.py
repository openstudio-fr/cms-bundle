#!/usr/bin/env python3
"""Sabotage campaign of lot 8C2 (the tests and the tools of the bundle on their own).

Each mutation: (id, file, old text, new text, label, sides). Applied alone, the filtered suite of each side run, the file
restored (a `.keep` copy is made first and put back in a `finally`, at exit and on a signal).

  sabotage-8c2.py --check
  sabotage-8c2.py --side bundle|unit|stan-bundle|stan-module [--only id,id] [--tag second]

`bundle` is the unit suite of the bundle alone (its own vendor, no Thelia), `unit` the unit suite of the module on the
host, `stan-bundle` and `stan-module` the two PHPStan runs (green = `[OK] No errors`). Every run waits for the lock
shared by the lots. No suite calls a network.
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
BUNDLE_DIR = '/var/www/html/packages/cms-bundle'
MODULE_DIR = BUNDLE_DIR + '/thelia-module'

B, U, SB, SM = 'bundle', 'unit', 'stan-bundle', 'stan-module'
FILTERS = {
    B: 'BundleToolsTest|CoreNamesNoHostClassRuleTest',
    U: 'PackageManifestsTest|ToolConfigurationsTest|SchemaReferenceTest',
}
M = []


def m(id, file, old, new, label, sides):
    M.append((id, file, old, new, label, tuple(sides)))


BC = 'composer.json'
SN = 'phpstan.dist.neon'
RULE = 'Tests/PHPStan/CoreNamesNoHostClassRule.php'
SCHEMA = 'Tests/Fixtures/storage/TheliaMain.sql'

# 1-2. The manifest of the bundle.
m('BC-type', BC, '"type": "library",', '"type": "symfony-bundle",', 'the bundle is typed as a Symfony bundle again (Flex would register it in a Thelia host)', (U,))
m('BC-no-contract-autoload', BC, '            "OpenStudio\\\\CmsBundle\\\\Tests\\\\Contract\\\\": "Tests/Contract/",\n', '', 'the autoload of the bundle no longer maps the contracts', (U,))
# 3. The reference schema, one byte off.
m('SCHEMA-one-byte', SCHEMA, 'SET FOREIGN_KEY_CHECKS = 0;', 'SET FOREIGN_KEY_CHECKS = 0; ', 'the reference schema of the bundle differs by one byte from the one of the module', (U,))
# 4. The PHPStan configuration of the bundle loses the rule of the core.
m('SN-no-core-rule', SN, '    - OpenStudio\\CmsBundle\\Tests\\PHPStan\\CoreNamesNoHostClassRule\n', '', 'the PHPStan of the bundle no longer runs the rule that bars a host class from the core', (B,))
# 5. The module replays the tests of the bundle.
m('MU-replays-bundle', 'thelia-module/phpunit.xml.dist', '<directory>Tests/Unit</directory>', '<directory>Tests/Unit</directory>\n        </testsuite>\n        <testsuite name="bundle">\n            <directory>../Tests/Unit/Tools</directory>', 'the unit configuration of the module replays the tests of the bundle', (U,))
# 6. The exception of the rule for the tests of the bundle (decision 2 of the stop 2).
m('RULE-no-tests-exception', RULE, "            if (str_starts_with($statement->name->toString().'\\\\', self::TESTS)) {\n                continue;\n            }\n\n", '', 'the rule bars a host class from the tests of the bundle too', (B,))
# 7-8. What the archive and the repository keep out.
m('GI-no-vendor', '.gitignore', '/vendor/\n', '', 'the vendor of the bundle is no longer ignored', (B,))
m('GA-unit-shipped', '.gitattributes', '/Tests/Unit export-ignore\n', '', 'the unit tests of the bundle are shipped in the archive', (B,))
# 9. The PHPStan of the module runs the rule of the core.
m('MS-core-rule', 'thelia-module/phpstan.dist.neon', '    - OpenStudio\\CmsBundle\\Tests\\PHPStan\\ContentDoesNotDependOnGenerationRule\n', '    - OpenStudio\\CmsBundle\\Tests\\PHPStan\\ContentDoesNotDependOnGenerationRule\n    - OpenStudio\\CmsBundle\\Tests\\PHPStan\\CoreNamesNoHostClassRule\n', 'the PHPStan of the module runs the rule of the core', (U,))
# 10. The bootstrap of the module no longer maps the rule class.
m('MS-bootstrap-no-map', 'thelia-module/phpstan-bootstrap.php', "'OpenStudio\\\\CmsBundle\\\\Tests\\\\PHPStan\\\\',", "'OpenStudio\\\\CmsBundle\\\\Tests\\\\PHPStanGone\\\\',", 'the bootstrap of the module maps another folder than the rules of the bundle', (SM,))
# 11. The contracts are no longer exempt from trait.unused in the bundle.
m('SN-no-trait-ignore', SN, 'path: Tests/Contract/*', 'path: Tests/Contract-none/*', 'the PHPStan of the bundle no longer ignores the unused contract traits', (SB,))
# 12. A host class named by a test of the bundle (what the rule bars once the exception is gone is covered by 6).
m('SN-no-tests-path', SN, '        - Tests\n', '', 'the PHPStan of the bundle no longer analyses its tests', (B,))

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
    per_side = {s: sum(1 for x in M if s in x[5]) for s in (B, U, SB, SM)}
    print('mutations: %d (bundle %d, unit %d, stan-bundle %d, stan-module %d), duplicate ids: %d, not applying: %d .keep left: %d' % (len(M), per_side[B], per_side[U], per_side[SB], per_side[SM], dup, bad, len(keeps)))
    return 0 if bad == 0 and not keeps and dup == 0 else 1


def sh(command, timeout=1500):
    return subprocess.run(LOCK + command, shell=True, cwd=HOST, capture_output=True, text=True, timeout=timeout)


def command(side):
    if side == B:
        return 'ddev exec -d %s ' % BUNDLE_DIR + shlex.quote("vendor/bin/phpunit --colors=never --filter '%s'" % FILTERS[B])
    if side == U:
        return 'ddev exec ' + shlex.quote("vendor/bin/phpunit -c packages/cms-bundle/thelia-module/phpunit.xml.dist --colors=never --filter '%s'" % FILTERS[U])
    if side == SB:
        return 'ddev exec -d %s ' % BUNDLE_DIR + shlex.quote('vendor/bin/phpstan analyse -c phpstan.dist.neon --memory-limit=-1 --no-progress --no-ansi')
    return 'ddev exec -d %s ' % MODULE_DIR + shlex.quote('../../../vendor/bin/phpstan analyse -c phpstan.dist.neon --autoload-file=phpstan-bootstrap.php --memory-limit=-1 --no-progress --no-ansi')


def verdict(side, output):
    text = ANSI.sub('', output)
    if side in (SB, SM):
        if re.search(r'\[OK\] No errors', text):
            return 'GREEN', [], 'No errors'
        found = re.search(r'Found (\d+) errors?', text)
        return 'RED', [], found.group(0) if found else text.strip()[-160:].replace('\n', ' ')
    failed = re.findall(r'^\d+\) (\S+)', text, re.M)
    summary = re.search(r'^(OK[^\n]*|Tests: [^\n]*)', text, re.M)
    if re.search(r'^OK \(', text, re.M) or re.search(r'^OK, but', text, re.M):
        return 'GREEN', [], summary.group(1) if summary else ''
    if failed or (summary and summary.group(1).startswith('Tests:')):
        return 'RED', failed, summary.group(1) if summary else ''
    return 'RED(no summary)', [], text.strip()[-200:].replace('\n', ' ')


def run_side(side, only, tag):
    name = os.path.join(ROOT, 'var/measure', 'sabotage-8c2-%s%s.out' % (side, '.' + tag if tag else ''))
    selected = [x for x in M if side in x[5] and (not only or x[0] in only)]
    base = sh(command(side))
    state, _, summary = verdict(side, base.stdout + base.stderr)
    open(name, 'w').write('# side=%s filter=%s\nBASELINE\t%s\t%s\n' % (side, FILTERS.get(side, '-'), state, summary))
    if state != 'GREEN':
        print('baseline is not green: ' + summary + ' ' + (base.stdout + base.stderr)[-300:])
        return 1
    reds = greens = 0
    for mutation in selected:
        started = time.time()
        apply(mutation)
        try:
            result = sh(command(side))
        except subprocess.TimeoutExpired:
            result = None
        finally:
            restore_all()
        state, failed, summary = ('RED(timeout)', [], '') if result is None else verdict(side, result.stdout + result.stderr)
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
    parser.add_argument('--side', choices=[B, U, SB, SM])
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

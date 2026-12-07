#!/usr/bin/env python3
"""Sabotage campaign of lot 9B (the module stands alone at the root of TheliaCMS, and the script that mirrors it).

Each mutation: (id, file, old text, new text, label, runs), `runs` being a list of (suite, filter): the filter is the one of the
tests that aim at the mutation. Applied alone, its runs play, the file is restored (a `.keep` copy is made first and put back in a
`finally`, at exit and on a signal). The suites of departure play first, always: a mutation is read against a green baseline.

  sabotage-9b.py --check
  sabotage-9b.py [--only id,id] [--tag second]

Suites: `bundle` (the unit tests of the bundle, from its own vendor), `unit` (the unit suite of the module on the Thelia host),
`stan` (PHPStan of the module, `composer stan`: green is `[OK] No errors`, a mutation is read red on the message of the rule).
All run under the lock shared by the lots. The host directory is the one three levels above this clone (override with
CMS_HOST_DIR).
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
HOST = os.environ.get('CMS_HOST_DIR') or os.path.dirname(os.path.dirname(ROOT))
LOCK = 'flock %s/var/suites.lock ' % HOST
ANSI = re.compile(r'\x1b\[[0-9;]*[A-Za-z]')
BASELINES = {
    'bundle': 'ModuleRuleCopyTest|SchemaReferenceTest|MirrorModuleScriptTest',
    'unit': 'RepositoryFilesTest|ModuleArchiveTest|PackageManifestsTest',
    'stan': '',
}
M = []


def m(id, file, old, new, label, runs):
    M.append((id, file, old, new, label, list(runs)))


def bundle(flt):
    return ('bundle', flt)


def unit(flt):
    return ('unit', flt)


def stan():
    return ('stan', '')


REPOSITORY_FILES = 'thelia-module/Tests/Support/RepositoryFiles.php'
RULE_COPY = 'thelia-module/Tests/PHPStan/ContentDoesNotDependOnGenerationRule.php'
ATTRIBUTES = 'thelia-module/.gitattributes'
MANIFEST = 'thelia-module/composer.json'
BOOTSTRAP = 'thelia-module/phpstan-bootstrap.php'
SCHEMA_COPY = 'Tests/Fixtures/storage/TheliaMain.sql'
SCRIPT = 'tools/release/mirror-module.sh'
MIRROR = 'MirrorModuleScriptTest'

# The repository is not found: the test of the module that plays only there goes red (a skip that always happened would leave
# the tests that read the repository green and unplayed).
m('A-available-false', REPOSITORY_FILES, "return is_file(self::root().'/src/OpenStudioCmsBundle.php') && is_dir(self::root().'/thelia-module');", 'return false;',
  'RepositoryFiles::available() is always false', [unit('RepositoryFilesTest')])

# The copy of the rule.
m('B-rule-diverges', RULE_COPY, 'Content does not depend on Generation (ADR 12).', 'Content does not depend on Generation (ADR 13).', 'the copy of the rule in the module diverges from the one of the bundle',
  [bundle('ModuleRuleCopyTest')])
m('B-rule-wrong-namespace', RULE_COPY, 'namespace TheliaCMS\\Tests\\PHPStan;', 'namespace OpenStudio\\CmsBundle\\Tests\\PHPStan;', 'the copy keeps the namespace of the bundle',
  [bundle('ModuleRuleCopyTest')])
m('B-no-mapping', BOOTSTRAP, "$loader->addPsr4('TheliaCMS\\\\Tests\\\\PHPStan\\\\', __DIR__.'/Tests/PHPStan/');", '', 'the bootstrap does not map the rule from the folder of the module',
  [stan()])
m('B-content-names-generation', 'thelia-module/Content/Editing/DraftLock.php', 'use OpenStudio\\CmsBundle\\Content\\Editing\\StaleDraftException;\n',
  'use OpenStudio\\CmsBundle\\Content\\Editing\\StaleDraftException;\nuse OpenStudio\\CmsBundle\\Generation\\AiSettingsSentence;\n', 'a file of the content of the module names a class of the generation',
  [stan()])

# The attributes of the module.
m('C-tests-shipped', ATTRIBUTES, '/Tests export-ignore\n', '', 'the tests of the module are shipped in the archive', [unit('ModuleArchiveTest')])
m('C-phpstan-shipped', ATTRIBUTES, '/phpstan.dist.neon export-ignore\n', '', 'the configuration of PHPStan is shipped in the archive', [unit('ModuleArchiveTest')])
m('C-github-shipped', ATTRIBUTES, '/.github export-ignore\n', '', 'the workflows are shipped in the archive', [unit('ModuleArchiveTest')])

# The requirement of the bundle.
m('D-stability-flag', MANIFEST, '"openstudio/cms-bundle": "^1.0"', '"openstudio/cms-bundle": "^1.0@dev"', 'the requirement of the bundle carries a stability flag again',
  [unit('PackageManifestsTest')])

# The script.
m('E-no-license-kept', SCRIPT, '        LICENSE* | REVIEW.md | .github/* | .claude/*) return 0 ;;', '        REVIEW.md | .github/* | .claude/*) return 0 ;;', 'the LICENSE files of TheliaCMS are not kept',
  [bundle(MIRROR)])
m('E-no-removal', SCRIPT, '    rm -f "$checkout/$tracked"\n', '', 'the files of the checkout that are not the module are not removed', [bundle(MIRROR)])
m('E-no-dirty-refusal', SCRIPT, '|| refuse "the checkout has uncommitted changes: commit or discard them first"', '|| true', 'a checkout with changes is not refused', [bundle(MIRROR)])
m('E-no-inside-refusal', SCRIPT, '"$source_repository"/*) refuse "the checkout is this repository, or inside it: the mirror goes over a checkout of TheliaCMS" ;;', '"$source_repository"/*) : ;;',
  'a checkout inside this repository is not refused', [bundle(MIRROR)])
m('E-no-unknown-ref-refusal', SCRIPT, '|| refuse "unknown ref: $reference"', '|| true', 'an unknown ref is not refused', [bundle(MIRROR)])
m('E-no-repository-refusal', SCRIPT, '|| refuse "$checkout is not a git repository"', '|| true', 'a directory that is not a repository is not refused', [bundle(MIRROR)])
m('E-modes-lost', SCRIPT, '        if [[ "$mode" == 100755 ]]; then\n            chmod 755 "$target"\n        else\n            chmod 644 "$target"\n        fi\n', '        chmod 644 "$target"\n',
  'the execution bit of a file of the module is not kept', [bundle(MIRROR)])

# The reference of the schema, now played by the bundle.
m('F-schema-copy-differs', SCHEMA_COPY, 'DROP TABLE IF EXISTS `cms_page`;', 'DROP TABLE IF EXISTS `cms_page` ;', 'the copy of the schema in the bundle differs by one byte', [bundle('SchemaReferenceTest')])

APPLIED = []


def path(rel):
    return os.path.join(ROOT, rel)


def restore_all(*_):
    for entry in list(APPLIED):
        keep = entry + '.keep'
        if os.path.exists(keep):
            os.replace(keep, entry)
        APPLIED.remove(entry)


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
    # The mode of a script is kept on the copy, so that putting it back restores it.
    os.chmod(keep, os.stat(file).st_mode)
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
    print('mutations: %d, duplicate ids: %d, not applying: %d .keep left: %d' % (len(M), dup, bad, len(keeps)))
    return 0 if bad == 0 and not keeps and dup == 0 else 1


def command(suite, flt):
    bundle_dir = '/var/www/html/packages/cms-bundle'
    if suite == 'bundle':
        return 'ddev exec -d %s %s' % (bundle_dir, shlex.quote('vendor/bin/phpunit --colors=never --filter "%s"' % flt))
    if suite == 'unit':
        return 'ddev exec ' + shlex.quote('vendor/bin/phpunit -c packages/cms-bundle/thelia-module/phpunit.xml.dist --colors=never --filter "%s"' % flt)
    return 'ddev exec -d %s/thelia-module %s' % (bundle_dir, shlex.quote('composer stan -- --no-progress --no-ansi'))


def sh(suite, flt, timeout=2400):
    return subprocess.run(LOCK + command(suite, flt), shell=True, cwd=HOST, capture_output=True, text=True, timeout=timeout)


def verdict(suite, output):
    text = ANSI.sub('', output)
    if suite == 'stan':
        if '[OK] No errors' in text:
            return 'GREEN', [], 'No errors'
        if 'Content does not depend on Generation' in text:
            return 'RED', ['theliaCms.contentDependsOnGeneration'], 'the rule reports'
        if '[ERROR]' in text or 'Rule' in text or 'not found' in text:
            return 'RED(other)', [], re.sub(r'\s+', ' ', text.strip()[-200:])
        return 'RED(no summary)', [], re.sub(r'\s+', ' ', text.strip()[-200:])
    failed = re.findall(r'^\d+\) (\S+)', text, re.M)
    summary = re.search(r'^(OK[^\n]*|Tests: [^\n]*)', text, re.M)
    if re.search(r'^OK[ (,]', text, re.M):
        return 'GREEN', [], summary.group(1) if summary else ''
    if failed or (summary and summary.group(1).startswith('Tests:')):
        return 'RED', failed, summary.group(1) if summary else ''
    return 'RED(no summary)', [], text.strip()[-200:].replace('\n', ' ')


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('--check', action='store_true')
    parser.add_argument('--only', default='')
    parser.add_argument('--tag', default='')
    args = parser.parse_args()
    if args.check:
        sys.exit(check())
    if not os.path.isdir(HOST):
        parser.error('the suites run in the Thelia host: set CMS_HOST_DIR (got %r)' % HOST)
    only = [x for x in args.only.split(',') if x]
    name = os.path.join(ROOT, 'var/measure', 'sabotage-9b%s.out' % ('.' + args.tag if args.tag else ''))
    selected = [x for x in M if not only or x[0] in only]
    suites = sorted({run[0] for x in selected for run in x[5]})
    open(name, 'w').write('')
    for suite in suites:
        base = sh(suite, BASELINES[suite])
        state, _, summary = verdict(suite, base.stdout + base.stderr)
        open(name, 'a').write('BASELINE\t%s\t%s\t%s\n' % (suite, state, summary))
        if state != 'GREEN':
            print('baseline %s is not green: %s' % (suite, summary))
            sys.exit(1)
    reds = greens = 0
    for mutation in selected:
        for suite, flt in mutation[5]:
            started = time.time()
            apply(mutation)
            try:
                result = sh(suite, flt)
            except subprocess.TimeoutExpired:
                result = None
            finally:
                restore_all()
            state, failed, summary = ('RED(timeout)', [], '') if result is None else verdict(suite, result.stdout + result.stderr)
            reds += state.startswith('RED')
            greens += not state.startswith('RED')
            line = '%s\t%s\t%s\t%s\t%s\t%s\t%ds' % (mutation[0], suite, state, mutation[4], ' ; '.join(f.split('::')[-1] for f in failed[:6]), summary, time.time() - started)
            open(name, 'a').write(line + '\n')
            print(line, flush=True)
    open(name, 'a').write('TOTAL\truns=%d\tred=%d\tgreen=%d\n' % (reds + greens, reds, greens))
    print('TOTAL: runs=%d red=%d green=%d' % (reds + greens, reds, greens))


if __name__ == '__main__':
    main()

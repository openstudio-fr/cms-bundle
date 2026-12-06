#!/usr/bin/env python3
"""Sabotage campaign of lot 8D4 (what reads the repository instead of the installed package).

Each mutation: (id, file, old text, new text, label, suites). Applied alone, the filtered suites run, the file restored (a
`.keep` copy is made first and put back in a `finally`, at exit and on a signal).

  sabotage-8d4.py --check
  sabotage-8d4.py [--only id,id] [--tag second]

Suites: `unit` (the unit suite of the module, `SchemaReferenceTest`), `integration` (the integration suite of the module,
`ComponentBenchReplayTest`), `bundle` (the bundle alone, `ComponentBenchMediaCommandGuardTest` and `BenchCaseFolderTest`). All run on the host under
the lock shared by the lots. The host directory is the one three levels above this clone (override with CMS_HOST_DIR).

A mutation that points the helper at the installed package instead of the clone cannot be simulated on the working host
(they are the same folder): the helper is made to read a wrong folder instead.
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
ANSI = re.compile(r'\x1b\[[0-9;]*m')
BUNDLE_DIR = '/var/www/html/packages/cms-bundle'
M = []


def m(id, file, old, new, label, suites):
    M.append((id, file, old, new, label, suites))


HELPER = 'thelia-module/Tests/Support/RepositoryFiles.php'
COMMAND = 'src/Evaluation/ComponentBench/ComponentBenchMediaCommand.php'
CASES = 'src/Evaluation/ComponentBench/BenchCase.php'

m('H-root-one-level-up', HELPER,
  "return \\dirname(__DIR__, 3);", "return \\dirname(__DIR__, 4);",
  'the helper reads the folder above the clone', ['unit', 'integration'])
m('H-root-in-the-module', HELPER,
  "return \\dirname(__DIR__, 3);", "return \\dirname(__DIR__, 2);",
  'the helper reads thelia-module/ as the root of the repository', ['unit', 'integration'])
m('H-path-drops-the-relative', HELPER,
  "return self::root().'/'.ltrim($relative, '/');", "return self::root().'/'.ltrim($relative, '/').'x';",
  'the helper gives a path that does not exist', ['unit', 'integration'])
m('C-no-guard', COMMAND,
  "        if ($this->defaultDirectory === $input->getOption('dir') && !is_dir($this->defaultDirectory)) {",
  "        if (false) {",
  'the guard is removed: the command goes on to the importer and its manifest error', ['bundle'])
m('C-guard-says-success', COMMAND,
  "(a clone of it), not in the installed package: run this command from a clone, or give the folder of the media with --dir.</error>');\n\n            return Command::FAILURE;",
  "(a clone of it), not in the installed package: run this command from a clone, or give the folder of the media with --dir.</error>');\n\n            return Command::SUCCESS;",
  'the guard ends with success', ['bundle'])
m('C-guard-names-no-repository', COMMAND,
  "The media of the bench are in the repository openstudio-fr/cms-bundle (a clone of it), not in the installed package",
  "The media of the bench are not found",
  'the guard no longer says where the media are', ['bundle'])
m('B-no-guard', CASES,
  "        if (!is_dir($directory)) {", "        if (false) {",
  'the folder of cases is no longer checked: a missing folder gives no case', ['bundle'])
m('B-guard-names-no-repository', CASES,
  "the cases of the bench are in the repository openstudio-fr/cms-bundle (a clone of it)",
  "the cases of the bench are missing",
  'the refusal no longer says where the cases are', ['bundle'])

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


def command(suite):
    if suite == 'bundle':
        return 'ddev exec -d %s ' % BUNDLE_DIR + shlex.quote('vendor/bin/phpunit --colors=never --filter "ComponentBenchMediaCommandGuardTest|BenchCaseFolderTest"')
    if suite == 'unit':
        return 'ddev exec ' + shlex.quote('vendor/bin/phpunit -c packages/cms-bundle/thelia-module/phpunit.xml.dist --colors=never --filter SchemaReferenceTest')
    unset = '-u DATABASE_NAME -u DATABASE_USER -u DATABASE_PORT -u DATABASE_PASSWORD -u DATABASE_HOST'
    return 'ddev exec ' + shlex.quote('env %s php -d post_max_size=20M vendor/bin/phpunit -c packages/cms-bundle/thelia-module/phpunit.integration.xml.dist --colors=never --filter ComponentBenchReplayTest' % unset)


def sh(suite, timeout=1500):
    return subprocess.run(LOCK + command(suite), shell=True, cwd=HOST, capture_output=True, text=True, timeout=timeout)


def verdict(output):
    text = ANSI.sub('', output)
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
    name = os.path.join(ROOT, 'var/measure', 'sabotage-8d4%s.out' % ('.' + args.tag if args.tag else ''))
    selected = [x for x in M if not only or x[0] in only]
    suites = sorted({s for x in selected for s in x[5]})
    open(name, 'w').write('')
    for suite in suites:
        base = sh(suite)
        state, _, summary = verdict(base.stdout + base.stderr)
        open(name, 'a').write('BASELINE\t%s\t%s\t%s\n' % (suite, state, summary))
        if state != 'GREEN':
            print('baseline %s is not green: %s' % (suite, summary))
            sys.exit(1)
    reds = greens = 0
    for mutation in selected:
        for suite in mutation[5]:
            started = time.time()
            apply(mutation)
            try:
                result = sh(suite)
            except subprocess.TimeoutExpired:
                result = None
            finally:
                restore_all()
            state, failed, summary = ('RED(timeout)', [], '') if result is None else verdict(result.stdout + result.stderr)
            reds += state.startswith('RED')
            greens += not state.startswith('RED')
            line = '%s\t%s\t%s\t%s\t%s\t%s\t%ds' % (mutation[0], suite, state, mutation[4], ' ; '.join(f.split('::')[-1] for f in failed[:6]), summary, time.time() - started)
            open(name, 'a').write(line + '\n')
            print(line, flush=True)
    open(name, 'a').write('TOTAL\truns=%d\tred=%d\tgreen=%d\n' % (reds + greens, reds, greens))
    print('TOTAL: runs=%d red=%d green=%d' % (reds + greens, reds, greens))


if __name__ == '__main__':
    main()

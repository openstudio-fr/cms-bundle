#!/usr/bin/env python3
"""Sabotage campaign of lot 8D3 (the bundle registers nothing until `openstudio_cms:` is written).

Each mutation: (id, file, old text, new text, label). Applied alone, the filtered demo suite run, the file restored (a `.keep`
copy is made first and put back in a `finally`, at exit and on a signal).

  sabotage-8d3.py --check
  sabotage-8d3.py [--only id,id] [--tag second]

The suite is the Bundle folder of the demo (`InertBundleTest`, `OpenStudioCmsBundleTest`, `ConfigurationEnvTest`,
`HandWiredKernelTest`), run on the host under the lock shared by the lots (set CMS_HOST_DIR to the host directory).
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
DEMO_DIR = '/var/www/html/packages/cms-bundle/demo'
DB = 'DATABASE_URL="mysql://root:root@db:3306/cms_demo_test?serverVersion=10.11.0-MariaDB"'
M = []


def m(id, file, old, new, label):
    M.append((id, file, old, new, label))


BUNDLE = 'src/OpenStudioCmsBundle.php'

m('B-no-early-return', BUNDLE,
  "        if (null === $config['sign_in_route']) {\n            return;\n        }\n\n", '',
  'loadExtension() no longer returns when nothing is written: the bundle registers its services and the kernel dies on the Twig it needs')
m('B-no-boot-guard', BUNDLE,
  "        if (true !== $this->container?->has(SiteMediaLibraryFill::class)) {\n            return;\n        }\n\n", '',
  'boot() takes the fill from a container that has none')
m('B-no-inert-pass', BUNDLE,
  "                if (!$config[self::WRITTEN] && null === $config['sign_in_route'] && null === $config['media_directory']) {\n                    return $config;\n                }\n\n", '',
  'the root validation no longer lets an empty configuration through: the two required keys refuse it')
m('B-sign-in-route-optional', BUNDLE,
  "foreach (['sign_in_route', 'media_directory'] as $required)", "foreach (['media_directory'] as $required)",
  'sign_in_route is no longer required when a key is written')
m('B-media-directory-optional', BUNDLE,
  "foreach (['sign_in_route', 'media_directory'] as $required)", "foreach (['sign_in_route'] as $required)",
  'media_directory is no longer required when a key is written')
m('B-no-written-mark', BUNDLE,
  "[] === $written ? $written : $written + [self::WRITTEN => true]", "$written",
  'a configuration that writes a key is no longer marked: `site` alone is inert')
m('B-empty-config-unmarks', BUNDLE,
  "[] === $written ? $written : $written + [self::WRITTEN => true]", "[] === $written ? [self::WRITTEN => false] : $written + [self::WRITTEN => true]",
  'an empty configuration merged after a written one erases the mark: the written key is no longer asked for the required ones')
m('B-empty-config-overwrites-keys', BUNDLE,
  "[] === $written ? $written : $written + [self::WRITTEN => true]", "[] === $written ? ['sign_in_route' => 'x', 'media_directory' => 'y'] : $written + [self::WRITTEN => true]",
  'an empty configuration gives the two keys a value of its own (the first design): merged after a full one it replaces the real values')
m('B-written-mark-always', BUNDLE,
  "!$config[self::WRITTEN] && null === $config['sign_in_route']", "null === $config['sign_in_route']",
  'the mark is ignored, any configuration with no key is inert even when the mark says a key is written')

# The unknown cost: a cost really printed on a screen must be seen by the three assertions made word-bound.
CELL = 'templates/backOffice/default-twig/content/edit.html.twig'
CANDIDATE = 'templates/backOffice/default-twig/components/site/candidate.html.twig'
m('C-history-prints-cost', CELL,
  '<td class="text-end text-nowrap">{% if row.cost is not null %}{{ row.cost }} USD{% endif %}</td>',
  '<td class="text-end text-nowrap">0.0012 USD</td>',
  'the history of the editor prints a real cost, 0.0012 USD')
m('C-history-prints-zero-cost', CELL,
  '<td class="text-end text-nowrap">{% if row.cost is not null %}{{ row.cost }} USD{% endif %}</td>',
  '<td class="text-end text-nowrap">0.0004</td>',
  'the history of the editor prints a bare 0.0004, no unit')
m('C-candidate-prints-cost', CANDIDATE,
  '</strong> {{ candidate.request }}</div>',
  '</strong> {{ candidate.request }} <span>0.0012 USD</span></div>',
  'the outcome of a component of the site prints a real cost, 0.0012 USD')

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
    _, rel, old, new, _ = mutation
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


def command():
    return 'ddev exec -d %s ' % DEMO_DIR + shlex.quote(DB + ' vendor/bin/phpunit --colors=never --filter "InertBundleTest|OpenStudioCmsBundleTest|ConfigurationEnvTest|HandWiredKernelTest|UnknownCostTest"')


def sh(timeout=900):
    return subprocess.run(LOCK + command(), shell=True, cwd=HOST, capture_output=True, text=True, timeout=timeout)


def verdict(output):
    text = ANSI.sub('', output)
    failed = re.findall(r'^\d+\) (\S+)', text, re.M)
    summary = re.search(r'^(OK[^\n]*|Tests: [^\n]*)', text, re.M)
    if re.search(r'^OK \(', text, re.M):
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
    if not HOST or not os.path.isdir(HOST):
        parser.error('the suites run in the Thelia host: set CMS_HOST_DIR to its directory (got %r)' % HOST)
    only = [x for x in args.only.split(',') if x]
    name = os.path.join(ROOT, 'var/measure', 'sabotage-8d3%s.out' % ('.' + args.tag if args.tag else ''))
    base = sh()
    state, _, summary = verdict(base.stdout + base.stderr)
    open(name, 'w').write('BASELINE\t%s\t%s\n' % (state, summary))
    if state != 'GREEN':
        print('baseline is not green: ' + summary)
        sys.exit(1)
    reds = greens = 0
    selected = [x for x in M if not only or x[0] in only]
    for mutation in selected:
        started = time.time()
        apply(mutation)
        try:
            result = sh()
        except subprocess.TimeoutExpired:
            result = None
        finally:
            restore_all()
        state, failed, summary = ('RED(timeout)', [], '') if result is None else verdict(result.stdout + result.stderr)
        reds += state.startswith('RED')
        greens += not state.startswith('RED')
        line = '%s\t%s\t%s\t%s\t%s\t%ds' % (mutation[0], state, mutation[4], ' ; '.join(f.split('::')[-1] for f in failed[:6]), summary, time.time() - started)
        open(name, 'a').write(line + '\n')
        print(line, flush=True)
    open(name, 'a').write('TOTAL\tmutations=%d\tred=%d\tgreen=%d\n' % (len(selected), reds, greens))
    print('TOTAL: mutations=%d red=%d green=%d' % (len(selected), reds, greens))


if __name__ == '__main__':
    main()

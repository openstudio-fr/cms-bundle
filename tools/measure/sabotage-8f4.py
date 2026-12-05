#!/usr/bin/env python3
"""Sabotage campaign of lot 8F4 (`.d-none` and its breakpoint forms in the sheet of the Symfony layout).

Each mutation: (id, file, old text, new text, label). Applied alone, `LayoutStylesheetTest` of the demonstration run, the
file restored (a `.keep` copy is made first and put back in a `finally`, at exit and on a signal).

  sabotage-8f4.py --check
  sabotage-8f4.py [--only id,id] [--tag second]

The run waits for the lock shared by the lots. The sheet is read from disk by the route of the bundle: no compiled container
is involved, nothing to rename.
"""
import argparse
import atexit
import glob
import os
import re
import signal
import subprocess
import sys
import time

ROOT = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
HOST = os.environ.get('CMS_HOST_DIR', '')
LOCK = 'flock %s/var/suites.lock ' % HOST
ANSI = re.compile(r'\x1b\[[0-9;]*m')
DEMO_DIR = '/var/www/html/packages/cms-bundle/demo'
DATABASE = 'DATABASE_URL="mysql://root:root@db:3306/cms_demo_test?serverVersion=10.11.0-MariaDB"'
M = []

CSS = 'templates/backOffice/default-twig/assets/cms-admin.css'
NONE = '.d-none { display: none !important; }\n'
MD = '@media (min-width: 768px) { .d-md-block { display: block !important; } }\n'
LG = '@media (min-width: 992px) { .d-lg-block { display: block !important; } }\n'
XL = '@media (min-width: 1200px) { .d-xl-table-cell { display: table-cell !important; } }\n'


def m(id, file, old, new, label):
    M.append((id, file, old, new, label))


m('D-none-removed', CSS, NONE, '', 'the sheet has no .d-none: every hidden part of a screen is drawn')
m('D-none-not-important', CSS, '.d-none { display: none !important; }', '.d-none { display: none; }', '.d-none without !important: .d-flex, .btn and .form-control win over it')
m('D-none-displays-block', CSS, '.d-none { display: none !important; }', '.d-none { display: block !important; }', '.d-none shows instead of hiding')
m('D-md-removed', CSS, MD, '', 'the filter spacers of the media list never show, even wide')
m('D-lg-removed', CSS, LG, '', 'the gap column of the SVG previews never shows, even wide')
m('D-xl-removed', CSS, XL, '', 'the Type and Tags columns never show, even wide')
m('D-xl-wide-wrong', CSS, '@media (min-width: 1200px) { .d-xl-table-cell', '@media (min-width: 1600px) { .d-xl-table-cell', 'the columns show only from 1600 px')
m('D-md-before-none', CSS, NONE + MD, MD + NONE, '.d-none comes after .d-md-block and wins over it above 768 px')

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
    file = path(mutation[1])
    text = open(file, encoding='utf-8').read()
    if text.count(mutation[2]) != 1:
        raise RuntimeError('%s: old text found %d times' % (mutation[0], text.count(mutation[2])))
    keep = file + '.keep'
    if os.path.exists(keep):
        raise RuntimeError(keep + ' already exists')
    with open(keep, 'w', encoding='utf-8') as handle:
        handle.write(text)
    APPLIED.append(file)
    with open(file, 'w', encoding='utf-8') as handle:
        handle.write(text.replace(mutation[2], mutation[3]))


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


def sh(command, timeout=900):
    return subprocess.run(LOCK + command, shell=True, cwd=HOST, capture_output=True, text=True, timeout=timeout)


def command():
    import shlex
    return 'ddev exec -d %s ' % DEMO_DIR + shlex.quote("%s vendor/bin/phpunit --colors=never --filter LayoutStylesheetTest" % DATABASE)


def verdict(output):
    text = ANSI.sub('', output)
    failed = re.findall(r'^\d+\) (\S+)', text, re.M)
    summary = re.search(r'^(OK[^\n]*|Tests: [^\n]*)', text, re.M)
    if re.search(r'^OK \(', text, re.M):
        return 'GREEN', [], summary.group(1) if summary else ''
    if failed or (summary and summary.group(1).startswith('Tests:')):
        return 'RED', failed, summary.group(1) if summary else ''
    return 'RED(no summary)', [], text.strip()[-200:].replace('\n', ' ')


def run(only, tag):
    name = os.path.join(ROOT, 'var/measure', 'sabotage-8f4%s.out' % ('.' + tag if tag else ''))
    selected = [x for x in M if not only or x[0] in only]
    open(name, 'w').write('')
    base = sh(command())
    state, _, summary = verdict(base.stdout + base.stderr)
    open(name, 'a').write('BASELINE\tdemo\t%s\t%s\n' % (state, summary))
    if state != 'GREEN':
        print('baseline is not green: %s %s' % (summary, (base.stdout + base.stderr)[-300:]))
        return 1
    reds = greens = 0
    for mutation in selected:
        started = time.time()
        apply(mutation)
        try:
            result = sh(command())
        except subprocess.TimeoutExpired:
            result = None
        finally:
            restore_all()
        state, failed, summary = ('RED(timeout)', [], '') if result is None else verdict(result.stdout + result.stderr)
        reds += state.startswith('RED')
        greens += not state.startswith('RED')
        line = '%s\tdemo\t%s\t%s\t%s\t%s\t%ds' % (mutation[0], state, mutation[4], ' ; '.join(f.split('::')[-1] for f in failed[:6]), summary, time.time() - started)
        open(name, 'a').write(line + '\n')
        print(line, flush=True)
    open(name, 'a').write('TOTAL\tmutations=%d\tred=%d\tgreen=%d\n' % (len(selected), reds, greens))
    print('TOTAL: mutations=%d red=%d green=%d' % (len(selected), reds, greens))
    return 0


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
    sys.exit(run([x for x in args.only.split(',') if x], args.tag))


if __name__ == '__main__':
    main()

#!/usr/bin/env python3
"""Sabotage campaign of lot 8F1 (the notice of the content screen on both hosts, the log prefix of the core).

Each mutation: (id, file, old text, new text, label, sides). Applied alone, the filtered suite of each side run, the file
restored (a `.keep` copy is made first and put back in a `finally`, at exit and on a signal).

  sabotage-8f1.py --check
  sabotage-8f1.py --side bundle|thelia|demo [--only id,id] [--tag second]

`bundle` is the unit suite of the bundle alone, `thelia` the integration suite of the module on the host, `demo` the
suite of the demonstration application. Every run waits for the lock shared by the lots. No suite calls a network.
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

BU, TH, DE = 'bundle', 'thelia', 'demo'
FILTERS = {
    BU: 'LogPrefixTest|ComponentCallTest',
    TH: 'ContentScreenContractTest::testTheNoticeOfAProfileWithoutTheGenerator',
    DE: 'ContentScreenTest::testTheNoticeOfAProfileWithoutTheGenerator',
}
M = []


def m(id, file, old, new, label, sides):
    M.append((id, file, old, new, label, tuple(sides)))


NOTICE = 'templates/backOffice/default-twig/content/edit.html.twig'
# 1. The condition of the sentence removed: every profile is promised the publication.
m('N-always-publish', NOTICE, "{% if may_publish %}{{ 'Your profile may read this screen and publish", "{% if true %}{{ 'Your profile may read this screen and publish", 'the notice always says "and publish", whatever the right to publish', (TH, DE))
# 2. The condition inverted.
m('N-inverted', NOTICE, "{% if may_publish %}{{ 'Your profile may read this screen and publish", "{% if not may_publish %}{{ 'Your profile may read this screen and publish", 'the sentence is chosen the wrong way round', (TH, DE))
# 3. The sentence of the profile that may not publish loses nothing: both say the same.
m('N-never-publish', NOTICE, "{% if may_publish %}{{ 'Your profile may read this screen and publish", "{% if false %}{{ 'Your profile may read this screen and publish", 'the notice never mentions the publication', (TH, DE))
# 4-6. A message of the core put back at the old prefix.
m('L-text-literal', 'src/Generation/Text/TextGenerator.php', "LogPrefix::CORE.'the generated text", "'TheliaCMS: the generated text", 'a message of the text generator back at the old prefix', (BU,))
m('L-render-literal', 'src/Content/Site/SiteTemplateRenderer.php', "LogPrefix::CORE.'a component of the site draws {code}", "'TheliaCMS: a component of the site draws {code}", 'a message of the site renderer back at the old prefix', (BU,))
m('L-constant', 'src/Log/LogPrefix.php', "'OpenStudioCMS: '", "'TheliaCMS: '", 'the constant of the core holds the old prefix', (BU,))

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
        count = open(path(mutation[1]), encoding='utf-8').read().count(mutation[2])
        if count != 1:
            bad += 1
            print('NOT APPLYING %s: %d occurrences in %s' % (mutation[0], count, mutation[1]))
    keeps = [k for k in glob.glob(ROOT + '/**/*.keep', recursive=True) if '/vendor/' not in k and '/node_modules/' not in k]
    ids = [x[0] for x in M]
    dup = len(ids) - len(set(ids))
    per_side = {s: sum(1 for x in M if s in x[5]) for s in (BU, TH, DE)}
    print('mutations: %d (bundle %d, thelia %d, demo %d), duplicate ids: %d' % (len(M), per_side[BU], per_side[TH], per_side[DE], dup))
    print('not applying: %d .keep left: %d' % (bad, len(keeps)))
    for k in keeps:
        print('  ' + k)
    return 0 if bad == 0 and not keeps and dup == 0 else 1


def sh(command, timeout=1500):
    return subprocess.run(LOCK + command, shell=True, cwd=HOST, capture_output=True, text=True, timeout=timeout)


def clear_caches(side):
    stamp = time.time_ns()
    if side == TH:
        subprocess.run('[ -e var/cache/test ] && mv var/cache/test var/cache/test.sab-%d; rm -rf var/cache/test.sab-*; true' % stamp, shell=True, cwd=HOST)
    elif side == DE:
        subprocess.run("ddev exec 'for d in /tmp/openstudio-cms-demo/cache/test /tmp/openstudio-cms-demo/cache/test-* /tmp/openstudio-cms-demo/media; do case \"${d##*/}\" in *.*) continue;; esac; [ -e \"$d\" ] && mv \"$d\" \"$d.sab.%d\"; done; rm -rf /tmp/openstudio-cms-demo/cache/*.sab.* /tmp/openstudio-cms-demo/*.sab.*; true'" % stamp, shell=True, cwd=HOST)


def command(side):
    f = FILTERS[side]
    if side == BU:
        return 'ddev exec -d %s ' % BUNDLE_DIR + shlex.quote("vendor/bin/phpunit --colors=never --filter '%s'" % f)
    if side == TH:
        env = '-u DATABASE_NAME -u DATABASE_USER -u DATABASE_PORT -u DATABASE_PASSWORD -u DATABASE_HOST'
        return 'ddev exec ' + shlex.quote("env %s php -d post_max_size=20M vendor/bin/phpunit -c packages/cms-bundle/thelia-module/phpunit.integration.xml.dist --colors=never --filter '%s'" % (env, f))
    inner = 'DATABASE_URL="mysql://root:root@db:3306/cms_demo_test?serverVersion=10.11.0-MariaDB" vendor/bin/phpunit --colors=never --filter \'%s\'' % f
    return 'ddev exec -d %s/demo ' % BUNDLE_DIR + shlex.quote(inner)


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
    name = os.path.join(ROOT, 'var/measure', 'sabotage-8f1-%s%s.out' % (side, '.' + tag if tag else ''))
    selected = [x for x in M if side in x[5] and (not only or x[0] in only)]
    clear_caches(side)
    base = sh(command(side))
    state, _, summary = verdict(base.stdout + base.stderr)
    open(name, 'w').write('# side=%s filter=%s\nBASELINE\t%s\t%s\n' % (side, FILTERS[side], state, summary))
    if state != 'GREEN':
        print('baseline is not green: ' + summary + ' ' + (base.stdout + base.stderr)[-400:])
        return 1
    reds = greens = 0
    for mutation in selected:
        started = time.time()
        apply(mutation)
        try:
            clear_caches(side)
            result = sh(command(side))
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
    clear_caches(side)
    open(name, 'a').write('TOTAL\tmutations=%d\tred=%d\tgreen=%d\n' % (len(selected), reds, greens))
    print('TOTAL %s: mutations=%d red=%d green=%d' % (side, len(selected), reds, greens))
    return 0


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('--check', action='store_true')
    parser.add_argument('--side', choices=[BU, TH, DE])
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

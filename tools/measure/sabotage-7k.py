#!/usr/bin/env python3
"""Sabotage campaign of lot 7K (the skills without a shop in the core, the shop's text kept by the Thelia adapter).

Each mutation: (id, file, old text, new text, label, sides). Applied alone, the filtered suite of each side run, the file
restored (a `.keep` copy is made first and put back in a `finally`, at exit and on a signal).

  sabotage-7k.py --check
  sabotage-7k.py --side unit|demo|thelia [--only id,id] [--tag second] [--root <dir of the module>]

unit and demo run in the worktree (its own outillage in var/), thelia in the host, on the clone the host loads (`--root`
must then be that clone). Every suite waits for the lock shared by the lots; the caches are renamed, never deleted.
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
HOSTDIR = os.environ.get('CMS_HOST_DIR', '')
LOCK = 'flock %s/var/suites.lock ' % HOSTDIR
ANSI = re.compile(r'\x1b\[[0-9;]*m')

SF = 'src/Skill/SkillFiles.php'
MOD = 'thelia-module/TheliaCMS.php'
CC = 'skills/catalogue/SKILL.md'
CP = 'skills/page-structure/SKILL.md'
AC = 'thelia-module/Skill/skills/catalogue/SKILL.md'

U, D, T = 'unit', 'demo', 'thelia'
M = []


def m(id, file, old, new, label, sides):
    M.append((id, file, old, new, label, tuple(sides)))


m('SF-host-skip', SF, "foreach ($this->hostSkillsDirectories as $directory) {", "foreach ([] as $directory) {", 'the folders of the host are not read', (U, T))
m('SF-rank-lost', SF, "isset($skills[$skill->code]) ? $skills[$skill->code]->position : ++$position", "++$position", 'a host skill that replaces one goes last', (U, T))
m('SF-new-rank', SF, "$skills[$skill->code]->position : ++$position)", "$skills[$skill->code]->position : 0)", 'a new host skill takes rank 0', (U,))
m('SF-origin', SF, "self::readDirectory($directory, Skill::ORIGIN_MODULE, $hostPosition)", "self::readDirectory($directory, Skill::ORIGIN_THEME, $hostPosition)", 'a host skill says it comes from the theme', (U, T))
m('SF-always', SF, "            always: $skill->always,\n            shippedBody: $skill->shippedBody,\n        );\n    }\n", "            always: false,\n            shippedBody: $skill->shippedBody,\n        );\n    }\n", 'a host skill loses always', (U, T))
m('MOD-wiring', MOD, "->arg('$hostSkillsDirectories', [__DIR__.'/Skill/skills']);", ";", 'the adapter gives no folder of skills', (T,))
m('CC-shop-word', CC, "  content — reviews, reassurance items, a heading band —", "  content — reviews, reassurance items, a row of products, a heading band —", 'the core text of catalogue talks of products', (U, D))
m('CP-tool', CP, "# Page structure\n", "# Page structure\n\nFind them with `search_products`.\n", 'the core text of page-structure names search_products', (U, D))
m('AC-rule', AC, "    arguments: that is columns.", "    arguments: that is a list.", 'a common rule changed in the copy of the adapter only', (U, T))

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
    keeps = [k for k in glob.glob(ROOT + '/**/*.keep', recursive=True) if '/vendor/' not in k]
    print('mutations: %d, not applying: %d, .keep left: %d' % (len(M), bad, len(keeps)))
    return 0 if bad == 0 and not keeps else 1


def sh(command, timeout=1500):
    return subprocess.run(LOCK + command, shell=True, cwd=HOSTDIR, capture_output=True, text=True, timeout=timeout)


def container(rel):
    return '/var/www/html/' + os.path.relpath(path(rel), HOSTDIR)


def command(side):
    if side == U:
        return 'ddev exec -d %s "/var/www/html/vendor/bin/phpunit -c var/phpunit.worktree.xml --colors=never --filter \'SkillFilesTest|ShippedSkillsTest\'"' % container('')
    if side == D:
        return 'ddev exec -d %s \'mkdir -p /tmp/cms-demo-7k && DATABASE_URL="mysql://root:root@db:3306/cms_demo_test_7k?serverVersion=10.11.0-MariaDB" TMPDIR=/tmp/cms-demo-7k vendor/bin/phpunit --colors=never --filter ShippedSkillsTest\'' % container('demo')
    return "ddev exec \"env -u DATABASE_NAME php -d post_max_size=20M vendor/bin/phpunit -c local/modules/TheliaCMS/phpunit.integration.xml.dist --colors=never --filter 'ShippedSkillsOnTheliaTest|SkillRepositoryTest|SkillScreenTest'\""


def rename_cache(side):
    if side == T:
        subprocess.run('[ -e var/cache/test ] && mv var/cache/test var/cache/test.sab7k-%d; true' % time.time_ns(), shell=True, cwd=HOSTDIR)
    if side == D:
        sh("ddev exec 'for d in /tmp/cms-demo-7k/openstudio-cms-demo/cache/test /tmp/cms-demo-7k/openstudio-cms-demo/cache/test-*; do [ -e \"$d\" ] && mv \"$d\" \"$d.sab7k-%d\"; done; true'" % time.time_ns())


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
    name = os.path.join(ROOT, 'var/measure', 'sabotage-7k-%s%s.out' % (side, '.' + tag if tag else ''))
    selected = [x for x in M if side in x[5] and (not only or x[0] in only)]
    rename_cache(side)
    base = sh(command(side))
    state, _, summary = verdict(base.stdout + base.stderr)
    open(name, 'w').write('# side=%s root=%s\nBASELINE\t%s\t%s\n' % (side, ROOT, state, summary))
    if state != 'GREEN':
        print('baseline is not green: ' + summary + ' ' + (base.stdout + base.stderr)[-300:])
        return 1
    reds = greens = 0
    for mutation in selected:
        started = time.time()
        apply(mutation)
        try:
            # A mutation of the wiring or of a skill file changes the container or what it caches: renamed both ways.
            rename_cache(side)
            result = sh(command(side))
        except subprocess.TimeoutExpired:
            result = None
        finally:
            restore_all()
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
    global ROOT
    parser = argparse.ArgumentParser()
    parser.add_argument('--check', action='store_true')
    parser.add_argument('--side', choices=[U, D, T])
    parser.add_argument('--only', default='')
    parser.add_argument('--tag', default='')
    parser.add_argument('--root', default='')
    args = parser.parse_args()
    ROOT = os.path.abspath(args.root) if args.root else ROOT
    if args.check:
        sys.exit(check())
    if not args.side:
        parser.error('--side or --check')
    if not HOSTDIR or not os.path.isdir(HOSTDIR):
        parser.error('the suites run in the Thelia host: set CMS_HOST_DIR to its directory (got %r)' % HOSTDIR)
    sys.exit(run_side(args.side, [x for x in args.only.split(',') if x], args.tag))


if __name__ == '__main__':
    main()

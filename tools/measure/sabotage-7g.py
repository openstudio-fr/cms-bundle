#!/usr/bin/env python3
"""Sabotage campaign of lot 7G (the leftovers of step 7: the line of the report of the purge of the generator prompts per
host, `prompt_retention_days` end to end, a stream of tool calls alone cut half way on the doubles).

Each mutation: (id, file, old text, new text, label, sides). Applied alone, the filtered suite of each side run, the file
restored (a `.keep` copy is made first and put back in a `finally`, at exit and on a signal).

  sabotage-7g.py --check
  sabotage-7g.py --side unit|demo|thelia [--only id,id] [--tag second]

Every suite waits for the lock shared by the lots; the caches are renamed, never deleted. No suite calls a network.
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

PP = 'src/Generation/PromptPurger.php'
LP = 'src/Symfony/Generation/LoggedPrompts.php'
TKP = 'thelia-module/Generation/Ai/TheliaKeptPrompts.php'
KER = 'demo/src/Kernel.php'
SS = 'src/Symfony/SymfonyServices.php'
SG = 'Tests/Support/ScriptedGateway.php'
FG = 'thelia-module/Tests/Support/FakeAiGateway.php'
OS = 'src/Generation/Ai/ObservedStream.php'

U, D, T = 'unit', 'demo', 'thelia'
FILTERS = {
    U: 'ObservedStreamTest|PromptPurgerRulesTest|InMemoryKeptPromptsTest|ScriptedGatewayContractTest|TheliaGatewayContractTest',
    D: 'PromptRetentionDaysTest|PromptPurgerTest|LoggedPromptsTest|KernelVariantsTest',
    T: 'GenerationRunTrackingTest|PromptPurgerTest|MaintenancePurgeTest|TheliaKeptPromptsTest',
}
M = []


def m(id, file, old, new, label, sides):
    M.append((id, file, old, new, label, tuple(sides)))


# 2. The line of the report of the purge of the prompts of the generator.
m('PP-name', PP, "\\sprintf('CMS generator prompts (as %s)', $this->prompts->logName())", "'CMS generator prompts (as the AI log of the core)'", 'the line ignores the host and says the log of the core', (D,))
m('LP-name', LP, "return 'the AI usage log of the bundle';", "return 'the AI log of the core';", 'Symfony: the log is called the one of the core', (D,))
m('TKP-name', TKP, "return 'the AI log of the core';", "return 'the AI usage log of the bundle';", 'Thelia: the log is called the one of the bundle', (T,))
# 3. prompt_retention_days, end to end.
m('KER-days', KER, "'advanced' => 'mock-advanced'],\n                promptRetentionDays: $days,\n", "'advanced' => 'mock-advanced'],\n", 'the demonstration gives no days to the mock platform', (D,))
m('KER-days-variant', KER, "'|retention-'.self::variable('DEMO_PROMPT_RETENTION_DAYS')", "''", 'the days are no variant of the container', (D,))
m('SS-days-purge', SS, "->arg('$retentionDays', $ai->promptRetentionDays ?? AiConfiguration::DEFAULT_PROMPT_RETENTION_DAYS);\n        // The ledger", "->arg('$retentionDays', AiConfiguration::DEFAULT_PROMPT_RETENTION_DAYS);\n        // The ledger", 'the purge of the usage log keeps the default days', (D,))
m('SS-days-ledger', SS, "->arg('$retentionDays', $ai->promptRetentionDays ?? AiConfiguration::DEFAULT_PROMPT_RETENTION_DAYS);\n        $services->alias(KeptPrompts::class", "->arg('$retentionDays', AiConfiguration::DEFAULT_PROMPT_RETENTION_DAYS);\n        $services->alias(KeptPrompts::class", 'the purge of the ledger keeps the default days', (D,))
# 4. A stream of tool calls alone, cut half way.
m('SG-tools', SG, ', ...array_map(static fn (): StreamProgress => new StreamProgress(), $toolCalls)]', ']', 'the scripted gateway drops the tool calls of a cut', (U,))
m('FG-tools', FG, ', ...array_map(static fn (AiToolCall $call): StreamEvent => new ToolCallReceived($call), $toolCalls)]', ']', 'the fake gateway drops the tool calls of a cut', (T,))
m('OS-received', OS, "$received = true;\n\n                if ($event instanceof StreamText)", "$received = $event instanceof StreamText;\n\n                if ($event instanceof StreamText)", 'a call received does not count as received', (U, T))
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
    per_side = {s: sum(1 for x in M if s in x[5]) for s in (U, D, T)}
    print('mutations: %d (unit %d, demo %d, thelia %d), duplicate ids: %d, not applying: %d .keep left: %d' % (len(M), per_side[U], per_side[D], per_side[T], dup, bad, len(keeps)))
    return 0 if bad == 0 and not keeps and dup == 0 else 1


def sh(command, timeout=1500):
    return subprocess.run(LOCK + command, shell=True, cwd=HOST, capture_output=True, text=True, timeout=timeout)


def command(side):
    if side == U:
        return 'ddev exec ' + shlex.quote("vendor/bin/phpunit -c local/modules/TheliaCMS/phpunit.xml.dist --colors=never --filter '%s'" % FILTERS[U])
    if side == T:
        return 'ddev exec ' + shlex.quote("env -u DATABASE_NAME -u DATABASE_USER -u DATABASE_PORT -u DATABASE_PASSWORD -u DATABASE_HOST php -d post_max_size=20M vendor/bin/phpunit -c local/modules/TheliaCMS/phpunit.integration.xml.dist --colors=never --filter '%s'" % FILTERS[T])
    return "ddev exec -d /var/www/html/local/modules/TheliaCMS/demo 'DATABASE_URL=\"mysql://root:root@db:3306/cms_demo_test?serverVersion=10.11.0-MariaDB\" vendor/bin/phpunit --colors=never --filter \"%s\"'" % FILTERS[D]


def rename_cache(side):
    stamp = time.time_ns()
    if side == D:
        # Only the live caches (`test`, `test-<variant>`): a renamed one holds a dot and is left as it is.
        sh("ddev exec 'for d in /tmp/openstudio-cms-demo/cache/test /tmp/openstudio-cms-demo/cache/test-*; do case \"${d##*/}\" in *.*) continue;; esac; [ -e \"$d\" ] && mv \"$d\" \"$d.sab7g-%d\"; done; true'" % stamp)
    if side == T:
        sh('[ -e var/cache/test ] && mv var/cache/test var/cache/test.sab7g-%d; true' % stamp)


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
    name = os.path.join(ROOT, 'var/measure', 'sabotage-7g-%s%s.out' % (side, '.' + tag if tag else ''))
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
        renamed = side in (D, T)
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
    parser.add_argument('--side', choices=[U, D, T])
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

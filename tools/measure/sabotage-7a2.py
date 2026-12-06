#!/usr/bin/env python3
"""Sabotage campaign of lot 7A2 (the generators of the module on the AI port).

Each mutation: (id, file, old text, new text, label, sides). Applied alone, the filtered suite of each side run, the file
restored (a `.keep` copy is made first and put back in a `finally`, at exit and on a signal).

  sabotage-7a2.py --check                       every old text exists exactly once, no .keep is left
  sabotage-7a2.py --side thelia|unit [--only id,id] [--tag second]
                                                result lines in var/measure/sabotage-7a2-<side>[.<tag>].out

The suites run through `ddev exec` in the host directory, given by `--host <dir>` or the environment variable
CMS_HOST_DIR (needed by `--side`, not by `--check`). The caches of the host are renamed, never deleted.

One suite at a time: never run two sides at once (they share the test database and the caches).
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
OUT = os.path.join(ROOT, 'var/measure')

THELIA = 'ProvenanceTest|GatewayRefusalsTest|PageGeneratorTest|TextGeneratorTest|ReferenceFileGuardrailTest|ComponentGeneratorTest|GenerationRunTrackingTest|TypedPageGenerationTest|GenerateCommandTest|ImportImageToolTest|MakeComponentToolTest'
UNIT = 'UsageTest|ObservedStreamTest|GatewayFailuresTest|ScriptedGatewayContractTest|TheliaGatewayContractTest|ProvenanceMarkTest|ProvenanceNormalizerTest|GeneratorToolDefinitionsTest'

OS = 'src/Generation/Ai/ObservedStream.php'
G = 'thelia-module/Generation/Ai/TheliaGateway.php'
GF = 'src/Generation/Ai/GatewayFailures.php'
SC = 'src/Generation/Ai/StreamCutException.php'
SB = 'src/Generation/Ai/SentBackAnswer.php'
GR = 'src/Generation/Ai/Gateway/GatewayRefusal.php'
PM = 'src/Content/ProvenanceMark.php'
PG = 'src/Generation/PageGenerator.php'
TG = 'src/Generation/Text/TextGenerator.php'
CG = 'src/Generation/Component/ComponentGenerator.php'
US = 'src/Generation/Usage.php'
RG = 'thelia-module/Generation/Guardrail/ReferenceFileGuardrail.php'
GL = 'src/Generation/GenerationLog.php'
SG = 'Tests/Support/ScriptedGateway.php'

T, U = 'thelia', 'unit'
TU = (T, U)

M = []


def m(id, file, old, new, label, sides=(U,)):
    M.append((id, file, old, new, label, tuple(sides)))


# ---- reading a stream: what is a cut, asked again once
m('OS-received', OS, "                $received = true;\n", "", 'nothing received ever counts: a cut half way is a plain refusal', TU)
m('OS-received-text', OS, "                $received = true;\n\n                if ($event instanceof StreamText) {", "\n                if ($event instanceof StreamText) {\n                $received = true;", 'only a text counts as received: a stream of tool calls only is no longer asked again', TU)
m('OS-without-end', OS, "                if ($refusal->withoutItsEnd) {", "                if (false) {", 'a stream closed without its end is no longer a cut when nothing came', TU)
m('OS-after', OS, "                if ($received) {", "                if (false) {", 'a stream cut after its first event is a plain refusal', TU)
m('OS-retryable', OS, "RefusalKind::ProviderDown === $refusal->kind && $refusal->retryable", "RefusalKind::ProviderDown === $refusal->kind", 'a refusal for good is taken for a cut', TU)
m('G-progress', G, "                    yield new StreamProgress();\n", "", 'an event that is neither text nor end is not given', TU)
m('G-ended', G, "        throw GatewayRefusal::endedWithoutItsEnd();", "        throw GatewayRefusal::providerDown(true);", 'a stream without its end is a provider failure', TU)
m('GR-flag', GR, "previous: $previous, withoutItsEnd: true);", "previous: $previous);", 'the refusal for a stream without its end does not say so', TU)
m('SG-ended', SG, "            throw GatewayRefusal::endedWithoutItsEnd();", "            throw GatewayRefusal::providerDown(true);", 'the double ends a stream without its end as a provider failure', (U,))
m('SC-message', SC, "self::because(($unavailable->getPrevious() ?? $unavailable)->getMessage(), $unavailable)", "self::because($unavailable->getMessage(), $unavailable)", 'a cut says the words of the port, not those of the host', TU)

# ---- refusals to the messages of the module
m('GF-budget', GF, "RefusalKind::Budget === $exception->kind =>", "RefusalKind::Failure === $exception->kind && false =>", 'a spent budget gets the generic message', TU)
m('GF-rate', GF, "RefusalKind::RateLimit === $exception->kind =>", "false =>", 'a rate limit gets the generic message', TU)
m('GF-off', GF, "RefusalKind::UsageOff === $exception->kind =>", "false =>", 'a usage turned off gets the generic message', TU)
m('GF-down', GF, "RefusalKind::ProviderDown === $exception->kind =>", "false =>", 'a provider down gets the generic message', TU)
m('GF-guard-name', GF, "RefusalKind::BlockedByGuardrail === $exception->kind && ReferenceFileGuardrail::NAME === $exception->guardrail =>", "RefusalKind::BlockedByGuardrail === $exception->kind && false =>", 'the file guardrail gets the message of any guardrail', TU)
m('GF-cost', GF, "(float) $this->costs->of($coreLogId)", "0.0", 'a failed call costs nothing', TU)
m('GF-logid', GF, "        return $exception->logId;", "        return null;", 'a refusal names no line of the log', TU)

# ---- what the generators send and keep
m('PG-effort', PG, "            effort: $effort,\n", "", 'the effort of the page generator is lost', (T,))
m('PG-pages', PG, "$conversation->withUntrusted([...$kept, ...$pages])", "$conversation", 'the pages read are not handed to the model', (T,))
m('PG-schema', PG, "return $withPages->withSchema($schema ?? $conversation->schema);", "return $withPages;", 'the schema changed with the pages is lost', (T,))
m('PG-logid', PG, "                $coreLogId = $response->logId;", "                $coreLogId = null;", 'the page run names no line of the log', (T,))
m('TG-finish', TG, "                $finishReason = $response->finish->value;", "                $finishReason = $response->finish->name;", 'the finish of a text is kept under another word', (T,))
m('CG-tokens', CG, "                $usage = $usage->plusTokens($response);", "", 'the tokens of a component are not counted', (T,))
m('US-input', US, "            $this->inputTokens + $response->inputTokens,", "            $this->inputTokens,", 'the input tokens are not added', TU)
m('US-cache-write', US, "            $this->cacheWriteTokens + $response->cacheWriteTokens,", "            $this->cacheWriteTokens,", 'the cache writes are not added', TU)
m('SB-empty', SB, "GatewayMessage::assistant('(no text)')", "GatewayMessage::assistant('')", 'an empty answer is sent back empty', TU)
m('PM-encode', PM, "json_encode($stored, \\JSON_THROW_ON_ERROR | \\JSON_UNESCAPED_SLASHES | \\JSON_UNESCAPED_UNICODE)", "json_encode($stored, \\JSON_THROW_ON_ERROR)", 'the mark is stored escaped', TU)
m('GL-mark', GL, "            document: $document,\n            provenance: ProvenanceMark::encode($provenance?->toArray()),", "            document: $document,\n            provenance: null,", 'a page run keeps no mark in the log', (T,))
m('GL-mark-component', GL, "            document: $component,\n            provenance: ProvenanceMark::encode($provenance?->toArray()),", "            document: $component,\n            provenance: null,", 'a component run keeps no mark in the log', (T,))
m('RG-actor', RG, "            systemActor: 'guardrail_reference',", "", 'the guardrail calls as the signed-in administrator', (T,))
m('RG-jurisdiction', RG, "                RefusalKind::Jurisdiction => GuardrailVerdict::fail(self::NAME, $stage, GuardrailAvailability::JURISDICTION),\n", "", 'a provider outside the jurisdiction is no verdict of the guardrail', (T,))
m('RG-down', RG, "RefusalKind::UsageOff, RefusalKind::Budget, RefusalKind::RateLimit, RefusalKind::ProviderDown, RefusalKind::BlockedByGuardrail =>", "RefusalKind::UsageOff, RefusalKind::Budget, RefusalKind::RateLimit, RefusalKind::BlockedByGuardrail =>", 'a provider down passes through the guardrail', (T,))

ANSI = re.compile(r'\x1b\[[0-9;]*m')
APPLIED = []
# A mutation of these files changes the container of the host: its test cache is renamed first.
CONTAINER_FILES = ()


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
        text = open(path(mutation[1]), encoding='utf-8').read()
        count = text.count(mutation[2])
        if count != 1:
            bad += 1
            print('NOT APPLYING %s: %d occurrences in %s' % (mutation[0], count, mutation[1]))
    keeps = [k for k in glob.glob(ROOT + '/**/*.keep', recursive=True) if '/vendor/' not in k and '/node_modules/' not in k]
    ids = [x[0] for x in M]
    dup = len(ids) - len(set(ids))
    per_side = {s: sum(1 for x in M if s in x[5]) for s in (T, U)}
    print('mutations: %d (thelia %d, unit %d), duplicate ids: %d' % (len(M), per_side[T], per_side[U], dup))
    print('not applying: %d .keep left: %d' % (bad, len(keeps)))
    for k in keeps:
        print('  ' + k)
    return 0 if bad == 0 and not keeps and dup == 0 else 1


def sh(command, timeout=1500):
    return subprocess.run('flock %s/var/suites.lock ' % HOST + command, shell=True, cwd=HOST, capture_output=True, text=True, timeout=timeout)


def rename_cache():
    sh('[ -e var/cache/test ] && mv var/cache/test var/cache/test.sab7a2-%d; true' % time.time_ns())


def command(side, filter_):
    if side == T:
        env = '-u DATABASE_HOST -u DATABASE_PORT -u DATABASE_NAME -u DATABASE_USER -u DATABASE_PASSWORD -u MESSENGER_TRANSPORT_DSN -u MESSENGER_FAILURE_TRANSPORT_DSN'
        inner = "env %s php -d post_max_size=20M vendor/bin/phpunit -c local/modules/TheliaCMS/phpunit.integration.xml.dist --filter '%s'" % (env, filter_)
        return 'ddev exec ' + shlex.quote(inner)
    inner = "vendor/bin/phpunit -c local/modules/TheliaCMS/phpunit.xml.dist --filter '%s'" % filter_
    return 'ddev exec ' + shlex.quote(inner)


def verdict(output):
    text = ANSI.sub('', output)
    failed = re.findall(r'^\d+\) (\S+)', text, re.M)
    summary = re.search(r'^(OK[^\n]*|Tests: [^\n]*)', text, re.M)
    if re.search(r'^OK \(', text, re.M) or re.search(r'^OK, but', text, re.M):
        return 'GREEN', [], summary.group(1) if summary else ''
    if failed:
        return 'RED', failed, summary.group(1) if summary else ''
    if summary and summary.group(1).startswith('Tests:'):
        return 'RED', failed, summary.group(1)
    return 'RED(no summary)', [], text.strip()[-200:].replace('\n', ' ')


def run_side(side, only, tag):
    filter_ = {T: THELIA, U: UNIT}[side]
    name = 'sabotage-7a2-%s%s.out' % (side, '.' + tag if tag else '')
    selected = [x for x in M if side in x[5] and (not only or x[0] in only)]
    if side == T:
        rename_cache()
    base = sh(command(side, filter_))
    state, failed, summary = verdict(base.stdout + base.stderr)
    lines = ['# side=%s filter=%s' % (side, filter_), 'BASELINE\t%s\t%s' % (state, summary)]
    open(os.path.join(OUT, name), 'w').write('\n'.join(lines) + '\n')
    if state != 'GREEN':
        print('baseline is not green: ' + summary)
        return 1
    reds = greens = 0
    for mutation in selected:
        started = time.time()
        apply(mutation)
        try:
            if side == T and mutation[1] in CONTAINER_FILES:
                rename_cache()
            result = sh(command(side, filter_))
        except subprocess.TimeoutExpired:
            result = None
        finally:
            restore_all()
            if side == T and mutation[1] in CONTAINER_FILES:
                rename_cache()
        if result is None:
            state, failed, summary = 'RED(timeout)', [], ''
        else:
            state, failed, summary = verdict(result.stdout + result.stderr)
        if state.startswith('RED'):
            reds += 1
        else:
            greens += 1
        line = '%s\t%s\t%s\t%s\t%s\t%ds' % (mutation[0], state, mutation[4], ' ; '.join(f.split('::')[-1] for f in failed[:8]), summary, time.time() - started)
        with open(os.path.join(OUT, name), 'a') as handle:
            handle.write(line + '\n')
        print(line, flush=True)
    with open(os.path.join(OUT, name), 'a') as handle:
        handle.write('TOTAL\tmutations=%d\tred=%d\tgreen=%d\n' % (len(selected), reds, greens))
    print('TOTAL %s: mutations=%d red=%d green=%d' % (side, len(selected), reds, greens))
    return 0


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('--check', action='store_true')
    parser.add_argument('--side', choices=[T, U])
    parser.add_argument('--only', default='')
    parser.add_argument('--tag', default='')
    parser.add_argument('--host', default='', help='directory of the Thelia install that runs the suites (or CMS_HOST_DIR)')
    args = parser.parse_args()
    global HOST
    HOST = args.host or HOST
    if args.check:
        sys.exit(check())
    if not args.side:
        parser.error('--side or --check')
    if not HOST or not os.path.isdir(HOST):
        parser.error('--side needs the directory of the host: --host <dir> or CMS_HOST_DIR (got %r)' % HOST)
    sys.exit(run_side(args.side, [x for x in args.only.split(',') if x], args.tag))


if __name__ == '__main__':
    main()

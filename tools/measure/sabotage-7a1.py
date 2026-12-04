#!/usr/bin/env python3
"""Sabotage campaign of lot 7A1 (the AI port of the core and its Thelia adapter).

Each mutation: (id, file, old text, new text, label, sides). Applied alone, the filtered suite of each side run, the file
restored (a `.keep` copy is made first and put back in a `finally`, at exit and on a signal).

  sabotage-7a1.py --check                       every old text exists exactly once, no .keep is left
  sabotage-7a1.py --side thelia|unit [--only id,id] [--tag second]
                                                result lines in var/measure/sabotage-7a1-<side>[.<tag>].out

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

THELIA = 'GeneratorUsagesTest|TheliaCallCostsTest|GatewayWiringTest'
UNIT = 'TheliaGatewayContractTest|ScriptedGatewayContractTest|InMemoryCallCostsTest|GatewayRequestTest'

TR = 'Generation/Ai/TheliaGatewayTranslation.php'
G = 'Generation/Ai/TheliaGateway.php'
C = 'Generation/Ai/TheliaCallCosts.php'
R = 'src/Generation/Ai/Gateway/GatewayRequest.php'
US = 'src/Generation/Ai/Gateway/GeneratorUsages.php'
MOD = 'TheliaCMS.php'
SG = 'Tests/Support/ScriptedGateway.php'

T, U = 'thelia', 'unit'

M = []


def m(id, file, old, new, label, sides=(U,)):
    M.append((id, file, old, new, label, tuple(sides)))


# ---- what the Thelia adapter hands the AI layer
m('TR-system', TR, "            $request->system,\n", "            null,\n", 'the system prompt is lost')
m('TR-untrusted', TR, "untrustedContents: array_map($this->untrusted(...), $request->untrusted),", "untrustedContents: [],", 'untrusted texts are dropped')
m('TR-schema', TR, "null === $request->schema ? null : new AiOutputSchema($request->schema->name, $request->schema->jsonSchema)", "null", 'the output schema is dropped')
m('TR-tools', TR, "$request->tools),", "[]),", 'the tools offered are dropped')
m('TR-max', TR, "maxOutputTokens: $request->maxOutputTokens,", "maxOutputTokens: null,", 'the output ceiling is dropped')
m('TR-effort-always', TR, "null === $request->effort ? [] : ", "", 'no effort becomes an option with a null effort')
m('TR-effort-key', TR, "['anthropic' => ['effort' => $request->effort]]", "['effort' => $request->effort]", 'the effort is not under the provider key')
m('TR-correlation', TR, "correlationId: $request->correlationId,", "correlationId: null,", 'the correlation id is dropped')
m('TR-actor', TR, "actor: null === $request->systemActor ? null : AiActor::system($request->systemActor),", "actor: null,", 'the system actor is dropped')
m('TR-answer-rebuilt', TR, "return $state instanceof AiResponse", "return false", 'an answer goes back rebuilt, not as the AI layer gave it')
m('TR-tool-as-user', TR, "MessageRole::Tool => AiMessage::toolResult((string) $message->callId, $message->content),", "MessageRole::Tool => AiMessage::user($message->content),", 'a tool result goes as a user message')
m('TR-assistant-as-user', TR, "MessageRole::Assistant => AiMessage::assistant($message->content),", "MessageRole::Assistant => AiMessage::user($message->content),", 'an assistant message goes as a user message')
m('TR-finish-tools', TR, "                AiFinishReason::ToolCalls => FinishReason::ToolCalls,\n", "", 'a stop for tool calls is another stop')
m('TR-finish-max', TR, "                AiFinishReason::MaxTokens => FinishReason::MaxTokens,\n", "", 'a stop at the ceiling is another stop')
m('TR-finish-filter', TR, "                AiFinishReason::ContentFilter => FinishReason::ContentFilter,\n", "", 'a filtered answer is another stop')
m('TR-tokens', TR, "$response->tokenUsage->inputTokens,\n            $response->tokenUsage->outputTokens,", "$response->tokenUsage->outputTokens,\n            $response->tokenUsage->inputTokens,", 'input and output tokens swapped')
m('TR-cache-tokens', TR, "$response->tokenUsage->cacheReadTokens,\n            $response->tokenUsage->cacheWriteTokens,", "$response->tokenUsage->cacheWriteTokens,\n            $response->tokenUsage->cacheReadTokens,", 'cache read and write tokens swapped')
m('TR-cost', TR, "            $response->cost,\n", "            null,\n", 'the cost is lost')
m('TR-log-id', TR, "            $response->logId,\n", "            null,\n", 'the log id is lost')
m('TR-provenance', TR, "null === $response->provenance ? null : Provenance::fromStored($response->provenance->toArray()),", "null,", 'the mark is lost')
m('TR-tool-calls', TR, "array_map(static fn (AiToolCall $call): ToolCall => new ToolCall($call->id, $call->name, $call->arguments), $response->toolCalls),", "[],", 'the tool calls of an answer are lost')
m('TR-budget', TR, "GatewayRefusal::budget(previous: $exception)", "GatewayRefusal::failure(previous: $exception)", 'a budget refusal is a failure')
m('TR-rate', TR, "GatewayRefusal::rateLimit(previous: $exception)", "GatewayRefusal::failure(previous: $exception)", 'a rate limit is a failure')
m('TR-jurisdiction', TR, "GatewayRefusal::jurisdiction(previous: $exception)", "GatewayRefusal::failure(previous: $exception)", 'a jurisdiction refusal is a failure')
m('TR-usage-off', TR, "GatewayRefusal::usageOff(previous: $exception)", "GatewayRefusal::failure(previous: $exception)", 'a usage turned off is a failure')
m('TR-key', TR, "GatewayRefusal::keyUnreadable(previous: $exception)", "GatewayRefusal::failure(previous: $exception)", 'an unreadable key is a failure')
m('TR-unknown', TR, "GatewayRefusal::unknownUsage(previous: $exception)", "GatewayRefusal::failure(previous: $exception)", 'an unknown usage is a failure')
m('TR-retryable', TR, "GatewayRefusal::providerDown($exception->retryable, $exception->logId, $exception)", "GatewayRefusal::providerDown(false, $exception->logId, $exception)", 'a provider down is never retryable')
m('TR-down-log', TR, "GatewayRefusal::providerDown($exception->retryable, $exception->logId, $exception)", "GatewayRefusal::providerDown($exception->retryable, null, $exception)", 'a provider down loses its log id')
m('TR-guardrail-reason', TR, "$exception->verdict->guardrail, $exception->verdict->reason", "$exception->verdict->guardrail, ''", 'a guardrail refusal loses its reason')
m('TR-guardrail-log', TR, "$exception->verdict->reason, $exception->logId, $exception", "$exception->verdict->reason, null, $exception", 'a guardrail refusal loses its log id')
m('TR-source', TR, "UntrustedSource::Document => ThelUntrustedSource::Document,", "UntrustedSource::Document => ThelUntrustedSource::WebPage,", 'a document is sent as a web page')
m('TR-reference', TR, "            $text->content,\n            $text->reference,", "            $text->content,\n            null,", 'an untrusted text loses its reference')

# ---- the Thelia gateway
m('G-complete-raw', G, "            throw $this->translation->refusal($exception);\n        }\n    }\n\n    public function stream", "            throw $exception;\n        }\n    }\n\n    public function stream", 'a refusal of complete() leaves as the exception of Thelia')
m('G-no-text', G, "yield new StreamText($event->text);", "continue;", 'a stream gives no text')
m('G-no-return', G, "\n\n                    return;\n", "\n", 'a stream that ended is called cut')
m('G-no-end-silent', G, "        throw GatewayRefusal::providerDown(true);\n", "", 'a stream with no end ends quietly')
m('G-no-end-final', G, "throw GatewayRefusal::providerDown(true);", "throw GatewayRefusal::providerDown(false);", 'a stream with no end is not asked again')
m('G-cut-raw', G, "        } catch (AiExceptionInterface $exception) {\n            throw $this->translation->refusal($exception);\n        }\n\n        // Reached", "        } catch (\\LogicException $exception) {\n            throw $exception;\n        }\n\n        // Reached", 'a cut stream raises the exception of Thelia')

# ---- the request of the core
m('R-with-system', R, "            $this->system,\n            $untrusted,", "            null,\n            $untrusted,", 'a copy loses the system prompt')
m('R-with-tools', R, "            $this->tools,\n", "            [],\n", 'a copy loses its tools')
m('R-with-effort', R, "            $this->effort,\n", "            null,\n", 'a copy loses its effort')
m('R-with-actor', R, "            $this->systemActor,\n        );", "            null,\n        );", 'a copy loses its actor')
m('R-messages-replaced', R, "[...$this->messages, ...$messages]", "$messages", 'messages added replace the conversation')
m('R-empty', R, "if ([] === $messages) {", "if (false) {", 'a request with no message is built')

# ---- the catalogue of usages
m('U-tier', US, "UsageTier::Fast,", "UsageTier::Standard,", 'the judge is no longer on the fast tier', (U, T))
m('U-audience', US, "UsageAudience::System,", "UsageAudience::Admin,", 'the judge is an admin usage', (U, T))
m('U-purpose', US, "'Write the text of one rich-text field", "'Write the text of a rich-text field", 'the purpose of the text usage differs from its attribute', (T,))
m('U-unknown', US, "        throw new \\InvalidArgumentException(\\sprintf('No usage", "        return self::all()[0];\n        throw new \\InvalidArgumentException(\\sprintf('No usage", 'an unknown usage gets the first one', (U, T))

# ---- the cost of a call on Thelia
m('C-absent', C, "return null === $cost ? null : (string) $cost;", "return (string) $cost;", 'a call with no line costs an empty string', (T,))
m('C-zero', C, "return null === $cost ? null : (string) $cost;", "return null === $cost ? null : '0';", 'every call costs zero', (T,))

# ---- the wiring
m('W-gateway', MOD, "$servicesConfigurator->alias(Gateway::class, TheliaGateway::class)->public();", "", 'the container gives no gateway for the port', (T,))
m('W-costs', MOD, "$servicesConfigurator->alias(CallCosts::class, TheliaCallCosts::class)->public();", "", 'the container gives no costs for the port', (T,))

# ---- the double plays the same contract
m('SG-no-end', SG, "        if (!$ended) {\n            throw GatewayRefusal::providerDown(true);\n        }\n", "", 'the double ends a stream with no end quietly')
m('SG-cut', SG, "            yield from $answer['cut'];\n\n            throw $answer['failure'];", "            yield from $answer['cut'];\n\n            return;", 'the double never cuts a stream')
m('SG-record', SG, "    public function complete(GatewayRequest $request): GatewayResponse\n    {\n        $this->requests[] = $request;", "    public function complete(GatewayRequest $request): GatewayResponse\n    {", 'the double records no complete() call')

# ---------------------------------------------------------------------------------------------------------------------
# Machinery
# ---------------------------------------------------------------------------------------------------------------------
ANSI = re.compile(r'\x1b\[[0-9;]*m')
APPLIED = []
# A mutation of these files changes the container of the host: its test cache is renamed first.
CONTAINER_FILES = (MOD,)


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
    return subprocess.run(command, shell=True, cwd=HOST, capture_output=True, text=True, timeout=timeout)


def rename_cache():
    sh('[ -e var/cache/test ] && mv var/cache/test var/cache/test.sab7a1-%d; true' % time.time_ns())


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
    name = 'sabotage-7a1-%s%s.out' % (side, '.' + tag if tag else '')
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

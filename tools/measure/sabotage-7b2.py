#!/usr/bin/env python3
"""Sabotage campaign of lot 7B2 (the generators of pages and components moved to the core, the judge of joined files
run by the core on a Symfony host).

Each mutation: (id, file, old text, new text, label, sides). Applied alone, the filtered suite of each side run, the file
restored (a `.keep` copy is made first and put back in a `finally`, at exit and on a signal).

  sabotage-7b2.py --check
  sabotage-7b2.py --side unit|demo|thelia [--only id,id] [--tag second]

Every suite waits for the lock shared by the lots; the caches are renamed, never deleted.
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

RFJ = 'src/Generation/Guardrail/ReferenceFileJudge.php'
RFV = 'src/Generation/Guardrail/ReferenceFileVerdict.php'
JG = 'src/Generation/Guardrail/JudgedGateway.php'
GU = 'src/Generation/Ai/Gateway/GeneratorUsages.php'
DC = 'src/Generation/DocumentChecker.php'
SR = 'src/Generation/Component/SampleRecords.php'
AC = 'src/Symfony/Ai/AiConfiguration.php'
CRJ = 'src/Symfony/Generation/ConfiguredReferenceFileJudging.php'
SS = 'src/Symfony/SymfonyServices.php'
TFT = 'src/Symfony/Theme/TwigFrontTheme.php'
THT = 'thelia-module/Theme/TheliaFrontTheme.php'
TCS = 'thelia-module/Generation/Component/TheliaCatalogueSamples.php'
RFG = 'thelia-module/Generation/Guardrail/ReferenceFileGuardrail.php'
PGU = 'thelia-module/Generation/PageGeneratorUsage.php'
CGU = 'thelia-module/Generation/Component/ComponentGeneratorUsage.php'
RAG = 'thelia-module/Evaluation/ComponentBench/RecordingAiGateway.php'
TCMS = 'thelia-module/TheliaCMS.php'

# The files the container of Thelia is built from (an attribute it reads, a service it wires): its cache is renamed around them.
CONTAINER_FILES = {PGU, CGU, GU, TCMS, RFG}

U, D, T = 'unit', 'demo', 'thelia'
FILTERS = {
    U: 'ReferenceFileJudgeTest|JudgedGatewayTest|AiConfigurationTest|InMemoryFrontThemeTest|GatewayFailuresTest',
    D: 'ReferenceFileJudgeTest|PageGeneratorTest|TwigFrontThemeTest|PlatformGateway|GenerationRunnerTest',
    T: 'ReferenceFileGuardrailTest|ReferenceFileJudgeSettingTest|GeneratorUsagesTest|DocumentCheckerTest|TheliaFrontThemeTest|ComponentSampleRecordsTest|ComponentGeneratorTest|MakeComponentToolTest|PageGeneratorTest|ComponentBench',
}
M = []


def m(id, file, old, new, label, sides):
    M.append((id, file, old, new, label, tuple(sides)))


# The judge of joined files, in the core.
m('RFJ-slice', RFJ, 'FILE_SLICE = 20000;', 'FILE_SLICE = 21000;', 'a slice is longer than the one Thelia judged', (U, T))
m('RFJ-overlap', RFJ, 'FILE_OVERLAP = 1000;', 'FILE_OVERLAP = 0;', 'the slices no longer overlap', (U, T))
m('RFJ-word', RFJ, "'instructions' => ReferenceFileVerdict::Instructions,", "'instructions' => ReferenceFileVerdict::Material,", 'a file that instructs passes', (U, D, T))
m('RFJ-truncated', RFJ, 'FinishReason::MaxTokens === $response->finish ? ReferenceFileVerdict::Truncated : ReferenceFileVerdict::Unavailable', 'ReferenceFileVerdict::Unavailable', 'a judge cut short is said unavailable', (U, T))
m('RFJ-jurisdiction', RFJ, 'RefusalKind::Jurisdiction => ReferenceFileVerdict::Jurisdiction,', 'RefusalKind::Jurisdiction => ReferenceFileVerdict::Unavailable,', 'a judge outside the jurisdiction is said unavailable', (U, T))
m('RFJ-down', RFJ, 'RefusalKind::RateLimit, RefusalKind::ProviderDown, RefusalKind::BlockedByGuardrail', 'RefusalKind::RateLimit, RefusalKind::BlockedByGuardrail', 'a provider down goes up instead of a verdict', (U, D, T))
m('RFJ-later-turn', RFJ, "            if (MessageRole::Assistant === $message->role) {\n                $firstTurn = false;\n            }\n", '', 'every turn of a generation is judged again', (U,))
m('RFJ-self', RFJ, 'if (self::USAGE === $usage || !$firstTurn) {', 'if (!$firstTurn) {', 'the judge judges its own call', (U, T))
m('RFJ-documents', RFJ, 'static fn (UntrustedText $text): bool => UntrustedSource::Document === $text->source', 'static fn (UntrustedText $text): bool => true', 'a page read is judged as a file', (U, D, T))
m('RFJ-stop', RFJ, "                if (!$verdict->passes()) {\n                    return $verdict;\n                }\n", '', 'a slice that instructs is ignored', (U, T))
m('RFJ-name', RFJ, 'new UntrustedText(UntrustedSource::Document, $slice, $document->reference)', "new UntrustedText(UntrustedSource::Document, $slice, 'file')", 'the judge is not told the name of the file', (U, T))
m('RFJ-no-request', RFJ, "$asked = '(no request)';", "$asked = '';", 'a request without words reaches the judge empty', (U, T))
m('RFJ-actor', RFJ, "public const string ACTOR = 'guardrail_reference';", "public const string ACTOR = 'guardrail';", 'the judge calls under another actor', (U, T))
m('RFV-reason', RFV, 'case Instructions = GeneratorUsages::REFERENCE_FILE_REJECTED;', "case Instructions = 'instructions';", 'a file that instructs is refused with another reason than Thelia gives', (U, D, T))
m('GU-component', GU, "                [UsageCapability::StructuredOutput, UsageCapability::Streaming],\n                true,\n                [self::REFERENCE_FILE_GUARDRAIL => 'block'],", "                [UsageCapability::StructuredOutput, UsageCapability::Streaming],\n                true,", 'the catalogue no longer judges the files of a component', (U, D, T))
# The gateway a Symfony host gives the core.
m('JG-off', JG, ' || $this->settings->leavesTheJudgeOut($request->usage)', '', 'the setting of the host is not read', (U, D))
m('JG-every-usage', JG, "return 'block' === (GeneratorUsages::get($usage)->guardrails[ReferenceFileJudge::NAME] ?? null);", 'return true;', 'every usage is judged', (U, D))
m('JG-eager', JG, '        return $this->judgedStream($request);', "        $this->guard($request);\n\n        return $this->inner->stream($request);", 'a stream is judged when it is asked, not at its first event', (U, D))
m('JG-unavailable', JG, 'if (!$verdict->passes()) {', 'if (ReferenceFileVerdict::Instructions === $verdict) {', 'a judge without a verdict lets the call through', (U, D))
m('JG-reason', JG, 'GatewayRefusal::blockedByGuardrail(ReferenceFileJudge::NAME, $verdict->value)', 'GatewayRefusal::blockedByGuardrail(ReferenceFileJudge::NAME, null)', 'the refusal does not say why', (U, D))
m('CRJ-off', CRJ, 'return AiConfiguration::REFERENCE_FILE_JUDGE_OFF === $this->mode;', 'return false;', 'Symfony: off is never read', (U, D))
m('AC-check', AC, 'if (!\\in_array($referenceFileJudge, self::REFERENCE_FILE_JUDGES, true)) {', 'if (false) {', 'Symfony: any word is a mode', (U,))
m('AC-default', AC, "$judge = $values['reference_file_judge'] ?? self::REFERENCE_FILE_JUDGE_BLOCK;", "$judge = $values['reference_file_judge'] ?? self::REFERENCE_FILE_JUDGE_OFF;", 'Symfony: the judge is off by default', (U,))
m('SS-mode', SS, "->arg('$mode', $ai->referenceFileJudge ?? AiConfiguration::REFERENCE_FILE_JUDGE_BLOCK);", "->arg('$mode', AiConfiguration::REFERENCE_FILE_JUDGE_BLOCK);", 'Symfony: the key of the application is not wired', (D,))
m('SS-gateway', SS, '$services->alias(Gateway::class, JudgedGateway::class);', '$services->alias(Gateway::class, PlatformGateway::class);', 'Symfony: the core is given the platform without the judge', (D,))
m('SS-judge-platform', SS, "            ->arg('$gateway', new Reference(PlatformGateway::class));", "            ->arg('$gateway', new Reference(NoGateway::class));", 'Symfony: the judge calls no platform', (D,))
# The theme: whether a view is served at an address of its name.
m('DC-view', DC, "return '' !== $view && $this->theme->servesView($view);", "return '' !== $view;", 'any view name is a page of the site', (T,))
m('TFT-view', TFT, "    public function servesView(string $view): bool\n    {\n        return false;", "    public function servesView(string $view): bool\n    {\n        return true;", 'Symfony: every view is served', (D,))
m('THT-internal', THT, "            if (\\in_array($view, $theme->getInternalViews(), true)) {\n                return false;\n            }\n", '', 'Thelia: an internal view is served', (T,))
# The samples of a component.
m('SR-catalogue', SR, '                array_push($records, ...$this->catalogue->offered($record, self::LIMITS[$record->value], $languages));\n', '', 'the shop records are not offered to a sample', (T,))
m('TCS-visible', TCS, 'PickedRecord::Product => ProductQuery::create()->filterByVisible(1),', 'PickedRecord::Product => ProductQuery::create(),', 'Thelia: a hidden product is offered', (T,))
m('TCS-ref', TCS, "\\sprintf('%s (%s)', $name, $model->getRef())", '$name', 'Thelia: a product is offered without its reference', (T,))
# The adapter of Thelia.
m('RFG-unavailable', RFG, 'ReferenceFileVerdict::Unavailable => GuardrailVerdict::fail(self::NAME, $stage, GuardrailAvailability::UNAVAILABLE),', 'ReferenceFileVerdict::Unavailable => GuardrailVerdict::pass(self::NAME, $stage),', 'Thelia: a judge without a verdict passes', (T,))
m('RFG-previous', RFG, 'throw $refusal->getPrevious() ?? $refusal;', 'throw $refusal;', 'Thelia: the exception of the AI layer is not the one thrown back', (T,))
m('PGU-guardrail', PGU, "    guardrails: [GeneratorUsages::REFERENCE_FILE_GUARDRAIL => GuardrailMode::Block],\n", '', 'Thelia: the page usage runs no judge', (T,))
m('CGU-tier', CGU, '    tier: AiTier::Advanced,', '    tier: AiTier::Standard,', 'Thelia: the components are declared on another tier', (T,))
m('RAG-record-stream', RAG, "        $this->requests[] = $request;\n\n        foreach ($this->inner->stream($request) as $event) {", "        foreach ($this->inner->stream($request) as $event) {", 'the bench does not record what it streams', (T,))
m('RAG-keep', RAG, "            if ($event instanceof StreamEnd) {\n                $this->keep($event->response);", "            if (false) {\n                $this->keep($event->response);", 'the bench keeps no answer of a stream', (T,))
m('RAG-record', RAG, "        $this->requests[] = $request;\n        $response = $this->inner->complete($request);", "        $response = $this->inner->complete($request);", 'the bench does not record what it sends', (T,))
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
        return 'ddev exec ' + shlex.quote("env -u DATABASE_NAME php -d post_max_size=20M vendor/bin/phpunit -c local/modules/TheliaCMS/phpunit.integration.xml.dist --colors=never --filter '%s'" % FILTERS[T])
    return "ddev exec -d /var/www/html/local/modules/TheliaCMS/demo 'DATABASE_URL=\"mysql://root:root@db:3306/cms_demo_test?serverVersion=10.11.0-MariaDB\" vendor/bin/phpunit --colors=never --filter \"%s\"'" % FILTERS[D]


def rename_cache(side):
    stamp = time.time_ns()
    if side == D:
        # Only the live caches (`test`, `test-<variant>`): a renamed one holds a dot and is left as it is.
        sh("ddev exec 'for d in /tmp/openstudio-cms-demo/cache/test /tmp/openstudio-cms-demo/cache/test-*; do case \"${d##*/}\" in *.*) continue;; esac; [ -e \"$d\" ] && mv \"$d\" \"$d.sab7b2-%d\"; done; true'" % stamp)
    if side == T:
        sh('[ -e var/cache/test ] && mv var/cache/test var/cache/test.sab7b2-%d; true' % stamp)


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
    name = os.path.join(ROOT, 'var/measure', 'sabotage-7b2-%s%s.out' % (side, '.' + tag if tag else ''))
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
        # The demo builds its container from the files of the bundle: renamed around every mutation of its side.
        renamed = side == D or (side == T and mutation[1] in CONTAINER_FILES)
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

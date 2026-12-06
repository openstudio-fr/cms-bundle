#!/usr/bin/env python3
"""Sabotage campaign of lot 7B1 (the plumbing of a generation moved to the core).

Each mutation: (id, file, old text, new text, label, sides). Applied alone, the filtered suite of each side run, the file
restored (a `.keep` copy is made first and put back in a `finally`, at exit and on a signal).

  sabotage-7b1.py --check
  sabotage-7b1.py --side unit|demo|thelia [--only id,id] [--tag second]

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

PP = 'src/Generation/PromptPurger.php'
GF = 'src/Generation/Ai/GatewayFailures.php'
GU = 'src/Generation/Ai/Gateway/GeneratorUsages.php'
TG = 'src/Generation/Text/TextGenerator.php'
GR = 'src/Generation/Admin/GenerationRunner.php'
RU = 'src/Generation/Tool/ReadUrlTool.php'
NG = 'src/Symfony/Generation/NoGateway.php'
LP = 'src/Symfony/Generation/LoggedPrompts.php'
DAL = 'src/Symfony/Generation/DbalAiUsageLog.php'
DGL = 'src/Symfony/Generation/DbalGenerationLedger.php'
SPW = 'src/Symfony/Generation/SymfonyPublicWebClient.php'
TKP = 'thelia-module/Generation/Ai/TheliaKeptPrompts.php'
PGL = 'thelia-module/Generation/PropelGenerationLedger.php'
TSC = 'thelia-module/Generation/TheliaShopCurrency.php'
TGU = 'thelia-module/Generation/Text/TextGeneratorUsage.php'

# The files the container of Thelia is built from (an attribute it reads): its cache is renamed around them.
CONTAINER_FILES = {TGU, GU}

U, D, T = 'unit', 'demo', 'thelia'
FILTERS = {
    U: 'PromptPurgerRulesTest|InMemoryKeptPromptsTest|InMemoryGenerationLedgerTest|TheliaPublicWebClientTest|ReadUrlToolTest|GatewayFailuresTest|NoGatewayTest',
    D: 'LoggedPromptsTest|GenerationRunnerTest|SymfonyPublicWebClientTest|TextGeneratorTest|PromptPurgerTest|DbalGenerationLedgerTest|PurgeCommandTest|PlatformGatewayTest',
    T: 'TheliaKeptPromptsTest|PromptPurgerTest|PropelGenerationLedgerTest|GenerationRunnerTest|GenerationRunTrackingTest|TextGeneratorTest|GeneratorUsagesTest|ReadUrlToolWiringTest|GatewayRefusalsTest|ReferenceFile|PromptBuilderTest',
}
M = []


def m(id, file, old, new, label, sides):
    M.append((id, file, old, new, label, tuple(sides)))


# The purge of the prompts of the ledger, in the core, and its two questions.
m('PP-days', PP, "\\sprintf('-%d days', $this->prompts->retentionDays())", "\\sprintf('-%d days', $this->prompts->retentionDays() + 30)", 'a row that names no line lives 30 days longer than the host says', (U, T))
m('PP-follow', PP, "if (null === $logId || !isset($kept[$logId])) {", "if (null === $logId) {", 'a row whose line no longer keeps its prompt keeps its own', (U, D, T))
m('PP-dry', PP, "return $dryRun ? \\count($due) : $this->ledger->emptyPrompts($due);", "return $this->ledger->emptyPrompts($due);", 'a dry run empties', (U, D, T))
m('PP-label', PP, "'CMS generator prompts (as the AI log of the core)'", "'CMS generator prompts'", 'the line of the maintenance changes its words', (U, D))
m('PGL-kept-line', PGL, "(`log_id` IS NOT NULL OR `created_at` < :before)", "(`created_at` < :before)", 'Thelia: a recent row that names a line is never asked about', (T,))
m('PGL-kept-age', PGL, "(`log_id` IS NOT NULL OR `created_at` < :before)", "(`log_id` IS NOT NULL OR `created_at` > :before)", 'Thelia: the recent rows that name no line go, the old ones stay', (T,))
m('PGL-empty-count', PGL, "$emptied += $statement->rowCount();", "$emptied += \\count($chunk);", 'Thelia: a prompt already emptied is counted again', (T,))
m('PGL-empty-guard', PGL, "SET `prompt` = NULL WHERE `prompt` IS NOT NULL AND `id` IN", "SET `prompt` = NULL WHERE `id` IN", 'Thelia: the update names the emptied rows too', (T,))
m('DGL-kept-line', DGL, "(log_id IS NOT NULL OR created_at < ?)", "(created_at < ?)", 'Symfony: a recent row that names a line is never asked about', (D,))
m('DGL-kept-age', DGL, "(log_id IS NOT NULL OR created_at < ?)", "(log_id IS NOT NULL OR created_at > ?)", 'Symfony: the recent rows that name no line go, the old ones stay', (D,))
m('DGL-empty-guard', DGL, "SET prompt = NULL WHERE prompt IS NOT NULL AND id IN (?)", "SET prompt = NULL WHERE id IN (?)", 'Symfony: the update names the emptied rows too', (D,))
m('TKP-prompt', TKP, "WHERE `prompt` IS NOT NULL AND `id` IN (", "WHERE `id` IN (", 'Thelia: an emptied line of the log is said to keep its prompt', (T,))
m('TKP-days', TKP, "return AiGateway::DEFAULT_PROMPT_RETENTION_DAYS;", "return 7;", 'Thelia: the days are not the ones of the AI layer', (T,))
m('DAL-prompt', DAL, "WHERE `prompt` IS NOT NULL AND `id` IN (?)", "WHERE `id` IN (?)", 'Symfony: an emptied line of the log is said to keep its prompt', (D,))
m('LP-days', LP, "        return $this->retentionDays;\n", "        return 30;\n", 'Symfony: the days of the application are not followed', (D,))
# The failures of a call: the cost of a refused call comes from the port.
m('GF-cost', GF, "(float) $this->costs->of($coreLogId)", "0.0", 'the cost of a refused call is lost', (U, T))
m('GU-guardrail', GU, "REFERENCE_FILE_GUARDRAIL = 'reference_file';", "REFERENCE_FILE_GUARDRAIL = 'reference_files';", 'the guardrail of a joined file is not the one Thelia declares', (U, T))
# The generator of the texts.
m('TG-usage', TG, "public const string USAGE = GeneratorUsages::TEXT;", "public const string USAGE = GeneratorUsages::PAGE_GENERATION;", 'a text is written under the usage of the pages', (D, T))
m('TG-tools', TG, "public const array TOOLS = ['read_skill', 'search_categories', 'search_pages', 'search_products'];", "public const array TOOLS = ['read_skill', 'search_categories', 'search_products'];", 'the pages of the site are not offered to a text', (D, T))
m('TG-log-id', TG, "                $coreLogId = $response->logId;\n", "", 'the row of a text does not name the line of its call', (D, T))
m('TG-refused-cost', TG, "                    $costUsd += $this->failures->costOf($failedLogId);\n", "", 'a refused call of a text is not paid', (T,))
m('TU-id', TGU, "    id: 'theliacms.text',\n", "    id: 'theliacms.texts',\n", 'Thelia declares the usage of the texts under another name', (T,))
# What a screen answers once the generator has run.
m('GR-outcome', GR, "$url .= (str_contains($url, '?') ? '&' : '?').self::OUTCOME.'='.$logId;", "$url .= (str_contains($url, '?') ? '&' : '?').self::OUTCOME.'='.($logId + 1);", 'the editor is sent to the outcome of another row', (D, T))
m('GR-flash', GR, "                $this->flash($request, 'danger', $exception->getMessage());\n", "", 'a failure without a row is not told', (D, T))
m('GR-detail', GR, "                $events->error($this->unexpected());\n", "                $events->error($exception->getMessage());\n", 'the detail of an unexpected error reaches the stream', (D, T))
m('GR-observer', GR, "$result = $this->generator->generate($generation, $events);", "$result = $this->generator->generate($generation);", 'the stream does not observe the generation', (D, T))
# The client the generator reads the web with.
m('RU-port', RU, "        $this->client = $web->client();\n", "        $this->client = \\Symfony\\Component\\HttpClient\\HttpClient::create();\n", 'the tool reads through a client with no guard', (U, D, T))
m('RU-blocked', RU, "return str_contains($exception->getMessage(), 'is blocked for');", "return false;", 'a refusal of the guard reads as a failed connection', (U, D, T))
m('SPW-guard', SPW, "(new NoPrivateNetworkHttpClient($this->client ?? HttpClient::create(), IpUtils::PRIVATE_SUBNETS))->withOptions(", "($this->client ?? HttpClient::create())->withOptions(", 'Symfony: the client of the application is not guarded', (D,))
m('SPW-redirects', SPW, "'max_redirects' => 0,", "'max_redirects' => 3,", 'Symfony: the client follows redirects itself', (D,))
m('SPW-timeout', SPW, "            'timeout' => self::IDLE_TIMEOUT,\n", "", 'Symfony: no idle timeout', (D,))
m('SPW-app', SPW, "new NoPrivateNetworkHttpClient($this->client ?? HttpClient::create(),", "new NoPrivateNetworkHttpClient(HttpClient::create(),", 'Symfony: the client of the application is not the one used', (D,))
# The gateway of a Symfony host without the AI.
m('NG-complete', NG, "    public function complete(GatewayRequest $request): GatewayResponse\n    {\n        throw GatewayRefusal::usageOff();", "    public function complete(GatewayRequest $request): GatewayResponse\n    {\n        throw GatewayRefusal::failure();", 'Symfony without AI: a call is a plain failure', (U, D))
m('NG-stream', NG, "        yield from [];\n\n        throw GatewayRefusal::usageOff();", "        yield from [];\n\n        throw GatewayRefusal::failure();", 'Symfony without AI: a stream is a plain failure', (U,))
m('NG-stream-eager', NG, "        return self::refused();\n", "        throw GatewayRefusal::usageOff();\n", 'Symfony without AI: a stream is refused when it is asked, not at its first event', (U,))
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
        sh("ddev exec 'for d in /tmp/openstudio-cms-demo/cache/test /tmp/openstudio-cms-demo/cache/test-*; do case \"${d##*/}\" in *.*) continue;; esac; [ -e \"$d\" ] && mv \"$d\" \"$d.sab7b1-%d\"; done; true'" % stamp)
    if side == T:
        sh('[ -e var/cache/test ] && mv var/cache/test var/cache/test.sab7b1-%d; true' % stamp)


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
    name = os.path.join(ROOT, 'var/measure', 'sabotage-7b1-%s%s.out' % (side, '.' + tag if tag else ''))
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

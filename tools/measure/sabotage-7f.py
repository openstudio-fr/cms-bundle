#!/usr/bin/env python3
"""Sabotage campaign of lot 7F (closing of step 7: the platform of demonstration, the variant of the demonstration host that
runs a real provider, the cost a host does not know, the words of the help pages that name the AI of the host).

Each mutation: (id, file, old text, new text, label, sides). Applied alone, the filtered suite of each side run, the file
restored (a `.keep` copy is made first and put back in a `finally`, at exit and on a signal).

  sabotage-7f.py --check
  sabotage-7f.py --side unit|demo|thelia [--only id,id] [--tag second]

Every suite waits for the lock shared by the lots; the caches are renamed, never deleted. No suite calls a network: the
real provider is played with a made-up key and a mocked HTTP client.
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

DP = 'demo/src/Ai/DemonstrationPlatform.php'
SP = 'demo/src/Ai/SimulatedPlatform.php'
APF = 'demo/src/Ai/AnthropicPlatformFactory.php'
KER = 'demo/src/Kernel.php'
CWD = 'src/Generation/Admin/CostWording.php'
CSC = 'src/Generation/Admin/ContentScreen.php'
TBC = 'src/Generation/Text/Admin/TextBriefController.php'
CSCC = 'src/Component/Admin/CmsSiteComponentController.php'
NCC = 'src/Symfony/Generation/NullCallCosts.php'
TCC = 'thelia-module/Generation/Ai/TheliaCallCosts.php'
CW = 'src/Symfony/Generation/ConfiguredAiSettingsWording.php'
TW = 'thelia-module/Generation/TheliaAiSettingsWording.php'
RT = 'src/Twig/GenerationScreensRuntime.php'
DEN = 'templates/backOffice/default-twig/documentation/_en_US.html.twig'
EDT = 'templates/backOffice/default-twig/content/edit.html.twig'

U, D, T = 'unit', 'demo', 'thelia'
FILTERS = {
    U: 'TheliaAiSettingsWordingTest|InMemoryCallCostsTest|IntegratorDocsTest|GatewayFailuresTest',
    D: 'DemonstrationScreensTest|DemonstrationPlatformTest|AnthropicVariantTest|KernelVariantsTest|UnknownCostTest|DocumentationScreenTest|AiSettingsWordingTest|PlatformGatewayTest|GenerationScreens',
    T: 'DocumentationScreenTest|EditorScreensBytesTest|TextBriefScreenTest|SiteComponentScreenTest|TheliaCallCostsTest|ContentScreenContractTest',
}
M = []


def m(id, file, old, new, label, sides):
    M.append((id, file, old, new, label, tuple(sides)))


# The platform of demonstration: each form of answer, how it chooses.
m('DP-judge', DP, "str_starts_with($text, 'Classify the file joined to the request.') => 'reference',", "str_starts_with($text, 'Classify the file joined to the request.') => 'instructions',", 'the judge of a file answers that it instructs', (D,))
m('DP-stream', DP, "if (!($options['stream'] ?? false)) {", 'if (true) {', 'a stream is answered in one piece', (D,))
m('DP-page-brief', DP, "self::richtext('intro', '<p>'.self::escape(self::shortened($brief, 400)).'</p>'),", "self::richtext('intro', '<p>Text.</p>'),", 'a page takes up nothing of the brief', (D,))
m('DP-optional', DP, 'if (isset($properties[$key])) {', 'if (false) {', 'the optional keys the schema asks for are left out', (D,))
m('DP-fields', DP, "'fields' => '{}',", "'fields' => '',", 'the fields are not JSON', (D,))
m('DP-code', DP, 'for ($number = 2; \\in_array($code, $taken[1], true); ++$number) {', 'for ($number = 2; false; ++$number) {', 'a component takes a code the site holds', (D,))
m('DP-section-route', DP, "'cms_section' === $schema => self::section($text),\n", '', 'a section written again is answered as a page', (D,))
m('DP-text-route', DP, "'text' === $schema => self::text($text),\n", '', 'a text is answered as a sentence', (D,))
m('DP-component-route', DP, "'site_component' === $schema => self::component($text),\n", '', 'a component is answered as a sentence', (D,))
m('DP-revision', DP, "($english ? 'Changed as asked: ' : 'Modifié comme demandé : ').self::sentence($change)", 'self::sentence(\'\')', 'a change says nothing of what was asked', (D,))
m('DP-section-note', DP, "$held['props']['html'] = (string) ($held['props']['html'] ?? '').'<p>'.self::escape($note).'</p>';", "$held['props']['html'] = (string) ($held['props']['html'] ?? '');", 'a section written again keeps its text', (D,))
m('DP-tone', DP, "preg_split('/\\n\\n(Tone|Audience): /'", "preg_split('/\\n\\n(Zone): /'", 'a text takes the tone for the brief', (D,))
m('DP-translation', DP, 'if (str_contains($prompt, "# The task\\n\\nWrite this document in")) {', 'if (false) {', 'a translation is answered as a brief', (D,))
m('SP-default', SP, "'Simulated answer of %s.'", "'Answer of %s.'", 'the mock platform changes its default answer', (D,))
# The variant that runs a real provider.
m('APF-getenv', APF, "?? (false === ($value = getenv(self::KEY_VARIABLE)) ? '' : $value)", "?? ''", 'the key is not read from the process environment', (D,))
m('APF-haskey', APF, "return '' !== self::key();", 'return true;', 'a key is always there', (D,))
m('APF-key', APF, 'return Factory::createPlatform(self::key(), $httpClient);', "return Factory::createPlatform('x', $httpClient);", 'the platform is given another key', (D,))
m('KER-model', KER, "'standard' => 'claude-sonnet-5-5'", "'standard' => 'claude-sonnet-4-5'", 'the standard range is another model', (D,))
m('KER-effort', KER, "'advanced' => 'claude-opus-5-5'],\n                    effort: AiConfiguration::EFFORT_ANTHROPIC,", "'advanced' => 'claude-opus-5-5'],\n                    effort: AiConfiguration::EFFORT_NONE,", 'the effort is not anthropic', (D,))
m('KER-variant', KER, "'|ai-'.self::variable('DEMO_AI').('anthropic'", "'|ai'.('anthropic'", 'two variants of the AI share a container', (D,))
m('KER-key-variant', KER, "? '|key' : '')", "? '' : '')", 'the key being there or not does not change the container', (D,))
m('KER-warning', KER, "if (!$booted && 'anthropic' === self::variable('DEMO_AI') && !AnthropicPlatformFactory::hasKey()) {", 'if (false) {', 'no warning without the key', (D,))
m('KER-key-in-cache', KER, "$container->parameters()->set('env(DEMO_SITE_ICON)', '');", "$container->parameters()->set('env(DEMO_SITE_ICON)', (string) getenv('ANTHROPIC_API_KEY'));", 'the key is written in the container', (D,))
# The cost a host does not know.
m('NCC-known', NCC, 'return false;', 'return true;', 'Symfony: the cost is known', (D,))
m('TCC-known', TCC, 'return true;', 'return false;', 'Thelia: the cost is unknown', (T,))
m('CWD-amount', CWD, 'return $this->costs->known() ? number_format(', 'return true ? number_format(', 'an unknown cost is an amount', (D,))
m('CWD-figures', CWD, 'if (null === $amount) {', 'if (false) {', 'the figures always say a cost', (D,))
m('CSC-history', CSC, "'cost' => $this->costs->amount((float) $row->values->costUsd),", "'cost' => number_format((float) $row->values->costUsd, 3, '.', ''),", 'the history says a cost whatever the host', (D,))
m('TBC-cost', TBC, "'cost' => $this->costs->amount($result->costUsd),", "'cost' => number_format($result->costUsd, 3, '.', ''),", 'a text written says a cost whatever the host', (D,))
m('CSCC-figures', CSCC, "'figures' => $this->costs->figures($candidate->turns, (string) round($candidate->durationMs / 1000, 1), $candidate->costUsd),", "'figures' => $candidate->turns.' turn(s), 0 s, 0.000 USD',", 'a candidate says a cost whatever the host', (D,))
# CSCC-figures on the Thelia side is equivalent: the double of the tests costs 0, so the line it prints
# ("1 turn(s), 0 s, 0.000 USD") is the sabotaged one; the Thelia cost of the line is read by TCC-known.
m('EDT-cell', EDT, '{% if row.cost is not null %}{{ row.cost }} USD{% endif %}', '{{ row.cost }} USD', 'the history prints an empty cost as a cost', (D,))
# The words of the help pages.
m('CW-place', CW, "AiDocumentationPhrase::Place => 'the configuration of the application, under openstudio_cms.ai',", "AiDocumentationPhrase::Place => 'the AI settings of Thelia',", 'Symfony: the help pages send to the AI settings of Thelia', (D,))
m('CW-history', CW, "AiDocumentationPhrase::HistoryNote => 'the duration and the turns',", "AiDocumentationPhrase::HistoryNote => 'the duration, the turns and the cost',", 'Symfony: the history is said to note a cost', (D,))
m('TW-place', TW, "AiDocumentationPhrase::Place => 'the AI settings of Thelia',", "AiDocumentationPhrase::Place => 'the AI settings',", 'Thelia: the help pages change a word', (U, T))
m('TW-history', TW, "AiDocumentationPhrase::HistoryNote => 'the duration, the turns and the cost',", "AiDocumentationPhrase::HistoryNote => 'the duration and the turns',", 'Thelia: the history notes no cost', (T,))
m('RT-phrase', RT, 'return $this->wording->documentation($phrase);', 'return $this->wording->sentence(AiSettingsSentence::SetItUp);', 'the function of the help pages says a sentence of the settings', (D,))
m('DEN-heading', DEN, "<li><strong>{{ cms_ai_documentation('LayerHeading')|trans({}, 'theliacms') }}</strong>", '<li><strong>The AI layer of Thelia</strong>', 'the page says the AI layer of Thelia on every host', (D,))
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
        sh("ddev exec 'for d in /tmp/openstudio-cms-demo/cache/test /tmp/openstudio-cms-demo/cache/test-*; do case \"${d##*/}\" in *.*) continue;; esac; [ -e \"$d\" ] && mv \"$d\" \"$d.sab7f-%d\"; done; true'" % stamp)
    if side == T:
        sh('[ -e var/cache/test ] && mv var/cache/test var/cache/test.sab7f-%d; true' % stamp)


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
    name = os.path.join(ROOT, 'var/measure', 'sabotage-7f-%s%s.out' % (side, '.' + tag if tag else ''))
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

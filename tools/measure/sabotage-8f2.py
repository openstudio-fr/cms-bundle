#!/usr/bin/env python3
"""Sabotage campaign of lot 8F2 (`%env()%` in the list keys of `openstudio_cms:`).

Each mutation: (id, file, old text, new text, label). Applied alone, the filtered suite of the demonstration run, the file
restored (a `.keep` copy is made first and put back in a `finally`, at exit and on a signal).

  sabotage-8f2.py --check
  sabotage-8f2.py [--only id,id] [--tag second]

The suite is the demonstration's `ConfigurationEnvTest`, `TwigFrontThemeTest` and `ConfiguredCountriesTest`, none of which
boots a kernel or calls a network. The run waits for the lock shared by the lots.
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
DATABASE = 'DATABASE_URL="mysql://root:root@db:3306/cms_demo_test?serverVersion=10.11.0-MariaDB"'
FILTER = 'ConfigurationEnvTest|TwigFrontThemeTest|ConfiguredCountriesTest|FormSubmitTest|testTheRobotsHeaderOfANoindexPageAndNoneOtherwise'
M = []
FRESH = set()


def m(id, file, old, new, label, fresh=False):
    M.append((id, file, old, new, label))
    if fresh:
        FRESH.add(id)


def rename_demo_caches(tag):
    """The compiled containers of the demonstration (a renamed one holds a dot): a changed kernel is not seen otherwise."""
    script = 'for d in /tmp/openstudio-cms-demo/cache/test /tmp/openstudio-cms-demo/cache/test-*; do case "${d##*/}" in *.*) continue;; esac; [ -e "$d" ] && mv "$d" "$d.8f2-%s"; done; true' % tag
    subprocess.run(LOCK + 'ddev exec ' + shlex.quote(script), shell=True, cwd=HOST, capture_output=True, text=True, timeout=300)


LP = 'src/Symfony/Settings/ListParameter.php'
CC = 'src/Symfony/Form/ConfiguredCountries.php'
AF = 'src/Symfony/Twig/AdminFormThemesExtension.php'
TF = 'src/Symfony/Theme/TwigFrontTheme.php'
AI = 'src/Symfony/Ai/AiConfiguration.php'
BU = 'src/OpenStudioCmsBundle.php'

m('LP-no-wrap', LP, '} catch (\\Exception $failure) {', '} catch (\\LogicException $failure) {', 'a variable that cannot be decoded is no longer refused with the name of the parameter')
m('LP-no-list', LP, "if (!\\is_array($value) || !array_is_list($value)) {\n            throw new \\InvalidArgumentException(\\sprintf('The parameter \"%s\" must be a list of strings.'", "if (!\\is_array($value)) {\n            throw new \\InvalidArgumentException(\\sprintf('The parameter \"%s\" must be a list of strings.'", 'a map is read as a list of strings')
m('LP-no-string', LP, '!\\is_string($element) || ($nonEmptyElements', 'false || ($nonEmptyElements', 'an element that is not a string is let through')
m('CC-raw-read', CC, 'ListParameter::strings($parameters, SymfonyServices::COUNTRIES, false)', '($parameters->has(SymfonyServices::COUNTRIES) ? $parameters->get(SymfonyServices::COUNTRIES) : null)', 'the countries are read from the parameter with no check')
m('AF-raw-read', AF, 'ListParameter::read($this->parameters, SymfonyServices::ADMIN_FORM_THEMES)', '$this->parameters->get(SymfonyServices::ADMIN_FORM_THEMES)', 'the form themes are read from the parameter with the error of Symfony')
m('TF-raw-read', TF, 'ListParameter::read($parameters, SymfonyServices::THEME_DIRECTORIES)', '$parameters->get(SymfonyServices::THEME_DIRECTORIES)', 'the theme folders are read from the parameter with the error of Symfony')
m('TF-no-string', TF, "if (\\is_string($directories) && '' !== $directories) {", 'if (false) {', 'a single folder given as a string is no longer one folder')
m('TF-empty-folder', TF, "if (!\\is_string($directory) || '' === $directory) {", 'if (!\\is_string($directory)) {', 'an empty folder name is let through')
m('TF-no-list', TF, "if (!\\is_array($directories) || !array_is_list($directories)) {", 'if (!\\is_array($directories)) {', 'a map of folders is read as a list')
m('AI-no-env-check', AI, 'if (self::isEnvironmentPlaceholder($values[$key] ?? null)) {', 'if (false) {', 'an AI key given by a variable reaches the checks of its type')
m('AI-leaf-refused', AI, "if (!\\is_string($model) || '' === trim($model)) {", "if (!\\is_string($model) || '' === trim($model) || str_starts_with($model, 'env_')) {", 'the name of a model given by a variable is refused')
m('PCL-form-page-shared', 'src/Http/PageCacheListener.php', 'if (\\in_array(CacheTags::partial(FormPartial::NAME), [...$tags, ...$shown], true)) {', 'if (false) {', 'a page that holds a form is no longer kept private')
m('KERNEL-robots-header-on', 'demo/src/Kernel.php', "'disallow_search_engine_index' => false,", "'disallow_search_engine_index' => true,", 'the demonstration kernel leaves `framework.disallow_search_engine_index` on in debug', fresh=True)
# Equivalent by construction (Symfony skips the closures of the tree for a placeholder): written as such, with the reason.
m('BU-tree-closure-rejects-strings', BU, "if (null === $value) {\n            return null;\n        }\n\n        if (!\\is_array($value) || !array_is_list($value)) {", "if (null === $value) {\n            return null;\n        }\n\n        if (\\is_string($value) && str_starts_with($value, 'env_')) {\n            throw new \\InvalidArgumentException('placeholder refused');\n        }\n\n        if (!\\is_array($value) || !array_is_list($value)) {", 'the closure of the tree refuses a placeholder (equivalent if Symfony never calls it with one)')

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
    return 'ddev exec -d %s ' % DEMO_DIR + shlex.quote("%s vendor/bin/phpunit --colors=never --filter '%s'" % (DATABASE, FILTER))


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
    name = os.path.join(ROOT, 'var/measure', 'sabotage-8f2%s.out' % ('.' + tag if tag else ''))
    selected = [x for x in M if not only or x[0] in only]
    base = sh(command())
    state, _, summary = verdict(base.stdout + base.stderr)
    open(name, 'w').write('# filter=%s\nBASELINE\t%s\t%s\n' % (FILTER, state, summary))
    if state != 'GREEN':
        print('baseline is not green: ' + summary + ' ' + (base.stdout + base.stderr)[-300:])
        return 1
    reds = greens = 0
    for mutation in selected:
        started = time.time()
        apply(mutation)
        if mutation[0] in FRESH:
            rename_demo_caches('%s-%d' % (mutation[0], started))
        try:
            result = sh(command())
        except subprocess.TimeoutExpired:
            result = None
        finally:
            restore_all()
            if mutation[0] in FRESH:
                rename_demo_caches('%s-back-%d' % (mutation[0], started))
        state, failed, summary = ('RED(timeout)', [], '') if result is None else verdict(result.stdout + result.stderr)
        reds += state.startswith('RED')
        greens += not state.startswith('RED')
        line = '%s\t%s\t%s\t%s\t%s\t%ds' % (mutation[0], state, mutation[4], ' ; '.join(f.split('::')[-1] for f in failed[:6]), summary, time.time() - started)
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

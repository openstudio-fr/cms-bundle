#!/usr/bin/env python3
"""Sabotage campaign of lot 9L (the shop's overrides reach the texts the core translates in PHP).

Each mutation: (id, file, old text, new text, label, runs), `runs` being a list of (suite, filter): the filter is the one of the
tests that aim at the mutation. Applied alone, its runs play, the file is restored (a `.keep` copy is made first and put back in a
`finally`, at exit and on a signal). The suites of departure play first, always: a mutation is read against a green baseline.

  sabotage-9l.py --check
  sabotage-9l.py [--only id,id] [--tag second]

Suites: `unit` (the unit suite of the module on the Thelia host), `integration` (the integration suite of the module, which boots
the kernel of `CompatKernel` in a cache folder of its own). Both run under the lock shared by the lots. The host directory is the
one three levels above this clone (override with CMS_HOST_DIR).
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
HOST = os.environ.get('CMS_HOST_DIR') or os.path.dirname(os.path.dirname(ROOT))
LOCK = 'flock %s/var/suites.lock ' % HOST
ANSI = re.compile(r'\x1b\[[0-9;]*[A-Za-z]')
BASELINES = {
    'unit': 'ShopTranslationsCompilerTest|TranslationDomainTest',
    'integration': 'LocalOverrideTest',
}
M = []


def m(id, file, old, new, label, runs):
    M.append((id, file, old, new, label, list(runs)))


def unit(flt):
    return ('unit', flt)


def integration(flt):
    return ('integration', flt)


COMPILERS = 'thelia-module/TheliaCMS.php'
ADAPTER = 'thelia-module/Locale/ShopOverridingTranslator.php'
PASS = 'thelia-module/Locale/ShopTranslationsCompiler.php'
PASS_TESTS = 'ShopTranslationsCompilerTest'
PHP_CASE = 'testTheTransOfThePhpOfTheCoreReadsAnOverrideInEitherDomain'
COUNT_CASE = 'testEveryServiceOfTheCoreHoldsTheTranslatorOfTheAdapter'

# The pass.
m('A-pass-not-registered', COMPILERS, '            new ShopTranslationsCompiler(),\n', '', 'the pass is removed from getCompilers()',
  [integration(PHP_CASE + '|' + COUNT_CASE)])
m('B-arguments-not-replaced', PASS, '$definition->setArguments($this->replaced($arguments, $changed));', '$definition->setArguments($arguments);',
  'the references already resolved in the arguments are left on the translator of Thelia', [unit(PASS_TESTS), integration(PHP_CASE + '|' + COUNT_CASE)])
m('B-unfilled-parameter-not-given', PASS, "$definition->setArgument('$'.$parameter->getName(), new Reference(ShopOverridingTranslator::class));", '$parameter->getName();',
  'a parameter typed on the interface that nothing filled yet is not given the adapter', [unit(PASS_TESTS), integration(PHP_CASE + '|' + COUNT_CASE)])
m('B-calls-not-replaced', PASS, '$calls[] = [$method, $this->replaced($callArguments, $changed)];', '$calls[] = [$method, $callArguments];',
  'the method calls keep the translator of Thelia (the pass rewires a part of what a definition holds)', [unit(PASS_TESTS)])
m('B-properties-not-replaced', PASS, '$definition->setProperties($this->replaced($definition->getProperties(), $changed));', '$definition->setProperties($definition->getProperties());',
  'the properties keep the translator of Thelia', [unit(PASS_TESTS)])
m('B-closures-not-replaced', PASS, '            } elseif ($value instanceof ServiceClosureArgument) {\n                $values[$key] = new ServiceClosureArgument(...$this->replaced($value->getValues(), $changed));\n',
  '            } elseif ($value instanceof ServiceClosureArgument) {\n', 'a service closure keeps the translator of Thelia', [unit(PASS_TESTS)])
m('B-attribute-ignored', PASS, 'return [] === $parameter->getAttributes(Autowire::class) && [] === $parameter->getAttributes(Target::class);', 'return true;',
  'a parameter that names its translator (SectionChoices) is rewired too', [unit(PASS_TESTS), integration(COUNT_CASE)])
m('B-outside-the-core', PASS, 'if ($definition->isAbstract() || !str_starts_with($class, $core)) {', 'if ($definition->isAbstract()) {',
  'a service outside the core is rewired too', [unit(PASS_TESTS), integration(COUNT_CASE)])
m('B-left-not-reported', PASS, 'return $this->mentions([$definition->getArguments(), $calls, $definition->getProperties()]);', 'return false;',
  'a service of the core that still holds the translator of Thelia is not reported', [unit(PASS_TESTS)])

# The translator of the adapter.
m('C-openstudio-cms-not-read', ADAPTER, 'foreach ([TranslationDomain::NAME, Legacy2x::TRANSLATION_DOMAIN] as $overridden) {', 'foreach ([Legacy2x::TRANSLATION_DOMAIN] as $overridden) {',
  'the override under openstudio_cms is not read', [integration(PHP_CASE)])
m('C-theliacms-not-read', ADAPTER, 'foreach ([TranslationDomain::NAME, Legacy2x::TRANSLATION_DOMAIN] as $overridden) {', 'foreach ([TranslationDomain::NAME] as $overridden) {',
  'the override under theliacms is not read', [integration(PHP_CASE)])
m('C-domains-reversed', ADAPTER, 'foreach ([TranslationDomain::NAME, Legacy2x::TRANSLATION_DOMAIN] as $overridden) {', 'foreach ([Legacy2x::TRANSLATION_DOMAIN, TranslationDomain::NAME] as $overridden) {',
  'the old domain is read before the new one', [integration('testTheTwoDomainsWrittenForTheSameKeyLetOpenstudioCmsWin')])
m('C-no-fallback', ADAPTER, '        }\n\n        return $this->theliaTranslator->trans($id, $parameters, $domain, $locale);\n    }\n\n    public function getLocale',
  '        }\n\n        return $id;\n    }\n\n    public function getLocale', 'a text that is not overridden is not said by the translator of Thelia',
  [integration('testATextThatIsNotOverriddenStaysTheOneOfTheCore|testAnOverrideRemovedGivesTheTextOfTheCoreBack')])
m('C-every-domain', ADAPTER, 'if (TranslationDomain::NAME !== $domain) {', 'if (false) {', 'the override of the core is said for every domain',
  [integration('testAnOverrideDoesNotReachAnotherDomain')])
m('C-no-deprecation', ADAPTER, 'if (Legacy2x::TRANSLATION_DOMAIN === $overridden) {', 'if (false) {', 'the old domain reports no deprecation',
  [integration('testOnlyTheOldDomainReportsADeprecation')])
m('C-deprecation-everywhere', ADAPTER, 'if (Legacy2x::TRANSLATION_DOMAIN === $overridden) {', 'if (true) {', 'the new domain reports the deprecation too',
  [integration('testOnlyTheOldDomainReportsADeprecation')])
m('C-locale-fixed', ADAPTER, '$locale ??= $this->theliaTranslator->getLocale();', "$locale ??= 'en_US';", 'with no locale given, the language is not the one of the translator of Thelia',
  [integration('testWithNoLocaleGivenTheLanguageOfTheTranslatorIsUsed')])
m('C-set-locale-lost', ADAPTER, '$this->theliaTranslator->setLocale($locale);', '$locale;', 'setLocale() does not reach the translator of Thelia',
  [integration('testWithNoLocaleGivenTheLanguageOfTheTranslatorIsUsed')])
m('C-placeholders-lost', ADAPTER, 'return $this->frameworkTranslator->trans($id, $parameters, $overridden, $locale);', 'return $this->frameworkTranslator->trans($id, [], $overridden, $locale);',
  'the placeholders of an overridden text are not filled', [integration('testAnOverrideKeepsItsPlaceholders')])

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
    # The mode of a file is kept on the copy, so that putting it back restores it.
    os.chmod(keep, os.stat(file).st_mode)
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
    print('mutations: %d, duplicate ids: %d, not applying: %d .keep left: %d' % (len(M), dup, bad, len(keeps)))
    return 0 if bad == 0 and not keeps and dup == 0 else 1


def command(suite, flt):
    if suite == 'unit':
        return 'ddev exec ' + shlex.quote('vendor/bin/phpunit -c packages/cms-bundle/thelia-module/phpunit.xml.dist --colors=never --filter "%s"' % flt)
    return 'ddev exec ' + shlex.quote(
        'env -u DATABASE_NAME -u DATABASE_USER -u DATABASE_PORT -u DATABASE_PASSWORD -u DATABASE_HOST php -d post_max_size=20M '
        'vendor/bin/phpunit -c packages/cms-bundle/thelia-module/phpunit.integration.xml.dist --colors=never --filter "%s"' % flt)


def sh(suite, flt, timeout=2400):
    return subprocess.run(LOCK + command(suite, flt), shell=True, cwd=HOST, capture_output=True, text=True, timeout=timeout)


def verdict(output):
    text = ANSI.sub('', output)
    failed = re.findall(r'^\d+\) (\S+)', text, re.M)
    summary = re.search(r'^(OK[^\n]*|Tests: [^\n]*)', text, re.M)
    if re.search(r'^OK[ (,]', text, re.M):
        return 'GREEN', [], summary.group(1) if summary else ''
    if failed or (summary and summary.group(1).startswith('Tests:')):
        return 'RED', failed, summary.group(1) if summary else ''
    return 'RED(no summary)', [], text.strip()[-200:].replace('\n', ' ')


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('--check', action='store_true')
    parser.add_argument('--only', default='')
    parser.add_argument('--tag', default='')
    args = parser.parse_args()
    if args.check:
        sys.exit(check())
    if not os.path.isdir(HOST):
        parser.error('the suites run in the Thelia host: set CMS_HOST_DIR (got %r)' % HOST)
    only = [x for x in args.only.split(',') if x]
    name = os.path.join(ROOT, 'var/measure', 'sabotage-9l%s.out' % ('.' + args.tag if args.tag else ''))
    selected = [x for x in M if not only or x[0] in only]
    suites = sorted({run[0] for x in selected for run in x[5]})
    open(name, 'w').write('')
    for suite in suites:
        base = sh(suite, BASELINES[suite])
        state, _, summary = verdict(base.stdout + base.stderr)
        open(name, 'a').write('BASELINE\t%s\t%s\t%s\n' % (suite, state, summary))
        if state != 'GREEN':
            print('baseline %s is not green: %s' % (suite, summary))
            sys.exit(1)
    reds = greens = 0
    for mutation in selected:
        for suite, flt in mutation[5]:
            started = time.time()
            apply(mutation)
            try:
                result = sh(suite, flt)
            except subprocess.TimeoutExpired:
                result = None
            finally:
                restore_all()
            state, failed, summary = ('RED(timeout)', [], '') if result is None else verdict(result.stdout + result.stderr)
            reds += state.startswith('RED')
            greens += not state.startswith('RED')
            line = '%s\t%s\t%s\t%s\t%s\t%s\t%ds' % (mutation[0], suite, state, mutation[4], ' ; '.join(f.split('::')[-1] for f in failed[:6]), summary, time.time() - started)
            open(name, 'a').write(line + '\n')
            print(line, flush=True)
    open(name, 'a').write('TOTAL\truns=%d\tred=%d\tgreen=%d\n' % (reds + greens, reds, greens))
    print('TOTAL: runs=%d red=%d green=%d' % (reds + greens, reds, greens))


if __name__ == '__main__':
    main()

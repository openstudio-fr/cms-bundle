#!/usr/bin/env python3
"""Sabotage campaign of lot 9A (what a theme or a module written for 2.x names, kept by the Thelia module, deprecated until 4.0).

Each mutation: (id, file, old text, new text, label, runs), `runs` being a list of (suite, filter): the filter is the one of the
tests that aim at the mutation (a common filter let seven host runs stay green in lot 9R). Applied alone, its runs play, the file
is restored (a `.keep` copy is made first and put back in a `finally`, at exit and on a signal).

  sabotage-9a.py --check
  sabotage-9a.py [--only id,id] [--tag second]

Suites: `unit` (the unit suite of the module, filtered) and `integration` (the integration suite of the module on Thelia, the
compiled container of the host renamed before each run: the kernels of the tests compile into folders of their own, the default
one is the cache of the host). Both run under the lock shared by the lots. The host directory is the one three levels above this
clone (override with CMS_HOST_DIR).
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
ANSI = re.compile(r'\x1b\[[0-9;]*m')
BASELINES = {
    'unit': 'TheliaCMS.Tests.Unit.Compat',
    'integration': 'TheliaCMS.Tests.Integration.Compat',
}
M = []

MODULE = 'ModuleWrittenFor2xTest'
HOSTNAMING = 'HostNamingNothingOldTest'
THEME = 'ThemeWrittenFor2xTest'


def m(id, file, old, new, label, runs):
    M.append((id, file, old, new, label, list(runs)))


def unit(flt):
    return ('unit', flt)


def integration(flt):
    return ('integration', flt)


MODULE_PHP = 'thelia-module/TheliaCMS.php'
LEGACY = 'thelia-module/Compat/Legacy2x.php'
TAGS_PASS = 'thelia-module/Compat/LegacyServiceTagsCompiler.php'
TEMPLATES_PASS = 'thelia-module/Compat/LegacyModuleTemplatesCompiler.php'
TRANSLATIONS_PASS = 'thelia-module/Compat/LegacyTranslationDomainCompiler.php'
CLASSES_PASS = 'thelia-module/Compat/LegacyClassesCompiler.php'
CLASSES_BOOT = 'thelia-module/Compat/LegacyClassesBoot.php'

# Each class_alias() retired: the old name is no longer a class.
for name, path in [
    ('content-kind', 'thelia-module/Content/Kind/ContentKind.php'),
    ('kind-contents', 'thelia-module/Page/Kind/KindContents.php'),
    ('submission-check-event', 'thelia-module/Form/SubmissionCheckEvent.php'),
    ('published-page', 'thelia-module/Page/PublishedPage.php'),
    ('page-image', 'thelia-module/Page/PageImage.php'),
]:
    m('A-alias-' + name, path, '\nclass_alias(', '\n// class_alias(', 'the alias of %s is not made' % name, [unit('LegacyClassAliasesTest')])

# The old event.
m('E-no-event-aliases', MODULE_PHP, "            new AddEventAliasesPass(Legacy2x::EVENTS),\n", '', 'the table of event aliases is not handed to Symfony',
  [integration(MODULE + '::testTheOld(Listener|Subscriber)RefusesTheMessage')])
m('E-wrong-event-alias', LEGACY, "public const array EVENTS = [\n        'TheliaCMS\\Form\\SubmissionCheckEvent' => SubmissionCheckEvent::class,",
  "public const array EVENTS = [\n        'TheliaCMS\\Form\\SubmissionCheckEvent' => 'OpenStudio\\CmsBundle\\Form\\Other',", 'the old event is aliased to another name',
  [unit('LegacyEventAliasesTest'), integration(MODULE + '::testTheOld(Listener|Subscriber)RefusesTheMessage')])

# The templates under the old namespace.
m('T-no-fallback-path', MODULE_PHP, "            new LegacyModuleTemplatesCompiler(),\n", '', 'the path of the bundle is not added under @TheliaCMSModule',
  [integration(MODULE + '::testTheTemplatesThatMoved|' + MODULE + '::testTheBundleComesAfter|' + THEME + '|OpenStudioCmsNamespaceTest')])
m('T-fallback-before-module', TEMPLATES_PASS, '$after = $position + 1;', '$after = $position;', 'the path of the bundle is added before the last path of the module',
  [unit('LegacyModuleTemplatesCompilerTest'), integration(MODULE + '::testTheTemplatesThatMoved|' + MODULE + '::testTheBundleComesAfter')])

# The core texts under the old domain.
m('L-no-core-under-theliacms', MODULE_PHP, "            new LegacyTranslationDomainCompiler(),\n", '', 'the catalogues of the core are not given to the old domain',
  [integration(MODULE + '::testAKeyOfTheCoreIsFound|' + THEME), integration('CoreTranslationsTest::testEachDomainKeepsToItsOwnKeys')])
m('L-core-after-module', TRANSLATIONS_PASS, 'array_splice($calls, $before, 0, $added);', 'array_splice($calls, \\count($calls), 0, $added);',
  'the files of the core are added after the resources of the module (they win a key both own)', [unit('LegacyTranslationDomainCompilerTest')])

# The old tags.
TAGGED = MODULE + '::test(A|An|Each)[A-Za-z]*(TaggedByTheOldName|OldTag)'
m('G-no-tags-pass', MODULE_PHP, "            new LegacyServiceTagsCompiler(),\n", '', 'the old tags are not copied', [integration(TAGGED)])
m('G-wrong-pair-section', LEGACY, "'thelia_cms.section' => SectionCatalog::TAG,", "'thelia_cms.section' => SectionCatalog::PROVIDER_TAG,",
  'the old section tag is copied under the provider tag', [unit('LegacyServiceTagsCompilerTest'), integration(TAGGED)])
m('G-wrong-pair-purger', LEGACY, "'thelia_cms.cache_purger' => 'openstudio_cms.cache_purger',", "'thelia_cms.cache_purger' => 'openstudio_cms.cache_purger_other',",
  'the old purger tag is copied under another name', [unit('LegacyServiceTagsCompilerTest'), integration(TAGGED)])
m('G-no-deprecation', TAGS_PASS, '                trigger_deprecation(', '                \\sprintf(', 'the old tag is copied without a deprecation', [unit('LegacyServiceTagsCompilerTest')])
m('G-no-attributes', TAGS_PASS, '$definition->addTag($new, $attributes);', '$definition->addTag($new);', 'the attributes of the tag are not copied', [unit('LegacyServiceTagsCompilerTest')])

# The files of the aliases are not services (a host that names nothing old reads none of them, nor sees a deprecation).
for name, path in [
    ('content-kind', 'Content/Kind/ContentKind.php'),
    ('kind-contents', 'Page/Kind/KindContents.php'),
    ('submission-check-event', 'Form/SubmissionCheckEvent.php'),
    ('published-page', 'Page/PublishedPage.php'),
    ('page-image', 'Page/PageImage.php'),
]:
    m('X-service-' + name, MODULE_PHP, "                __DIR__.'/%s',\n" % path, '', 'the file of the alias of %s is loaded as services' % name, [integration(HOSTNAMING)])

# The registry under its old identifier.
m('K-no-registry-alias', MODULE_PHP, "alias('TheliaCMS\\Page\\Kind\\KindContents', KindContents::class)", "alias('TheliaCMS\\Page\\Kind\\KindContentsGone', KindContents::class)",
  'the registry has no alias under its old identifier', [integration(MODULE + '::testAServiceThatAsksForTheRegistry|' + HOSTNAMING)])

# The aliases a type alone needs.
TYPED = MODULE + '::(testTheOld(Listener|Subscriber)RefusesTheMessage|testTheOldListenersLeave|testAServiceThatAsksForTheRegistry|testAProcessThatBoots)'
m('C-no-classes-pass', MODULE_PHP, "            new LegacyClassesCompiler(),\n", '', 'the aliases a type alone needs are not loaded', [integration(TYPED)])
m('C-no-boot', MODULE_PHP, "        $servicesConfigurator->set(LegacyClassesBoot::class)\n            ->autowire(true)\n            ->autoconfigure(true);\n", '',
  'the aliases are not loaded at the boot of the next processes', [integration(MODULE + '::testAProcessThatBoots')])
m('C-boot-loads-nothing', CLASSES_BOOT, 'class_exists($class) || interface_exists($class);', '// nothing', 'the boot loads nothing',
  [unit('LegacyClassesCompilerTest'), integration(MODULE + '::testAProcessThatBoots')])
m('C-empty-list', CLASSES_PASS, '$container->setParameter(Legacy2x::PARAMETER, array_values($found));', '$container->setParameter(Legacy2x::PARAMETER, []);',
  'the list of the names to load is left empty', [unit('LegacyClassesCompilerTest'), integration(MODULE + '::testAProcessThatBoots')])
m('C-no-load-at-compile', CLASSES_PASS, "        foreach ($found as $name) {\n            class_exists($name) || interface_exists($name);\n        }\n", '',
  'the compilation loads nothing itself', [unit('LegacyClassesCompilerTest')])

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
    unset = '-u DATABASE_NAME -u DATABASE_USER -u DATABASE_PORT -u DATABASE_PASSWORD -u DATABASE_HOST'
    if suite == 'unit':
        return 'ddev exec ' + shlex.quote('vendor/bin/phpunit -c packages/cms-bundle/thelia-module/phpunit.xml.dist --colors=never --filter "%s"' % flt)
    return 'ddev exec ' + shlex.quote('env %s php -d post_max_size=20M vendor/bin/phpunit -c packages/cms-bundle/thelia-module/phpunit.integration.xml.dist --colors=never --filter "%s"' % (unset, flt))


def rename_host_cache():
    """A compiled container keeps what it was built with: the cache of the host test kernel is set aside (renamed, never deleted)."""
    cache = os.path.join(HOST, 'var/cache/test')
    if os.path.isdir(cache):
        os.rename(cache, cache + '.9a-sab-' + str(int(time.time() * 1000)))


def sh(suite, flt, timeout=2400):
    if suite == 'integration':
        rename_host_cache()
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
    parser.add_argument('--no-baseline', action='store_true')
    args = parser.parse_args()
    if args.check:
        sys.exit(check())
    if not os.path.isdir(HOST):
        parser.error('the suites run in the Thelia host: set CMS_HOST_DIR (got %r)' % HOST)
    only = [x for x in args.only.split(',') if x]
    name = os.path.join(ROOT, 'var/measure', 'sabotage-9a%s.out' % ('.' + args.tag if args.tag else ''))
    selected = [x for x in M if not only or x[0] in only]
    suites = sorted({run[0] for x in selected for run in x[5]})
    open(name, 'w').write('')
    for suite in ([] if args.no_baseline else suites):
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

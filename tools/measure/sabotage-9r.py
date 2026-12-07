#!/usr/bin/env python3
"""Sabotage campaign of lot 9R (the last service tags of the bundle under `openstudio_cms.`, one new unit test).

Each mutation: (id, file, old text, new text, label, suites). Applied alone, the filtered suites run, the file restored (a
`.keep` copy is made first and put back in a `finally`, at exit and on a signal).

  sabotage-9r.py --check
  sabotage-9r.py [--only id,id] [--tag second]

Suites: `bundle` (the unit suite of the bundle alone, filtered), `demo` (the demonstration host, its caches renamed before each
run) and `integration` (the integration suite of the module on Thelia, the compiled container of the host renamed before each
run: a compiled container keeps the tags it was built with). Both host suites run under the lock shared by the lots.
The host directory is the one three levels above this clone (override with CMS_HOST_DIR).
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
BUNDLE_DIR = '/var/www/html/packages/cms-bundle'
DB = 'DATABASE_URL="mysql://root:root@db:3306/cms_demo_test?serverVersion=10.11.0-MariaDB"'
FILTERS = {
    'bundle': '(ServiceTagNamesTest|SvgOptimizationLevelsTest|PlaceWritersTest|PartialRegistryTest|ContentKindsTest|GeneratorToolDefinitionsTest)',
    'demo': '(PlacesTest|GeneratorToolsTest|DocumentDrawingTest|ShowcaseLibraryTest|ComponentScreenTest|PartialSourcesTest)',
    'integration': '(PlacesTest|PlacesThemeHookTest|PartialSectionTest|ThemeComponentSectionTest|CoreSharedCacheTest|KindContentsTest|SvgPreparationScreenTest|SearchPagesToolTest|PageGeneratorTest)',
}
M = []


def m(id, file, old, new, label, suites=('bundle',)):
    M.append((id, file, old, new, label, list(suites)))


KIND = 'src/Content/Kind/ContentKind.php'
CATALOG = 'src/Content/SectionCatalog.php'
PARTIAL = 'src/Partial/PartialRegistry.php'
PLACE = 'src/Theme/Place/PlaceWriter.php'
TOOLS = 'src/Generation/Tool/GeneratorTools.php'
PURGER = 'src/Http/CachePurger.php'
PURGER_INTERFACE = 'src/Http/CachePurgerInterface.php'
LEVEL = 'src/Media/Svg/Optimization/SvgOptimizationLevel.php'
LEVELS = 'src/Media/Svg/Optimization/SvgOptimizationLevels.php'

# A constant given back its old value: the interface and the collector follow it, the hosts stay green, the new test says it.
m('C-content-kind-old', KIND, "'openstudio_cms.content_kind'", "'thelia_cms.content_kind'", 'ContentKind::TAG back to the old value')
m('C-section-old', CATALOG, "TAG = 'openstudio_cms.section';", "TAG = 'thelia_cms.section';", 'SectionCatalog::TAG back to the old value')
m('C-section-provider-old', CATALOG, "'openstudio_cms.section_provider'", "'thelia_cms.section_provider'", 'SectionCatalog::PROVIDER_TAG back to the old value')
m('C-partial-old', PARTIAL, "'openstudio_cms.partial'", "'thelia_cms.partial'", 'PartialRegistry::TAG back to the old value')
m('C-place-writer-old', PLACE, "'openstudio_cms.place_writer'", "'thelia_cms.place_writer'", 'PlaceWriter::TAG back to the old value')
m('C-generator-tool-old', TOOLS, "'openstudio_cms.generator_tool'", "'thelia_cms.generator_tool'", 'GeneratorTools::TAG back to the old value')
m('C-svg-level-old', LEVEL, "'openstudio_cms.svg_optimization_level'", "'theliacms.svg_optimization_level'", 'SvgOptimizationLevel::TAG back to the old value')
m('C-cache-purger-interface-old', PURGER_INTERFACE, "'openstudio_cms.cache_purger'", "'thelia_cms.cache_purger'", 'the interface of the purger tags by the old value (the collector reads the new one)')
m('C-cache-purger-collector-old', PURGER, "'openstudio_cms.cache_purger'", "'thelia_cms.cache_purger'", 'the collector of the purger reads the old value (the interface tags the new one)',
  ('bundle', 'integration'))

# The interface tags by one name and the collector reads another: nothing is collected.
m('X-place-writer-interface', PLACE, "#[AutoconfigureTag(PlaceWriter::TAG)]", "#[AutoconfigureTag('openstudio_cms.place_writer_other')]",
  'the interface of a place writer tags under another name: no place is written', ('bundle', 'demo', 'integration'))
m('X-section-collector', CATALOG, "#[AutowireIterator(self::TAG)]", "#[AutowireIterator('openstudio_cms.section_other')]",
  'the catalogue collects the sections under another name: no section', ('bundle', 'demo', 'integration'))
m('X-section-provider-collector', CATALOG, "#[AutowireIterator(self::PROVIDER_TAG)]", "#[AutowireIterator('openstudio_cms.section_provider_other')]",
  'the catalogue collects the providers under another name', ('bundle', 'demo', 'integration'))
m('X-partial-collector', PARTIAL, "#[AutowireIterator(self::TAG)]", "#[AutowireIterator('openstudio_cms.partial_other')]",
  'the registry collects the partials under another name', ('bundle', 'demo', 'integration'))
m('X-content-kind-interface', KIND, "#[AutoconfigureTag(self::TAG)]", "#[AutoconfigureTag('openstudio_cms.content_kind_other')]",
  'the interface of a kind of content tags under another name', ('bundle', 'demo', 'integration'))
m('X-generator-tool-collector', TOOLS, "#[AutowireIterator(self::TAG)]", "#[AutowireIterator('openstudio_cms.generator_tool_other')]",
  'the generator collects its tools under another name', ('bundle', 'demo', 'integration'))
m('X-svg-level-interface', LEVEL, "#[AutoconfigureTag(SvgOptimizationLevel::TAG)]", "#[AutoconfigureTag('openstudio_cms.svg_level_other')]",
  'the interface of a level tags under another name: no level', ('bundle', 'demo', 'integration'))
m('X-svg-level-collector', LEVELS, "#[AutowireIterator(SvgOptimizationLevel::TAG)]", "#[AutowireIterator('openstudio_cms.svg_level_other')]",
  'the collection of levels reads another name', ('bundle', 'demo', 'integration'))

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


def rename_demo_caches():
    stamp = str(int(time.time() * 1000))
    script = ('for d in /tmp/openstudio-cms-demo/cache/test /tmp/openstudio-cms-demo/cache/test-* /tmp/openstudio-cms-demo/cache/hand-wired-test '
              '/tmp/openstudio-cms-demo/cache/dev /tmp/openstudio-cms-demo/cache/dev-* /tmp/openstudio-cms-demo/media; do '
              'case "${d##*/}" in *.*) continue;; esac; [ -e "$d" ] && mv "$d" "$d.9r-sab-' + stamp + '"; done; true')
    subprocess.run(LOCK + 'ddev exec ' + shlex.quote(script), shell=True, cwd=HOST, capture_output=True, text=True, timeout=300)


def command(suite):
    unset = '-u DATABASE_NAME -u DATABASE_USER -u DATABASE_PORT -u DATABASE_PASSWORD -u DATABASE_HOST'
    if suite == 'bundle':
        return 'ddev exec -d %s ' % BUNDLE_DIR + shlex.quote('vendor/bin/phpunit --colors=never --filter "%s"' % FILTERS[suite])
    if suite == 'demo':
        return 'ddev exec -d %s/demo ' % BUNDLE_DIR + shlex.quote('%s vendor/bin/phpunit --colors=never --filter "%s"' % (DB, FILTERS[suite]))
    return 'ddev exec ' + shlex.quote('env %s php -d post_max_size=20M vendor/bin/phpunit -c packages/cms-bundle/thelia-module/phpunit.integration.xml.dist --colors=never --filter "%s"' % (unset, FILTERS[suite]))


def rename_host_cache():
    """A compiled container keeps the tags it was built with: the cache of the host test kernel is set aside (renamed, never deleted)."""
    cache = os.path.join(HOST, 'var/cache/test')
    if os.path.isdir(cache):
        os.rename(cache, cache + '.9r-sab-' + str(int(time.time() * 1000)))


def sh(suite, timeout=1500):
    if suite == 'demo':
        rename_demo_caches()
    elif suite == 'integration':
        rename_host_cache()
    return subprocess.run(LOCK + command(suite), shell=True, cwd=HOST, capture_output=True, text=True, timeout=timeout)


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
    name = os.path.join(ROOT, 'var/measure', 'sabotage-9r%s.out' % ('.' + args.tag if args.tag else ''))
    selected = [x for x in M if not only or x[0] in only]
    suites = sorted({s for x in selected for s in x[5]})
    open(name, 'w').write('')
    for suite in suites:
        base = sh(suite)
        state, _, summary = verdict(base.stdout + base.stderr)
        open(name, 'a').write('BASELINE\t%s\t%s\t%s\n' % (suite, state, summary))
        if state != 'GREEN':
            print('baseline %s is not green: %s' % (suite, summary))
            sys.exit(1)
    reds = greens = 0
    for mutation in selected:
        for suite in mutation[5]:
            started = time.time()
            apply(mutation)
            try:
                result = sh(suite)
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

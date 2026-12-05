#!/usr/bin/env python3
"""Sabotage campaign of lot 8F3 (the condition of the search route on the adapter, a demonstration with a domain per language).

Each mutation: (id, suite, file, old text, new text, label). Applied alone, the filtered suite of its host run, the file
restored (a `.keep` copy is made first and put back in a `finally`, at exit and on a signal). Suites:

  thelia  `SearchRouteTest` of the module, on the Thelia host (the compiled container of the host is renamed around each mutation)
  demo    `ReadApiLanguageDomainTest`, `SearchPageTest` and `ReadApiTest` of the demonstration (its compiled containers renamed)

  sabotage-8f3.py --check
  sabotage-8f3.py [--only id,id] [--suite thelia|demo] [--tag second]

The run waits for the lock shared by the lots.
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
DEMO_FILTER = 'ReadApiLanguageDomainTest|SearchPageTest|ReadApiTest'
M = []

SR = 'thelia-module/Search/ShowcaseSearchRoutes.php'
TC = 'thelia-module/TheliaCMS.php'
MA = 'src/Symfony/ReadApi/MenuApiController.php'
CL = 'src/Symfony/Locale/ConfiguredLanguages.php'
KE = 'demo/src/Kernel.php'
CS = 'src/Search/Front/CmsSearchController.php'


def m(id, suite, file, old, new, label):
    M.append((id, suite, file, old, new, label))


m('SR-no-condition', 'thelia', SR, '''?->setCondition(\\sprintf("service('%s').isShowcase()", CmsSettings::ROUTING_ALIAS));''', "?->setCondition('');", 'the adapter puts no condition back on the search route: a shop loses its product search')
m('SR-other-route', 'thelia', SR, "public const string ROUTE = 'cms.search';", "public const string ROUTE = 'cms.searches';", 'the decorator looks for another route name')
m('TC-not-decorating', 'thelia', TC, "->decorate('routing.loader')\n            ->args([new Reference('.inner')]);", "->args([new Reference('routing.loader')]);", 'the decorator is registered but decorates nothing')
m('MA-default-language', 'demo', MA, '$this->languages->visitor()->locale;', '$this->languages->default()->locale;', 'the menu with no locale is in the default language (the equivalent mutation of 5G1)')
m('CL-no-domain', 'demo', CL, "if (null !== $language->domain && strtolower((string) parse_url($language->domain, \\PHP_URL_HOST)) === strtolower($host)) {", 'if (false) {', 'the visitor is never read from the domain')
m('KE-no-domain', 'demo', KE, " + ('' === self::variable('DEMO_ENGLISH_DOMAIN') ? [] : ['domain' => self::variable('DEMO_ENGLISH_DOMAIN')])", '', 'the variant gives English no domain')
m('CS-condition-back-in-core', 'demo', CS, '        priority: -100,', '        condition: "service(\'theliacms_settings\').isShowcase()",\n        priority: -100,', 'the core declares the condition again: the demonstration router needs the expression language')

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
    file = path(mutation[2])
    text = open(file, encoding='utf-8').read()
    if text.count(mutation[3]) != 1:
        raise RuntimeError('%s: old text found %d times' % (mutation[0], text.count(mutation[3])))
    keep = file + '.keep'
    if os.path.exists(keep):
        raise RuntimeError(keep + ' already exists')
    with open(keep, 'w', encoding='utf-8') as handle:
        handle.write(text)
    APPLIED.append(file)
    with open(file, 'w', encoding='utf-8') as handle:
        handle.write(text.replace(mutation[3], mutation[4]))


def check():
    bad = 0
    ids = [x[0] for x in M]
    dup = len(ids) - len(set(ids))
    for mutation in M:
        count = open(path(mutation[2]), encoding='utf-8').read().count(mutation[3])
        if count != 1:
            bad += 1
            print('NOT APPLYING %s: %d occurrences in %s' % (mutation[0], count, mutation[2]))
    keeps = [k for k in glob.glob(ROOT + '/**/*.keep', recursive=True) if '/vendor/' not in k]
    print('mutations: %d, duplicate ids: %d, not applying: %d .keep left: %d' % (len(M), dup, bad, len(keeps)))
    return 0 if bad == 0 and not keeps and dup == 0 else 1


def sh(command, timeout=900):
    return subprocess.run(LOCK + command, shell=True, cwd=HOST, capture_output=True, text=True, timeout=timeout)


def rename_caches(suite, tag):
    """The compiled containers (a renamed one holds a dot): a changed service, route or kernel is not seen otherwise."""
    if suite == 'thelia':
        source = os.path.join(HOST, 'var/cache/test')
        if os.path.exists(source):
            os.rename(source, '%s.8f3-%s' % (source, tag))
        return
    script = 'for d in /tmp/openstudio-cms-demo/cache/test /tmp/openstudio-cms-demo/cache/test-*; do case "${d##*/}" in *.*) continue;; esac; [ -e "$d" ] && mv "$d" "$d.8f3-%s"; done; true' % tag
    sh('ddev exec ' + shlex.quote(script), timeout=300)


def command(suite):
    if suite == 'thelia':
        return 'ddev exec -d /var/www/html env -u DATABASE_NAME php -d post_max_size=20M vendor/bin/phpunit --colors=never -c packages/cms-bundle/thelia-module/phpunit.integration.xml.dist packages/cms-bundle/thelia-module/Tests/Integration/Search/SearchRouteTest.php'
    return 'ddev exec -d %s ' % DEMO_DIR + shlex.quote("%s vendor/bin/phpunit --colors=never --filter '%s'" % (DATABASE, DEMO_FILTER))


def verdict(output):
    text = ANSI.sub('', output)
    failed = re.findall(r'^\d+\) (\S+)', text, re.M)
    summary = re.search(r'^(OK[^\n]*|Tests: [^\n]*)', text, re.M)
    if re.search(r'^OK \(', text, re.M):
        return 'GREEN', [], summary.group(1) if summary else ''
    if failed or (summary and summary.group(1).startswith('Tests:')):
        return 'RED', failed, summary.group(1) if summary else ''
    return 'RED(no summary)', [], text.strip()[-200:].replace('\n', ' ')


def run(only, suite_only, tag):
    name = os.path.join(ROOT, 'var/measure', 'sabotage-8f3%s.out' % ('.' + tag if tag else ''))
    selected = [x for x in M if (not only or x[0] in only) and (not suite_only or x[1] == suite_only)]
    open(name, 'w').write('')
    for suite in sorted({x[1] for x in selected}):
        rename_caches(suite, 'base-%d' % time.time())
        base = sh(command(suite))
        state, _, summary = verdict(base.stdout + base.stderr)
        open(name, 'a').write('BASELINE\t%s\t%s\t%s\n' % (suite, state, summary))
        if state != 'GREEN':
            print('baseline %s is not green: %s %s' % (suite, summary, (base.stdout + base.stderr)[-300:]))
            return 1
    reds = greens = 0
    for mutation in selected:
        started = time.time()
        apply(mutation)
        rename_caches(mutation[1], '%s-%d' % (mutation[0], started))
        try:
            result = sh(command(mutation[1]))
        except subprocess.TimeoutExpired:
            result = None
        finally:
            restore_all()
            rename_caches(mutation[1], '%s-back-%d' % (mutation[0], started))
        state, failed, summary = ('RED(timeout)', [], '') if result is None else verdict(result.stdout + result.stderr)
        reds += state.startswith('RED')
        greens += not state.startswith('RED')
        line = '%s\t%s\t%s\t%s\t%s\t%s\t%ds' % (mutation[0], mutation[1], state, mutation[5], ' ; '.join(f.split('::')[-1] for f in failed[:6]), summary, time.time() - started)
        open(name, 'a').write(line + '\n')
        print(line, flush=True)
    open(name, 'a').write('TOTAL\tmutations=%d\tred=%d\tgreen=%d\n' % (len(selected), reds, greens))
    print('TOTAL: mutations=%d red=%d green=%d' % (len(selected), reds, greens))
    return 0


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('--check', action='store_true')
    parser.add_argument('--only', default='')
    parser.add_argument('--suite', default='')
    parser.add_argument('--tag', default='')
    args = parser.parse_args()
    if args.check:
        sys.exit(check())
    if not HOST or not os.path.isdir(HOST):
        parser.error('the suites run in the Thelia host: set CMS_HOST_DIR to its directory (got %r)' % HOST)
    sys.exit(run([x for x in args.only.split(',') if x], args.suite, args.tag))


if __name__ == '__main__':
    main()

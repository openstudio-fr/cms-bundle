#!/usr/bin/env python3
"""Sabotage campaign of lot 8B2 (the translation domain `openstudio_cms` of the core).

Each mutation: (id, file, old text, new text, label, sides). Applied alone, the filtered suite of each side run, the file
restored (a `.keep` copy is made first and put back in a `finally`, at exit and on a signal). A mutation whose old text is
None renames the folder `file` to `new` and puts it back.

  sabotage-8b2.py --check
  sabotage-8b2.py --side unit|int|demo [--only id,id] [--tag second]

`unit` is the unit suite of the module, `int` the integration suite of the Thelia host, `demo` the demonstration host. Every
suite waits for the lock shared by the lots; the caches are renamed, never deleted. No suite calls a network.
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

U, I, D = 'unit', 'int', 'demo'
FILTERS = {
    U: 'TranslationDomainTest|CoreCatalogueCompletenessTest|EmbedFacadeGermanTest',
    I: 'CoreTranslationsTest|FrenchScreenTest|PageSourcesTest',
    D: 'BundleCatalogueTest|FormSubmitTest|PageSourceTest|DefaultPageTest',
}
M = []


def m(id, file, old, new, label, sides=(D,)):
    M.append((id, file, old, new, label, tuple(sides)))


TD = 'src/Locale/TranslationDomain.php'
TC = 'thelia-module/TheliaCMS.php'
FR = 'translations/openstudio_cms.fr_FR.php'
EN = 'translations/openstudio_cms.en_US.php'
AFR = 'thelia-module/I18n/fr_FR.php'
TAGS = 'templates/backOffice/default-twig/tags/list.html.twig'
FS = 'src/Form/Front/FormSubmission.php'
NAV = 'thelia-module/Hook/CmsSideNavHook.php'

# 1. The name of the domain of the core.
m('TD-old-name', TD, "public const string NAME = 'openstudio_cms';", "public const string NAME = 'theliacms';", 'the core writes the old domain name', (U, I, D))
# 2. The compiler pass of the Thelia adapter.
m('CP-removed', TC, ', new CoreTranslationsCompiler()];', '];', 'the translator of Thelia is not handed the catalogue of the core', (I,))
# 3. A key of the core gone from a catalogue.
m('FR-key-core', FR, "    'Add a tag' => 'Ajouter une étiquette',\n", '', 'a key of the core is missing from the French catalogue', (U, I, D))
m('EN-key-core', EN, "    'Add a tag' => 'Add a tag',\n", '', 'a key of the core is missing from the English catalogue', (U,))
m('FR-value-core', FR, "    'This is not an email address.' => 'Ceci n’est pas une adresse e-mail.',\n", "    'This is not an email address.' => 'This is not an email address.',\n", 'the French form message is left in English', (D,))
# 4. A key of the adapter gone from its catalogue.
m('AFR-key-adapter', AFR, "    'Folders' => 'Dossiers',\n", '', 'a key of the adapter is missing from its French catalogue', (I,))
# 5. A template of the core whose `|trans` goes back to the old domain (administration screen).
m('TPL-old-domain', TAGS, "{{ 'Add a tag'|trans({}, 'openstudio_cms') }}</div>", "{{ 'Add a tag'|trans({}, 'theliacms') }}</div>", 'a template of the core translates under the old domain', (I, D))
# 6. The front: the message of a closed form, written by a class of the core.
m('FS-old-domain', FS, 'return $this->translator->trans($message, $parameters, TranslationDomain::NAME, $locale);', "return $this->translator->trans($message, $parameters, 'theliacms', $locale);", 'the submission rule translates under the old domain', (D,))
# 7. A call of the adapter that goes to the wrong domain.
m('NAV-domain', NAV, "$this->trans('Folders', [], TheliaCMS::DOMAIN_NAME)", "$this->trans('Folders', [], TranslationDomain::NAME)", 'the adapter asks the core for a text of its own', (I,))
# 7b. The state of a page in the bin, said by the page source on both hosts (shared contract).
SA = 'src/Partial/Admin/SourceAnswers.php'
m('SRC-untranslated', SA, ": $this->translator->trans($message, ['%name%' => $name], TranslationDomain::NAME, $locale);", ": strtr($message, ['%name%' => $name]);", 'the page source does not translate the state of a binned page', (I, D))
m('FR-bin-core', FR, "    'In the bin: %name%' => 'À la corbeille : %name%',\n", '', 'the French state of a binned page is missing (held by the completeness test; the contract reads its expected text from the same catalogue, so an integration or demo run of it is equivalent)', (U,))
# 8. The folder of the catalogues.
m('DIR-renamed', 'translations', None, 'translations.sab', 'the folder translations/ is renamed', (U, I, D))
APPLIED = []


def path(rel):
    return os.path.join(ROOT, rel)


def restore_all(*_):
    for entry in list(APPLIED):
        if entry[0] == 'file':
            keep = entry[1] + '.keep'
            if os.path.exists(keep):
                os.replace(keep, entry[1])
        else:
            if os.path.exists(entry[2]) and not os.path.exists(entry[1]):
                os.rename(entry[2], entry[1])
        APPLIED.remove(entry)


atexit.register(restore_all)
for sig in (signal.SIGINT, signal.SIGTERM, signal.SIGHUP):
    signal.signal(sig, lambda *a: (restore_all(), sys.exit(130)))


def apply(mutation):
    _, rel, old, new, _, _ = mutation
    file = path(rel)
    if old is None:
        target = path(new)
        if not os.path.isdir(file) or os.path.exists(target):
            raise RuntimeError('%s: cannot rename %s' % (mutation[0], rel))
        APPLIED.append(('dir', file, target))
        os.rename(file, target)
        return
    text = open(file, encoding='utf-8').read()
    if text.count(old) != 1:
        raise RuntimeError('%s: old text found %d times' % (mutation[0], text.count(old)))
    keep = file + '.keep'
    if os.path.exists(keep):
        raise RuntimeError(keep + ' already exists')
    with open(keep, 'w', encoding='utf-8') as handle:
        handle.write(text)
    APPLIED.append(('file', file))
    with open(file, 'w', encoding='utf-8') as handle:
        handle.write(text.replace(old, new))


def check():
    bad = 0
    ids = [x[0] for x in M]
    dup = len(ids) - len(set(ids))
    for mutation in M:
        if mutation[2] is None:
            if not os.path.isdir(path(mutation[1])) or os.path.exists(path(mutation[3])):
                bad += 1
                print('NOT APPLYING %s: %s' % (mutation[0], mutation[1]))
            continue
        count = open(path(mutation[1]), encoding='utf-8').read().count(mutation[2])
        if count != 1:
            bad += 1
            print('NOT APPLYING %s: %d occurrences in %s' % (mutation[0], count, mutation[1]))
    keeps = [k for k in glob.glob(ROOT + '/**/*.keep', recursive=True) if '/vendor/' not in k]
    per_side = {s: sum(1 for x in M if s in x[5]) for s in (U, I, D)}
    print('mutations: %d (unit %d, int %d, demo %d), duplicate ids: %d, not applying: %d .keep left: %d' % (len(M), per_side[U], per_side[I], per_side[D], dup, bad, len(keeps)))
    return 0 if bad == 0 and not keeps and dup == 0 else 1


def sh(command, timeout=1500):
    return subprocess.run(LOCK + command, shell=True, cwd=HOST, capture_output=True, text=True, timeout=timeout)


def command(side):
    if side == U:
        return 'ddev exec ' + shlex.quote("vendor/bin/phpunit -c local/modules/TheliaCMS/phpunit.xml.dist --colors=never --filter '%s'" % FILTERS[U])
    if side == I:
        return 'ddev exec ' + shlex.quote("env -u DATABASE_NAME -u DATABASE_USER -u DATABASE_PORT -u DATABASE_PASSWORD -u DATABASE_HOST php -d post_max_size=20M vendor/bin/phpunit -c local/modules/TheliaCMS/phpunit.integration.xml.dist --colors=never --filter '%s'" % FILTERS[I])
    return "ddev exec -d /var/www/html/local/modules/TheliaCMS/demo 'DATABASE_URL=\"mysql://root:root@db:3306/cms_demo_test?serverVersion=10.11.0-MariaDB\" vendor/bin/phpunit --colors=never --filter \"%s\"'" % FILTERS[D]


def rename_cache(side):
    stamp = time.time_ns()
    if side == I:
        subprocess.run('[ -e var/cache/test ] && mv var/cache/test var/cache/test.sab8b2-%d; true' % stamp, shell=True, cwd=HOST)
    if side == D:
        # Only the live caches (`test`, `test-<variant>`): a renamed one holds a dot and is left as it is.
        sh("ddev exec 'for d in /tmp/openstudio-cms-demo/cache/test /tmp/openstudio-cms-demo/cache/test-* /tmp/openstudio-cms-demo/cache/hand-wired-test /tmp/openstudio-cms-demo/media; do case \"${d##*/}\" in *.*) continue;; esac; [ -e \"$d\" ] && mv \"$d\" \"$d.sab8b2-%d\"; done; true'" % stamp)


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
    name = os.path.join(ROOT, 'var/measure', 'sabotage-8b2-%s%s.out' % (side, '.' + tag if tag else ''))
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
        renamed = side in (I, D)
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
    parser.add_argument('--side', choices=[U, I, D])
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

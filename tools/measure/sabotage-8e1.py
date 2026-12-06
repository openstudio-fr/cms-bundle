#!/usr/bin/env python3
"""Sabotage campaign of lot 8E1 (the bin is emptied on Symfony, the edit button exists on Symfony).

Each mutation: (id, file, old text, new text, label, suites). Applied alone, the filtered suites run, the file restored (a
`.keep` copy is made first and put back in a `finally`, at exit and on a signal).

  sabotage-8e1.py --check
  sabotage-8e1.py [--only id,id] [--tag second]

Suites: `demo` (the demonstration host, its caches renamed before each run: `TrashPurgeTest`, `PurgeCommandTest`,
`EditButtonTest`, `SymfonyEditButtonLinksTest`), `integration` (the integration suite of the module on Thelia: the
maintenance of the bin, the button), `bundle` (the bundle alone: the catalogues). All run under the lock shared by the lots.
The host directory is the one three levels above this clone (override with CMS_HOST_DIR).

Mutations left out as equivalent: removing `$services->alias(EditButtonLinks::class, SymfonyEditButtonLinks::class)` from
`SymfonyServices` (the interface has one implementation under `src/Symfony/`, the loader aliases it alone), and the alias of
`TheliaCMS::configureServices()` (one implementation in the module, same reason).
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
DEMO_FILTER = 'TrashPurgeTest|PurgeCommandTest|EditButtonTest|SymfonyEditButtonLinksTest'
INTEGRATION_BIN = 'TrashMaintenanceTest|PageAddressRemovalCallersTest'
INTEGRATION_BUTTON = 'EditButtonTest|EditButtonItemTest|TheliaEditButtonLinksTest|PlacesWrittenTest'
BUNDLE_FILTER = 'CoreCatalogueCompletenessTest'
M = []


def m(id, file, old, new, label, suites):
    M.append((id, file, old, new, label, suites))


PURGER = 'src/Page/TrashPurger.php'
COMMAND = 'src/Page/PurgeTrashCommand.php'
WRITER = 'src/Front/EditButtonPlaceWriter.php'
SYMFONY_LINKS = 'src/Symfony/Front/SymfonyEditButtonLinks.php'
THELIA_LINKS = 'thelia-module/Front/TheliaEditButtonLinks.php'
EN = 'translations/openstudio_cms.en_US.php'

# The bin
m('P-purgeDue-never-deletes', PURGER,
  "$dryRun ? \\count($this->due()) : $this->purge()", "$dryRun ? \\count($this->due()) : 0",
  'the purge of the maintenance reports a deletion and makes none', ['demo', 'integration-bin'])
m('P-no-purge-call', PURGER,
  "                $this->pages->purge([$page->id]);\n", "",
  'the call to purge() is removed: the page stays', ['demo', 'integration-bin'])
m('P-dry-run-deletes', PURGER,
  "$dryRun ? \\count($this->due()) : $this->purge()", "$this->purge()",
  'the dry run of the maintenance deletes the pages', ['demo', 'integration-bin'])
m('P-command-dry-run-deletes', COMMAND,
  "if ($input->getOption('dry-run')) {", "if (false) {",
  'the dry run of the command on demand deletes the pages', ['demo'])
m('P-addresses-stay', PURGER,
  "            $this->addresses->removeOfPages(\n                array_map(static fn (StoredPage $page): int => $page->id, $pages),\n            );\n", "",
  'the addresses of the pages are not removed', ['demo', 'integration-bin'])
m('P-files-stay', PURGER,
  "$this->transactions->afterCommit(fn () => $this->documents->deleteFiles($files));", "$files = [];",
  'the files of the documents are left on the disk', ['demo'])
m('P-steps-stay', PURGER,
  "                $this->steps->removeOfContent(ContentKey::PAGE, $page->id);\n", "",
  'the steps of undo of the page are kept', ['demo'])
m('P-retention-ignored', PURGER,
  "        $cutoff = TrashRetention::cutoff($this->settings->trashRetentionDays(), $now);\n\n        if (null === $cutoff) {\n            return 0;",
  "        $cutoff = new \\DateTimeImmutable('+1 day');\n\n        if (null === $cutoff) {\n            return 0;",
  'a page binned yesterday is purged', ['demo', 'integration-bin'])
m('P-not-a-purge-of-the-maintenance', PURGER,
  "final readonly class TrashPurger implements MaintenancePurge", "final readonly class TrashPurger",
  'the purger is no longer one of the purges of the maintenance command', ['demo'])

# The button
m('E-drawn-without-update', WRITER,
  "return $this->access->isGranted(CmsResources::PAGE, AccessLevel::Update);", "return $this->access->isGranted(CmsResources::PAGE, AccessLevel::View);",
  'the button is drawn for whoever may only read the pages', ['demo', 'integration-button'])
m('E-drawn-for-everyone', WRITER,
  "return $this->access->isGranted(CmsResources::PAGE, AccessLevel::Update);", "return true;",
  'the button is drawn for a visitor', ['demo', 'integration-button'])
m('E-not-personal', WRITER,
  "        $request->attributes->set(PageCacheListener::PERSONAL_ATTRIBUTE, true);\n", "",
  'the response with the button is not marked personal', ['demo', 'integration-button'])
m('E-wrong-language', WRITER,
  "$locale = $this->languages->visitor()->locale;", "$locale = $this->languages->default()->locale;",
  'the link opens the default language, not the one served', ['demo'])
m('E-drawn-where-no-page-is-served', WRITER,
  "        if ($pageId > 0) {", "        if (true) {",
  'the button is drawn on a request that served no page (the preview)', ['demo', 'integration-button'])
m('E-symfony-link-without-edit-locale', SYMFONY_LINKS,
  "EditedLocale::PARAMETER => $locale,", "'language' => $locale,",
  'the link on Symfony does not carry edit_locale', ['demo'])
m('E-symfony-item-link', SYMFONY_LINKS,
  "        return null;", "        return '/admin/cms/catalogue/product/1/content';",
  'a Symfony host leads to the document of a catalogue item', ['demo'])
m('E-thelia-link-by-locale', THELIA_LINKS,
  "'id' => $pageId,\n            EditLanguage::PARAMETER => $this->languageId($locale),", "'id' => $pageId,\n            'edit_locale' => $locale,",
  'the link on Thelia names the language by its locale', ['integration-button'])
m('E-thelia-item-without-document', THELIA_LINKS,
  "        if (null === $item) {\n            return null;\n        }\n", "        if (null === $item) {\n            $item = [\\OpenStudio\\CmsBundle\\Catalogue\\CatalogueItemType::Product, 1];\n        }\n",
  'a page that printed no document of an item leads to the screen of one', ['integration-button'])
m('E-label-not-in-the-catalogue', EN,
  "    'Edit this page' => 'Edit this page',\n", "",
  'the text of the button is missing from the catalogue of the core', ['bundle'])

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
              'case "${d##*/}" in *.*) continue;; esac; [ -e "$d" ] && mv "$d" "$d.8e1-sab-' + stamp + '"; done; true')
    subprocess.run(LOCK + 'ddev exec ' + shlex.quote(script), shell=True, cwd=HOST, capture_output=True, text=True, timeout=300)


def command(suite):
    unset = '-u DATABASE_NAME -u DATABASE_USER -u DATABASE_PORT -u DATABASE_PASSWORD -u DATABASE_HOST'
    if suite == 'bundle':
        return 'ddev exec -d %s ' % BUNDLE_DIR + shlex.quote('vendor/bin/phpunit --colors=never --filter "%s"' % BUNDLE_FILTER)
    if suite == 'demo':
        return 'ddev exec -d %s/demo ' % BUNDLE_DIR + shlex.quote('%s vendor/bin/phpunit --colors=never --filter "%s"' % (DB, DEMO_FILTER))
    flt = INTEGRATION_BIN if suite == 'integration-bin' else INTEGRATION_BUTTON
    return 'ddev exec ' + shlex.quote('env %s php -d post_max_size=20M vendor/bin/phpunit -c packages/cms-bundle/thelia-module/phpunit.integration.xml.dist --colors=never --filter "%s"' % (unset, flt))


def sh(suite, timeout=1500):
    if suite == 'demo':
        rename_demo_caches()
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
    name = os.path.join(ROOT, 'var/measure', 'sabotage-8e1%s.out' % ('.' + args.tag if args.tag else ''))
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

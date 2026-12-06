#!/usr/bin/env python3
"""Sabotage campaign of lot 8G1 (ten simple cases of the page screens, played by both hosts).

Each mutation: (id, file, old text, new text, label, suites). Applied alone, the filtered suites run, the file restored (a
`.keep` copy is made first and put back in a `finally`, at exit and on a signal).

  sabotage-8g1.py --check
  sabotage-8g1.py [--only id,id] [--tag second]

Suites: `demo` (the demonstration host, its caches renamed before each run) and `integration` (the integration suite of the
module on Thelia), both filtered on the ten cases added to `PageScreenContract`. Both run under the lock shared by the lots.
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
CASES = ('TheTreeOpensItselfAtFortyLivePages|ASearchResultNamesThePagesItSitsUnder|TheListKeepsTheVisiblePagesOrTheHiddenOnes|'
         'TheSelectionIsOfferedOnTheFlatListOnly|ABulkTagReplacesTheOneEachPageHad|TheBulkBinCountsThePagesUnderTheSelectionOnce|'
         'TheBulkPublicationNamesWhatWillBeRefused|TheTitleBandOfAPageIsSavedAndShownAgain|AnEditorHidesThenShowsAPage|'
         'BinningAPageByTheScreenBinsEveryPageUnderIt')
M = []


def m(id, file, old, new, label, suites=('demo', 'integration')):
    M.append((id, file, old, new, label, list(suites)))


PRESENTER = 'src/Page/Admin/PageListPresenter.php'
FILTERS = 'src/Page/Admin/PageFilters.php'
LIST = 'templates/backOffice/default-twig/pages/list.html.twig'
BULK = 'src/Page/Admin/CmsPageBulkController.php'
ADMIN = 'src/Page/Admin/CmsPageAdminController.php'
WRITER = 'src/Page/Admin/CmsPageWriter.php'

# 122
m('S-limit-never-passed', PRESENTER,
  "|| $liveCount > PageFilters::OPEN_EVERYTHING_UNDER) {", "|| false) {",
  'the tree opens itself whatever the number of pages (the limit of 40 is ignored)')
m('S-always-folded', PRESENTER,
  "|| $liveCount > PageFilters::OPEN_EVERYTHING_UNDER) {", "|| true) {",
  'the tree never opens itself, even on a small site')
# 124
m('A-ancestors-not-printed', LIST,
  "{% if is_filtering and not section and row.ancestors is not empty %}", "{% if false and row.ancestors is not empty %}",
  'a result does not name the pages it sits under')
# 126
m('V-filter-ignored', FILTERS,
  "            visible: match ($visibility) {\n                self::VISIBLE_ONLY => true,\n                self::HIDDEN_ONLY => false,\n                default => null,\n            },\n",
  "            visible: null,\n",
  'the screen ignores ?visibility=')
# 133
m('B-box-on-the-tree', PRESENTER,
  "'bulk' => $filters->isFiltering() ? [", "'bulk' => true ? [",
  'the selection is offered on the tree as well')
# 136
m('G-no-tag-ignored', BULK,
  "$changed = \\count($this->writer->setTag($this->idsOf($pages), $tag?->id));",
  "$changed = null === $tag ? 0 : \\count($this->writer->setTag($this->idsOf($pages), $tag->id));",
  'set_tag=none takes no tag off')
# 137
m('C-children-counted-twice', BULK,
  "$branches = $this->writer->branchesOf($selected);", "$branches = array_merge($this->writer->branchesOf($selected), $selected);",
  'the pages selected are counted twice in the total of the bin')
# 138
m('R-refusal-not-announced', BULK,
  "$refused[] = ['title' => $titles[$page->id], 'reasons' => $this->refusals->messages($throwable) ?? throw $throwable];",
  "$ready[] = ['title' => $titles[$page->id], 'warnings' => []];",
  'the confirmation lists a page without content among those that will go online')
m('R-reason-not-reported', BULK,
  "'%reasons%' => implode(' ', $this->refusals->messages($throwable) ?? throw $throwable),", "'%reasons%' => '',",
  'the report of the publication does not give the reason of the refusal')
# 155
m('T-title-band-not-read', ADMIN,
  "titleBand: 0 === (int) ($data['titleBand'] ?? 1) ? 0 : 1,", "titleBand: 1,",
  'the choice of the band is not read from the form')
m('T-title-band-not-stored', WRITER,
  "null === $form ? $stored->titleBand : $form->titleBand,", "$stored->titleBand,",
  'the choice of the band is not stored')
# 176
m('L-visibility-post-without-effect', ADMIN,
  "            $this->writer->toggleVisibility($page->id);\n        } catch (ModelPageSettingException) {",
  "            $page->id;\n        } catch (ModelPageSettingException) {",
  'the POST of /visibility changes nothing')
# 196
m('D-bin-takes-no-child', WRITER,
  "            $ids = $this->branchIdsOf($pageId);\n            $this->pages->moveToBin(", "            $ids = [$pageId];\n            $this->pages->moveToBin(",
  'the bin takes the page and none of the pages under it')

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
              'case "${d##*/}" in *.*) continue;; esac; [ -e "$d" ] && mv "$d" "$d.8g1-sab-' + stamp + '"; done; true')
    subprocess.run(LOCK + 'ddev exec ' + shlex.quote(script), shell=True, cwd=HOST, capture_output=True, text=True, timeout=300)


def command(suite):
    unset = '-u DATABASE_NAME -u DATABASE_USER -u DATABASE_PORT -u DATABASE_PASSWORD -u DATABASE_HOST'
    if suite == 'demo':
        return 'ddev exec -d %s/demo ' % BUNDLE_DIR + shlex.quote('%s vendor/bin/phpunit --colors=never --filter "%s"' % (DB, CASES))
    return 'ddev exec ' + shlex.quote('env %s php -d post_max_size=20M vendor/bin/phpunit -c packages/cms-bundle/thelia-module/phpunit.integration.xml.dist --colors=never --filter "%s"' % (unset, CASES))


def rename_host_twig_cache():
    """The Twig cache of the host test kernel does not see a template changed under it: set it aside (renamed, never deleted)."""
    twig = os.path.join(HOST, 'var/cache/test/twig')
    if os.path.isdir(twig):
        os.rename(twig, twig + '.8g1-sab-' + str(int(time.time() * 1000)))


def sh(suite, timeout=1500):
    if suite == 'demo':
        rename_demo_caches()
    else:
        rename_host_twig_cache()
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
    name = os.path.join(ROOT, 'var/measure', 'sabotage-8g1%s.out' % ('.' + args.tag if args.tag else ''))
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

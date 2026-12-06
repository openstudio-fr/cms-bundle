#!/usr/bin/env python3
"""Sabotage campaign of lot 8G2 (the list of pages and the bin, medium cases played by both hosts).

Each mutation: (id, file, old text, new text, label, suites). Applied alone, the filtered suites run, the file restored (a
`.keep` copy is made first and put back in a `finally`, at exit and on a signal).

  sabotage-8g2.py --check
  sabotage-8g2.py [--only id,id] [--tag second]

Suites: `demo` (the demonstration host, its caches renamed before each run) and `integration` (the integration suite of the
module on Thelia), both filtered on the nine cases added to `PageScreenContract`. Both run under the lock shared by the lots.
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
CASES = ('TheListKeepsThePagesOfATagAndOfAType|ThePagesWithoutATagHaveTheirChip|ThePeriodAndTheAuthorsAreOfferedAndNamedInChips|'
         'TheHeadersSortAndReverseAndTheChipGivesTheTreeBack|TheRowActionsKeepTheSortAndComeBackToIt|TheBulkBinTakesTheRightToDeletePages|'
         'WhatShowsOnTheSiteTakesTheRightToPublish|EachRowOfTheBinShowsTheTitle|APageCannotComeBackUnderAParentThatIsStillInTheBin')
M = []


def m(id, file, old, new, label, suites=('demo', 'integration')):
    M.append((id, file, old, new, label, list(suites)))


PRESENTER = 'src/Page/Admin/PageListPresenter.php'
FILTER_BAR = 'src/Page/Admin/PageFilterPresenter.php'
FILTERS = 'src/Page/Admin/PageFilters.php'
SQL = 'src/Page/Storage/PageListSql.php'
SORT = 'src/Page/Admin/PageSort.php'
ACTION = 'src/Page/Admin/PageBulkAction.php'
REPOSITORY = 'src/Page/Admin/CmsPageAdminRepository.php'
WRITER = 'src/Page/Admin/CmsPageWriter.php'
TRASH = 'templates/backOffice/default-twig/pages/trash.html.twig'

# 128 : type and tag
m('TT-type-ignored', FILTERS,
  "type: self::readType(trim((string) $query->get(self::TYPE, ''))),", "type: null,",
  'the screen ignores ?type=')
m('TT-type-not-in-sql', SQL,
  "$where[] = self::PAGE.'.`page_type` = ?';", "$where[] = '? IS NOT NULL';",
  'the query keeps the pages of every type')
m('TT-untagged-not-in-sql', SQL,
  "$where[] = self::PAGE.'.`tag_id` IS NULL';", "$where[] = '1 = 1';",
  '?tag=none keeps the tagged pages too')
m('TT-no-tag-chip-unnamed', FILTER_BAR,
  "? $this->translate('Without a tag')", "? ''",
  'the chip of the pages without a tag has no words')
m('TT-row-delete-drops-filters', PRESENTER,
  "'delete_url' => $this->route('admin.cms.pages.delete', $id, $locale, $filters),", "'delete_url' => $this->route('admin.cms.pages.delete', $id, $locale),",
  'the button of the bin on a row forgets the tag, the type and the sort')
# 129, 130 : period and authors
m('PA-period-ignored', FILTERS,
  "            date: $date,\n            from: $from,\n            to: $to,\n", "            date: null,\n            from: null,\n            to: null,\n",
  'the screen ignores the period')
m('PA-last-day-dropped', SQL,
  "$bindings[] = $criteria->to->modify('+1 day')->format('Y-m-d 00:00:00');", "$bindings[] = $criteria->to->format('Y-m-d 00:00:00');",
  'the last day of the period is not kept whole')
m('PA-first-day-dropped', SQL,
  "$where[] = '('.$criteria->date->sql().') >= ?';", "$where[] = '('.$criteria->date->sql().') > ?';",
  'the first day of the period is not kept')
m('PA-author-ignored', SQL,
  "$where[] = self::PAGE.'.`updated_by` = '.$criteria->author;", "$where[] = '1 = 1';",
  'the author filter keeps everyone')
m('PA-deleted-account-unnamed', FILTER_BAR,
  "return $name ?? $this->translate('Deleted account #%id%', ['%id%' => (string) $id]);", "return $name ?? '';",
  'an account deleted since is not named by its number')
# 131 : sort
m('S-direction-ignored', FILTERS,
  "            descending: match (trim((string) $query->get(self::DIRECTION, ''))) {\n                self::ASCENDING => false,\n                self::DESCENDING => true,\n                default => null,\n            },\n",
  "            descending: null,\n",
  '?dir= is ignored: no sort is ever reversed')
m('S-click-does-not-reverse', FILTERS,
  "descending: $sort === $this->sort ? !$this->isDescending() : $sort->startsDescending(),", "descending: $sort === $this->sort ? $this->isDescending() : $sort->startsDescending(),",
  'the header of the sorted column does not reverse the order')
m('S-date-starts-oldest-first', SORT,
  "return self::Title !== $this;", "return false;",
  'a date sort starts from the oldest')
m('S-row-visibility-drops-state', PRESENTER,
  "'visibility_url' => $this->route('admin.cms.pages.visibility', $id, $locale, $filters),", "'visibility_url' => $this->route('admin.cms.pages.visibility', $id, $locale),",
  'the button to hide a row forgets the sort, so the answer does not come back to the sorted list')
m('S-settings-link-no-return', PRESENTER,
  "'edit_url' => $this->route('admin.cms.pages.edit', $id, $locale, extra: $returnQuery),\n                // The content editor", "'edit_url' => $this->route('admin.cms.pages.edit', $id, $locale),\n                // The content editor",
  'the link to the settings of a row does not lead back to the sorted list')
# 140 : rights of the bulk gestures
m('R-bin-without-delete-right', ACTION,
  "return self::Trash === $this ? AccessLevel::Delete : AccessLevel::Update;", "return AccessLevel::Update;",
  'the bin in bulk asks for the right to change, not the right to delete')
m('R-publication-on-the-pages-right', ACTION,
  "self::Show, self::Hide, self::Publish, self::Unpublish => CmsResources::PAGE_PUBLISH,\n            self::Tag, self::Trash => CmsResources::PAGE,",
  "self::Show, self::Hide, self::Publish, self::Unpublish, self::Tag, self::Trash => CmsResources::PAGE,",
  'what shows on the site is checked on the right to change the pages')
# 197 : the bin
m('X-days-left-from-30', REPOSITORY,
  "TrashRetention::daysLeft($listed->page->deletedAt, $retentionDays),", "TrashRetention::daysLeft($listed->page->deletedAt, 30),",
  'the time left is counted from a retention of 30 days, not the setting')
m('X-always-restorable', REPOSITORY,
  "'restorable' => !isset($binned[$listed->page->parent]),", "'restorable' => true,",
  'a page whose parent is in the bin is offered a button to come back')
m('X-day-without-hour', TRASH,
  "page.deletedAt|date('d/m/Y H:i')", "page.deletedAt|date('d/m/Y')",
  'the day of the deletion is shown without its time')
m('X-week-not-warned', TRASH,
  "row.days_left <= 7 ?", "row.days_left <= 0 ?",
  'the last week is not shown as a warning')
# 198 : restoring under a parent in the bin
m('X-restore-under-binned-parent', WRITER,
  "        if (!$this->isRestorable($pageId)) {\n            throw new \\DomainException('Restore the parent page first", "        if (false) {\n            throw new \\DomainException('Restore the parent page first",
  'a page comes back under a parent that is still in the bin')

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
              'case "${d##*/}" in *.*) continue;; esac; [ -e "$d" ] && mv "$d" "$d.8g2-sab-' + stamp + '"; done; true')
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
        os.rename(twig, twig + '.8g2-sab-' + str(int(time.time() * 1000)))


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
    name = os.path.join(ROOT, 'var/measure', 'sabotage-8g2%s.out' % ('.' + args.tag if args.tag else ''))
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

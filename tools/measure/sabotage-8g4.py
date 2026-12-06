#!/usr/bin/env python3
"""Sabotage campaign of lot 8G4 (the documents of a page and the pages linked to an image, played by both hosts).

Each mutation: (id, file, old text, new text, label, suites). Applied alone, the filtered suites run, the file restored (a
`.keep` copy is made first and put back in a `finally`, at exit and on a signal).

  sabotage-8g4.py --check
  sabotage-8g4.py [--only id,id] [--tag second]

Suites: `demo` (the demonstration host, its caches renamed before each run) and `integration` (the integration suite of the
module on Thelia), both filtered on the four cases added by 8G4. Both run under the lock shared by the lots.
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
CASES = ('PageScreenTest::test(?:TheRightsOfThePageGovernTheTab|AFileThePhpLimitCutIsRefusedAsTooLarge|'
         'ARowWhoseFileIsGoneAnswersNotFoundWhenItIsDownloaded|AnImageListsThePagesThatUseItFromTheMediaScreen)')
M = []


def m(id, file, old, new, label, suites=('demo', 'integration')):
    M.append((id, file, old, new, label, list(suites)))


DOC_CONTROLLER = 'src/Page/Admin/CmsPageDocumentController.php'
PAGE_CONTROLLER = 'src/Page/Admin/CmsPageAdminController.php'
DOC_WRITER = 'src/Page/Document/PageDocumentWriter.php'
DOWNLOAD = 'src/Front/PageDocumentController.php'
FINDER = 'src/Page/Admin/LinkedPagesFinder.php'
USAGE = 'src/Media/Admin/MediaUsageFinder.php'

# 266 : the rights of the page govern the tab
m('R-delete-offered-without-delete', PAGE_CONTROLLER,
  "'may_delete_documents' => $this->support->isGranted(CmsResources::PAGE, AccessLevel::Delete),",
  "'may_delete_documents' => $this->support->isGranted(CmsResources::PAGE, AccessLevel::Update),",
  'the delete buttons are offered to who may update without deleting')
m('R-delete-post-without-delete', DOC_CONTROLLER,
  "        $this->denyUnless(AccessLevel::Delete);", "        $this->denyUnless(AccessLevel::Update);",
  'the deletion is accepted from who may update without deleting')
m('R-forms-offered-to-a-reader', PAGE_CONTROLLER,
  "'may_change_documents' => $this->support->isGranted(CmsResources::PAGE, AccessLevel::Update),",
  "'may_change_documents' => $this->support->isGranted(CmsResources::PAGE, AccessLevel::View),",
  'the add and order forms are offered to a reader')
m('R-add-post-from-a-reader', DOC_CONTROLLER,
  "        $this->denyUnless(AccessLevel::Update);\n        $lang = $this->languages->edited($request);\n        $page = $this->livePageOrFail($id);\n\n        /** @var list<UploadedFile> $files */",
  "        $this->denyUnless(AccessLevel::View);\n        $lang = $this->languages->edited($request);\n        $page = $this->livePageOrFail($id);\n\n        /** @var list<UploadedFile> $files */",
  'files are accepted from a reader')
m('R-add-needs-delete', DOC_CONTROLLER,
  "        $this->denyUnless(AccessLevel::Update);\n        $lang = $this->languages->edited($request);\n        $page = $this->livePageOrFail($id);\n\n        /** @var list<UploadedFile> $files */",
  "        $this->denyUnless(AccessLevel::Delete);\n        $lang = $this->languages->edited($request);\n        $page = $this->livePageOrFail($id);\n\n        /** @var list<UploadedFile> $files */",
  'adding a file asks the right to delete')
m('R-order-post-from-a-reader', DOC_CONTROLLER,
  "        $this->denyUnless(AccessLevel::Update);\n        $lang = $this->languages->edited($request);\n        $page = $this->livePageOrFail($id);\n\n        try {",
  "        $this->denyUnless(AccessLevel::View);\n        $lang = $this->languages->edited($request);\n        $page = $this->livePageOrFail($id);\n\n        try {",
  'the order is accepted from a reader')
# 269 : a file PHP cut
m('T-cut-file-accepted', DOC_WRITER, "        if (!$file->isValid()) {", "        if (false) {", 'a file PHP cut is not looked at')
m('T-cut-file-said-failed', DOC_WRITER,
  "                ? PageDocumentRefusal::TooLarge\n                : PageDocumentRefusal::Failed;",
  "                ? PageDocumentRefusal::Failed\n                : PageDocumentRefusal::Failed;",
  'a file PHP cut is refused as not arrived whole')
m('T-refusal-not-told', DOC_WRITER,
  "            $refused[] = ['name' => $file->getClientOriginalName(), 'reason' => $refusal];", "            // refusal not told",
  'a refused file is not told to the editor')
# 271 : a row whose file is gone
m('G-gone-file-served', DOWNLOAD, "if (null === $document || !$this->storage->exists($file)) {", "if (null === $document) {",
  'a row whose file is gone is served')
m('G-gone-file-is-an-error', DOWNLOAD, "            throw new NotFoundHttpException('No such page document.');", "            throw new \\RuntimeException('No such page document.');",
  'a row whose file is gone is an error 500 (the first try, a throw placed after the guard, was dead code and stayed green)')
# 143 : the drawer of an image
m('L-drawer-without-the-pages', FINDER, "foreach ($this->media->pagesUsing($imageId) as $usage) {", "foreach ([] as $usage) {",
  'the drawer of an image lists no page')
m('L-drawer-on-another-image', FINDER, "$imageId = ctype_digit($key) ? (int) $key : 0;", "$imageId = ctype_digit($key) ? (int) $key + 1 : 0;",
  'the drawer opens on the next image')
m('L-finder-blind-to-the-content', USAGE,
  "            if (!$this->references($content['html'], $imageId, $iconNames)) {\n                continue;\n            }\n\n            $localesByPage",
  "            if (true) {\n                continue;\n            }\n\n            $localesByPage",
  'the pages that show the image in their content are not found')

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
              'case "${d##*/}" in *.*) continue;; esac; [ -e "$d" ] && mv "$d" "$d.8g4-sab-' + stamp + '"; done; true')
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
        os.rename(twig, twig + '.8g4-sab-' + str(int(time.time() * 1000)))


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
    name = os.path.join(ROOT, 'var/measure', 'sabotage-8g4%s.out' % ('.' + args.tag if args.tag else ''))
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

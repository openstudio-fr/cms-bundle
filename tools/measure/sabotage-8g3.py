#!/usr/bin/env python3
"""Sabotage campaign of lot 8G3 (the settings of a page and its gestures, medium cases played by both hosts).

Each mutation: (id, file, old text, new text, label, suites). Applied alone, the filtered suites run, the file restored (a
`.keep` copy is made first and put back in a `finally`, at exit and on a signal).

  sabotage-8g3.py --check
  sabotage-8g3.py [--only id,id] [--tag second]

Suites: `demo` (the demonstration host, its caches renamed before each run) and `integration` (the integration suite of the
module on Thelia), both filtered on the eight cases added to `PageScreenContract`. Both run under the lock shared by the lots.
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
CASES = ('PageScreenTest::test(?:TheScreenOfANewPageStartsFrom|EveryValueOfTheFormIsSavedOnAnExistingPageAndShownAgain|'
         'AnImageOfTheLibraryChosenInTheFormIsKept|WithoutTheRightToAddMediaTheFormSendsNoFile|AnImageSentWithThePageFormBecomes|'
         'SavingAndPublishingAModelSavesItAndPublishesNothing|ADuplicateKeepsTheContentOfEachLanguage|AnEditorTakesTheMarkOffAReviewedPage)')
M = []


def m(id, file, old, new, label, suites=('demo', 'integration')):
    M.append((id, file, old, new, label, list(suites)))


CONTROLLER = 'src/Page/Admin/CmsPageAdminController.php'
WRITER = 'src/Page/Admin/CmsPageWriter.php'
DOCUMENTS = 'src/Page/Document/PageDocumentWriter.php'

# 123, 149 : the screen of a new page
m('N-type-ignored', CONTROLLER,
  "$this->pageTypes->exists($type) ? $type : PageTypeCode::DEFAULT,", "PageTypeCode::DEFAULT,",
  'the type asked (?page_type=) is ignored')
m('N-parent-ignored', CONTROLLER,
  "null !== $parent && 0 === $parent->model ? $parent->id : 0,", "0,",
  'the parent asked (?parent=) is ignored')
m('N-model-offered-as-parent', CONTROLLER,
  "null !== $parent && 0 === $parent->model ? $parent->id : 0,", "null !== $parent ? $parent->id : 0,",
  'the model of a type is taken as a parent')
m('N-unknown-parent-kept', CONTROLLER,
  "$parent = $this->pages->findLive($request->query->getInt('parent'));", "$parent = (object) ['id' => $request->query->getInt('parent'), 'model' => 0];",
  'a parent that is not there is taken all the same')
# 150, 151, 154 : every value of the form is saved
m('F-chapo', CONTROLLER, "chapo: $data['chapo'],", "chapo: null,", 'the chapo is not saved')
m('F-description', CONTROLLER, "description: $data['description'],", "description: null,", 'the description is not saved')
m('F-parent', CONTROLLER, "parent: (int) $data['parent'],", "parent: 0,", 'the parent is not saved')
m('F-visible', CONTROLLER, "visible: 0 !== $page->model ? 0 : (int) $data['visible'],", "visible: 0 !== $page->model ? 0 : 1,", 'the visible box is not saved')
m('F-title-band', CONTROLLER, "titleBand: 0 === (int) ($data['titleBand'] ?? 1) ? 0 : 1,", "titleBand: 1,", 'the title band choice is not saved')
m('F-tag', CONTROLLER, "tagId: null === $data['tag'] ? null : (int) $data['tag'],", "tagId: null,", 'the tag is not saved')
m('F-publish-at', CONTROLLER, "publishAt: $data['publishAt'],", "publishAt: null,", 'the publication date is not saved')
m('F-unpublish-at', CONTROLLER, "unpublishAt: $data['unpublishAt'],", "unpublishAt: null,", 'the removal date is not saved')
m('F-fixed-url', CONTROLLER, "fixedUrl: $this->addresses->normalizeFixedAddress($data['fixedUrl'] ?? null),", "fixedUrl: null,", 'the fixed address is not saved')
m('F-meta-title', CONTROLLER, "metaTitle: $data['metaTitle'],", "metaTitle: null,", 'the meta title is not saved')
m('F-meta-description', CONTROLLER, "metaDescription: $data['metaDescription'],", "metaDescription: null,", 'the meta description is not saved')
m('F-og-title', CONTROLLER, "ogTitle: $data['ogTitle'],", "ogTitle: null,", 'the sharing title is not saved')
m('F-og-description', CONTROLLER, "ogDescription: $data['ogDescription'],", "ogDescription: null,", 'the sharing description is not saved')
m('F-og-image', CONTROLLER, "ogImageId: $this->ownedImage($data['ogImage'] ?? null),", "ogImageId: null,", 'the sharing image is not saved')
m('F-twitter-card', CONTROLLER, "twitterCard: $data['twitterCard'],", "twitterCard: null,", 'the card type is not saved')
m('F-canonical', CONTROLLER, "canonical: $data['canonical'],", "canonical: null,", 'the canonical address is not saved')
m('F-noindex', CONTROLLER, "noindex: (int) $data['noindex'],", "noindex: 0,", 'noindex is not saved')
m('F-nofollow', CONTROLLER, "nofollow: (int) $data['nofollow'],", "nofollow: 0,", 'nofollow is not saved')
m('F-fields-of-the-type', CONTROLLER, "fields: \\is_array($data['fields'] ?? null) ? $data['fields'] : [],", "fields: [],", 'the fields of the type are not saved')
m('F-page-type', CONTROLLER, "pageType: $data['pageType'] ?? $page->pageType,", "pageType: $page->pageType,", 'the type chosen is not saved')
# ... and shown again
m('D-parent-not-shown', CONTROLLER, "'parent' => $page->parent,", "'parent' => 0,", 'the form opens without the parent stored')
m('D-chapo-not-shown', CONTROLLER, "'chapo' => $texts->chapo,", "'chapo' => null,", 'the form opens without the chapo stored')
m('D-visible-not-shown', CONTROLLER, "'visible' => 0 !== $page->model ? 0 : $page->visible,", "'visible' => 1,", 'the form opens with the box ticked whatever is stored')
m('D-image-not-shown', CONTROLLER, "'image' => $page->imageId,", "'image' => null,", 'the form opens without the image stored')
m('D-og-image-not-shown', CONTROLLER, "'ogImage' => $texts->ogImageId,", "'ogImage' => null,", 'the form opens without the sharing image stored')
m('D-description-not-shown', CONTROLLER, "'description' => $texts->description,", "'description' => null,", 'the form opens without the description stored')
m('D-publish-at-not-shown', CONTROLLER, "'publishAt' => $page->publishAt,", "'publishAt' => null,", 'the form opens without the publication date stored')
# 163 : the image chosen
m('I-chosen-not-kept', CONTROLLER, "return $this->ownedImage($data['image'] ?? null);", "return null;", 'the image chosen in the library is not kept')
m('I-any-id-kept', CONTROLLER,
  "return $id > 0 && null !== $this->library->ownedImage($id, MediaKind::Image) ? $id : null;", "return $id > 0 ? $id : null;",
  'an id the library does not hold is kept as the image')
# 164 : the upload
m('U-upload-offered-without-right', CONTROLLER,
  "'allow_image_upload' => null !== $uploadUrl && $this->support->isGranted(CmsResources::MEDIA, AccessLevel::Create),", "'allow_image_upload' => null !== $uploadUrl,",
  'the form offers the upload to who may not add media')
m('U-upload-sent-not-kept', CONTROLLER,
  "if (($data['imageUpload'] ?? null) instanceof UploadedFile) {", "if (false) {",
  'the image sent with the form is not the image of the page')
# 173 : a model is never published
m('M-model-published', CONTROLLER,
  "$request->request->has('save_and_publish') && 1 !== $page->model && $this->mayPublish();", "$request->request->has('save_and_publish') && $this->mayPublish();",
  'save and publish tries to publish a model')
# 181 : the copy
m('C-copy-without-tag', WRITER, "tagId: $source->tagId,", "tagId: null,", 'the copy loses the tag')
m('C-copy-without-a-language', WRITER,
  "foreach ($this->contents->locales($pageId) as $contentLocale) {", "foreach (\\array_slice($this->contents->locales($pageId), 0, 1) as $contentLocale) {",
  'the copy keeps the content of the first language only')
m('C-copy-without-documents', WRITER, "$this->documents->copyAll($pageId, $copyId);", "// no documents", 'the copy has no document')
m('C-copy-same-file', DOCUMENTS, "$file = $this->storage->copy($document->file);", "$file = $document->file;", 'the copy of a document is the same file')
m('C-copy-without-text-of-a-language', WRITER,
  "                if ('' === $title && !isset($titles[$language->locale])) {\n                    continue;\n                }\n",
  "                if ('' === $title && !isset($titles[$language->locale]) || isset($texted)) {\n                    continue;\n                }\n\n                $texted = true;\n",
  'the copy has the texts of the first language only')
# 182, 489 : the mark of the generator
m('A-mark-not-removed', WRITER, "            $this->contents->removeProvenance($pageId, $locale);\n", "            // mark kept\n",
  'the mark is still there after the removal')
m('A-removal-not-signed', WRITER,
  "        });\n        $this->authorship->sign([$pageId]);\n\n        if ($wasOnline) {", "        });\n\n        if ($wasOnline) {",
  'the page is not signed by who took the mark off')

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
              'case "${d##*/}" in *.*) continue;; esac; [ -e "$d" ] && mv "$d" "$d.8g3-sab-' + stamp + '"; done; true')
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
        os.rename(twig, twig + '.8g3-sab-' + str(int(time.time() * 1000)))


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
    name = os.path.join(ROOT, 'var/measure', 'sabotage-8g3%s.out' % ('.' + args.tag if args.tag else ''))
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

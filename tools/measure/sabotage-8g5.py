#!/usr/bin/env python3
"""Sabotage campaign of lot 8G5 (the generation of a typed page and the published pages the theme reads, two new contracts).

Each mutation: (id, file, old text, new text, label, suites). Applied alone, the filtered suites run, the file restored (a
`.keep` copy is made first and put back in a `finally`, at exit and on a signal).

  sabotage-8g5.py --check
  sabotage-8g5.py [--only id,id] [--tag second]

Suites: `demo` (the demonstration host, its caches renamed before each run) and `integration` (the integration suite of the
module on Thelia), each filtered on the two players of the new contracts. Both run under the lock shared by the lots.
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
    'demo': '(PublishedPagesTest|TypedPageGenerationTest)',
    'integration': '(PublishedPagesContractTest|PageGenerationContractTest)',
}
M = []


def m(id, file, old, new, label, suites=('demo', 'integration')):
    M.append((id, file, old, new, label, list(suites)))


PROMPT = 'src/Generation/PromptBuilder.php'
GENERATOR = 'src/Generation/PageGenerator.php'
TARGETS = 'src/Generation/GenerationTargets.php'
PUBLISHED = 'src/Page/PublishedPageRepository.php'
PUBLISHED_PAGE = 'src/Page/PublishedPage.php'
LIST_QUERY = 'src/Page/PageListQuery.php'
DBAL_ROWS = 'src/Symfony/Page/DbalPageRows.php'
PROPEL_ROWS = 'thelia-module/Page/PropelPageRows.php'

# 236, 241 : a brief follows the model of the type and writes its fields
m('G-type-title-absent', PROMPT, "$lines = [\\sprintf('# The type of the page: %s', $target->typeTitle()), ''];", "$lines = [\\sprintf('# The type of the page: %s', ''), ''];",
  'the prompt does not name the type of the page')
m('G-type-brief-not-read', PROMPT, "$brief = $target->typeBrief();\n        $instructions", "$brief = null;\n        $instructions",
  'the brief of the type is not read (the rules and the model still are)')
m('G-type-brief-text-absent', PROMPT, "            $lines[] = $brief->text;", "            $lines[] = '';", 'the brief of the type is announced, its text left out')
m('G-audience-of-type-ignored', PROMPT, "$audience = $request->brief->audience ?? $typeBrief?->audience;", "$audience = $request->brief->audience;",
  'the audience of the type does not stand when the page names none')
m('G-model-not-followed', PROMPT, "$model = GenerationRequest::KIND_BRIEF === $request->kind ? $target->modelDocument : null;", "$model = null;",
  'the prompt does not carry the model of the type')
m('G-model-not-found', TARGETS, "$modelId = $this->types->modelIds()[$page->pageType] ?? null;", "$modelId = null;",
  'the target of a page knows no model for its type')
m('G-field-lines-absent', PROMPT, "$lines[] = $this->fieldLine($field, $target->fieldValues[$field->code] ?? null, $request->locale);", "$lines[] = '';",
  'the fields of the type are announced, none described')
m('G-fields-not-written', GENERATOR, "$fields = $fieldsAsked->isEmpty() ? null : self::fieldsFrom($writtenFields, $fieldsAsked, $request->locale, $request->target->fieldValues);", "$fields = null;",
  'the fields the model wrote are dropped from the result')
m('G-type-of-the-target-lost', TARGETS, "$details = $this->types->details($page->pageType);", "$details = $this->types->details('default');",
  'the target reads the type of the code `default`, not the one of the page')
# 237 : the instructions of the type are rules, read after its brief
m('G-rules-absent', PROMPT, "        if (null !== $instructions) {\n            $lines[] = 'Rules for every page", "        if (false) {\n            $lines[] = 'Rules for every page",
  'the instructions of the type are not given as rules')
m('G-rules-text-absent', PROMPT, "            $lines[] = $instructions;", "            $lines[] = '';", 'the rules are announced, their text left out')
m('G-rules-before-the-brief', PROMPT,
  "        if (null !== $brief) {\n            $lines[] = 'Every page of this type is written from this brief, before the brief of the page itself:';\n"
  "            $lines[] = '';\n            $lines[] = $brief->text;\n            $lines[] = '';\n        }\n\n"
  "        // How the pages are written, after what they are about: rules the\n"
  "        // editor set once for the whole series, read like a skill that only\n"
  "        // this type loads, and kept over the brief when the two disagree.\n"
  "        if (null !== $instructions) {\n"
  "            $lines[] = 'Rules for every page of this type, read as a skill: follow them in everything you write for this page, and where a brief says otherwise, these rules win.';\n"
  "            $lines[] = '';\n            $lines[] = $instructions;\n            $lines[] = '';\n        }\n",
  "        if (null !== $instructions) {\n"
  "            $lines[] = 'Rules for every page of this type, read as a skill: follow them in everything you write for this page, and where a brief says otherwise, these rules win.';\n"
  "            $lines[] = '';\n            $lines[] = $instructions;\n            $lines[] = '';\n        }\n\n"
  "        if (null !== $brief) {\n            $lines[] = 'Every page of this type is written from this brief, before the brief of the page itself:';\n"
  "            $lines[] = '';\n            $lines[] = $brief->text;\n            $lines[] = '';\n        }\n",
  'the rules of the type come before its brief')
# 244 : a published page carries its fields
m('P-page-without-fields', PUBLISHED,
  "            tagTextColor: $tagColor?->textColor(),\n            fields: $this->fields->valuesFrom($page, $texts),\n            provenance: $content->publishedProvenance,",
  "            tagTextColor: $tagColor?->textColor(),\n            fields: [],\n            provenance: $content->publishedProvenance,",
  'the published page carries no field')
m('P-resolved-page-drops-fields', PUBLISHED_PAGE,
  "            fields: $this->fields,\n            provenance: $this->provenance,\n            tagTextColor: $this->tagTextColor,",
  "            fields: [],\n            provenance: $this->provenance,\n            tagTextColor: $this->tagTextColor,",
  'the fields do not survive the dynamic blocks being resolved')
# 246 : a list of the type sorts, filters and limits on the fields, the model left out
m('S-sort-ignored', PUBLISHED, "        usort($rows, static fn (array $a, array $b): int => $query->compare($a, $b, $sortedBy));", "        // not sorted",
  'the list is not sorted')
m('S-filter-ignored', PUBLISHED, "            if (!$query->matches($values, $definitions)) {\n                continue;\n            }", "            if (false) {\n                continue;\n            }",
  'the list is not filtered')
m('S-limit-ignored', PUBLISHED, "$rows = \\array_slice($rows, $query->offset, $query->limit);", "$rows = \\array_slice($rows, $query->offset);",
  'the list is not limited')
m('S-direction-ignored', LIST_QUERY, "        $result = $this->descending ? -$result : $result;\n\n        return 0 !== $result ? $result : self::text($a['title'], $b['title']);\n    }",
  "\n        return 0 !== $result ? $result : self::text($a['title'], $b['title']);\n    }",
  'the direction of a sort on a field is ignored')
m('S-other-types-listed', PUBLISHED, "new PageListingFilter(pageType: $pageType, ids: $ids)", "new PageListingFilter(ids: $ids)",
  'the list takes the pages of every type')
m('S-card-without-fields', PUBLISHED, "                publishedAt: $row['published_at'],\n                fields: $row['values'],", "                publishedAt: $row['published_at'],\n                fields: [],",
  'the cards of a list carry no field')
m('S-draft-listed-dbal', DBAL_ROWS, "'c.published_at IS NOT NULL', 'c.published_html IS NOT NULL'];\n        $parameters = [$locale, $locale];",
  "];\n        $parameters = [$locale, $locale];", 'the list takes the pages that are not published (both predicates removed)', ('demo',))
m('S-draft-listed-propel', PROPEL_ROWS, "'c.published_at IS NOT NULL', 'c.published_html IS NOT NULL'];\n        $bindings = ['locale' => $locale, 'content_locale' => $locale];",
  "];\n        $bindings = ['locale' => $locale, 'content_locale' => $locale];", 'the list takes the pages that are not published (both predicates removed)', ('integration',))
# Equivalent by construction: a model is never published (ModelPagePublicationException), so `p.model = 0` is a second guard.
m('E-model-listed-dbal', DBAL_ROWS, "'p.visible = 1', 'p.model = 0', 'c.published_at IS NOT NULL', 'c.published_html IS NOT NULL'];\n        $parameters = [$locale, $locale];",
  "'p.visible = 1', 'c.published_at IS NOT NULL', 'c.published_html IS NOT NULL'];\n        $parameters = [$locale, $locale];", 'EQUIVALENT: the model guard of the list removed (a model has no published content)', ('demo',))
m('E-model-listed-propel', PROPEL_ROWS, "'p.visible = 1', 'p.model = 0', 'c.published_at IS NOT NULL', 'c.published_html IS NOT NULL'];\n        $bindings = ['locale' => $locale, 'content_locale' => $locale];",
  "'p.visible = 1', 'c.published_at IS NOT NULL', 'c.published_html IS NOT NULL'];\n        $bindings = ['locale' => $locale, 'content_locale' => $locale];", 'EQUIVALENT: the model guard of the list removed (a model has no published content)', ('integration',))
# 255 : the pages of a tag, most recently published first
m('T-order-inverted', PUBLISHED, "($b->publishedAt <=> $a->publishedAt) ?: $a->page->id <=> $b->page->id", "($a->publishedAt <=> $b->publishedAt) ?: $a->page->id <=> $b->page->id",
  'the pages of a tag come oldest first')
m('T-order-left-to-storage', PUBLISHED, "        usort($live, static fn (ListedPage $a, ListedPage $b): int => ($b->publishedAt <=> $a->publishedAt) ?: $a->page->id <=> $b->page->id);", "        // not sorted",
  'the pages of a tag come as the storage gives them')
m('T-order-by-id', PUBLISHED, "($b->publishedAt <=> $a->publishedAt) ?: $a->page->id <=> $b->page->id", "$b->page->id <=> $a->page->id",
  'the pages of a tag come by page id, newest id first')
# 256 : the page served carries the name of its tag
m('N-tag-name-absent', PUBLISHED, "            publishedAt: $content->publishedAt,\n            tag: $tag?->name,", "            publishedAt: $content->publishedAt,\n            tag: null,",
  'the published page carries no tag')
m('N-tag-never-read', PUBLISHED, "        return null === $page->tagId ? null : $this->tagRows->find($page->tagId);", "        return null;",
  'a page is never read with its tag')
m('N-tag-on-every-page', PUBLISHED, "            publishedAt: $content->publishedAt,\n            tag: $tag?->name,", "            publishedAt: $content->publishedAt,\n            tag: $tag?->name ?? 'Recette',",
  'a page without a tag carries one')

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
              'case "${d##*/}" in *.*) continue;; esac; [ -e "$d" ] && mv "$d" "$d.8g5-sab-' + stamp + '"; done; true')
    subprocess.run(LOCK + 'ddev exec ' + shlex.quote(script), shell=True, cwd=HOST, capture_output=True, text=True, timeout=300)


def command(suite):
    unset = '-u DATABASE_NAME -u DATABASE_USER -u DATABASE_PORT -u DATABASE_PASSWORD -u DATABASE_HOST'
    if suite == 'demo':
        return 'ddev exec -d %s/demo ' % BUNDLE_DIR + shlex.quote('%s vendor/bin/phpunit --colors=never --filter "%s"' % (DB, FILTERS[suite]))
    return 'ddev exec ' + shlex.quote('env %s php -d post_max_size=20M vendor/bin/phpunit -c packages/cms-bundle/thelia-module/phpunit.integration.xml.dist --colors=never --filter "%s"' % (unset, FILTERS[suite]))


def rename_host_twig_cache():
    """The Twig cache of the host test kernel does not see a template changed under it: set it aside (renamed, never deleted)."""
    twig = os.path.join(HOST, 'var/cache/test/twig')
    if os.path.isdir(twig):
        os.rename(twig, twig + '.8g5-sab-' + str(int(time.time() * 1000)))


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
    name = os.path.join(ROOT, 'var/measure', 'sabotage-8g5%s.out' % ('.' + args.tag if args.tag else ''))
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

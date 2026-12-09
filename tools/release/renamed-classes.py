#!/usr/bin/env python3
"""The classes of TheliaCMS 2.43.4, the last 2.x release, and where each one is now: a Markdown table on stdout (nothing is written by the script).

    python3 tools/release/renamed-classes.py > thelia-module/UPGRADE-3.0.md

Reads `git ls-tree -r --name-only refs/theliacms/tags/2.43.4` (the `*.php` files outside `Tests/`), takes the class each one
declares (namespace and name, read from the file of the tag) and looks for it in this clone:

  1. the same path under `src/` (the class went to the bundle): `OpenStudio\\CmsBundle\\...`;
  2. else the same path under `thelia-module/` (the class stayed in the adapter); a file that only calls `class_alias()` is the
     deprecated alias of a class that went to the bundle;
  3. else a class of the same name declared somewhere else under `src/` or `thelia-module/` (renamed folder): the one found, or
     the list when several carry the name;
  4. else `removed`.

A class that stayed under the same name is counted and not listed. The totals come first, then one line per class whose name
changed, was aliased or was removed, sorted by old name.
"""
import os
import re
import subprocess
import sys

ROOT = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
TAG = 'refs/theliacms/tags/2.43.4'
NAMESPACE = re.compile(r'^namespace\s+([^;{\s]+)\s*;', re.M)
DECLARATION = re.compile(r'^(?:(?:final|abstract|readonly)\s+)*(?:class|interface|trait|enum)\s+(\w+)', re.M)


def git(*args, check=True):
    return subprocess.run(['git', '-C', ROOT, *args], capture_output=True, text=True, check=check).stdout


def declared(source):
    """The FQCN a PHP source declares, or None."""
    declaration = DECLARATION.search(source)
    if declaration is None:
        return None
    namespace = NAMESPACE.search(source)
    return (namespace.group(1) + '\\' if namespace else '') + declaration.group(1)


def read_old_files():
    paths = [p for p in git('ls-tree', '-r', '--name-only', TAG).splitlines()
             if p.endswith('.php') and not p.startswith('Tests/') and '/Tests/' not in p]
    batch = subprocess.run(['git', '-C', ROOT, 'cat-file', '--batch'], input=''.join('%s:%s\n' % (TAG, p) for p in paths).encode(),
                           capture_output=True, check=True).stdout
    sources, cursor = {}, 0
    for path in paths:
        end = batch.index(b'\n', cursor)
        header = batch[cursor:end].decode().split()
        size = int(header[2])
        sources[path] = batch[end + 1:end + 1 + size].decode('utf-8', 'replace')
        cursor = end + 1 + size + 1
    return sources


def local_classes():
    """Short name => list of (path, FQCN) for every class of src/ and thelia-module/ (Tests/ left out)."""
    found = {}
    for base in ('src', 'thelia-module'):
        for folder, _, files in os.walk(os.path.join(ROOT, base)):
            relative = os.path.relpath(folder, ROOT)
            if '/Tests' in '/' + relative + '/' or relative.startswith('thelia-module/Model/Base') or relative.startswith('thelia-module/Model/Map'):
                continue
            for name in files:
                if name.endswith('.php'):
                    fqcn = declared(open(os.path.join(folder, name), encoding='utf-8').read())
                    if fqcn:
                        found.setdefault(fqcn.rsplit('\\', 1)[-1], []).append((os.path.join(relative, name), fqcn))
    return found


def main():
    old = read_old_files()
    local = local_classes()
    counts = {'no class': 0, 'stayed under the same name': 0, 'moved to the bundle': 0, 'renamed or moved elsewhere': 0,
              'ambiguous': 0, 'deprecated alias kept until 4.0': 0, 'removed': 0}
    rows = []
    for path, source in sorted(old.items()):
        fqcn = declared(source)
        if fqcn is None:
            counts['no class'] += 1
            continue
        under_src = os.path.join(ROOT, 'src', path)
        under_module = os.path.join(ROOT, 'thelia-module', path)
        text = open(under_module, encoding='utf-8').read() if os.path.exists(under_module) else ''
        alias = re.search(r"^class_alias\('([^']+)'", text, re.M)
        if alias is not None:
            # The file at the old path of the adapter only aliases the class that went to the bundle.
            counts['deprecated alias kept until 4.0'] += 1
            rows.append((fqcn, '`%s`' % alias.group(1), 'deprecated alias kept until 4.0'))
            continue
        if os.path.exists(under_src):
            new = declared(open(under_src, encoding='utf-8').read())
            kind = 'moved to the bundle'
        elif text:
            new = declared(text)
            kind = 'stayed under the same name'
        else:
            candidates = sorted({c[1] for c in local.get(fqcn.rsplit('\\', 1)[-1], [])})
            if not candidates:
                counts['removed'] += 1
                rows.append((fqcn, 'removed', 'removed'))
                continue
            if len(candidates) > 1:
                counts['ambiguous'] += 1
                rows.append((fqcn, ' or '.join('`%s`' % c for c in candidates), 'several classes of that name'))
                continue
            new, kind = candidates[0], 'renamed or moved elsewhere'
        if kind == 'stayed under the same name' and new != fqcn:
            kind = 'renamed or moved elsewhere'
        counts[kind] += 1
        if new != fqcn:
            rows.append((fqcn, '`%s`' % new, 'moved' if kind == 'moved to the bundle' else 'renamed'))
    print('<!-- Generated by tools/release/renamed-classes.py from %s. -->' % TAG.split('/')[-1])
    print()
    print('| Category | Files |')
    print('|---|---|')
    for name, count in counts.items():
        print('| %s | %d |' % (name, count))
    print('| Total of the `*.php` files outside `Tests/` | %d |' % len(old))
    print()
    print('| Class of %s | Now | Status |' % TAG.rsplit('/', 1)[1])
    print('|---|---|---|')
    for old_name, new_name, status in sorted(rows):
        print('| `%s` | %s | %s |' % (old_name, new_name, status))


if __name__ == '__main__':
    sys.exit(main())

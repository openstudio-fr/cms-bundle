#!/usr/bin/env python3
"""Boundary of the Thelia adapter: the PHP files of the root folders (the module minus Tests/, demo/, src/,
vendor/, var/, docs/ and the root tool files), each one

- direct: names a host (`Thelia\\`, `Propel\\`, a model Propel generates or wraps, `TheliaCMS\\Model\\`, a `THELIA_*`
  constant or the `DS` constant), comments left out;
- via: names no host but reaches a direct file through other adapter files (a `use`, a fully qualified
  `TheliaCMS\\` name, or the bare name of a class of its own namespace);
- free: neither.

Files are those git tracks or would track (`git ls-files --cached --others --exclude-standard`).
Usage: python3 tools/measure/boundary.py [repo root]  (prints the totals, then one row per folder, then the via files
with the first adapter file they reach).
"""

import os
import re
import subprocess
import sys

ROOT = sys.argv[1] if len(sys.argv) > 1 else os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
EXCLUDED_TOP = {'Tests', 'demo', 'src', 'vendor', 'var', 'docs'}
EXCLUDED_ROOT_FILES = {'phpstan-bootstrap.php', '.php-cs-fixer.dist.php'}

HOST = re.compile(r'(?<![A-Za-z0-9_\\])\\?(?:Thelia|Propel|TheliaCMS\\Model)\\|\bTHELIA_[A-Z_]+\b|(?<![A-Za-z0-9_$\\>:\'"])DS(?![A-Za-z0-9_\'"(])')


def strip_comments(source: str) -> str:
    source = re.sub(r'/\*.*?\*/', '', source, flags=re.S)
    return re.sub(r'(?m)^\s*(//|#(?!\[)).*$', '', source)


def files() -> list[str]:
    if os.path.isdir(os.path.join(ROOT, '.git')) or os.path.isfile(os.path.join(ROOT, '.git')):
        listed = subprocess.run(['git', '-C', ROOT, 'ls-files', '--cached', '--others', '--exclude-standard', '*.php'],
                                capture_output=True, text=True, check=True).stdout.split('\n')
    else:
        # An export of a commit (`git archive`): every PHP file of it.
        listed = [os.path.relpath(os.path.join(d, f), ROOT) for d, _, fs in os.walk(ROOT) for f in fs if f.endswith('.php')]
    kept = []
    for path in listed:
        if not path or not os.path.exists(os.path.join(ROOT, path)):
            continue
        top = path.split('/')[0]
        if top in EXCLUDED_TOP or ('/' not in path and path in EXCLUDED_ROOT_FILES):
            continue
        kept.append(path)
    return sorted(kept)


def main() -> None:
    paths = files()
    sources = {p: strip_comments(open(os.path.join(ROOT, p), encoding='utf-8').read()) for p in paths}
    namespace_of = {}
    fqcn_to_path = {}
    for path, source in sources.items():
        match = re.search(r'^namespace\s+([^;]+);', source, flags=re.M)
        namespace = match.group(1).strip() if match else ''
        namespace_of[path] = namespace
        name = os.path.splitext(os.path.basename(path))[0]
        fqcn_to_path[(namespace + '\\' + name).lstrip('\\')] = path

    direct = {p for p, s in sources.items() if HOST.search(s)}

    edges: dict[str, set[str]] = {}
    for path, source in sources.items():
        targets = set()
        for fq in re.findall(r'\\?(TheliaCMS(?:\\[A-Za-z0-9_]+)+)', source):
            candidate = fq.lstrip('\\')
            while candidate and candidate not in fqcn_to_path and '\\' in candidate:
                # `use TheliaCMS\A\B;` then `B\C` is rare; a trailing member (`::X`) never matches the regex.
                candidate = candidate.rsplit('\\', 1)[0]
            if candidate in fqcn_to_path:
                targets.add(fqcn_to_path[candidate])
        namespace = namespace_of[path]
        for fq, other in fqcn_to_path.items():
            if other == path or fq.rsplit('\\', 1)[0] != namespace:
                continue
            short = fq.rsplit('\\', 1)[1]
            if re.search(r'(?<![A-Za-z0-9_\\$>])' + re.escape(short) + r'(?![A-Za-z0-9_])', source):
                targets.add(other)
        targets.discard(path)
        edges[path] = targets

    reaches = {}
    for path in paths:
        if path in direct:
            continue
        seen, stack, first = set(), [(t, t) for t in sorted(edges[path], reverse=True)], None
        while stack:
            node, via = stack.pop()
            if node in seen:
                continue
            seen.add(node)
            if node in direct:
                first = via
                break
            stack.extend((t, via) for t in sorted(edges.get(node, ()), reverse=True))
        if first:
            reaches[path] = first

    free = [p for p in paths if p not in direct and p not in reaches]
    print(f'adapter files: {len(paths)}  free: {len(free)}  direct: {len(direct)}  via: {len(reaches)}')
    folders: dict[str, list[int]] = {}
    for path in paths:
        folder = path.split('/')[0] if '/' in path else '(root)'
        row = folders.setdefault(folder, [0, 0, 0])
        row[0 if path in free else 1 if path in direct else 2] += 1
    print('folder free/direct/via')
    for folder in sorted(folders):
        print(f'  {folder}: {"/".join(str(n) for n in folders[folder])}')
    print('via (file -> first adapter file reached)')
    for path in sorted(reaches):
        print(f'  {path} -> {reaches[path]}')
    print('free')
    for path in free:
        print(f'  {path}')


main()

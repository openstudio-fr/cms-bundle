#!/usr/bin/env python3
"""Compares a Thelia site before and after an update of the CMS module.

Usage (from the station, on a DDEV host):

    python3 tools/release/update-snapshot.py snapshot <host directory> <output directory> [--base-url <address>]
    python3 tools/release/update-snapshot.py compare <snapshot before> <snapshot after>

`snapshot` writes, in the output directory:

  database/cms-tables.json  every table `cms_%`: row count and, per row, the primary
                            key and the md5 of all the columns (HEX of each, in column
                            order); a table without a primary key is keyed by the md5
                            of the row, with its multiplicity
  database/addresses.tsv    every row of `rewriting_url` where `view = 'cmspage'`
  database/schema.sql       `SHOW CREATE TABLE` of every table of the database, with
                            `AUTO_INCREMENT=<n>` removed
  database/module-row.txt   the `TheliaCMS` row of `module`; its version changes with
                            an update, so `compare` never reads this file
  http.json, http/*.body    for every page address (`rewriting_url` rows of the view
                            `cmspage`, redirected ones included), `/`, the root of
                            each active language (`/?lang=<code>`, or the `url` of the
                            language when it has one) and the site map (`/sitemap.xml`
                            and, when it is an index, every site map it lists): status,
                            `Location` header, normalized body. Requests are made inside
                            the container (`ddev exec curl -k`) at the public address of the
                            site, as a visitor (`--base-url`, default: `url_site` of the
                            `config` table); redirects are not followed. Asked at another
                            host, a page builds some addresses from the request instead of
                            the configured address of the site.

`compare` prints the differences and exits with 1 when there are any, 0 otherwise.

Normalizations (HTTP bodies only; each one exists because two snapshots taken one
after the other, with nothing changed in between, must be identical):

  NORMALIZATIONS below, each with its reason. A difference between a snapshot before
  and a snapshot after is never normalized, but for the version string of the module in
  asset addresses (see MODULE_VERSION_IN_ASSETS), which `compare` rewrites on the side
  of the "before" snapshot when it is given --module-version-from and
  --module-version-to; the comparison says so when it does.

Standard library only; no path of the station and no site data in this file.
"""
from __future__ import annotations

import argparse
import difflib
import hashlib
import json
import re
import subprocess
import sys
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path
from urllib.parse import quote

# (name, pattern, replacement, reason)
NORMALIZATIONS: list[tuple[str, str, str, str]] = [
    (
        'debug-toolbar',
        r'<!-- START of Symfony Web Debug Toolbar -->.*?<!-- END of Symfony Web Debug Toolbar -->',
        '<!-- debug toolbar -->',
        'the dev environment injects the Symfony toolbar: tokens, nonces and element ids drawn at each request',
    ),
    (
        'nonce',
        r'nonce="[0-9a-f]+"',
        'nonce="NONCE"',
        'the Content-Security-Policy nonce is drawn at each request',
    ),
]

MODULE_VERSION_IN_ASSETS = r'(TheliaCMS[^"\'\s<>]*?)%s'


def run(command: list[str], cwd: str | None = None, check: bool = True) -> bytes:
    result = subprocess.run(command, cwd=cwd, stdout=subprocess.PIPE, stderr=subprocess.PIPE)
    if check and result.returncode != 0:
        sys.exit('command failed (%d): %s\n%s' % (result.returncode, ' '.join(command), result.stderr.decode(errors='replace')))
    return result.stdout


def mysql(host: str, statement: str) -> list[list[str]]:
    output = run(['ddev', 'mysql', '-N', '-B', '-e', statement], cwd=host).decode('utf-8', errors='replace')
    return [line.split('\t') for line in output.split('\n') if line != '']


def unescape(value: str) -> str:
    return value.replace('\\n', '\n').replace('\\t', '\t').replace('\\\\', '\\')


def snapshot_database(host: str, out: Path) -> None:
    directory = out / 'database'
    directory.mkdir(parents=True, exist_ok=True)

    tables = [row[0] for row in mysql(host, "SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name LIKE 'cms\\_%' AND table_type = 'BASE TABLE' ORDER BY table_name")]
    columns: dict[str, list[str]] = {}
    for table, column in mysql(host, "SELECT table_name, column_name FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name LIKE 'cms\\_%' ORDER BY table_name, ordinal_position"):
        columns.setdefault(table, []).append(column)
    keys: dict[str, list[str]] = {}
    for table, column in mysql(host, "SELECT table_name, column_name FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND table_name LIKE 'cms\\_%' AND constraint_name = 'PRIMARY' ORDER BY table_name, ordinal_position"):
        keys.setdefault(table, []).append(column)

    statements = []
    for table in tables:
        digest = "MD5(CONCAT_WS(0x1f, %s))" % ', '.join("IFNULL(HEX(`%s`), 'NULL')" % column for column in columns[table])
        key = "CONCAT_WS('/', %s)" % ', '.join("`%s`" % column for column in keys[table]) if table in keys else "''"
        statements.append("SELECT '%s', %s, %s FROM `%s`;" % (table, key, digest, table))
    result: dict[str, dict] = {table: {'count': 0, 'rows': {}} for table in tables}
    for table, key, digest in (row for row in mysql(host, '\n'.join(statements)) if len(row) == 3):
        rows = result[table]['rows']
        if key != '':
            rows[key] = digest
        else:
            rows[digest] = str(int(rows.get(digest, '0')) + 1)
        result[table]['count'] += 1
    (directory / 'cms-tables.json').write_text(json.dumps(result, indent=1, sort_keys=True))

    address_rows = mysql(host, "SELECT * FROM rewriting_url WHERE view = 'cmspage' ORDER BY id")
    (directory / 'addresses.tsv').write_text('\n'.join('\t'.join(row) for row in address_rows) + '\n')

    names = [row[0] for row in mysql(host, "SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE' ORDER BY table_name")]
    schema = mysql(host, '\n'.join('SHOW CREATE TABLE `%s`;' % name for name in names))
    (directory / 'schema.sql').write_text('\n'.join('-- %s\n%s' % (name, re.sub(r' AUTO_INCREMENT=\d+', '', unescape(row[1]))) for name, row in zip(names, schema)) + '\n')

    module = mysql(host, "SELECT * FROM module WHERE code = 'TheliaCMS'")
    (directory / 'module-row.txt').write_text('\n'.join('\t'.join(row) for row in module) + '\n')


def addresses(host: str) -> list[str]:
    paths = ['/']
    for code, url in mysql(host, "SELECT code, IFNULL(url, '') FROM lang WHERE active = 1 ORDER BY id"):
        paths.append(url if url.startswith('/') else '/?lang=' + code)
    for row in mysql(host, "SELECT url FROM rewriting_url WHERE view = 'cmspage' ORDER BY id"):
        paths.append('/' + row[0].lstrip('/'))
    paths.append('/sitemap.xml')
    return list(dict.fromkeys(paths))


def normalize(body: str) -> str:
    for _name, pattern, replacement, _reason in NORMALIZATIONS:
        body = re.sub(pattern, replacement, body, flags=re.DOTALL)
    return body


def fetch(host: str, base: str, path: str) -> dict:
    raw = run(['ddev', 'exec', 'curl', '-s', '-k', '-i', '--max-time', '120', base + quote(path, safe="/?&=%:@!$'()*+,;-._~")], cwd=host)
    head, _, body = raw.partition(b'\r\n\r\n')
    lines = head.decode('latin-1').split('\r\n')
    status = int(lines[0].split(' ')[1]) if lines and lines[0].startswith('HTTP/') else 0
    location = next((line.split(':', 1)[1].strip() for line in lines[1:] if line.lower().startswith('location:')), '')
    return {'path': path, 'status': status, 'location': location, 'body': normalize(body.decode('utf-8', errors='replace'))}


def snapshot_http(host: str, out: Path, base: str) -> None:
    directory = out / 'http'
    directory.mkdir(parents=True, exist_ok=True)
    with ThreadPoolExecutor(max_workers=6) as pool:
        results = list(pool.map(lambda path: fetch(host, base, path), addresses(host)))
    seen = {result['path'] for result in results}
    for result in list(results):
        if result['path'] == '/sitemap.xml' and '<sitemapindex' in result['body']:
            referenced = [re.sub(r'^https?://[^/]+', '', loc) for loc in re.findall(r'<loc>([^<]+)</loc>', result['body'])]
            extra = [path for path in referenced if path not in seen]
            with ThreadPoolExecutor(max_workers=6) as pool:
                results.extend(pool.map(lambda path: fetch(host, base, path), extra))
    index = {}
    for result in results:
        name = hashlib.md5(result['path'].encode()).hexdigest() + '.body'
        (directory / name).write_text(result.pop('body'))
        result['body_file'] = name
        index[result['path']] = result
    (out / 'http.json').write_text(json.dumps(index, indent=1, sort_keys=True))


def snapshot(host: str, out: Path, base: str | None) -> int:
    out.mkdir(parents=True, exist_ok=True)
    if not base:
        rows = mysql(host, "SELECT value FROM config WHERE name = 'url_site'")
        if not rows or rows[0][0] in ('', 'NULL'):
            sys.exit("no --base-url given and `config` has no `url_site`")
        base = rows[0][0]
    base = base.rstrip('/')
    snapshot_database(host, out)
    snapshot_http(host, out, base)
    print('snapshot written to %s (requests to %s)' % (out, base))
    return 0


def compare_database(before: Path, after: Path, report: list[str]) -> None:
    tables_before = json.loads((before / 'database/cms-tables.json').read_text())
    tables_after = json.loads((after / 'database/cms-tables.json').read_text())
    for table in sorted(set(tables_before) | set(tables_after)):
        if table not in tables_before or table not in tables_after:
            report.append('table %s: only in %s' % (table, 'after' if table not in tables_before else 'before'))
            continue
        if tables_before[table]['count'] != tables_after[table]['count']:
            report.append('table %s: %d rows before, %d after' % (table, tables_before[table]['count'], tables_after[table]['count']))
        rows_before, rows_after = tables_before[table]['rows'], tables_after[table]['rows']
        for key in sorted(set(rows_before) | set(rows_after)):
            if rows_before.get(key) != rows_after.get(key):
                report.append('table %s, row %s: %s' % (table, key, 'added' if key not in rows_before else 'removed' if key not in rows_after else 'changed (%s -> %s)' % (rows_before[key], rows_after[key])))
    for name in ('addresses.tsv', 'schema.sql'):
        one = (before / 'database' / name).read_text().splitlines()
        two = (after / 'database' / name).read_text().splitlines()
        if one != two:
            report.append('database/%s differs:' % name)
            report.extend('    ' + line for line in list(difflib.unified_diff(one, two, 'before', 'after', lineterm='', n=0))[:40])


def compare_http(before: Path, after: Path, report: list[str], version_from: str | None, version_to: str | None) -> None:
    index_before = json.loads((before / 'http.json').read_text())
    index_after = json.loads((after / 'http.json').read_text())
    for path in sorted(set(index_before) | set(index_after)):
        if path not in index_before or path not in index_after:
            report.append('http %s: only in %s' % (path, 'after' if path not in index_before else 'before'))
            continue
        one, two = index_before[path], index_after[path]
        for field in ('status', 'location'):
            if one[field] != two[field]:
                report.append('http %s: %s %r -> %r' % (path, field, one[field], two[field]))
        body_one = (before / 'http' / one['body_file']).read_text()
        body_two = (after / 'http' / two['body_file']).read_text()
        if version_from and version_to:
            body_one = re.sub(MODULE_VERSION_IN_ASSETS % re.escape(version_from), lambda match: match.group(1) + version_to, body_one)
        if body_one != body_two:
            report.append('http %s: body differs:' % path)
            report.extend('    ' + line[:200] for line in list(difflib.unified_diff(body_one.splitlines(), body_two.splitlines(), 'before', 'after', lineterm='', n=0))[:30])


def compare(before: Path, after: Path, version_from: str | None, version_to: str | None) -> int:
    report: list[str] = []
    compare_database(before, after, report)
    compare_http(before, after, report, version_from, version_to)
    if version_from and version_to:
        print('note: %s rewritten to %s in asset addresses of the "before" bodies' % (version_from, version_to))
    if report:
        print('\n'.join(report))
        print('%d difference line(s)' % len(report))
        return 1
    print('no difference')
    return 0


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__.split('\n')[0])
    commands = parser.add_subparsers(dest='command', required=True)
    one = commands.add_parser('snapshot')
    one.add_argument('host')
    one.add_argument('output')
    one.add_argument('--base-url', help="address the pages are requested at, as a visitor would (default: `url_site` of the `config` table)")
    two = commands.add_parser('compare')
    two.add_argument('before')
    two.add_argument('after')
    two.add_argument('--module-version-from')
    two.add_argument('--module-version-to')
    arguments = parser.parse_args()
    if arguments.command == 'snapshot':
        return snapshot(arguments.host, Path(arguments.output), arguments.base_url)
    return compare(Path(arguments.before), Path(arguments.after), arguments.module_version_from, arguments.module_version_to)


if __name__ == '__main__':
    sys.exit(main())

#!/usr/bin/env python3
"""Sabotage campaign of lot 6G (the bundle as a library of the component showcase).

Each mutation: (id, file, old text, new text, label, sides). Applied alone, the filtered suite of each side run, the file
restored (a `.keep` copy is made first and put back in a `finally`, at exit and on a signal).

  sabotage-6g.py --check                       every old text exists exactly once, no .keep is left
  sabotage-6g.py --side thelia|demo|unit [--set narrow|wide] [--only id,id] [--tag second]
                                                result lines in var/measure/sabotage-6g-<side>[.wide][.<tag>].out

The suites run through `ddev exec` in the host directory, given by `--host <dir>` or the environment variable
CMS_HOST_DIR (needed by `--side`, not by `--check`).

One suite at a time: never run two sides at once (they share the test database and the caches).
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
# The Thelia install that runs the suites (the bundle sits in its local/modules/TheliaCMS): --host or CMS_HOST_DIR.
HOST = os.environ.get('CMS_HOST_DIR', '')
OUT = os.path.join(ROOT, 'var/measure')

THELIA = {
    'narrow': 'ShowcaseLibraryContractTest|EditorScreensBytesTest',
    'wide': 'ShowcaseLibraryContractTest|EditorScreensBytesTest|ComponentScreenContractTest|ComponentPreviewContractTest',
}
DEMO = {
    'narrow': 'Showcase|ToolkitAddressesTest',
    'wide': 'Showcase|ToolkitAddressesTest|ComponentScreenTest|ComponentPreviewTest',
}
UNIT = {
    'narrow': 'Showcase',
    'wide': 'Showcase|CoreNamesNoHostClassRule',
}

L = 'src/Showcase/CmsComponentLibrary.php'
E = 'src/Showcase/CmsExampleProvider.php'
SS = 'src/Showcase/ShowcaseServices.php'
FR = 'src/Showcase/ShowcaseFrameRuntime.php'
TW = 'src/Showcase/ShowcaseTwigExtension.php'
CORE = 'src/CoreServices.php'
TA = 'src/Symfony/Component/ShowcaseToolkitAddresses.php'
SERVICES = 'src/Symfony/SymfonyServices.php'
KERNEL = 'demo/src/Kernel.php'

T, D, U = 'thelia', 'demo', 'unit'
TD = (T, D)
TDU = (T, D, U)

M = []


def m(id, file, old, new, label, sides=TDU):
    M.append((id, file, old, new, label, tuple(sides)))


# ---- the library
m('L-all-ready', L, "isset($offered[$name]) ? ComponentStatus::Ready : ComponentStatus::Hidden", "ComponentStatus::Ready", 'a component put away or a prototype is shown ready')
m('L-all-hidden', L, "isset($offered[$name]) ? ComponentStatus::Ready : ComponentStatus::Hidden", "ComponentStatus::Hidden", 'every component is hidden')
m('L-name', L, "public const string NAME = 'cms';", "public const string NAME = 'cms-pages';", 'the library takes another name')
m('L-listable', L, "if (!self::isListable($name)) {", "if (false) {", 'a name the showcase cannot hold is listed', (U,))
m('L-pattern', L, "'/^[A-Za-z0-9][A-Za-z0-9_-]*(?::[A-Za-z0-9_-]+)*$/'", "'/./'", 'any name is listable', (U,))
m('L-length', L, "\\strlen($name) <= self::NAME_MAXIMUM_LENGTH && ", "", 'a name too long for the signed preview is listable', (U,))
m('L-group-partial', L, "            $definition instanceof PartialSection => CmsComponentGroup::Partials,\n", "", 'a partial is grouped with the sections')
m('L-groups-none', L, "return array_map($this->translate(...), CmsComponentGroup::cases());", "return [];", 'no group is declared')
m('L-label', L, "                $definition->label(),\n            );", "                $name,\n            );", 'the label of a component is its name')
m('L-no-provider', L, "return [$this->examples];", "return [];", 'the library hands over no example')

# ---- the examples
m('E-every-component', E, "foreach ($this->catalog->offered() as", "foreach ($this->catalog->all() as", 'an example for a component not on offer')
m('E-frame-name', E, "{{ cms_component_preview('%s') }}", "{{ cms_component_preview('cms:richtext') }}", 'every frame shows the same component')
m('E-height-fixed', E, "this.contentDocument.documentElement.scrollHeight+'px'", "'480px'", 'the frame keeps 480 px whatever its content', (U, D))

# ---- the wiring in the core
m('S-autoconfigure', SS, "->autowire(true)\n            ->autoconfigure(false);", "->autowire(true)\n            ->autoconfigure(true);", 'the provider is tagged for every library', (U, D))
m('S-guard', SS, "        if (!interface_exists(ComponentLibraryInterface::class)) {\n            return;\n        }\n", "", 'the library is registered without the showcase', (U, D))
m('S-not-excluded', CORE, "                __DIR__.'/Showcase',\n", "", 'the resource loading of the core reads the classes of the showcase')
m('S-never-called', CORE, "        ShowcaseServices::configure($services);\n", "", 'the core never registers the library')
m('F-locale', FR, "$this->languages->default()->locale", "'en_US'", 'the frame is in a language the site may not have', TD)
m('F-function', TW, "new TwigFunction('cms_component_preview',", "new TwigFunction('cms_component_previews',", 'the Twig function of the frame is missing', TD)

# ---- the toolkit addresses on Symfony
m('TA-alias', SERVICES, "            $services->alias(ToolkitAddresses::class, ShowcaseToolkitAddresses::class);\n", "", 'the screens keep no toolkit where the showcase is installed', (D,))
m('TA-access', TA, "null === $this->access || !$this->access->isGranted($request)", "null === $this->access", 'a request the showcase refuses gets a link to it', (U, D))
m('TA-catch', TA, "} catch (ExceptionInterface) {", "} catch (\\RuntimeException) {", 'a showcase whose routes are not imported breaks the screens', (U, D))
m('TA-library', TA, "'library' => CmsComponentLibrary::NAME", "'library' => 'flexy'", 'the link opens the component in another library', (U, D))
m('TA-index', TA, "return $this->address(self::INDEX_ROUTE, []);", "return null;", 'no link to the index of the showcase', (U, D))
m('TA-listable', TA, "        if (!CmsComponentLibrary::isListable($name)) {\n            return null;\n        }\n", "", 'a link is built for a name the showcase cannot hold', (U, D))
m('K-cache-key', KERNEL, ".(self::hasShowcase() ? '' : '|no-showcase')", "", 'the kernel without the showcase shares the container of the one with it', (D,))

# ---------------------------------------------------------------------------------------------------------------------
# Machinery
# ---------------------------------------------------------------------------------------------------------------------
ANSI = re.compile(r'\x1b\[[0-9;]*m')
APPLIED = []


def path(rel):
    return os.path.join(ROOT, rel)


def restore_all(*_):
    for file in list(APPLIED):
        keep = file + '.keep'
        if os.path.exists(keep):
            os.replace(keep, file)
        APPLIED.remove(file)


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
    for mutation in M:
        text = open(path(mutation[1]), encoding='utf-8').read()
        count = text.count(mutation[2])
        if count != 1:
            bad += 1
            print('NOT APPLYING %s: %d occurrences in %s' % (mutation[0], count, mutation[1]))
    keeps = [k for k in glob.glob(ROOT + '/**/*.keep', recursive=True) if '/vendor/' not in k and '/node_modules/' not in k]
    ids = [x[0] for x in M]
    dup = len(ids) - len(set(ids))
    per_side = {s: sum(1 for x in M if s in x[5]) for s in (T, D, U)}
    print('mutations: %d (thelia %d, demo %d, unit %d), duplicate ids: %d' % (len(M), per_side[T], per_side[D], per_side[U], dup))
    print('not applying: %d .keep left: %d' % (bad, len(keeps)))
    for k in keeps:
        print('  ' + k)
    return 0 if bad == 0 and not keeps and dup == 0 else 1


def sh(command, timeout=1500):
    return subprocess.run(command, shell=True, cwd=HOST, capture_output=True, text=True, timeout=timeout)


def clear_caches(side):
    if side == THELIA_SIDE:
        sh('mv var/cache/test var/cache/test-sab-%d 2>/dev/null; rm -rf var/cache/test-sab-* ; true' % time.time_ns())
    elif side == DEMO_SIDE:
        sh("ddev exec 'for d in /tmp/openstudio-cms-demo/cache/test /tmp/openstudio-cms-demo/cache/test-* /tmp/openstudio-cms-demo/media; do [ -e \"$d\" ] && mv \"$d\" \"$d.sab.$(date +%s%N)\"; done; rm -rf /tmp/openstudio-cms-demo/cache/*.sab.* /tmp/openstudio-cms-demo/*.sab.* ; true'")


THELIA_SIDE, DEMO_SIDE, UNIT_SIDE = T, D, U


def command(side, filter_):
    if side == T:
        env = '-u DATABASE_HOST -u DATABASE_PORT -u DATABASE_NAME -u DATABASE_USER -u DATABASE_PASSWORD -u MESSENGER_TRANSPORT_DSN -u MESSENGER_FAILURE_TRANSPORT_DSN'
        inner = "env %s php -d post_max_size=20M vendor/bin/phpunit -c local/modules/TheliaCMS/phpunit.integration.xml.dist --filter '%s'" % (env, filter_)
        return 'ddev exec ' + shlex.quote(inner)
    if side == D:
        inner = 'DATABASE_URL="mysql://root:root@db:3306/cms_demo_test?serverVersion=10.11.0-MariaDB" vendor/bin/phpunit --filter \'%s\'' % filter_
        return 'ddev exec -d /var/www/html/local/modules/TheliaCMS/demo ' + shlex.quote(inner)
    inner = "vendor/bin/phpunit -c local/modules/TheliaCMS/phpunit.xml.dist --filter '%s'" % filter_
    return 'ddev exec ' + shlex.quote(inner)


def verdict(output):
    text = ANSI.sub('', output)
    failed = re.findall(r'^\d+\) (\S+)', text, re.M)
    summary = re.search(r'^(OK[^\n]*|Tests: [^\n]*)', text, re.M)
    if re.search(r'^OK \(', text, re.M) or re.search(r'^OK, but', text, re.M):
        return 'GREEN', [], summary.group(1) if summary else ''
    if failed:
        return 'RED', failed, summary.group(1) if summary else ''
    if summary and summary.group(1).startswith('Tests:'):
        return 'RED', failed, summary.group(1)
    return 'RED(no summary)', [], text.strip()[-200:].replace('\n', ' ')


def run_side(side, suite_name, only, tag):
    suites = {T: THELIA, D: DEMO, U: UNIT}[side]
    filter_ = suites[suite_name]
    name = 'sabotage-6g-%s%s%s.out' % (side, '' if suite_name == 'narrow' else '.' + suite_name, '.' + tag if tag else '')
    selected = [x for x in M if side in x[5] and (not only or x[0] in only)]
    # The baseline: the suite is green before any mutation, or the campaign proves nothing.
    clear_caches(side)
    base = sh(command(side, filter_))
    state, failed, summary = verdict(base.stdout + base.stderr)
    lines = ['# side=%s set=%s filter=%s' % (side, suite_name, filter_), 'BASELINE\t%s\t%s' % (state, summary)]
    open(os.path.join(OUT, name), 'w').write('\n'.join(lines) + '\n')
    if state != 'GREEN':
        print('baseline is not green: ' + summary)
        return 1
    reds = greens = 0
    for mutation in selected:
        started = time.time()
        apply(mutation)
        try:
            clear_caches(side)
            result = sh(command(side, filter_))
        except subprocess.TimeoutExpired:
            result = None
        finally:
            restore_all()
        if result is None:
            state, failed, summary = 'RED(timeout)', [], ''
        else:
            state, failed, summary = verdict(result.stdout + result.stderr)
        if state.startswith('RED'):
            reds += 1
        else:
            greens += 1
        line = '%s\t%s\t%s\t%s\t%s\t%ds' % (mutation[0], state, mutation[4], ' ; '.join(f.split('::')[-1] for f in failed[:8]), summary, time.time() - started)
        with open(os.path.join(OUT, name), 'a') as handle:
            handle.write(line + '\n')
        print(line, flush=True)
    with open(os.path.join(OUT, name), 'a') as handle:
        handle.write('TOTAL\tmutations=%d\tred=%d\tgreen=%d\n' % (len(selected), reds, greens))
    print('TOTAL %s: mutations=%d red=%d green=%d' % (side, len(selected), reds, greens))
    return 0


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('--check', action='store_true')
    parser.add_argument('--side', choices=[T, D, U])
    parser.add_argument('--set', default='narrow', choices=['narrow', 'wide'])
    parser.add_argument('--only', default='')
    parser.add_argument('--tag', default='')
    parser.add_argument('--host', default='', help='directory of the Thelia install that runs the suites (or CMS_HOST_DIR)')
    args = parser.parse_args()
    global HOST
    HOST = args.host or HOST
    if args.check:
        sys.exit(check())
    if not args.side:
        parser.error('--side or --check')
    if not HOST or not os.path.isdir(HOST):
        parser.error('--side needs the directory of the host: --host <dir> or CMS_HOST_DIR (got %r)' % HOST)
    sys.exit(run_side(args.side, args.set, [x for x in args.only.split(',') if x], args.tag))


if __name__ == '__main__':
    main()

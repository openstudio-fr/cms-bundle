#!/usr/bin/env python3
"""Sabotage campaign of lot 8A (the bundle class `OpenStudioCmsBundle`: its configuration tree, `loadExtension()`, `boot()`,
the routes loader, and the demonstration host that runs on it alone).

Each mutation: (id, file, old text, new text, label, sides). Applied alone, the filtered suite of each side run, the file
restored (a `.keep` copy is made first and put back in a `finally`, at exit and on a signal).

  sabotage-8a.py --check
  sabotage-8a.py --side unit|demo|full [--only id,id] [--tag second]

`demo` plays the tests that go through the bundle; `full` plays the whole suite of the demonstration host (for what the kernel
gives the bundle). Every suite waits for the lock shared by the lots; the caches are renamed, never deleted. No suite calls a network.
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
HOST = os.environ.get('CMS_HOST_DIR', '')
LOCK = 'flock %s/var/suites.lock ' % HOST
ANSI = re.compile(r'\x1b\[[0-9;]*m')

OB = 'src/OpenStudioCmsBundle.php'
BR = 'src/Symfony/Routing/BundleRoutes.php'
SS = 'src/Symfony/SymfonyServices.php'
CS = 'src/CoreServices.php'
KER = 'demo/src/Kernel.php'
CFG = 'docs/site/docs/configuration.md'

U, D, F = 'unit', 'demo', 'full'
FILTERS = {
    U: 'IntegratorDocsTest',
    D: 'OpenStudioCmsBundleTest|HandWiredKernelTest|BundleBootFillsTheLibraryTest|SiteMediaLibraryFillTest|FormThemesTest|PromptRetentionDaysTest|KernelVariantsTest|DefaultPageTest|MovedListenersTest',
    F: '',
}
M = []


def m(id, file, old, new, label, sides=(D,)):
    M.append((id, file, old, new, label, tuple(sides)))


# 1. The parameters the keys set.
m('OB-media', OB, "        $parameters->set(SymfonyServices::MEDIA_DIRECTORY, $config['media_directory']);\n", '', 'the media directory is not set')
for name, constant in [('docs', 'PAGE_DOCUMENT_DIRECTORY'), ('fonts', 'FONT_DIRECTORY'), ('icon', 'SITE_ICON_FILE'), ('countries', 'COUNTRIES'), ('themes', 'ADMIN_FORM_THEMES'), ('theme-dirs', 'THEME_DIRECTORIES'), ('theme-ns', 'THEME_NAMESPACE'), ('theme-looks', 'THEME_HEADING_LOOKS')]:
    m('OB-param-' + name, OB, re.search(r"^ +SymfonyServices::%s => .*\n" % constant, open(os.path.join(ROOT, OB)).read(), re.M).group(0), '', 'the parameter %s is not set' % constant)
m('OB-null', OB, 'if (null !== $value) {', 'if (true) {', 'a parameter nobody gave is set to null')
# 2. What reaches SymfonyServices::configure().
m('OB-core', OB, "        CoreServices::configure($services);\n", '', 'CoreServices is not loaded by loadExtension()')
m('OB-symfony', OB, "        SymfonyServices::configure($services, $config['sign_in_route'], self::site($config['site']), $config['page_controller'], $ai);\n", '', 'SymfonyServices is not loaded by loadExtension()')
m('OB-signin', OB, "SymfonyServices::configure($services, $config['sign_in_route'],", "SymfonyServices::configure($services, 'app_login',", 'the sign-in route is fixed')
m('OB-pagecontroller', OB, "self::site($config['site']), $config['page_controller'], $ai);", "self::site($config['site']), PageController::class, $ai);", 'the page controller key is ignored')
m('OB-site', OB, "self::site($config['site']), $config['page_controller']", 'new SiteConfiguration(), $config[\'page_controller\']', 'the site key is ignored')
m('OB-ai', OB, "$ai = isset($config['ai']) ? AiConfiguration::fromArray($config['ai']) : null;", '$ai = null;', 'the ai key is ignored')
m('OB-defaults', OB, "        $services->defaults()->autowire()->autoconfigure();\n", '', 'the services of the bundle are not autowired by default')
m('OB-fill-public', OB, "        $services->set(SiteMediaLibraryFill::class)->public();\n", '', 'the fill of the media library is not public')
# 3. The values of the site.
for name, old, new in [
    ('url', "siteUrl: $site['url'],", "siteUrl: '',"),
    ('minutes', "senderMinutes: $site['sender_minutes'],", 'senderMinutes: 60,'),
    ('item', "itemContentHook: $site['item_content_hook'],", 'itemContentHook: true,'),
    ('languages', "languages: $site['languages'],", "languages: [['locale' => 'en_US']],"),
    ('typography', "siteTypography: $site['typography'],", "siteTypography: '',"),
    ('name', "siteName: $site['name'],", "siteName: '',"),
    ('accessibility', "accessibilityCheckMode: $site['accessibility_check_mode'],", "accessibilityCheckMode: 'warn',"),
]:
    m('OB-site-' + name, OB, old, new, 'the site value %s is not transmitted' % name)
# 4. The defaults and the refusals of the tree.
m('OB-def-attempts', OB, "->integerNode('sender_attempts')->defaultValue(SenderRateLimit::DEFAULT_ATTEMPTS)", "->integerNode('sender_attempts')->defaultValue(7)", 'default of sender_attempts changed')
m('OB-def-item', OB, "->booleanNode('item_content_hook')->defaultTrue()", "->booleanNode('item_content_hook')->defaultFalse()", 'default of item_content_hook changed')
m('OB-def-ttl', OB, "->integerNode('cache_ttl')->defaultValue(3600)", "->integerNode('cache_ttl')->defaultValue(60)", 'default of cache_ttl changed')
m('OB-def-footer', OB, "->booleanNode('footer_menu_hook')->defaultFalse()", "->booleanNode('footer_menu_hook')->defaultTrue()", 'default of footer_menu_hook changed')
m('OB-def-controller', OB, "->defaultValue(PageController::class)", "->defaultValue(null)", 'default page controller changed')
m('OB-ref-media', OB, "->scalarNode('media_directory')\n                    ->isRequired()->cannotBeEmpty()", "->scalarNode('media_directory')\n                    ->isRequired()", 'an empty media directory is accepted')
m('OB-ref-heading', OB, "->enumNode('heading_check_mode')->values(['block', 'warn'])->defaultValue('warn')", "->scalarNode('heading_check_mode')->defaultValue('warn')", 'any heading check mode is accepted')
m('OB-ref-access', OB, "->enumNode('accessibility_check_mode')->values(['block', 'warn'])->defaultValue('warn')", "->scalarNode('accessibility_check_mode')->defaultValue('warn')", 'any accessibility check mode is accepted')
m('OB-ref-first', OB, "false === ($languages[0]['active'] ?? true)", 'false', 'a first language not offered is accepted')
m('OB-ref-nolang', OB, "->requiresAtLeastOneElement()\n                            ->defaultValue([[", '->defaultValue([[', 'no language is accepted')
m('OB-ref-notempty', OB, 'if ($notEmpty && [] === $value) {', 'if (false) {', 'an empty list of form themes or theme directories is accepted')
m('OB-ref-list', OB, 'if (!\\is_array($value) || !array_is_list($value)) {', 'if (!\\is_array($value)) {', 'a map is accepted for a list')
m('OB-ref-ai', OB, "AiConfiguration::fromArray($ai);\n\n                        return $ai;", 'return $ai;', 'the ai key is not checked by AiConfiguration')
m('OB-alias', OB, "protected string $extensionAlias = 'openstudio_cms';", "protected string $extensionAlias = '';", 'the alias is the one Symfony derives from the class name')
# 5. boot() and the routes.
m('OB-boot', OB, "        $fill();\n", '', 'boot() does not fill the media library')
m('BR-configure', BR, 'SymfonyRoutes::configure(new RoutingConfigurator($routes, $loader, __FILE__, basename(__FILE__), $this->env));', '', 'the loader of the type adds no route')
m('BR-supports', BR, 'return self::TYPE === $type;', 'return false;', 'the loader supports no type')
m('SS-loader', SS, "        $services->set(BundleRoutes::class)->tag('routing.loader');\n", '', 'the loader of the type is not a service')
m('SS-loader-exclude', SS, "                // Defined below: the loader of the type `openstudio_cms`, tagged by hand.\n                __DIR__.'/Routing/BundleRoutes.php',\n", '', 'the loader is not excluded from the load of the folder (defined below all the same)')
m('CS-exclude', CS, "                // The bundle class of a Symfony host, not a service (it registers them).\n                __DIR__.'/OpenStudioCmsBundle.php',\n", '', 'the bundle class is loaded as a service of the core')
m('SS-signin-arg', SS, "            ->arg('$signInRoute', $signInRoute);", "            ->arg('$signInRoute', 'nowhere');", 'the sign-in route is lost on the way to the access service', (D, F))
# 6. The demonstration host.
m('KER-bundle', KER, "        yield new OpenStudioCmsBundle();\n", '', 'the host does not register the bundle')
m('KER-routes', KER, "        $routes->import('.', BundleRoutes::TYPE);\n", '', 'the host does not import the routes of the bundle')
m('KER-themes', KER, "            $configuration['admin_form_themes'] = explode(',', self::variable('DEMO_FORM_THEMES'));\n", '', 'the form themes of the environment are not given')
m('KER-days', KER, "            $values['prompt_retention_days'] = (int) self::variable('DEMO_PROMPT_RETENTION_DAYS');\n", '', 'the days of the prompts are not given')
for name, old, new in [
    ('icon', "            'site_icon_file' => '%env(DEMO_SITE_ICON)%',\n", ''),
    ('probes', "['directories' => [\\dirname(__DIR__).'/templates/theme-probes', ", "['directories' => ["),
    ('heading', "                'heading_check_mode' => 'block',\n", ''),
    ('attempts', "                'sender_attempts' => 4,\n", ''),
    ('ttl', "                'cache_ttl' => 900,\n", ''),
    ('footer', "'footer_menu_hook' => '1' === self::variable('DEMO_FOOTER_MENU'),", "'footer_menu_hook' => false,"),
    ('typography', "'typography' => self::variable('DEMO_TYPOGRAPHY'),", "'typography' => '',"),
    ('german', "                    ['locale' => 'de_DE', 'code' => 'de', 'title' => 'Deutsch', 'active' => false],\n", ''),
    ('url', "'url' => 'none' === self::variable('DEMO_SITE_URL') ? '' : (self::variable('DEMO_SITE_URL') ?: 'https://demo.example'),", "'url' => 'https://demo.example',"),
]:
    m('KER-' + name, KER, old, new, 'the demonstration host loses %s' % name, (F,))
# 7. The documentation test.
m('DOC-key', OB, "                ->scalarNode('page_controller')", "                ->scalarNode('undocumented_key')->end()\n                ->scalarNode('page_controller')", 'a key of the tree that no page names', (U,))
m('DOC-page', CFG, '| `theme` | map | Every key below unset |', '| theme | map | Every key below unset |', 'the page stops naming a key of the tree', (U,))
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
    ids = [x[0] for x in M]
    dup = len(ids) - len(set(ids))
    for mutation in M:
        count = open(path(mutation[1]), encoding='utf-8').read().count(mutation[2])
        if count != 1:
            bad += 1
            print('NOT APPLYING %s: %d occurrences in %s' % (mutation[0], count, mutation[1]))
    keeps = [k for k in glob.glob(ROOT + '/**/*.keep', recursive=True) if '/vendor/' not in k]
    per_side = {s: sum(1 for x in M if s in x[5]) for s in (U, D, F)}
    print('mutations: %d (unit %d, demo %d, full %d), duplicate ids: %d, not applying: %d .keep left: %d' % (len(M), per_side[U], per_side[D], per_side[F], dup, bad, len(keeps)))
    return 0 if bad == 0 and not keeps and dup == 0 else 1


def sh(command, timeout=1500):
    return subprocess.run(LOCK + command, shell=True, cwd=HOST, capture_output=True, text=True, timeout=timeout)


def command(side):
    if side == U:
        return 'ddev exec ' + shlex.quote("vendor/bin/phpunit -c local/modules/TheliaCMS/phpunit.xml.dist --colors=never --filter '%s'" % FILTERS[U])
    flt = (' --filter \\"%s\\"' % FILTERS[side]) if FILTERS[side] else ''
    return "ddev exec -d /var/www/html/local/modules/TheliaCMS/demo 'DATABASE_URL=\"mysql://root:root@db:3306/cms_demo_test?serverVersion=10.11.0-MariaDB\" vendor/bin/phpunit --colors=never%s'" % flt.replace('\\"', '"')


def rename_cache(side):
    stamp = time.time_ns()
    if side in (D, F):
        # Only the live caches (`test`, `test-<variant>`): a renamed one holds a dot and is left as it is.
        sh("ddev exec 'for d in /tmp/openstudio-cms-demo/cache/test /tmp/openstudio-cms-demo/cache/test-* /tmp/openstudio-cms-demo/cache/hand-wired-test /tmp/openstudio-cms-demo/media; do case \"${d##*/}\" in *.*) continue;; esac; [ -e \"$d\" ] && mv \"$d\" \"$d.sab8a-%d\"; done; true'" % stamp)


def verdict(output):
    text = ANSI.sub('', output)
    failed = re.findall(r'^\d+\) (\S+)', text, re.M)
    summary = re.search(r'^(OK[^\n]*|Tests: [^\n]*)', text, re.M)
    if re.search(r'^OK \(', text, re.M) or re.search(r'^OK, but', text, re.M):
        return 'GREEN', [], summary.group(1) if summary else ''
    if failed or (summary and summary.group(1).startswith('Tests:')):
        return 'RED', failed, summary.group(1) if summary else ''
    return 'RED(no summary)', [], text.strip()[-200:].replace('\n', ' ')


def run_side(side, only, tag):
    name = os.path.join(ROOT, 'var/measure', 'sabotage-8a-%s%s.out' % (side, '.' + tag if tag else ''))
    selected = [x for x in M if side in x[5] and (not only or x[0] in only)]
    rename_cache(side)
    base = sh(command(side))
    state, _, summary = verdict(base.stdout + base.stderr)
    open(name, 'w').write('# side=%s filter=%s\nBASELINE\t%s\t%s\n' % (side, FILTERS[side], state, summary))
    if state != 'GREEN':
        print('baseline is not green: ' + summary + ' ' + (base.stdout + base.stderr)[-300:])
        return 1
    reds = greens = 0
    for mutation in selected:
        started = time.time()
        renamed = side in (D, F)
        apply(mutation)
        try:
            if renamed:
                rename_cache(side)
            result = sh(command(side))
        except subprocess.TimeoutExpired:
            result = None
        finally:
            restore_all()
            if renamed:
                rename_cache(side)
        state, failed, summary = ('RED(timeout)', [], '') if result is None else verdict(result.stdout + result.stderr)
        reds += state.startswith('RED')
        greens += not state.startswith('RED')
        line = '%s\t%s\t%s\t%s\t%s\t%ds' % (mutation[0], state, mutation[4], ' ; '.join(f.split('::')[-1] for f in failed[:6]), summary, time.time() - started)
        open(name, 'a').write(line + '\n')
        print(line, flush=True)
    open(name, 'a').write('TOTAL\tmutations=%d\tred=%d\tgreen=%d\n' % (len(selected), reds, greens))
    print('TOTAL %s: mutations=%d red=%d green=%d' % (side, len(selected), reds, greens))
    return 0


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('--check', action='store_true')
    parser.add_argument('--side', choices=[U, D, F])
    parser.add_argument('--only', default='')
    parser.add_argument('--tag', default='')
    args = parser.parse_args()
    if args.check:
        sys.exit(check())
    if not args.side:
        parser.error('--side or --check')
    if not HOST or not os.path.isdir(HOST):
        parser.error('the suites run in the Thelia host: set CMS_HOST_DIR to its directory (got %r)' % HOST)
    sys.exit(run_side(args.side, [x for x in args.only.split(',') if x], args.tag))


if __name__ == '__main__':
    main()

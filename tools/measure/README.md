# Measure tools

Scripts and probes used to measure a lot of the standalone bundle work. Nothing here runs in the CI, in a
PHPUnit suite or in a Thelia install: they are run by hand. The PHP probes are stored with the suffix `.php.txt` so
that no tool of the repository (PHPStan, php-cs-fixer, PHPUnit, the Thelia scan of the module for `#[Route]`) reads
them; a probe is copied under its real name for a run and removed after.

## `boundary.py`

What it measures: how much of the root folders of the module (the Thelia adapter) names the host. Each PHP file is
`direct` (names `Thelia\`, `Propel\`, a generated model, a `THELIA_*` constant or `DS`), `via` (names no host but
reaches a direct file through adapter files) or `free`. Files counted are those git tracks or would track, minus
`Tests/`, `demo/`, `src/`, `vendor/`, `var/`, `docs/` and the root tool files.

```shell
python3 -B tools/measure/boundary.py [<repository root>] > var/measure/boundary-<label>.out
```

Run it on a base commit and on the working tree, and compare the totals line and the folder rows.

Does not prove: that a `free` file is free of runtime coupling (a service looked up by name, a global, a template
function of the host); it reads names, not behaviour. A comment mentioning the host is ignored; a string that builds
a host class name is not seen.

## `sabotage-6f2.py`

What it measures: whether a suite goes red when the code it covers is broken. Each mutation is a text replaced once in
one file; the filtered suite of a side (`thelia`, `demo`, `unit`) runs, then the file is restored (a `.keep` copy is
put back at exit and on a signal). The baseline must be green first. It is the model of a campaign: its mutations are
those of lot 6F2, and a later lot copies the script and replaces the mutation table and the suites.

```shell
python3 -B tools/measure/sabotage-6f2.py --check
CMS_HOST_DIR=<host dir> python3 -B tools/measure/sabotage-6f2.py --side thelia|demo|unit [--set narrow|wide] [--only <id>,<id>] [--tag <tag>]
python3 -B tools/measure/sabotage-6f2.py --side unit --host <host dir>
```

`<host dir>` is the directory of the Thelia install (a DDEV project) in which the bundle is linked at
`local/modules/TheliaCMS`; the suites run through `ddev exec` there. `--check` needs no host: it only verifies that
every old text exists exactly once and that no `.keep` is left. Results go to `var/measure/sabotage-6f2-<side>[.<tag>].out`.

Run one side at a time: the sides share the test database and the caches. Never run it while another run or a
development session uses the same tree: it edits production files for the length of a run (an interrupted run
leaves the `.keep` copies the `--check` command lists).

Does not prove: that the mutations are the ones that matter. A red mutation shows the suite sees that change, a green
one shows a hole; a mutation not written is not measured. The demo side uses the database of the demonstration host as
the DDEV default configures it.

## `sabotage-6f3.py`

The same campaign for lot 6F3 (the component screens, their add-to-page form and the signed component preview), with
the same options and the same rules. Its journal also carries the set when it is not `narrow`
(`var/measure/sabotage-6f3-<side>[.wide][.<tag>].out`), so a `--set wide` run never overwrites the narrow journal of
the same tag. Some mutations are equivalent on one host only and stay green there: the generator guards of the
templates on Thelia (every Thelia install has the generator route), the locale reads on the demo (a Symfony request
carries a bare `en`); the other host sees them red.

## `probes/<lot>/*.php.txt`

What they measure: the number of SQL statements of a whole request on each screen of a lot (Propel's connection in
debug mode counts what it runs, `CountsStatements`), after a warm-up GET so the static caches are as in any later
request. `probes/6f2/` covers the content editor, `probes/6f3/` the component screens and the add-to-page form.

To run one, from the root of the repository:

```shell
mkdir -p Tests/Integration/Probe
cp tools/measure/probes/6f3/ZzComponentProbeTest.php.txt Tests/Integration/Probe/ZzComponentProbeTest.php
# run it alone, from the host directory, with the integration command of .claude/CLAUDE.md and --filter ZzComponentProbeTest
rm -r Tests/Integration/Probe
```

Remove the copy after the run: a probe left in `Tests/` is picked up by the integration suite and by PHPStan and
php-cs-fixer. A probe writes its figures to STDERR (`PROBE <what>: <count> (status <code>)`) and asserts the status of each request, nothing about the counts. The 6F3 probe posts to `admin.cms.components.site.generate`, a Thelia-only route: it runs on the Thelia host, not on the demo.

Does not prove: a time or a budget. The count is of statements, not of milliseconds, and it holds for the data of the
fixtures and for the request as written; a probe is rewritten when a screen changes, and the figures go to the plan of
the lot, not here.

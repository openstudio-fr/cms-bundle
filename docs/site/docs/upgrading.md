# Upgrading

Changes that ask something of an integrator, newest first. There is no release of the bundle yet: entries go under "Unreleased" and are grouped by release from the first tagged pre-release (step 8).

This page is not the changelog of the Thelia module (`CHANGELOG.md`), which describes TheliaCMS releases for Thelia shops.

## How an entry is written

- One entry per change you must act on: a route, a parameter, a port, a Twig function, a payload, a required package, a renamed class or service tag.
- Start with what to do, then what changed. Name things as the code does.
- Link the page of this site that describes the new state.
- Added in the same pull request as the change.

Example:

```markdown
- Set the new parameter `openstudio_cms.example_directory` if your files are not under the media
  directory. The default is `{media_directory}/example`. See [Configuration](configuration.md).
```

## Unreleased

No entry yet.

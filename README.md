# Daniel Schulz's Portfolio Website

[![Test Status](../../actions/workflows/ci-tests.yml/badge.svg)](../../actions/workflows/ci-tests.yml)
[![license badge](https://img.shields.io/badge/license-MIT-green.svg)](LICENSE)

## Development

Start the local PHP 8.5 environment with DDEV:

```bash
ddev start
```

The website is then available at <https://daniel-schulz.ddev.site>. Run the
test suite in the project runtime with:

```bash
ddev exec vendor/bin/phpunit
```

## Game builds

Both builders use the server's `data/builds` directory.
`WebGLInfoBuilder` lists branches with a `<project>/<branch>/index.html`
through the `/api/webgl` XML asset. The `/pages/webgl-build` fragment renders
the selected project and branch.

### SnowGlobe APKs

The sitemap maps `/Games/<project>/Builds` to the `/api/build` asset and
selects the project from the game name.

The [SnowGlobe page](https://daniel-schulz.ddev.site/Games/SnowGlobe/) is unlisted.
Anyone with the [build index URL](https://daniel-schulz.ddev.site/Games/SnowGlobe/Builds)
can download the listed APKs.

Place builds in `data/builds/SnowGlobe/<branch>/<version>.apk`. Branch names
may contain slashes. The version is the commit hash (7 to 64 hexadecimal digits).

The JSON index maps each branch name to an array of builds sorted by
`modifiedAt` (UTC), newest first. An empty index returns `{}`. For example,
`main[0]` contains the latest main build with `version`, `sizeBytes`,
`modifiedAt`, and an absolute `downloadUrl`.

Follow `downloadUrl` to download the APK directly from Farah, or request
`/Games/SnowGlobe/Builds?branch=main&version=<version>`. Supplying only
one selector returns HTTP 400. An unknown pair returns HTTP 404.

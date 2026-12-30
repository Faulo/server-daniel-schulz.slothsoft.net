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
through the existing `/api/build` XML asset. The `/Builds/<project>/<branch>/`
page still expects the Unity loader and related files at their relative URLs.

### SnowGlobe APKs

`APKInfoBuilder` reads the project name from its entry in `assets/manifest.xml`.

The [SnowGlobe page](https://daniel-schulz.ddev.site/Games/SnowGlobe/) is unlisted.
Anyone with the [build index URL](https://daniel-schulz.ddev.site/Games/SnowGlobe/Builds)
can download the listed APKs.

Place builds in `data/builds/SnowGlobe/<branch>/<commit>.apk`. Branches may
contain slashes. The filename accepts 7 to 64 hexadecimal digits before `.apk`.
The index returns a JSON array, newest modification first, or `[]` when empty.
Each entry includes `branch`, `commit`, `filename`, `sizeBytes`, `modifiedAt`
(UTC), `sha256`, and an absolute `downloadUrl`. The server also reads `abis`,
`unityVersion`, `scriptingBackend`, `configuration`, and `buildGuid` when available.

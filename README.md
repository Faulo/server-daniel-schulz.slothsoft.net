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

Both builders use the server's `data/builds` directory. Put the complete Unity
WebGL export in `<project>/<branch>/html/`, alongside the branch's APKs.
`WebGLInfoBuilder` lists branches with a readable `html/index.html` through
the `/api/webgl` XML asset, even when the branch has no downloads.

The **Play in browser** section on `/Games/<project>/` links to the unlisted
`/Games/<project>/WebGL/<branch>/` player pages, such as
[SnowGlobe main](https://daniel-schulz.ddev.site/Games/SnowGlobe/WebGL/main/).
Each link shows the Unity product version when available and the UTC
modification time of the branch's `html/index.html`.
The `/WebGL/` directory under each game redirects to the game page.
The `/pages/webgl-build` fragment
renders the selected export. The module's `/webgl/<project>/<branch>/` asset
path serves files from that branch's `html/` directory.

### SnowGlobe builds

The sitemap maps `/Games/<project>/Builds` to the `/api/build` asset and
selects the project from the game name.

The [SnowGlobe page](https://daniel-schulz.ddev.site/Games/SnowGlobe/) is unlisted.
Anyone with the [build index URL](https://daniel-schulz.ddev.site/Games/SnowGlobe/Builds)
can download the listed files.

Place builds in `data/builds/SnowGlobe/<branch>/<file>`. Every readable regular
file directly inside a branch directory is downloadable, including files
without an extension. The download index ignores files at the project root,
deeper files (including WebGL exports), and symlinks.

The version is the filename without its last extension. For example,
`main/preview.apk` has branch `main` and version `preview`. If that version
is empty or ambiguous, the index uses the full filename.

The JSON index maps each branch name to an array of builds sorted by
`modifiedAt` (UTC), newest first. An empty index returns `{}`. For example,
`main[0]` contains the latest main build with `version`, `sizeBytes`,
`modifiedAt`, and an absolute `downloadUrl`.

The **Latest APKs** section links to the latest file on each nonempty branch
and shows its version from the JSON index, file size and UTC modification time.
The [main download](https://daniel-schulz.ddev.site/Games/SnowGlobe/Builds?branch=main)
serves the same file as `main[0]`. Modification times are compared in seconds.
Ties are resolved by ascending version string.

For a specific build, follow its `downloadUrl` or request
`/Games/SnowGlobe/Builds?branch=main&version=<version>`. A version without
a branch returns HTTP 400. An unknown branch or version returns HTTP 404.

The `/pages/game` fragment reads `version` and `modifiedAt` from `/api/webgl`
for the selected project. The `xml` stream of `/api/build` supplies the APK
links and their `version`, `sizeBytes` and `modifiedAt` attributes. The default
stream remains the JSON index.

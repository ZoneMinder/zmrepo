# zmrepo

The front page of [zmrepo.zoneminder.com](https://zmrepo.zoneminder.com). It needs PHP 8.1 or later and nothing else.

## How it stays up to date

The page reads the package folders on each visit, so a new build, release or distro shows up without a change here.

| What you see | Where it comes from |
| --- | --- |
| Stable version | The newest `debian/release-*` folder with packages in it |
| Development version | `debian/master` and `rpm/master` |
| Ubuntu and Debian releases | Folders with packages, for releases that are still supported. The dates come from `/usr/share/distro-info`, which the `distro-info-data` package updates, or from `data/` if that isn't installed. |
| Fedora and Enterprise Linux releases | Folders under `rpm/` with a `repodata/repomd.xml` |

If a distro's development build falls a week behind the newest one, the page says so. After 30 days it drops that build.

The `proposed-*` folders hold builds of a release branch between releases. The page lists them under "All packages" as unreleased fixes and doesn't offer them in the picker.

Fedora and Enterprise Linux users get stable packages from RPM Fusion until `rpm/release-*` has some.

`packages.php` gives the same list as JSON, for other sites to use.

Edit `lib/packages.php` if the folder layout changes, or if a distro needs an extra command before it can install ZoneMinder. Enterprise Linux 8 needs a newer PHP, for example.

## Try it

`ZMREPO_ROOT` is the folder that holds `debian/` and `rpm/`. The default is the folder this page is in.

```bash
php tests/packages_test.php
ZMREPO_ROOT=/path/to/packages php -S 127.0.0.1:8099 tests/router.php
```

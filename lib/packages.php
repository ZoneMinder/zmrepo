<?php
/**
 * Works out what this repository offers by reading its package folders, so
 * the page needs no edit when a build, a release or a distro is added.
 *
 *   debian/<branch>/<codename>/zoneminder_<version>_<arch>.deb
 *   rpm/<branch>/<el|fedora>/<release>/<arch>/zoneminder-<version>-*.rpm
 *
 * <branch> is "master" for development builds and "release-<x.y>" for stable
 * ones. The newest release branch with packages in it is the stable one.
 */

const ZMREPO_URL = 'https://zmrepo.zoneminder.com';
const DAY = 86400;
/** A development build this far behind the newest one gets a warning. */
const LATE_AFTER = 7 * DAY;
/** ... and this far behind, the distro is no longer built, so it's not listed. */
const GONE_AFTER = 30 * DAY;

/** The newest ZoneMinder package per architecture in one folder. */
function newest_packages(string $dir, string $pattern): array {
  $found = [];
  foreach (is_dir($dir) ? scandir($dir) : [] as $file) {
    if (!preg_match($pattern, $file, $m)) continue;
    // Nightly versions carry their date. A release has only the file's.
    $built = preg_match('/[~.](20\d{6})\./', $file, $d)
      ? strtotime($d[1] . ' UTC') : filemtime("$dir/$file");
    $new = ['version' => $m['version'], 'built' => $built, 'file' => $file];
    $old = $found[$m['arch']] ?? null;
    if (!$old || (version_compare($new['version'], $old['version']) ?: $built <=> $old['built']) > 0) {
      $found[$m['arch']] = $new;
    }
  }
  ksort($found);
  return $found;
}

/** One distro's packages in one branch, or null if it has none to install. */
function deb_channel(string $root, string $branch, string $codename): ?array {
  $path = "debian/$branch/$codename";
  if (!is_file("$root/$path/Release")) return null;
  $files = newest_packages("$root/$path",
    '/^zoneminder_(?<version>\d+\.\d+\.\d+)[^_]*_(?<arch>[a-z0-9]+)\.deb$/');
  return channel($files, array_fill_keys(array_keys($files), $path));
}

function rpm_channel(string $root, string $branch, string $family, string $release): ?array {
  $files = $paths = [];
  foreach (glob("$root/rpm/$branch/$family/$release/*", GLOB_ONLYDIR) as $dir) {
    $arch = basename($dir);
    if (!is_file("$dir/repodata/repomd.xml")) continue;   // dnf can't use it
    $new = newest_packages($dir,
      '/^zoneminder-(?<version>\d+\.\d+\.\d+)-.*\.(?<arch>' . preg_quote($arch, '/') . ')\.rpm$/');
    if ($new) {
      $files += $new;
      $paths[$arch] = "rpm/$branch/$family/$release/$arch";
    }
  }
  return channel($files, $paths);
}

function channel(array $files, array $paths): ?array {
  if (!$files) return null;
  $newest = array_reduce($files, fn($a, $b) =>
    !$a || version_compare($b['version'], $a['version']) > 0 ? $b : $a);
  $urls = [];
  foreach ($files as $arch => $f) {
    $urls[$arch] = ZMREPO_URL . "/{$paths[$arch]}/" . rawurlencode($f['file']);
  }
  return [
    'source' => 'zmrepo',
    'version' => $newest['version'],
    // The oldest architecture, so one that stopped building shows up.
    'built' => min(array_column($files, 'built')),
    'packages' => $urls,
  ];
}

/** Debian's and Ubuntu's release numbers and end-of-support dates. */
function distro_info(string $distro, array $dirs): array {
  foreach ($dirs as $dir) {
    if (!is_readable("$dir/$distro.csv")) continue;
    $lines = array_filter(file("$dir/$distro.csv", FILE_IGNORE_NEW_LINES));
    $header = str_getcsv(array_shift($lines), ',', '"', '');
    $info = [];
    foreach ($lines as $line) {
      $row = str_getcsv($line, ',', '"', '');
      $row = array_combine($header, array_pad(array_slice($row, 0, count($header)), count($header), ''));
      $info[$row['series']] = [
        'number' => strtok($row['version'], ' '),
        'lts' => str_contains($row['version'], 'LTS'),
        'released' => $row['release'],
        // Debian's volunteers keep fixing a release after its own team stops.
        'ends' => ($distro === 'debian' ? ($row['eol-lts'] ?? '') : '') ?: $row['eol'],
      ];
    }
    return $info;
  }
  return [];
}

function scan_repository(string $root, ?int $now = null, ?array $info_dirs = null): array {
  $now ??= time();
  $info_dirs ??= ['/usr/share/distro-info', dirname(__DIR__) . '/data'];
  $today = gmdate('Y-m-d', $now);

  // The newest release branch that has a package for anyone.
  $series = array_map(fn($d) => substr(basename($d), 8), glob("$root/debian/release-*", GLOB_ONLYDIR));
  usort($series, fn($a, $b) => version_compare($b, $a));
  $stable = null;
  foreach ($series as $s) {
    if (glob("$root/debian/release-$s/*/zoneminder_*.deb")) { $stable = "release-$s"; break; }
  }

  $systems = [];
  foreach (['ubuntu' => 'Ubuntu', 'debian' => 'Debian'] as $distro => $family) {
    foreach (distro_info($distro, $info_dirs) as $codename => $d) {
      if (!$d['released'] || $d['released'] > $today || ($d['ends'] && $d['ends'] < $today)) continue;
      $systems[] = [
        'id' => $codename, 'family' => $distro, 'name' => "$family {$d['number']}", 'number' => $d['number'], 'lts' => $d['lts'],
        'channels' => [
          'stable' => $stable ? deb_channel($root, $stable, $codename) : null,
          'development' => deb_channel($root, 'master', $codename),
        ],
      ];
    }
  }
  foreach (['fedora' => 'Fedora', 'el' => 'Enterprise Linux'] as $family => $name) {
    $releases = array_unique(array_map('basename', array_merge(
      glob("$root/rpm/master/$family/*", GLOB_ONLYDIR),
      $stable ? glob("$root/rpm/$stable/$family/*", GLOB_ONLYDIR) : [])));
    foreach ($releases as $n) {
      if (!ctype_digit($n)) continue;
      $systems[] = [
        'id' => "$family$n", 'family' => $family, 'name' => "$name $n", 'number' => $n,
        'channels' => [
          'stable' => $stable ? rpm_channel($root, $stable, $family, $n) : null,
          'development' => rpm_channel($root, 'master', $family, $n),
        ],
      ];
    }
  }

  $newest = 0;
  foreach ($systems as $s) $newest = max($newest, $s['channels']['development']['built'] ?? 0);
  foreach ($systems as &$s) {
    if ($dev = &$s['channels']['development']) {
      $behind = $newest - $dev['built'];
      if ($behind > GONE_AFTER) $dev = null;
      else $dev['late'] = $behind > LATE_AFTER;
    }
    unset($dev);
    // Stable rpms come from RPM Fusion until this repository has its own.
    if (in_array($s['family'], ['fedora', 'el']) && !$s['channels']['stable'] && $s['channels']['development']) {
      $s['channels']['stable'] = ['source' => 'rpmfusion'];
    }
    $s['channels'] = array_filter($s['channels']);
  }
  unset($s);
  $systems = array_values(array_filter($systems, fn($s) => $s['channels']));
  usort($systems, fn($a, $b) => version_compare($b['number'], $a['number']));

  $latest = function (string $channel) use ($systems) {
    $v = array_filter(array_map(fn($s) => $s['channels'][$channel]['version'] ?? null, $systems));
    usort($v, 'version_compare');
    return end($v) ?: null;
  };
  return [
    'latest' => ['stable' => $latest('stable'), 'development' => $latest('development')],
    'stable_branch' => $stable,
    'systems' => $systems,
  ];
}

/** The branches that hold a package, for people who want to browse. */
function package_folders(string $root): array {
  $folders = [];
  foreach (['debian' => '*/zoneminder*.deb', 'rpm' => '*/*/*/zoneminder*.rpm'] as $kind => $files) {
    foreach (glob("$root/$kind/*", GLOB_ONLYDIR) as $dir) {
      $branch = basename($dir);
      if (preg_match('/^(master|(proposed|release)-[\d.]+)$/', $branch) && glob("$dir/$files")) $folders[] = [$kind, $branch];
    }
  }
  return $folders;
}

/**
 * The commands that add the repository and install ZoneMinder. Only the last
 * may ask a question, or it would swallow the rest of a paste.
 */
function install_commands(array $system, string $channel, ?string $stable_branch): string {
  $url = ZMREPO_URL;
  $key = "$url/debian/archive-keyring.gpg";
  $branch = $channel === 'stable' ? $stable_branch : 'master';
  $n = $system['number'];

  if (in_array($system['family'], ['ubuntu', 'debian'])) {
    return <<<SH
    sudo apt install -y curl
    sudo install -d /etc/apt/keyrings
    curl -fsSL $key |
      sudo tee /etc/apt/keyrings/zoneminder.asc >/dev/null
    echo "deb [signed-by=/etc/apt/keyrings/zoneminder.asc] $url/debian/$branch {$system['id']}/" |
      sudo tee /etc/apt/sources.list.d/zoneminder.list
    sudo apt update
    sudo apt install zoneminder
    SH;
  }

  $sh = '';
  if ($system['family'] === 'el') {
    $sh .= "sudo dnf install -y epel-release dnf-plugins-core\n"
      . 'sudo dnf config-manager --set-enabled ' . ($n === '8' ? 'powertools' : 'crb') . "\n";
    if ($n === '8') $sh .= "sudo dnf module enable -y php:8.2\n";
  }
  $sh .= "sudo dnf install -y https://mirrors.rpmfusion.org/free/{$system['family']}/rpmfusion-free-release-$n.noarch.rpm\n";
  if ($system['channels'][$channel]['source'] === 'zmrepo') {
    $sh .= <<<SH
    sudo tee /etc/yum.repos.d/zoneminder.repo <<'END'
    [zoneminder]
    name=ZoneMinder $channel builds
    baseurl=$url/rpm/$branch/{$system['family']}/$n/\$basearch/
    gpgcheck=1
    gpgkey=$key
    END

    SH;
  }
  return $sh . 'sudo dnf install zoneminder';
}

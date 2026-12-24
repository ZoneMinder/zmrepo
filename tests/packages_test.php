<?php
// Run with: php tests/packages_test.php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../lib/packages.php';

$root = sys_get_temp_dir() . '/zmrepo-test-' . getmypid();
$info = "$root/info";
$now = strtotime('2026-12-24 12:00 UTC');
$failed = 0;

function put(string $path, string $body = '', ?string $date = null): void {
  @mkdir(dirname($path), 0777, true);
  file_put_contents($path, $body);
  if ($date) touch($path, strtotime("$date UTC"));
}
function deb(string $branch, string $codename, string $version, string $arch = 'amd64', string $date = '2026-10-05'): void {
  global $root;
  put("$root/debian/$branch/$codename/Release");
  put("$root/debian/$branch/$codename/zoneminder_{$version}_$arch.deb", '', $date);
}
function rpm(string $dir, string $version, bool $index = true): void {
  global $root;
  put("$root/rpm/$dir/zoneminder-$version." . basename($dir) . '.rpm');
  if ($index) put("$root/rpm/$dir/repodata/repomd.xml");
}
function check(string $what, $got, $want): void {
  global $failed;
  if ($got === $want) { echo "ok    $what\n"; return; }
  $failed++;
  echo "FAIL  $what\n      got  ", json_encode($got), "\n      want ", json_encode($want), "\n";
}
function scan(): array {
  global $root, $now, $info;
  $repo = scan_repository($root, $now, [$info]);
  $repo['systems'] = array_column($repo['systems'], null, 'id');
  return $repo;
}

put("$info/ubuntu.csv", "version,codename,series,created,release,eol,eol-server\n"
  . "20.04 LTS,F,focal,2019-10-17,2020-04-23,2025-05-29\n24.04 LTS,N,noble,2023-10-12,2024-04-25,2029-05-31\n"
  . "26.10,S,stonking,2026-04-24,2026-10-15,2027-07-15\n27.04,T,tenacious,2026-10-16,2027-04-22,2028-01-20\n");
put("$info/debian.csv", "version,codename,series,created,release,eol,eol-lts\n"
  . "12,B,bookworm,2021-08-14,2023-06-10,2026-06-10,2028-06-30\n13,T,trixie,2023-06-10,2025-08-09,2028-08-09,2030-06-30\n,Sid,sid,1993-08-16\n");

deb('release-1.36', 'noble', '1.36.38+noble1');
deb('release-1.38', 'noble', '1.38.6+noble1');
deb('release-1.38', 'noble', '1.38.10+noble1', 'amd64', '2026-12-01');
deb('release-1.38', 'noble', '1.38.10+noble1', 'arm64', '2026-12-02');
deb('master', 'noble', '1.39.9~20261223.1.1.1-noble1');
deb('master', 'noble', '1.39.62~20261224.1.1.1-noble1');
deb('master', 'focal', '1.39.62~20261224.1.1.1-focal1');
deb('master', 'tenacious', '1.39.62~20261224.1.1.1-tenacious1');
deb('master', 'bookworm', '1.39.62~20261224.1.1.1-bookworm1');
deb('master', 'stonking', '1.39.58~20261201.1.1.1-stonking1');
deb('master', 'trixie', '1.39.40~20261101.1.1.1-trixie1');
mkdir("$root/debian/release-1.40/noble", 0777, true);
rpm('master/el/9/x86_64', '1.39.62-0.20261224.33.1.1.el9');
rpm('master/fedora/46/x86_64', '1.39.62-0.20261224.33.1.1.fc46');
rpm('master/fedora/44/x86_64', '1.39.62-0.20261224.33.1.1.fc44', false);

$repo = scan();
$sys = $repo['systems'];
check('1.38.10 is newer than 1.38.6', $repo['latest'], ['stable' => '1.38.10', 'development' => '1.39.62']);
check('a release branch with no packages is not the stable one', $repo['stable_branch'], 'release-1.38');
check('every architecture is listed', array_keys($sys['noble']['channels']['stable']['packages']), ['amd64', 'arm64']);
check('package links work with ~ and + in the name', $sys['noble']['channels']['development']['packages']['amd64'],
  'https://zmrepo.zoneminder.com/debian/master/noble/zoneminder_1.39.62~20261224.1.1.1-noble1_amd64.deb');
check('a distro past its end date is hidden', isset($sys['focal']), false);
check('an unreleased distro is hidden', isset($sys['tenacious']), false);
check('long-term releases are marked', [$sys['noble']['lts'], $sys['stonking']['lts']], [true, false]);
check('Debian counts until long-term support ends', isset($sys['bookworm']), true);
check('a build that stopped recently gets a warning', $sys['stonking']['channels']['development']['late'], true);
check('a current build gets none', $sys['noble']['channels']['development']['late'], false);
check('a build that stopped over a month ago is hidden', isset($sys['trixie']), false);
check('a new Fedora appears by itself', $sys['fedora46']['name'], 'Fedora 46');
check('an rpm folder dnf cannot use is hidden', isset($sys['fedora44']), false);
check('stable rpms come from RPM Fusion', $sys['el9']['channels']['stable'], ['source' => 'rpmfusion']);
mkdir("$root/rpm/release-1.38/el/9/x86_64", 0777, true);
check('empty folders are not offered for browsing', package_folders($root),
  [['debian', 'master'], ['debian', 'release-1.36'], ['debian', 'release-1.38'], ['rpm', 'master']]);
rpm('release-1.38/el/9/x86_64', '1.38.10-0.20261201.0.el9');
$repo = scan();
check('until this repository has its own', $repo['systems']['el9']['channels']['stable']['version'], '1.38.10');
$cmd = install_commands($repo['systems']['el9'], 'stable', $repo['stable_branch']);
check('and the commands follow', str_contains($cmd, 'baseurl=https://zmrepo.zoneminder.com/rpm/release-1.38/el/9/$basearch/'), true);
deb('release-1.40', 'noble', '1.40.0+noble1');
check('a new stable series takes over', scan()['latest']['stable'], '1.40.0');
check('an empty repository is not an error', scan_repository("$root/none", $now, [$info])['systems'], []);

exec('rm -rf ' . escapeshellarg($root));
echo $failed ? "\n$failed failed\n" : "\nAll passed\n";
exit($failed ? 1 : 0);

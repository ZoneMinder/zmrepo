<?php
require __DIR__ . '/lib/packages.php';

$root = getenv('ZMREPO_ROOT') ?: __DIR__;
$repo = scan_repository($root);
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES);

$families = ['ubuntu' => 'Ubuntu', 'debian' => 'Debian', 'fedora' => 'Fedora', 'el' => 'RHEL, Rocky, Alma'];
$channels = ['stable' => 'Stable', 'development' => 'Development'];

// The choice is in the address, so a link to it can be shared. Anything not
// on offer falls back to a system that is.
$systems = array_column($repo['systems'], null, 'id');
$lts = array_filter($systems, fn($s) => !empty($s['lts']) && isset($s['channels']['stable']));
$wanted = is_string($_GET['system'] ?? null) ? $_GET['system'] : '';
$system = $systems[$wanted] ?? reset($lts) ?: reset($systems);
$channel = ($_GET['channel'] ?? '') === 'development' ? 'development' : 'stable';
if ($system && !isset($system['channels'][$channel])) $channel = array_key_first($system['channels']);
$link = fn($id, $ch) => '?' . $h(http_build_query(['system' => $id, 'channel' => $ch])) . '#install';
$folders = package_folders($root);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Install ZoneMinder: packages for Ubuntu, Debian, Fedora and EL</title>
  <meta name="description" content="Signed ZoneMinder packages for Ubuntu, Debian, Fedora and Enterprise Linux.">
  <link rel="icon" href="/favicon.ico">
  <link rel="stylesheet" href="/css/zmrepo.css">
  <script src="/js/zmrepo.js" defer></script>
</head>
<body>
<header class="top">
  <a class="brand" href="https://zoneminder.com/"><img src="/img/logo.svg" alt="" width="42" height="27"><b>ZoneMinder</b></a>
  <nav>
    <a href="#install">Install</a>
    <a href="#packages">All packages</a>
    <a href="#key">Signing key</a>
    <a href="#help">Help</a>
  </nav>
</header>
<div class="strip"><div class="in">
  <h1>Install ZoneMinder</h1>
  <p>Signed packages for Ubuntu, Debian, Fedora and Enterprise Linux.</p>
</div></div>

<main class="in">
<section id="install">
<?php if (!$system): ?>
  <h2>No packages found</h2>
  <p>This page could not read the package folders. You can still <a href="/debian/">browse the Debian and Ubuntu packages</a> or <a href="/rpm/">the Fedora and EL packages</a>.</p>
<?php else: $offer = $system['channels'][$channel]; ?>
  <h2>Which system do you run?</h2>
  <div class="families">
<?php foreach ($families as $family => $name):
    $list = array_filter($systems, fn($s) => $s['family'] === $family);
    if (!$list) continue; ?>
    <div class="family">
      <img src="/img/<?= $family ?>.png" alt="" height="44">
      <h3><?= $h($name) ?></h3>
      <ul>
<?php foreach ($list as $s): ?>
        <li><a href="<?= $link($s['id'], $channel) ?>" aria-label="<?= $h($s['name']) ?>"<?= $s['id'] === $system['id'] ? ' aria-current="true"' : '' ?>><?= $h($s['number']) ?></a></li>
<?php endforeach ?>
      </ul>
    </div>
<?php endforeach ?>
  </div>

  <h2>Which version do you want?</h2>
  <div class="channels">
<?php foreach ($channels as $id => $name): if (!isset($system['channels'][$id])) continue;
    $version = $system['channels'][$id]['version'] ?? null; ?>
    <a href="<?= $link($system['id'], $id) ?>"<?= $id === $channel ? ' aria-current="true"' : '' ?>><?= $name, $version ? ', ' . $h($version) : '' ?></a>
<?php endforeach ?>
  </div>

<?php if (!empty($offer['late'])): ?>
  <p class="warning">The last development build for <?= $h($system['name']) ?> was on <?= gmdate('j F Y', $offer['built']) ?>. Newer builds are available for other systems.</p>
<?php endif ?>
  <div class="commands">
    <div class="bar">
      <h3><?= $h($system['name']), ', ', strtolower($channels[$channel]) ?></h3>
      <button type="button" data-copy hidden>Copy commands</button>
    </div>
    <pre tabindex="0"><code><?= $h(install_commands($system, $channel, $repo['stable_branch'])) ?></code></pre>
    <div class="notes">
<?php if ($offer['source'] === 'rpmfusion'): ?>
      <p>Stable packages for Fedora and Enterprise Linux come from <a href="https://rpmfusion.org/">RPM Fusion</a>, which decides when to update them.</p>
<?php elseif ($channel === 'development'): ?>
      <p>Built <?= gmdate('j F Y', $offer['built']) ?> for <?= $h(implode(' and ', array_keys($offer['packages']))) ?>. Development builds can change every night, so back up your database first.</p>
<?php else: ?>
      <p>Released <?= gmdate('j F Y', $offer['built']) ?> for <?= $h(implode(' and ', array_keys($offer['packages']))) ?>.</p>
<?php endif ?>
      <p>Then follow the README in <code><?= in_array($system['family'], ['ubuntu', 'debian']) ? '/usr/share/doc/zoneminder/' : '/usr/share/doc/zoneminder-common/' ?></code> to finish the setup.</p>
    </div>
  </div>
<?php endif ?>
</section>

<section id="packages">
  <h2>All packages</h2>
  <p>Browse the folders to download one file or find an older build.</p>
  <ul class="folders">
<?php foreach ($folders as [$kind, $branch]): ?>
    <li><a href="/<?= $kind, '/', $h($branch) ?>/"><?= $kind === 'debian' ? 'Debian and Ubuntu' : 'Fedora and EL', ', ',
      $h(match (true) {
        $branch === 'master' => 'development',
        str_starts_with($branch, 'proposed-') => 'unreleased ' . substr($branch, 9) . ' fixes',
        default => str_replace('-', ' ', $branch),
      }) ?></a></li>
<?php endforeach ?>
  </ul>
  <p>Other pages can read the same list from <a href="/packages.php">packages.php</a>.</p>
</section>

<section id="key">
  <h2>Signing key</h2>
  <p>The commands above download <a href="/debian/archive-keyring.gpg">the key</a> for you. Its fingerprint is:</p>
  <p><code>E148 DCEB F909 19B4 9C68  F056 A8C6 70C8 6F88 B031</code></p>
</section>

<section id="help">
  <h2>Help</h2>
  <p>Read the <a href="https://zoneminder.readthedocs.io/en/latest/installationguide/">installation guide</a>, ask on the <a href="https://forums.zoneminder.com/">forums</a>, or use the <a href="https://hub.docker.com/r/zoneminder/zoneminder">Docker images</a> if your system isn't listed.</p>
</section>
</main>
</body>
</html>

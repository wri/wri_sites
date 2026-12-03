<?php

/**
 * @file
 * Diffs composer.lock between origin/main and origin/develop for WRI sites.
 *
 * Usage: php diff_sites.php <outdir> <site> [<site> ...]
 * Sites are folder names under ~/Sites (e.g. wri-africa). Writes
 * <outdir>/<site>.json ({package: [main_version, develop_version]}),
 * <outdir>/submods.tsv, and prints a cross-site summary of changed packages.
 */

const PREFIXES = ['drupal/', 'wri/', 'thinkshout/'];
// Not modules; omitted from the summary and sheet.
const SKIP = ['drupal/core-recommended', 'drupal/core-dev', 'drupal/core-composer-scaffold'];

/**
 * Runs a git command in a repo and returns its output, or exits on failure.
 */
function git(string $repo, array $args): string {
  $cmd = 'git -C ' . escapeshellarg($repo) . ' ' . implode(' ', array_map('escapeshellarg', $args)) . ' 2>&1';
  exec($cmd, $out, $code);
  if ($code !== 0) {
    fwrite(STDERR, "Failed: $cmd\n" . implode("\n", $out) . "\n");
    exit(1);
  }
  return implode("\n", $out);
}

/**
 * Returns package versions from composer.lock at a ref.
 */
function lock_versions(string $repo, string $ref): array {
  $lock = json_decode(git($repo, ['show', "$ref:composer.lock"]), TRUE);
  $versions = [];
  foreach (['packages', 'packages-dev'] as $key) {
    foreach ($lock[$key] ?? [] as $p) {
      $v = $p['version'];
      if (str_starts_with($v, 'dev-')) {
        $v .= ' (' . substr($p['source']['reference'] ?? '', 0, 7) . ')';
      }
      $versions[$p['name']] = $v;
    }
  }
  return $versions;
}

if ($argc < 3) {
  fwrite(STDERR, "Usage: php diff_sites.php <outdir> <site> [<site> ...]\n");
  exit(1);
}
$outdir = rtrim($argv[1], '/');
$sites = array_slice($argv, 2);
$base = getenv('HOME') . '/Sites';
@mkdir($outdir, 0777, TRUE);

$summary = [];
$submods = [];
foreach ($sites as $site) {
  $repo = "$base/$site";
  git($repo, ['fetch', '-q', 'origin']);
  $a = lock_versions($repo, 'origin/main');
  $b = lock_versions($repo, 'origin/develop');
  $names = array_unique(array_merge(array_keys($a), array_keys($b)));
  sort($names);
  $both = [];
  foreach ($names as $n) {
    $both[$n] = [$a[$n] ?? NULL, $b[$n] ?? NULL];
    [$x, $y] = $both[$n];
    $tracked = array_filter(PREFIXES, fn($p) => str_starts_with($n, $p));
    if ($x !== $y && $tracked && !in_array($n, SKIP, TRUE)) {
      $label = preg_replace('/^wri-/', '', $site);
      $summary[$n][] = sprintf('%s %s → %s', $label, $x ?? '-', $y ?? '-');
    }
  }
  file_put_contents("$outdir/$site.json", json_encode($both, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

  // Map submodule machine names to their project, from the local checkout.
  foreach (['web/modules/contrib', 'web/themes/contrib'] as $sub) {
    $dir = "$repo/$sub";
    if (!is_dir($dir)) {
      continue;
    }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $file) {
      $name = $file->getFilename();
      if (!str_ends_with($name, '.info.yml')) {
        continue;
      }
      $parts = explode('/', substr($file->getPathname(), strlen($dir) + 1));
      if (in_array('tests', $parts, TRUE)) {
        continue;
      }
      $submods[substr($name, 0, -9) . "\t" . $parts[0]] = TRUE;
    }
  }
}

$lines = array_keys($submods);
sort($lines, SORT_STRING);
file_put_contents("$outdir/submods.tsv", implode("\n", $lines) . "\n");

ksort($summary, SORT_STRING);
foreach ($summary as $n => $changes) {
  echo "$n | " . implode('; ', $changes) . "\n";
}

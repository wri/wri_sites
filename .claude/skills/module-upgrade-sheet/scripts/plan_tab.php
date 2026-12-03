<?php

/**
 * @file
 * Builds Google Sheets payloads for one site tab.
 *
 * Usage: php plan_tab.php <outdir> <site> <tab> <names.json>
 * names.json holds the get_values result for '<tab>!B1:B<n>' (the whole object
 * or just its "values" array). Writes <outdir>/<tab>-de.json (D:E update, null
 * leaves a cell as is) and <outdir>/<tab>-new.json (rows to append), and
 * prints a short report.
 */

// Rows whose name has no "(machine_name)".
const ALIASES = [
  'ai' => 'ai',
  'better passwords' => 'better_passwords',
  'cloudflare' => 'cloudflare',
  'pantheon advanced page cache' => 'pantheon_advanced_page_cache',
  'robotstxt' => 'robotstxt',
  'rename admin paths' => 'rename_admin_paths',
  'ai provider open ai' => 'ai_provider_openai',
  'ai image alt text' => 'ai_image_alt_text',
  'menu item extras' => 'menu_item_extras',
  'layout_custom_section_classes' => 'layout_custom_section_classes',
  'search api pantheon' => 'search_api_pantheon',
  's3 file system' => 's3fs',
];
const PARENT_PREFIX = [
  'metatag_' => 'metatag',
  'schema_' => 'schema_metatag',
  'ctools_' => 'ctools',
  'webform_' => 'webform',
];
const NEW_PREFIXES = ['drupal/', 'wri/', 'thinkshout/'];
const NEW_SKIP = [
  'drupal/core-recommended',
  'drupal/core-dev',
  'thinkshout/robo-drupal',
  'thinkshout/drupal-integrations',
  'thinkshout/distro_helper',
];

/**
 * Returns candidate composer packages for a sheet row name, best first.
 */
function candidates(string $name, array $sub): array {
  preg_match_all('/\(([a-z0-9_\-]+)\)/', $name, $m);
  $machines = $m[1];
  $alias = ALIASES[strtolower(trim($name))] ?? NULL;
  if ($alias) {
    $machines[] = $alias;
  }
  $out = [];
  foreach ($machines as $machine) {
    // Custom code ships with wri_sites; leave these rows alone.
    if (str_starts_with($machine, 'wri_') || $machine === 'ts_wrin') {
      break;
    }
    $out[] = "drupal/$machine";
    foreach ($sub[$machine] ?? [] as $project) {
      $out[] = "drupal/$project";
    }
    foreach (PARENT_PREFIX as $prefix => $parent) {
      if (str_starts_with($machine, $prefix)) {
        $out[] = "drupal/$parent";
      }
    }
  }
  return $out;
}

if ($argc < 5) {
  fwrite(STDERR, "Usage: php plan_tab.php <outdir> <site> <tab> <names.json>\n");
  exit(1);
}
[, $outdir, $site, $tab, $names_file] = $argv;
$outdir = rtrim($outdir, '/');
$versions = json_decode(file_get_contents("$outdir/$site.json"), TRUE);

$sub = [];
foreach (file("$outdir/submods.tsv", FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
  [$machine, $project] = explode("\t", $line);
  $sub[$machine][] = $project;
}
foreach ($sub as &$projects) {
  sort($projects, SORT_STRING);
}
unset($projects);

$data = json_decode(file_get_contents($names_file), TRUE);
$rows = $data['content']['values'] ?? $data['values'] ?? $data;
$names = array_map(fn($r) => $r[0] ?? '', $rows);
$last = 0;
foreach ($names as $i => $n) {
  if (trim($n) !== '') {
    $last = $i + 1;
  }
}

$cells = [];
$used = [];
$unmatched = [];
foreach ($names as $i => $name) {
  if (trim($name) === '') {
    continue;
  }
  $pkg = NULL;
  foreach (candidates($name, $sub) as $c) {
    if (array_key_exists($c, $versions)) {
      $pkg = $c;
      break;
    }
  }
  if (!$pkg) {
    $unmatched[] = $name;
    continue;
  }
  $used[$pkg] = TRUE;
  [$a, $b] = $versions[$pkg];
  $cells[$i + 1] = [$a ?? 'Not installed', $a === $b ? 'No Change' : ($b ?? 'Removed')];
}
if (!$cells) {
  fwrite(STDERR, "No rows matched any composer package.\n");
  exit(1);
}

$first = min(array_keys($cells));
$end = max(array_keys($cells));
$values = [];
for ($r = $first; $r <= $end; $r++) {
  $values[] = $cells[$r] ?? [NULL, NULL];
}
$de = ['range' => "$tab!D$first:E$end", 'values' => $values];

ksort($versions, SORT_STRING);
$new = [];
foreach ($versions as $n => [$a, $b]) {
  $tracked = array_filter(NEW_PREFIXES, fn($p) => str_starts_with($n, $p));
  if ($a !== $b && $tracked && !in_array($n, NEW_SKIP, TRUE) && !isset($used[$n])) {
    $new[] = $n;
  }
}
$new_rows = [['', 'Added: changed in develop, not previously listed', '', '', '']];
foreach ($new as $n) {
  $new_rows[] = ['', $n, '', $versions[$n][0] ?? 'Not installed', $versions[$n][1] ?? 'Removed'];
}

$flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;
file_put_contents("$outdir/$tab-de.json", json_encode($de, $flags));
file_put_contents("$outdir/$tab-new.json", json_encode(['range' => "$tab!A1:E$last", 'values' => $new_rows], $flags));

$changing = count(array_filter($cells, fn($v) => $v[1] !== 'No Change'));
printf("%s: last row %d; %d rows matched (%d changing); %d new rows; D:E range %s\n",
  $tab, $last, count($cells), $changing, count($new), $de['range']);
$report = array_filter($unmatched, fn($n) => !str_starts_with($n, 'WRI') && !str_starts_with($n, 'Name'));
echo 'Unmatched rows (left untouched): ' . implode('; ', $report) . "\n";

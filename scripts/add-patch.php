<?php

/**
 * @file
 * Downloads a patch into patches/ and registers it in composer.json.
 *
 * Usage: composer add-patch -- <package> "<description with issue link>" <url> [file-name.patch]
 */

const RAW = 'https://raw.githubusercontent.com/wri/wri_sites/refs/heads/main/patches/';

[, $package, $description, $url] = $argv + [NULL, NULL, NULL, NULL];
$file = $argv[4] ?? NULL;
if (!$package || !$description || !$url || !str_contains($package, '/')) {
  fwrite(STDERR, "Usage: composer add-patch -- <vendor/package> \"<description with issue link>\" <url> [file-name.patch]\n");
  exit(1);
}

$root = dirname(__DIR__);
if (!$file) {
  preg_match('#(?:issues|node|work_items)/(\d+)#', "$description $url", $issue);
  preg_match('#merge_requests/(\d+)#', $url, $mr);
  if (!$issue) {
    fwrite(STDERR, "No issue number found in the description or URL: pass a file name.\n");
    exit(1);
  }
  $file = explode('/', $package)[1] . "--$issue[1]" . ($mr ? "-mr$mr[1]" : '') . '.patch';
}
if (file_exists("$root/patches/$file")) {
  fwrite(STDERR, "patches/$file already exists: use composer refresh-patches to update it.\n");
  exit(1);
}

$context = stream_context_create(['http' => [
  'user_agent' => 'wri_sites-add-patch',
  'timeout' => 60,
  'ignore_errors' => TRUE,
]]);
$body = @file_get_contents($url, FALSE, $context);
$status = isset($http_response_header[0]) ? (int) explode(' ', $http_response_header[0])[1] : 0;
if ($status !== 200 || $body === FALSE || trim($body) === '' || stripos(substr($body, 0, 500), '<html') !== FALSE) {
  fwrite(STDERR, "Download failed ($status): $url\n");
  exit(1);
}

$flags = JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR;
// Objects, not arrays, so empty {} entries in composer.json survive the rewrite.
$composer = json_decode(file_get_contents("$root/composer.json"), FALSE, 512, JSON_THROW_ON_ERROR);
$composer->extra->patches->{$package} ??= new stdClass();
if (isset($composer->extra->patches->{$package}->{$description})) {
  fwrite(STDERR, "$package already has a patch with that description.\n");
  exit(1);
}
$composer->extra->patches->{$package}->{$description} = RAW . $file;

$sources = json_decode(file_get_contents("$root/patches/sources.json"), TRUE, 512, JSON_THROW_ON_ERROR);
$sources[$file] = $url;
ksort($sources);

file_put_contents("$root/patches/$file", $body);
file_put_contents("$root/patches/sources.json", json_encode($sources, $flags) . "\n");
file_put_contents("$root/composer.json", json_encode($composer, $flags) . "\n");

echo "Added patches/$file for $package.\n";
echo "Its raw URL only works once this is on main, so CI on the branch will skip it.\n";

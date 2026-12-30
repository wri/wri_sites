<?php

/**
 * @file
 * Re-downloads each patch in patches/sources.json from its upstream URL.
 *
 * Usage: composer refresh-patches [-- --check] [-- name-filter]
 *   --check  Report patches that differ upstream without writing them.
 */

$dir = dirname(__DIR__) . '/patches';
$sources = json_decode(file_get_contents("$dir/sources.json"), TRUE, 512, JSON_THROW_ON_ERROR);
$args = array_slice($argv, 1);
$check = in_array('--check', $args, TRUE);
$filter = current(array_diff($args, ['--check']));

$context = stream_context_create(['http' => [
  'user_agent' => 'wri_sites-refresh-patches',
  'timeout' => 60,
  'ignore_errors' => TRUE,
]]);

$changed = $failed = [];
foreach ($sources as $file => $url) {
  if ($filter && !str_contains($file, $filter)) {
    continue;
  }
  $body = @file_get_contents($url, FALSE, $context);
  $status = isset($http_response_header[0]) ? (int) explode(' ', $http_response_header[0])[1] : 0;
  // drupalcode.org sends an HTML login or error page with some failures.
  if ($status !== 200 || $body === FALSE || trim($body) === '' || stripos(substr($body, 0, 500), '<html') !== FALSE) {
    $failed[] = "$file ($status) $url";
    echo "FAILED   $file ($status)\n";
  }
  elseif ($body !== file_get_contents("$dir/$file")) {
    $changed[] = $file;
    echo ($check ? "OUTDATED " : "UPDATED  ") . "$file\n";
    if (!$check) {
      file_put_contents("$dir/$file", $body);
    }
  }
  else {
    echo "same     $file\n";
  }
  // Pause between requests so drupalcode.org doesn't rate-limit us (HTTP 429).
  usleep(1500000);
}

printf("\n%d changed, %d failed.\n", count($changed), count($failed));
if ($changed && !$check) {
  echo "Review with git diff patches/ and test before committing: MR diffs change whenever someone pushes to the MR.\n";
}
exit(($failed || ($check && $changed)) ? 1 : 0);

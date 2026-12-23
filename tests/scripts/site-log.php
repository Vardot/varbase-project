<?php

/**
 * @file
 * Prints the latest errors of the site log, with dr-eval.php, on the CI.
 *
 * Usage: php tests/scripts/dr-eval.php tests/scripts/site-log.php [rows]
 */

$database = \Drupal::database();
if (!$database->schema()->tableExists('watchdog')) {
  return;
}
$rows = $database->queryRange('SELECT type, message, variables, location FROM {watchdog} WHERE severity <= 3 ORDER BY wid DESC', 0, (int) ($argv[2] ?? 40));
foreach ($rows as $row) {
  // phpcs:ignore DrupalPractice.FunctionCalls.InsecureUnserialize.InsecureUnserialize
  $variables = @unserialize($row->variables, ['allowed_classes' => FALSE]) ?: [];
  $variables = array_map('strval', array_filter($variables, 'is_scalar'));
  $message = strip_tags(strtr($row->message, $variables));
  print substr($row->type . ': ' . $message . ' @ ' . $row->location . "\n" . ($variables['@backtrace_string'] ?? ''), 0, 2500) . "\n---\n";
}

<?php

/**
 * @file
 * Runs PHP code, or a PHP file, on the installed CI site.
 *
 * Drupal 12 CI has no Drush; core's dr has no php:eval, so the setup steps
 * that need the API run through this script. More arguments are in $argv[2+].
 *
 * Usage: [DRUPAL_ROOT=<web root>] php tests/scripts/dr-eval.php '<php code>' | <file.php> [args]
 */

use Drupal\Core\DrupalKernel;
use Symfony\Component\HttpFoundation\Request;

$root = getenv('DRUPAL_ROOT') ?: getenv('CI_PROJECT_DIR') . '/' . getenv('_WEB_ROOT');
chdir($root);
$autoloader = require $root . '/autoload.php';
$request = Request::create('/', 'GET', [], [], [], [
  'SCRIPT_NAME' => '/index.php',
  'SCRIPT_FILENAME' => $root . '/index.php',
]);
$kernel = DrupalKernel::createFromRequest($request, $autoloader, 'prod');
$kernel->boot();
$kernel->preHandle($request);

$arg = $argv[1] ?? '';
if ($arg !== '' && is_file($arg)) {
  require $arg;
}
else {
  // phpcs:ignore Drupal.Functions.DiscouragedFunctions.Discouraged
  eval($arg);
}

<?php

/**
 * @file
 * Installs the site with an install profile, non-interactively, on the CI.
 *
 * Drupal 12 CI has no Drush, and core's `dr install` installs on SQLite only
 * and passes no installer form values. This script calls the same core API,
 * install_drupal(), with the database of --db-url and the form values given
 * as `<form_id>.<key>=<value>`, as `drush site:install` did.
 *
 * Usage, with DRUPAL_ROOT set to the web root:
 *   php tests/scripts/dr-install.php <profile> --db-url=<url>
 *     [--account-name=] [--account-pass=] [--account-mail=] [--site-name=]
 *     [--site-mail=] [--langcode=] [<form_id>.<key>=<value> ...]
 */

use Drupal\Core\Database\Database;

$root = getenv('DRUPAL_ROOT');
$root = $root ?: getenv('CI_PROJECT_DIR') . '/' . getenv('_WEB_ROOT');
chdir($root);
$class_loader = require $root . '/autoload.php';

$options = [
  'account-name' => 'admin',
  'account-pass' => '',
  'account-mail' => 'admin@example.com',
  'site-name' => 'Drupal',
  'site-mail' => 'drupal@example.com',
  'langcode' => 'en',
  'db-url' => '',
];
$profile = '';
$forms = [];
foreach (array_slice($argv, 1) as $arg) {
  if (preg_match('/^--([a-z-]+)=(.*)$/s', $arg, $match) && isset($options[$match[1]])) {
    $options[$match[1]] = $match[2];
  }
  elseif (preg_match('/^([a-z0-9_]+)\.([a-z0-9_]+)=(.*)$/s', $arg, $match)) {
    $forms[$match[1]][$match[2]] = match ($match[3]) {
      'true' => TRUE,
      'false' => FALSE,
      'NULL' => NULL,
      default => $match[3],
    };
  }
  elseif ($profile === '') {
    $profile = $arg;
  }
}
if ($profile === '' || $options['db-url'] === '' || $options['account-pass'] === '') {
  fwrite(STDERR, "Usage: dr-install.php <profile> --db-url=<url> --account-pass=<password> [options] [<form_id>.<key>=<value> ...]\n");
  exit(1);
}

$database = Database::convertDbUrlToConnectionInfo($options['db-url']);
$driver = $database['namespace'];
unset($database['namespace'], $database['autoload'], $database['dependencies']);

$site_path = 'sites/default';
if (!file_exists("$site_path/settings.php") && !copy("$site_path/default.settings.php", "$site_path/settings.php")) {
  fwrite(STDERR, "Copying $site_path/default.settings.php to $site_path/settings.php failed.\n");
  exit(1);
}

$settings = [
  'interactive' => FALSE,
  'site_path' => $site_path,
  'parameters' => [
    'profile' => $profile,
    'langcode' => $options['langcode'],
  ],
  'forms' => array_replace_recursive([
    'install_settings_form' => [
      'driver' => $driver,
      $driver => $database,
    ],
    'install_configure_form' => [
      'site_name' => $options['site-name'],
      'site_mail' => $options['site-mail'],
      'account' => [
        'name' => $options['account-name'],
        'mail' => $options['account-mail'],
        'pass' => [
          'pass1' => $options['account-pass'],
          'pass2' => $options['account-pass'],
        ],
      ],
      'enable_update_status_module' => TRUE,
      'enable_update_status_emails' => NULL,
    ],
  ], $forms),
];

// The installer builds its request from the globals. From the command line
// they give no host and this script as the base path, so file URLs come out
// as "http://:tests/scripts/sites/..." and fail validation in default content.
// Give it the request Drush gave it.
$_SERVER['HTTP_HOST'] = 'default';
$_SERVER['SERVER_NAME'] = 'default';
$_SERVER['SERVER_PORT'] = 80;
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['PHP_SELF'] = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = $root . '/index.php';

require_once 'core/includes/install.core.inc';

install_drupal($class_loader, $settings, function (array $install_state): void {
  $tasks = install_tasks_to_perform($install_state);
  $task = key($tasks);
  if ($task !== NULL) {
    print "Install task: $task\n";
  }
});
print "Installed the $profile profile.\n";

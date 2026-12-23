<?php

/**
 * @file
 * Installs the CI site like core's dr install, with installer form values.
 *
 * Core's dr install has no way to pass values to the forms of a profile's
 * install tasks, which Drush site:install took as form_id.key=value. This
 * script calls the same install_drupal() with the same SQLite settings and
 * adds those values.
 *
 * Usage: php tests/scripts/dr-install.php <profile> [form_id.key=value ...]
 * Reads DRUPAL_ADMIN_USERNAME, DRUPAL_ADMIN_PASSWORD and DRUPAL_SITE_NAME.
 */

$root = getenv('CI_PROJECT_DIR') . '/' . getenv('_WEB_ROOT');
chdir($root);
$class_loader = require $root . '/autoload.php';

$forms = [];
foreach (array_slice($argv, 2) as $argument) {
  [$key, $value] = explode('=', $argument, 2);
  [$form_id, $name] = explode('.', $key, 2);
  $forms[$form_id][$name] = match ($value) {
    'true' => TRUE,
    'false' => FALSE,
    'NULL' => NULL,
    default => $value,
  };
}

$sqlite = 'Drupal\\sqlite\\Driver\\Database\\sqlite';
$password = getenv('DRUPAL_ADMIN_PASSWORD');
$parameters = [
  'interactive' => FALSE,
  'site_path' => 'sites/default',
  'parameters' => [
    'profile' => $argv[1],
    'langcode' => 'en',
  ],
  'forms' => array_replace_recursive([
    'install_settings_form' => [
      'driver' => $sqlite,
      $sqlite => ['database' => 'sites/default/files/.sqlite'],
    ],
    'install_configure_form' => [
      'site_name' => getenv('DRUPAL_SITE_NAME') ?: 'Drupal',
      'site_mail' => 'drupal@example.com',
      'account' => [
        'name' => getenv('DRUPAL_ADMIN_USERNAME') ?: 'admin',
        'mail' => 'admin@example.com',
        'pass' => ['pass1' => $password, 'pass2' => $password],
      ],
      'enable_update_status_module' => TRUE,
      'enable_update_status_emails' => NULL,
    ],
  ], $forms),
];

if (!file_exists('sites/default/settings.php')) {
  copy('sites/default/default.settings.php', 'sites/default/settings.php');
}

require_once 'core/includes/install.core.inc';
install_drupal($class_loader, $parameters);
print "Installed {$argv[1]}.\n";

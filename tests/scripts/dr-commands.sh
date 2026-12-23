#!/usr/bin/env bash
################################################################################
# The Drush commands the CI scripts use, on Drupal 12.
#
# Drush does not run on Drupal 12, so each command maps to core's `dr` or to
# the site API through tests/scripts/dr-eval.php. Source this file, then call
# `drc <drush command> <arguments>`.
################################################################################

dr_eval() {
  php "$CI_PROJECT_DIR/tests/scripts/dr-eval.php" "$1"
}

drc() {
  local cmd="$1"; shift
  local args=() opts=() a
  for a in "$@"; do
    case "$a" in
      -y|--yes) ;;
      --*) opts+=("$a") ;;
      *) args+=("$a") ;;
    esac
  done
  case "$cmd" in
    cache:rebuild|cr)
      php "$CI_PROJECT_DIR/bin/dr" cache:rebuild
      ;;
    php:eval|php:script)
      dr_eval "$1"
      ;;
    pm:install|pm:enable)
      DRC_A="${args[*]}" dr_eval '$m = explode(" ", getenv("DRC_A")); \Drupal::service("module_installer")->install($m); $off = array_filter($m, fn($n) => !\Drupal::moduleHandler()->moduleExists($n)); if ($off) { fwrite(STDERR, "Not enabled: " . implode(", ", $off) . "\n"); exit(1); }'
      ;;
    pm:uninstall)
      DRC_A="${args[*]}" dr_eval '$m = array_filter(explode(" ", getenv("DRC_A")), fn($n) => \Drupal::moduleHandler()->moduleExists($n)); if (!$m) { fwrite(STDERR, "Not installed: " . getenv("DRC_A") . "\n"); exit(1); } \Drupal::service("module_installer")->uninstall($m);'
      ;;
    config:set)
      DRC_A="${args[0]}" DRC_B="${args[1]}" DRC_C="${args[2]}" dr_eval '\Drupal::configFactory()->getEditable(getenv("DRC_A"))->set(getenv("DRC_B"), getenv("DRC_C"))->save();'
      ;;
    role:perm:add)
      DRC_A="${args[0]}" DRC_B="${args[1]}" dr_eval 'user_role_grant_permissions(getenv("DRC_A"), array_map("trim", explode(",", getenv("DRC_B"))));'
      ;;
    role:perm:remove)
      DRC_A="${args[0]}" DRC_B="${args[1]}" dr_eval 'user_role_revoke_permissions(getenv("DRC_A"), array_map("trim", explode(",", getenv("DRC_B"))));'
      ;;
    role:create)
      DRC_A="${args[0]}" DRC_B="${args[1]}" dr_eval 'if (\Drupal\user\Entity\Role::load(getenv("DRC_A"))) { fwrite(STDERR, "The role exists.\n"); exit(1); } \Drupal\user\Entity\Role::create(["id" => getenv("DRC_A"), "label" => getenv("DRC_B")])->save();'
      ;;
    user:create)
      DRC_A="${args[0]}" DRC_O="${opts[*]}" dr_eval 'preg_match("/--mail=(\S+)/", getenv("DRC_O"), $m); preg_match("/--password=(\S+)/", getenv("DRC_O"), $p); if (user_load_by_name(getenv("DRC_A"))) { fwrite(STDERR, "The user exists.\n"); exit(1); } \Drupal\user\Entity\User::create(["name" => getenv("DRC_A"), "mail" => $m[1] ?? NULL, "pass" => $p[1] ?? NULL, "status" => 1])->save();'
      ;;
    user:role:add)
      DRC_A="${args[0]}" DRC_B="${args[1]}" dr_eval '$u = user_load_by_name(getenv("DRC_B")); $u->addRole(getenv("DRC_A")); $u->save();'
      ;;
    locale-import)
      DRC_A="${args[0]}" DRC_B="${args[1]}" DRC_O="${opts[*]}" dr_eval '
        $langcode = getenv("DRC_A"); $path = getenv("DRC_B"); $o = getenv("DRC_O");
        if (!is_file($path)) { fwrite(STDERR, "No such file: $path\n"); exit(1); }
        if (str_contains($o, "--autocreate-language") && !\Drupal\language\Entity\ConfigurableLanguage::load($langcode)) {
          \Drupal\language\Entity\ConfigurableLanguage::createFromLangcode($langcode)->save();
        }
        $all = str_contains($o, "--override=all");
        $file = (object) ["uri" => $path, "filename" => basename($path), "langcode" => $langcode];
        $report = \Drupal\locale\Gettext::fileToDatabase($file, [
          "langcode" => $langcode,
          "customized" => str_contains($o, "--type=customized") ? LOCALE_CUSTOMIZED : LOCALE_NOT_CUSTOMIZED,
          "overwrite_options" => ["customized" => $all, "not_customized" => $all || !str_contains($o, "--override=")],
        ]);
        print "Imported $path: " . json_encode(array_intersect_key($report, ["additions" => 1, "updates" => 1, "deletes" => 1, "skips" => 1])) . "\n";'
      ;;
    *)
      echo "drc: '$cmd' has no Drupal 12 equivalent here." >&2
      return 1
      ;;
  esac
}

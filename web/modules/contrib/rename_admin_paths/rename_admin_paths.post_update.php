<?php

/**
 * @file
 * Post update functions for the Rename Admin Paths module.
 */

declare(strict_types=1);

/**
 * Converts path enabled settings from integers to booleans.
 */
function rename_admin_paths_post_update_convert_path_enabled_to_boolean(): void {
  $config = \Drupal::configFactory()->getEditable('rename_admin_paths.settings');
  $changed = FALSE;
  foreach (['admin_path', 'user_path'] as $key) {
    $value = $config->get($key);
    if (is_int($value)) {
      $config->set($key, (bool) $value);
      $changed = TRUE;
    }
  }

  if ($changed) {
    $config->save();
  }
}

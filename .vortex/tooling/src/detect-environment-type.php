<?php

/**
 * @file
 * Prints the environment type that the variables of this process describe.
 *
 * Arguments: the path of Composer's autoloader, and the path of the project's
 * 'settings.environment.php', or an empty string if it has none.
 *
 * @see \DrevOps\VortexTooling\EnvironmentTypeDetector
 */

declare(strict_types=1);

use DrevOps\EnvironmentDetector\Environment;

// The closure keeps the variables away from the project's file.
(static function (): void {
  [, $autoloader, $settings_file] = array_filter((array) $_SERVER['argv'], is_string(...));

  require $autoloader;

  // Only the type is printed, whatever the project's file prints.
  ob_start();

  if ($settings_file !== '') {
    require $settings_file;
  }

  Environment::init(contextualize: FALSE);
  ob_end_clean();

  print getenv('ENVIRONMENT_TYPE');
})();

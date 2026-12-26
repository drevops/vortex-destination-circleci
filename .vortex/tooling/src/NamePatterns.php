<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

/**
 * Matches names with the lists in the 'VORTEX_ENVIRONMENT_*' variables.
 */
class NamePatterns {

  /**
   * Checks whether a name is in a list of names and patterns.
   *
   * Matches as the site's 'settings.environment.php' does.
   *
   * @param string $patterns
   *   Comma-separated names or patterns. In a pattern, '*' matches any
   *   characters and '?' matches 1 character.
   * @param string $name
   *   The name.
   *
   * @return bool
   *   TRUE if any of them matches the whole name.
   */
  public static function matches(string $patterns, string $name): bool {
    foreach (explode(',', $patterns) as $pattern) {
      $regex = str_replace(['\*', '\?'], ['.*', '.'], preg_quote(trim($pattern), '/'));

      if (preg_match('/^' . $regex . '$/D', $name) === 1) {
        return TRUE;
      }
    }

    return FALSE;
  }

}

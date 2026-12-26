<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Decision;

/**
 * Where a command does its work.
 */
enum Location: string {

  // A person's machine.
  case Local = 'local';

  case Ci = 'ci';

  // A hosting environment other than Production.
  case Hosting = 'hosting';

  case Production = 'production';

  /**
   * Finds the location from an environment's variables.
   *
   * A hosting environment is Production when the hosting says so, or when
   * 'VORTEX_ENVIRONMENT_PROD' names it. Either one is enough. Names and
   * patterns match as in the site's 'settings.environment.php'.
   *
   * @param array<string, string> $variables
   *   Variables of the environment, keyed by name.
   *
   * @return self
   *   The location.
   */
  public static function detect(array $variables): self {
    $acquia_name = $variables['AH_SITE_ENVIRONMENT'] ?? '';
    $lagoon_type = $variables['LAGOON_ENVIRONMENT_TYPE'] ?? '';
    $is_hosting = $acquia_name !== '' || in_array($lagoon_type, ['production', 'development'], TRUE) || isset($variables['LAGOON_KUBERNETES']);

    if (!$is_hosting) {
      return in_array(strtolower($variables['CI'] ?? ''), ['', '0', 'false'], TRUE) ? self::Local : self::Ci;
    }

    if ($acquia_name === 'prod' || $lagoon_type === 'production') {
      return self::Production;
    }

    $name = $acquia_name !== '' ? $acquia_name : $variables['LAGOON_GIT_BRANCH'] ?? '';

    if ($name === '') {
      return self::Hosting;
    }

    foreach (explode(',', $variables['VORTEX_ENVIRONMENT_PROD'] ?? '') as $pattern) {
      $regex = str_replace(['\*', '\?'], ['.*', '.'], preg_quote(trim($pattern), '/'));

      if (preg_match('/^' . $regex . '$/D', $name)) {
        return self::Production;
      }
    }

    return self::Hosting;
  }

  /**
   * Checks whether the location is an environment on the hosting.
   *
   * @return bool
   *   TRUE for Production and every other hosting environment.
   */
  public function isHosting(): bool {
    return $this === self::Hosting || $this === self::Production;
  }

}

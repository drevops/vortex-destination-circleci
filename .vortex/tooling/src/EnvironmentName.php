<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

use DrevOps\VortexTooling\Decision\Location;

/**
 * A word that names one of the project's environments.
 *
 * The environment itself is not looked up, so it might not exist.
 */
class EnvironmentName {

  /**
   * Words that name an environment by its role.
   */
  const ROLES = ['prod', 'stage', 'uat', 'dev'];

  /**
   * Constructs an environment name.
   *
   * @param string $name
   *   A role, a branch or a pull request, such as 'pr-123'.
   */
  public function __construct(public readonly string $name) {}

  /**
   * Gets the variable with the project's own names for a role.
   *
   * @param string $role
   *   The role, such as 'prod'.
   *
   * @return string
   *   The variable name, such as 'VORTEX_ENVIRONMENT_PROD'.
   */
  public static function getVariable(string $role): string {
    return 'VORTEX_ENVIRONMENT_' . strtoupper($role);
  }

  /**
   * Finds the name of the environment that has the variables.
   *
   * @param array<string, string> $variables
   *   Variables of the environment, keyed by name.
   *
   * @return self
   *   'local' or 'ci' outside hosting. On hosting, the role, or else the
   *   hosting's own name.
   */
  public static function detect(array $variables): self {
    $location = Location::detect($variables);

    if (!$location->isHosting()) {
      return new self($location->value);
    }

    if ($location === Location::Production) {
      return new self('prod');
    }

    $name = self::findHostingName($variables);

    foreach (self::ROLES as $role) {
      if ($name !== '' && NamePatterns::matches($variables[self::getVariable($role)] ?? '', $name)) {
        return new self($role);
      }
    }

    // Acquia calls its Stage environment 'test'.
    if (($variables['AH_SITE_ENVIRONMENT'] ?? '') === 'test') {
      return new self('stage');
    }

    return new self($name === '' ? $location->value : $name);
  }

  /**
   * Finds the name that the hosting gives to an environment.
   *
   * @param array<string, string> $variables
   *   Variables of the environment, keyed by name.
   *
   * @return string
   *   The environment on Acquia or the branch on Lagoon. Empty if unknown.
   */
  public static function findHostingName(array $variables): string {
    $name = $variables['AH_SITE_ENVIRONMENT'] ?? '';

    return $name !== '' ? $name : $variables['LAGOON_GIT_BRANCH'] ?? '';
  }

  /**
   * Checks whether the name is a role.
   *
   * @return bool
   *   TRUE for a role, FALSE for a branch or a pull request.
   */
  public function isRole(): bool {
    return in_array($this->name, self::ROLES, TRUE);
  }

}

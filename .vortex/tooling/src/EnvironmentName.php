<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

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
   * Checks whether the name is a role.
   *
   * @return bool
   *   TRUE for a role, FALSE for a branch or a pull request.
   */
  public function isRole(): bool {
    return in_array($this->name, self::ROLES, TRUE);
  }

}

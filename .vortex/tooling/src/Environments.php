<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

/**
 * The environments that the project has on its hosting.
 */
class Environments {

  /**
   * Constructs the environments.
   *
   * @param list<\DrevOps\VortexTooling\HostingEnvironment> $environments
   *   The environments, with their detected types.
   * @param \DrevOps\VortexTooling\Variables $variables
   *   The project's variables.
   */
  public function __construct(protected array $environments, protected Variables $variables) {}

  /**
   * Gets every environment.
   *
   * @return list<\DrevOps\VortexTooling\HostingEnvironment>
   *   The environments, in the hosting's order.
   */
  public function all(): array {
    return $this->environments;
  }

  /**
   * Finds the environments that a word names.
   *
   * A role comes before a branch with the same name. A branch comes before an
   * environment with the same name.
   *
   * @param \DrevOps\VortexTooling\EnvironmentName $word
   *   A role, a branch, a pull request or the name of an environment.
   *
   * @return list<\DrevOps\VortexTooling\HostingEnvironment>
   *   The environments. Several can have the same role or run the same branch.
   */
  public function find(EnvironmentName $word): array {
    if ($word->isRole()) {
      return $this->findByRole($word->name);
    }

    $by_branch = $this->filter(static fn(HostingEnvironment $environment): bool => $environment->branch === $word->name);

    return $by_branch === [] ? $this->filter(static fn(HostingEnvironment $environment): bool => $environment->name === $word->name) : $by_branch;
  }

  /**
   * Finds a word that names 1 environment and no other.
   *
   * @param \DrevOps\VortexTooling\HostingEnvironment $environment
   *   The environment.
   *
   * @return string|null
   *   The word, or NULL if every word names several or another one.
   */
  public function findWord(HostingEnvironment $environment): ?string {
    foreach ([$environment->name, $environment->branch, $environment->getRole()] as $word) {
      if ($word !== '' && $this->find(new EnvironmentName($word)) === [$environment]) {
        return $word;
      }
    }

    return NULL;
  }

  /**
   * Finds the environments with a role.
   *
   * @param string $role
   *   The role.
   *
   * @return list<\DrevOps\VortexTooling\HostingEnvironment>
   *   The environments. When the project names the role's environments, only
   *   those can be found.
   */
  protected function findByRole(string $role): array {
    $patterns = $this->variables->get(EnvironmentName::getVariable($role))->value ?? '';

    return $this->filter(static fn(HostingEnvironment $environment): bool => $environment->getRole() === $role && ($patterns === '' || NamePatterns::matches($patterns, $environment->name)));
  }

  /**
   * Filters the environments.
   *
   * @param \Closure(\DrevOps\VortexTooling\HostingEnvironment): bool $condition
   *   The condition.
   *
   * @return list<\DrevOps\VortexTooling\HostingEnvironment>
   *   The environments that meet it.
   */
  protected function filter(\Closure $condition): array {
    return array_values(array_filter($this->environments, $condition));
  }

}

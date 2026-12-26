<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Command;

use DrevOps\VortexTooling\Tests\Traits\FakeCliTrait;

/**
 * Base class for tests with a project that has environments on a hosting.
 */
abstract class EnvironmentsTestCase extends CommandTestCase {

  use FakeCliTrait;

  const LAGOON = "VORTEX_HOSTING=lagoon\nVORTEX_HOSTING_LAGOON_PROJECT=mysite\nVORTEX_HOSTING_LAGOON_SSH_FILE=\n";

  const ACQUIA = "VORTEX_HOSTING=acquia\nVORTEX_HOSTING_ACQUIA_APP_NAME=mysite\nVORTEX_HOSTING_ACQUIA_KEY=example-key\nVORTEX_HOSTING_ACQUIA_SECRET=example-secret\n";

  const APPLICATION = '6e6d2a0b-0c0f-4f4e-9a4e-1f2a3b4c5d6e';

  protected function setUp(): void {
    parent::setUp();

    self::envSet('HOME', self::$tmp . '/home');
    // Values of another place, which must not reach the detection.
    self::envSet('ENVIRONMENT_TYPE', 'ci');
    self::envSet('ENVIRONMENT_PRODUCTION_BRANCH', 'develop');

    mkdir('web/sites/default/includes', 0777, TRUE);
    copy(dirname(__DIR__, 5) . '/web/sites/default/includes/settings.environment.php', 'web/sites/default/includes/settings.environment.php');
  }

  /**
   * Creates a project on Lagoon.
   *
   * @param array<string, string> $environments
   *   Types of the environments, keyed by branch.
   * @param string $env
   *   More lines of '.env'.
   */
  protected function createLagoonProject(array $environments, string $env = ''): void {
    file_put_contents('.env', self::LAGOON . $env);
    $this->createFakeCli('bin/lagoon', ['data' => array_map(static fn(string $name, string $type): array => ['name' => $name, 'environmenttype' => $type, 'deploytype' => str_starts_with($name, 'pr-') ? 'pullrequest' : 'branch'], array_keys($environments), $environments)]);
  }

  /**
   * Creates a project on Acquia.
   *
   * @param array<string, string> $environments
   *   Branches of the environments, keyed by name.
   * @param string $env
   *   More lines of '.env'.
   */
  protected function createAcquiaProject(array $environments, string $env = ''): void {
    file_put_contents('.env', self::ACQUIA . $env);
    $this->createFakeCli(
      'bin/acli',
      [['uuid' => self::APPLICATION, 'name' => 'My site', 'hosting' => ['id' => 'prod:mysite']]],
      array_map(static fn(string $name, string $branch): array => ['id' => 'id-' . $name, 'name' => $name, 'vcs' => ['path' => $branch]], array_keys($environments), $environments),
    );
  }

}

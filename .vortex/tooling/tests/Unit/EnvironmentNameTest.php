<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use DrevOps\VortexTooling\EnvironmentName;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests finding the name of an environment.
 */
#[CoversClass(EnvironmentName::class)]
#[Group('cli')]
class EnvironmentNameTest extends UnitTestCase {

  #[DataProvider('dataProviderDetect')]
  public function testDetect(array $variables, string $expected): void {
    $this->assertSame($expected, EnvironmentName::detect($variables)->name);
  }

  public static function dataProviderDetect(): array {
    $lagoon = ['LAGOON_KUBERNETES' => 'cluster', 'LAGOON_ENVIRONMENT_TYPE' => 'development'];

    return [
      'local' => [[], 'local'],
      'CI' => [['CI' => 'true'], 'ci'],
      'a branch alone is not hosting' => [['LAGOON_GIT_BRANCH' => 'develop'], 'local'],

      'Acquia prod' => [['AH_SITE_ENVIRONMENT' => 'prod'], 'prod'],
      'Acquia test' => [['AH_SITE_ENVIRONMENT' => 'test'], 'stage'],
      'Acquia test, which the project names' => [['AH_SITE_ENVIRONMENT' => 'test', 'VORTEX_ENVIRONMENT_UAT' => 'test'], 'uat'],
      'Acquia dev' => [['AH_SITE_ENVIRONMENT' => 'dev'], 'dev'],
      'Acquia on demand' => [['AH_SITE_ENVIRONMENT' => 'ode1'], 'ode1'],

      'Lagoon Production' => [['LAGOON_ENVIRONMENT_TYPE' => 'production', 'LAGOON_GIT_BRANCH' => 'main'] + $lagoon, 'prod'],
      'Lagoon Production, which the project names' => [['LAGOON_GIT_BRANCH' => 'live', 'VORTEX_ENVIRONMENT_PROD' => 'live', 'VORTEX_ENVIRONMENT_STAGE' => 'live'] + $lagoon, 'prod'],
      'Lagoon pull request' => [['LAGOON_GIT_BRANCH' => 'pr-123', 'VORTEX_ENVIRONMENT_STAGE' => 'release/*'] + $lagoon, 'pr-123'],
      'Lagoon branch' => [['LAGOON_GIT_BRANCH' => 'feature/a'] + $lagoon, 'feature/a'],
      'Lagoon branch with a role' => [['LAGOON_GIT_BRANCH' => 'release/1.2', 'VORTEX_ENVIRONMENT_STAGE' => 'staging, release/*'] + $lagoon, 'stage'],
      'Lagoon branch with 2 roles' => [['LAGOON_GIT_BRANCH' => 'develop', 'VORTEX_ENVIRONMENT_DEV' => 'develop', 'VORTEX_ENVIRONMENT_UAT' => 'dev*'] + $lagoon, 'uat'],
      'Lagoon without a branch' => [['VORTEX_ENVIRONMENT_STAGE' => '*'] + $lagoon, 'hosting'],
    ];
  }

}

<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Decision;

use DrevOps\VortexTooling\Decision\Location;
use DrevOps\VortexTooling\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests where a command does its work.
 */
#[CoversClass(Location::class)]
#[Group('cli')]
class LocationTest extends UnitTestCase {

  #[DataProvider('dataProviderDetect')]
  public function testDetect(array $variables, Location $expected, bool $is_hosting): void {
    $this->assertSame($expected, Location::detect($variables));
    $this->assertSame($is_hosting, Location::detect($variables)->isHosting());
  }

  public static function dataProviderDetect(): array {
    $lagoon = ['LAGOON_KUBERNETES' => 'cluster', 'LAGOON_ENVIRONMENT_TYPE' => 'development', 'LAGOON_GIT_BRANCH' => 'release/1.2'];

    return [
      'nothing' => [[], Location::Local, FALSE],
      'CI' => [['CI' => 'true'], Location::Ci, FALSE],
      'CI as a number' => [['CI' => '1'], Location::Ci, FALSE],
      'CI empty' => [['CI' => ''], Location::Local, FALSE],
      'CI off' => [['CI' => 'False'], Location::Local, FALSE],
      'CI as 0' => [['CI' => '0'], Location::Local, FALSE],
      'a name alone does not make a machine Production' => [['VORTEX_ENVIRONMENT_PROD' => '*'], Location::Local, FALSE],
      'a local Lagoon container' => [['LAGOON_ENVIRONMENT_TYPE' => 'local'], Location::Local, FALSE],

      'Lagoon development' => [$lagoon, Location::Hosting, TRUE],
      'Lagoon without a type' => [['LAGOON_KUBERNETES' => 'cluster'], Location::Hosting, TRUE],
      'Lagoon type alone' => [['LAGOON_ENVIRONMENT_TYPE' => 'development'], Location::Hosting, TRUE],
      'hosting before CI' => [['CI' => 'true'] + $lagoon, Location::Hosting, TRUE],
      'Lagoon says Production' => [['LAGOON_ENVIRONMENT_TYPE' => 'production'] + $lagoon, Location::Production, TRUE],
      'Lagoon says Production, the project names another' => [['LAGOON_ENVIRONMENT_TYPE' => 'production', 'VORTEX_ENVIRONMENT_PROD' => 'main'] + $lagoon, Location::Production, TRUE],
      'the project names the branch' => [['VORTEX_ENVIRONMENT_PROD' => 'release/1.2'] + $lagoon, Location::Production, TRUE],
      'the project gives a pattern' => [['VORTEX_ENVIRONMENT_PROD' => 'main, release/*'] + $lagoon, Location::Production, TRUE],
      'the project gives a pattern for 1 character' => [['VORTEX_ENVIRONMENT_PROD' => 'release/1.?'] + $lagoon, Location::Production, TRUE],
      'only * and ? are patterns' => [['VORTEX_ENVIRONMENT_PROD' => 'release/[0-9].2'] + $lagoon, Location::Hosting, TRUE],
      'a dot is a dot' => [['VORTEX_ENVIRONMENT_PROD' => 'release.1.2'] + $lagoon, Location::Hosting, TRUE],
      'the project names a part' => [['VORTEX_ENVIRONMENT_PROD' => 'release'] + $lagoon, Location::Hosting, TRUE],
      'the project names another' => [['VORTEX_ENVIRONMENT_PROD' => 'main,live'] + $lagoon, Location::Hosting, TRUE],
      'the project names nothing' => [['VORTEX_ENVIRONMENT_PROD' => ''] + $lagoon, Location::Hosting, TRUE],
      'the project names any branch, but there is none' => [['LAGOON_KUBERNETES' => 'cluster', 'VORTEX_ENVIRONMENT_PROD' => '*'], Location::Hosting, TRUE],

      'Acquia says Production' => [['AH_SITE_ENVIRONMENT' => 'prod'], Location::Production, TRUE],
      'Acquia says Production, the project names another' => [['AH_SITE_ENVIRONMENT' => 'prod', 'VORTEX_ENVIRONMENT_PROD' => 'live'], Location::Production, TRUE],
      'Acquia test' => [['AH_SITE_ENVIRONMENT' => 'test'], Location::Hosting, TRUE],
      'the project names an Acquia environment' => [['AH_SITE_ENVIRONMENT' => 'live', 'VORTEX_ENVIRONMENT_PROD' => 'live'], Location::Production, TRUE],
    ];
  }

}

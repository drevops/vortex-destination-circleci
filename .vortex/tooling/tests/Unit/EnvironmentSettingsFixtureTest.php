<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * Tests that the fixture is the file that the template ships.
 *
 * Not in the 'cli' group, which also runs without the template.
 */
#[CoversNothing]
class EnvironmentSettingsFixtureTest extends UnitTestCase {

  public function testFixtureMatchesTemplate(): void {
    $this->assertFileEquals(dirname(__DIR__, 4) . '/web/sites/default/includes/settings.environment.php', __DIR__ . '/../Fixtures/settings.environment.php');
  }

}

<?php

declare(strict_types=1);

namespace Drupal\Tests\reroute_email\Functional;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Test that status messages are not present.
 *
 * @group reroute_email
 */
#[Group('reroute_email')]
#[IgnoreDeprecations]
#[RunTestsInSeparateProcesses]
class StatusMessageTest extends RerouteEmailBrowserTestBase {

  /**
   * Test if status messages are not present on the settings page.
   */
  public function testStatusMessage(): void {
    $this->drupalGet($this->rerouteSettingsFormPath);
    $this->assertSession()->statusMessageNotExists('status');
    $this->assertSession()->statusMessageNotExists('warning');
  }

}

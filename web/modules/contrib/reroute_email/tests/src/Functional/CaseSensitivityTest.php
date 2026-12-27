<?php

declare(strict_types=1);

namespace Drupal\Tests\reroute_email\Functional;

use Drupal\reroute_email\Enum\RerouteEmailSetting;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Test Reroute Email functionality for case sensitivity.
 *
 * @group reroute_email
 */
#[Group('reroute_email')]
#[IgnoreDeprecations]
#[RunTestsInSeparateProcesses]
class CaseSensitivityTest extends RerouteEmailBrowserTestBase {

  /**
   * Test case-sensitive email addresses.
   *
   * @throws \Behat\Mink\Exception\ResponseTextException
   */
  public function testCaseSensitiveAllowedListEmail(): void {

    // Configure reroute_email module.
    $email_allowed_form = "EmAiL@AlLoWed.CoM";
    $this->configureRerouteEmail([
      RerouteEmailSetting::Enable->value => TRUE,
      RerouteEmailSetting::Address->value => static::$rerouteDestination,
      RerouteEmailSetting::Allowlist->value => $email_allowed_form,
    ]);

    // Make sure configured email was set properly.
    $email_allowed_saved = "email@allowed.com";
    $this->assertEquals($this->rerouteConfig->get(RerouteEmailSetting::Allowlist->value), $email_allowed_saved, 'Reroute email addresses was properly set.');

    // Submits a test email.
    $email_reverse_case = "eMaIl@aLlOwEd.cOm";
    $this->assertMailNotReroutedFromTestForm(['to' => $email_reverse_case]);
  }

}

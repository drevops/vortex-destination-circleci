<?php

declare(strict_types=1);

namespace Drupal\Tests\reroute_email\Functional;

use Drupal\reroute_email\Enum\RerouteEmailSetting;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Test Reroute Email with multiple recipients.
 *
 * @group reroute_email
 */
#[Group('reroute_email')]
#[IgnoreDeprecations]
#[RunTestsInSeparateProcesses]
class MultipleRecipientsTest extends RerouteEmailBrowserTestBase {

  /**
   * Test Reroute Email with multiple recipients.
   *
   * @throws \Behat\Mink\Exception\ResponseTextException
   */
  public function testMultipleRecipients(): void {
    // Set multiple rerouting emails and a domain to the allowed list.
    // Multiple commas and semicolons are added for validation tests.
    $emails_reroute_to_form = "user1@reroute-to.com, \nuser2@reroute-to.com,;;, ,\nuser3@reroute-to.com\n";
    $emails_reroute_to_result = "user1@reroute-to.com, user2@reroute-to.com, user3@reroute-to.com";
    $email_allow_domain = '*@allowlisted.com';
    $this->configureRerouteEmail([
      RerouteEmailSetting::Enable->value => TRUE,
      RerouteEmailSetting::Address->value => $emails_reroute_to_form,
      RerouteEmailSetting::Allowlist->value => $email_allow_domain,
    ]);

    // Make sure configured emails were set properly.
    $this->assertEquals($this->rerouteConfig->get(RerouteEmailSetting::Address->value), $emails_reroute_to_result, 'Reroute email addresses was set.');
    $this->assertEquals($this->rerouteConfig->get(RerouteEmailSetting::Allowlist->value), $email_allow_domain, 'Value was set to the allowed list.');

    // Submit a test email (should be rerouted).
    $this->assertMailReroutedFromTestForm(['to' => 'email@not-allowlisted.com, email@allowlisted.com']);

    // Submit a test email (should not be rerouted).
    $this->assertMailNotReroutedFromTestForm(['to' => 'user1@allowlisted.com, name2@allowlisted.com, allowed3@allowlisted.com']);
  }

}

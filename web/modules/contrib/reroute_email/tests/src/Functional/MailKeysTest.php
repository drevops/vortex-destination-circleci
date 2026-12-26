<?php

declare(strict_types=1);

namespace Drupal\Tests\reroute_email\Functional;

use Drupal\reroute_email\Enum\RerouteEmailHeader;
use Drupal\reroute_email\Enum\RerouteEmailSetting;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Test Reroute Email with mail keys filter.
 *
 * @group reroute_email
 */
#[Group('reroute_email')]
#[IgnoreDeprecations]
#[RunTestsInSeparateProcesses]
class MailKeysTest extends RerouteEmailBrowserTestBase {

  /**
   * Test Reroute Email with mail keys filter.
   *
   * @throws \Behat\Mink\Exception\ResponseTextException
   */
  public function testMailKeysSettings(): void {
    // Configure to reroute all outgoing emails.
    $this->configureRerouteEmail([
      RerouteEmailSetting::Enable->value => TRUE,
      RerouteEmailSetting::Address->value => static::$rerouteDestination,
    ]);
    $this->assertMailReroutedFromTestForm(['to' => static::$originalDestination]);

    // Configure to NOT reroute all outgoing emails (not existed mail key).
    $this->configureRerouteEmail([RerouteEmailSetting::Mailkeys->value => 'not_existed_module']);
    $this->assertMailNotReroutedFromTestForm(['to' => static::$originalDestination]);
    $this->assertMailHeader(RerouteEmailHeader::Reason->value, 'MAILKEY-ALLOWED');

    // Configure to reroute emails from our test form.
    $this->configureRerouteEmail([
      RerouteEmailSetting::Mailkeys->value => 'reroute_email_test_email_form',
    ]);
    $this->assertMailReroutedFromTestForm(['to' => static::$originalDestination]);

    // Configure to reroute all outgoing emails (not existed mail key).
    $this->configureRerouteEmail([
      RerouteEmailSetting::Mailkeys->value => '',
      RerouteEmailSetting::MailkeysSkip->value => 'not_existed_module',
    ]);
    $this->assertMailReroutedFromTestForm(['to' => static::$originalDestination]);

    // Configure to NOT reroute outgoing emails from our test form.
    $this->configureRerouteEmail([
      RerouteEmailSetting::MailkeysSkip->value => 'reroute_email_test_email_form',
    ]);
    $this->assertMailNotReroutedFromTestForm(['to' => static::$originalDestination]);
    $this->assertMailHeader(RerouteEmailHeader::Reason->value, 'MAILKEY-SKIPPED');
  }

}

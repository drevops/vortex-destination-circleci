<?php

declare(strict_types=1);

namespace Drupal\Tests\reroute_email\Functional;

use Drupal\reroute_email\Enum\RerouteEmailSetting;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Test that aborted emails are logged.
 *
 * When the reroute email address is configured as an empty string, emails are
 * aborted. The status message and the log entry with the email data still have
 * to be created for them.
 *
 * @group reroute_email
 */
#[Group('reroute_email')]
#[IgnoreDeprecations]
#[RunTestsInSeparateProcesses]
class AbortedEmailLogTest extends RerouteEmailBrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['reroute_email', 'dblog'];

  /**
   * The mail key of the emails sent by the test email form.
   *
   * @var string
   */
  protected string $testFormMailKey = 'reroute_email_test_email_form';

  /**
   * Test that an aborted email is not sent, but logged.
   *
   * @throws \Behat\Mink\Exception\ResponseTextException
   */
  public function testAbortedEmailIsLogged(): void {
    $this->configureRerouteEmail([
      RerouteEmailSetting::Enable->value => TRUE,
      RerouteEmailSetting::Address->value => '',
      RerouteEmailSetting::Message->value => TRUE,
    ]);
    $this->assertSame('', $this->rerouteConfig->get(RerouteEmailSetting::Address->value), 'Reroute email destination address is an empty string.');

    \Drupal::state()->delete($this->mailCollectorState);
    \Drupal::database()->truncate('watchdog')->execute();

    $this->drupalGet($this->rerouteTestFormPath);
    $this->submitForm([
      'to' => static::$originalDestination,
      'subject' => 'Aborted email subject',
      'body' => 'Aborted email body',
    ], 'Send email');

    // The email is not sent.
    $this->assertEmpty($this->container->get('state')->get($this->mailCollectorState, []), 'Email sending was aborted because the reroute email address is an empty string.');

    // The status message is displayed.
    $this->assertSession()->pageTextContains((string) $this->t('An email (ID: @message_id) either aborted or rerouted to the configured address.', ['@message_id' => $this->testFormMailKey]));

    // The email data is logged.
    $log_entries = \Drupal::database()->select('watchdog', 'w')
      ->fields('w', ['message', 'variables'])
      ->condition('type', 'reroute_email')
      ->execute()
      ->fetchAll();
    $this->assertCount(1, $log_entries, 'The aborted email is logged.');
    $variables = unserialize($log_entries[0]->variables, ['allowed_classes' => FALSE]);
    $this->assertSame($this->testFormMailKey, $variables['%message_id']);
    $this->assertStringContainsString(static::$originalDestination, $variables['@message'], 'The log entry contains the original recipient.');
    $this->assertStringContainsString('Aborted email subject', $variables['@message'], 'The log entry contains the email subject.');
    $this->assertStringContainsString('Aborted email body', $variables['@message'], 'The log entry contains the email body.');
  }

}

<?php

declare(strict_types=1);

namespace Drupal\Tests\reroute_email_symfony_mailer\Functional;

use Drupal\Tests\reroute_email\Functional\RerouteEmailBrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the rerouting with the settings saved in a mailer policy.
 *
 * @group reroute_email_symfony_mailer
 */
#[Group('reroute_email_symfony_mailer')]
#[IgnoreDeprecations]
#[RunTestsInSeparateProcesses]
class PolicyRerouteTest extends RerouteEmailBrowserTestBase {

  use SymfonyMailerTestTrait;

  /**
   * {@inheritdoc}
   */
  protected string $reroutePluginId = 'reroute_email_symfony_mailer';

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'reroute_email_symfony_mailer',

    // Override transport with CaptureTransport for testing.
    'symfony_mailer_test',
  ];

  /**
   * {@inheritdoc}
   */
  protected array $permissions = [
    'administer reroute email',
    'administer mailer',
  ];

  /**
   * Tests that the settings of the policy are used, not the global ones.
   */
  public function testPolicySettings(): void {
    $this->configureRerouteEmail([
      'enable' => TRUE,
      'address' => static::$rerouteDestination,
    ]);

    // Save the settings in the global policy, with the policy form.
    $this->drupalGet('admin/config/system/mailer/policy/_');
    $this->submitForm([
      'config[reroute_email][use_global]' => FALSE,
      'config[reroute_email][container][address]' => 'policy@example.com',
      'config[reroute_email][container][allowed]' => '*@allowed.com',
    ], 'Save');

    // The email is rerouted to the address of the policy.
    \Drupal::keyValue('symfony_mailer_test')->delete('emails');
    $this->drupalGet($this->rerouteTestFormPath);
    $this->submitForm(['to' => static::$originalDestination], 'Send email');
    $this->assertMailTo('policy@example.com');
    $this->assertMailHeader('X-Rerouted-Original-to', static::$originalDestination);

    // The email to an allowed address of the policy is not rerouted.
    \Drupal::keyValue('symfony_mailer_test')->delete('emails');
    $this->drupalGet($this->rerouteTestFormPath);
    $this->submitForm(['to' => 'user@allowed.com'], 'Send email');
    $this->assertMailTo('user@allowed.com');
    $this->assertMailHeaderNotExist('X-Rerouted-Original-to');
  }

  /**
   * Tests that the global settings are used again when the box is checked.
   */
  public function testUseGlobalConfiguration(): void {
    $this->configureRerouteEmail([
      'enable' => TRUE,
      'address' => static::$rerouteDestination,
    ]);

    $this->drupalGet('admin/config/system/mailer/policy/_');
    $this->submitForm([
      'config[reroute_email][use_global]' => FALSE,
      'config[reroute_email][container][address]' => 'policy@example.com',
    ], 'Save');
    $this->drupalGet('admin/config/system/mailer/policy/_');
    $this->submitForm(['config[reroute_email][use_global]' => TRUE], 'Save');

    \Drupal::keyValue('symfony_mailer_test')->delete('emails');
    $this->drupalGet($this->rerouteTestFormPath);
    $this->submitForm(['to' => static::$originalDestination], 'Send email');
    $this->assertMailTo(static::$rerouteDestination);
    $this->assertMailHeader('X-Rerouted-Original-to', static::$originalDestination);
  }

  /**
   * Tests the settings of the policy of an email type and sub-type.
   */
  public function testTypePolicySettings(): void {
    $this->configureRerouteEmail([
      'enable' => TRUE,
      'address' => static::$rerouteDestination,
    ]);

    // The settings of the policy of the sub-type of the test email override
    // the global policy, which uses the global configuration.
    $storage = \Drupal::entityTypeManager()->getStorage('mailer_policy');
    $storage->create([
      'id' => 'reroute_email.test_email_form',
      'configuration' => ['reroute_email' => ['use_global' => TRUE]],
    ])->save();
    $this->drupalGet('admin/config/system/mailer/policy/reroute_email.test_email_form');

    // The mail keys can only be filtered by a policy which is not specific to
    // one email sub-type.
    $this->assertSession()->fieldExists('config[reroute_email][container][address]');
    $this->assertSession()->fieldNotExists('config[reroute_email][container][mailkeys_wrapper][mailkeys]');
    $this->submitForm([
      'config[reroute_email][use_global]' => FALSE,
      'config[reroute_email][container][address]' => 'sub-type@example.com',
    ], 'Save');

    \Drupal::keyValue('symfony_mailer_test')->delete('emails');
    $this->drupalGet($this->rerouteTestFormPath);
    $this->submitForm(['to' => static::$originalDestination], 'Send email');
    $this->assertMailTo('sub-type@example.com');
    $this->assertMailHeader('X-Rerouted-Original-to', static::$originalDestination);

    // The mail keys can be filtered by the policy of the email type.
    $storage->create([
      'id' => 'reroute_email',
      'configuration' => ['reroute_email' => ['use_global' => TRUE]],
    ])->save();
    $this->drupalGet('admin/config/system/mailer/policy/reroute_email');
    $this->assertSession()->fieldExists('config[reroute_email][container][mailkeys_wrapper][mailkeys]');
  }

  /**
   * Tests the validation of the addresses in the policy form.
   */
  public function testPolicyAddressValidation(): void {
    // Invalid addresses are rejected.
    $this->drupalGet('admin/config/system/mailer/policy/_');
    $this->submitForm([
      'config[reroute_email][use_global]' => FALSE,
      'config[reroute_email][container][address]' => 'policy@example.com, not-an-address',
    ], 'Save');
    $this->assertSession()->pageTextContains('not-an-address is not a valid email address.');
    $unchanged = $this->config('mailer_policy.mailer_policy._')->get('configuration.reroute_email');
    $this->assertSame(['use_global' => TRUE], $unchanged);

    // The separators and the duplicates are normalized.
    $this->submitForm([
      'config[reroute_email][use_global]' => FALSE,
      'config[reroute_email][container][address]' => 'policy@example.com; ;; policy@example.com,, other@example.com',
      'config[reroute_email][container][allowed]' => '*@allowed.com ,, *@allowed.com',
    ], 'Save');
    $configuration = $this->config('mailer_policy.mailer_policy._')->get('configuration.reroute_email');
    $this->assertSame('policy@example.com, other@example.com', $configuration['address']);
    $this->assertSame('*@allowed.com', $configuration['allowed']);
  }

}

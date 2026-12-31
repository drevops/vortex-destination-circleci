<?php

declare(strict_types=1);

namespace Drupal\Tests\reroute_email_symfony_mailer\Functional;

use Drupal\Tests\SchemaCheckTestTrait;
use Drupal\Tests\reroute_email\Functional\RerouteEmailBrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the configuration schema of the 'reroute_email' email adjuster.
 *
 * The adjuster configuration is saved in the mailer policies from the policy
 * form: the schema must match the saved configuration, which is flat.
 *
 * @group reroute_email_symfony_mailer
 */
#[Group('reroute_email_symfony_mailer')]
#[IgnoreDeprecations]
#[RunTestsInSeparateProcesses]
class PolicySchemaTest extends RerouteEmailBrowserTestBase {

  use SchemaCheckTestTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['reroute_email_symfony_mailer'];

  /**
   * {@inheritdoc}
   */
  protected array $permissions = ['administer mailer'];

  /**
   * Tests the schema of the adjuster in the global policy.
   */
  public function testPolicySchema(): void {
    // The adjuster is added to the global policy on installation of the module.
    $this->assertPolicySchema();
    $this->assertTrue($this->config('mailer_policy.mailer_policy._')->get('configuration.reroute_email.use_global'));

    // Save the policy with the form, without the global configuration.
    $this->drupalCreateRole([], 'editor', 'Editor');
    $this->drupalGet('admin/config/system/mailer/policy/_');
    $this->submitForm([
      'config[reroute_email][use_global]' => FALSE,
      'config[reroute_email][container][address]' => 'rerouted@example.com',
      'config[reroute_email][container][allowed]' => '*@allowed.com',
      'config[reroute_email][container][roles][editor]' => 'editor',
      'config[reroute_email][container][description]' => TRUE,
      'config[reroute_email][container][message]' => TRUE,
      'config[reroute_email][container][mailkeys_wrapper][mailkeys]' => 'user_mail',
      'config[reroute_email][container][mailkeys_wrapper][mailkeys_skip]' => 'contact_page_mail',
    ], 'Save');

    $configuration = $this->config('mailer_policy.mailer_policy._')->get('configuration.reroute_email');
    $this->assertSame([
      'use_global' => FALSE,
      'address' => 'rerouted@example.com',
      'roles' => ['editor'],
      'allowed' => '*@allowed.com',
      'description' => TRUE,
      'message' => TRUE,
      'mailkeys' => 'user_mail',
      'mailkeys_skip' => 'contact_page_mail',
    ], $configuration);
    $this->assertPolicySchema();

    // The settings are not saved when the global configuration is used.
    $this->drupalGet('admin/config/system/mailer/policy/_');
    $this->submitForm(['config[reroute_email][use_global]' => TRUE], 'Save');
    $this->assertSame(['use_global' => TRUE], $this->config('mailer_policy.mailer_policy._')->get('configuration.reroute_email'));
    $this->assertPolicySchema();
  }

  /**
   * Asserts that the global mailer policy complies with its schema.
   */
  protected function assertPolicySchema(): void {
    $this->assertConfigSchema(\Drupal::service('config.typed'), 'mailer_policy.mailer_policy._', $this->config('mailer_policy.mailer_policy._')->get());
  }

}

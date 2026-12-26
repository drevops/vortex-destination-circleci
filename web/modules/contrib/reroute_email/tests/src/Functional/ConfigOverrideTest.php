<?php

declare(strict_types=1);

namespace Drupal\Tests\reroute_email\Functional;

use Drupal\reroute_email\Enum\RerouteEmailSetting;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Test the settings form with overridden configuration.
 *
 * @group reroute_email
 */
#[Group('reroute_email')]
#[IgnoreDeprecations]
#[RunTestsInSeparateProcesses]
class ConfigOverrideTest extends RerouteEmailBrowserTestBase {

  /**
   * Message text that core shows when form values are overridden.
   */
  private const OVERRIDE_TEXT = 'These values are overridden. Changes on this form will be saved, but overrides will take precedence.';

  /**
   * Test that core lists the overridden settings on the settings form.
   */
  public function testConfigOverrideMessage(): void {
    // The message is added by core from Drupal 10.4.
    if (version_compare(\Drupal::VERSION, '10.4.0-dev', '<')) {
      $this->markTestSkipped('Core does not show the message about the overridden values before Drupal 10.4.');
    }

    // No overrides, no message.
    $this->drupalGet($this->rerouteSettingsFormPath);
    $this->assertSession()->pageTextNotContains(self::OVERRIDE_TEXT);

    // Override some settings, as it is usually done in settings.php.
    $settings['config']['reroute_email.settings'][RerouteEmailSetting::Enable->value] = (object) [
      'value' => TRUE,
      'required' => TRUE,
    ];
    $settings['config']['reroute_email.settings'][RerouteEmailSetting::Address->value] = (object) [
      'value' => static::$rerouteDestination,
      'required' => TRUE,
    ];
    $this->writeSettings($settings);

    // The message lists the overridden settings only.
    $this->drupalGet($this->rerouteSettingsFormPath);
    $this->assertSession()->elementTextContains('css', 'div[data-drupal-messages]', self::OVERRIDE_TEXT);
    $message = $this->assertSession()->elementExists('css', 'div[data-drupal-messages]');
    $this->assertTrue($message->hasLink('Enable rerouting'));
    $this->assertTrue($message->hasLink('Rerouting email addresses'));
    $this->assertFalse($message->hasLink('Skip email rerouting for roles:'));
  }

  /**
   * Test that the roles setting is saved as a list of role IDs.
   *
   * @throws \Behat\Mink\Exception\ResponseTextException
   */
  public function testRolesSaved(): void {
    $role = $this->drupalCreateRole([]);
    $this->drupalCreateRole([]);

    // Unchecked roles must not be saved.
    $this->configureRerouteEmail([
      RerouteEmailSetting::Roles->value => [$role],
    ]);
    $this->assertSame([$role], $this->rerouteConfig->get(RerouteEmailSetting::Roles->value));
  }

}

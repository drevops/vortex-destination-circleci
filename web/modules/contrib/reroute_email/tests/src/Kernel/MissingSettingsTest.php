<?php

declare(strict_types=1);

namespace Drupal\Tests\reroute_email\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\reroute_email\Enum\RerouteEmailSetting;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the sites whose settings lack the keys introduced in 2.1.0.
 *
 * Release 2.1.0 added the 'mailkeys_skip' and 'roles' settings to the default
 * configuration without an update hook, so a site updated from 2.0.x does not
 * have them.
 *
 * @group reroute_email
 */
#[Group('reroute_email')]
#[IgnoreDeprecations]
#[RunTestsInSeparateProcesses]
class MissingSettingsTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'reroute_email'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installConfig(['system', 'reroute_email']);

    // Simulate a site updated from 2.0.x.
    $this->writeSettings(
      [
        RerouteEmailSetting::Enable->value => TRUE,
        RerouteEmailSetting::Address->value => 'rerouted@example.com',
      ],
      [
        RerouteEmailSetting::MailkeysSkip->value,
        RerouteEmailSetting::Roles->value,
      ],
    );
  }

  /**
   * Writes the settings directly to the storage, as an older release did.
   *
   * The settings of such a site are not valid against the schema, so they must
   * not be saved through the configuration object, which checks the schema.
   *
   * @param array<string, mixed> $values
   *   The settings to set.
   * @param string[] $removed
   *   The names of the settings to remove.
   */
  protected function writeSettings(array $values, array $removed = []): void {
    $settings = $values + $this->config('reroute_email.settings')->get();
    foreach ($removed as $name) {
      unset($settings[$name]);
    }
    $this->container->get('config.storage')->write('reroute_email.settings', $settings);
    $this->container->get('config.factory')->reset('reroute_email.settings');
  }

  /**
   * Tests that an email is rerouted without warnings when settings are missing.
   */
  public function testReroutingWithoutNewSettings(): void {
    $message = [
      'id' => 'reroute_email_test',
      'module' => 'reroute_email',
      'key' => 'test',
      'to' => 'original@example.com',
      'subject' => 'Subject',
      'body' => ['Body'],
      'params' => [],
      'headers' => [],
      'send' => TRUE,
    ];

    $warnings = [];
    set_error_handler(static function (int $errno, string $errstr) use (&$warnings): bool {
      if ($errno & (E_WARNING | E_USER_WARNING)) {
        $warnings[] = $errstr;
        return TRUE;
      }
      return FALSE;
    });
    try {
      $this->container->get('plugin.manager.reroute_email_handler')
        ->processAllByType('hook_mail_alter', $message);
    }
    finally {
      restore_error_handler();
    }

    $this->assertSame([], $warnings);
    $this->assertSame('rerouted@example.com', $message['to']);
  }

  /**
   * Tests that the update hook adds the missing settings and keeps the others.
   */
  public function testUpdateAddsMissingSettings(): void {
    $this->container->get('module_handler')->loadInclude('reroute_email', 'install');
    $this->writeSettings(
      [RerouteEmailSetting::Mailkeys->value => 'user'],
      [
        RerouteEmailSetting::MailkeysSkip->value,
        RerouteEmailSetting::Roles->value,
      ],
    );

    $result = reroute_email_update_8203();

    $this->assertStringContainsString('mailkeys_skip, roles', (string) $result);
    $settings = $this->config('reroute_email.settings')->get();
    $this->assertSame('', $settings[RerouteEmailSetting::MailkeysSkip->value]);
    $this->assertSame([], $settings[RerouteEmailSetting::Roles->value]);
    $this->assertSame('user', $settings[RerouteEmailSetting::Mailkeys->value]);
    $this->assertSame('rerouted@example.com', $settings[RerouteEmailSetting::Address->value]);
    $this->assertCount(0, $this->container->get('config.typed')
      ->createFromNameAndData('reroute_email.settings', $settings)
      ->validate());
  }

  /**
   * Tests that the update hook does not change settings that already exist.
   */
  public function testUpdateKeepsExistingSettings(): void {
    $this->container->get('module_handler')->loadInclude('reroute_email', 'install');
    $this->config('reroute_email.settings')
      ->set(RerouteEmailSetting::MailkeysSkip->value, 'system')
      ->set(RerouteEmailSetting::Roles->value, [])
      ->save();

    $result = reroute_email_update_8203();

    $this->assertStringContainsString('already exist', (string) $result);
    $this->assertSame('system', $this->config('reroute_email.settings')->get(RerouteEmailSetting::MailkeysSkip->value));
  }

}

<?php

declare(strict_types=1);

namespace Drupal\Tests\reroute_email\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\user\Entity\Role;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the validation of the Reroute Email settings against their schema.
 *
 * @group reroute_email
 */
#[Group('reroute_email')]
#[IgnoreDeprecations]
#[RunTestsInSeparateProcesses]
class SettingsSchemaTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'reroute_email'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['reroute_email']);
    Role::create(['id' => 'editor', 'label' => 'Editor'])->save();
  }

  /**
   * Validates the settings and returns the messages by property path.
   *
   * @param array<string, mixed> $values
   *   The values to validate.
   *
   * @return string[]
   *   The violation messages, keyed by property path.
   */
  protected function validate(array $values): array {
    $violations = $this->container->get('config.typed')
      ->createFromNameAndData('reroute_email.settings', $values)
      ->validate();
    $messages = [];
    foreach ($violations as $violation) {
      $messages[$violation->getPropertyPath()] = (string) $violation->getMessage();
    }
    return $messages;
  }

  /**
   * Tests that the default settings are valid, without the address.
   */
  public function testDefaultSettings(): void {
    $settings = $this->config('reroute_email.settings')->get();
    $this->assertArrayNotHasKey('address', $settings);
    $this->assertSame([], $this->validate($settings));
  }

  /**
   * Tests the valid values of the settings.
   *
   * @param array<string, mixed> $values
   *   The values to merge into the default settings.
   *
   * @dataProvider validValuesProvider
   */
  #[DataProvider('validValuesProvider')]
  public function testValidValues(array $values): void {
    $settings = $values + $this->config('reroute_email.settings')->get();
    $this->assertSame([], $this->validate($settings));
  }

  /**
   * Provides valid values.
   *
   * @return array<string, array<mixed>>
   *   The arguments of the test.
   */
  public static function validValuesProvider(): array {
    return [
      'no address' => [[]],
      'null address' => [['address' => NULL]],
      'empty address' => [['address' => '']],
      'addresses' => [['address' => 'one@example.com, two@example.com']],
      'role' => [['roles' => ['editor']]],
      'enabled' => [['enable' => TRUE, 'description' => FALSE, 'message' => FALSE]],
    ];
  }

  /**
   * Tests the invalid values of the settings.
   *
   * @param array<string, mixed> $values
   *   The values to merge into the default settings.
   * @param array<string, string> $expected
   *   The expected violation messages, keyed by property path.
   *
   * @dataProvider invalidValuesProvider
   */
  #[DataProvider('invalidValuesProvider')]
  public function testInvalidValues(array $values, array $expected): void {
    $settings = $values + $this->config('reroute_email.settings')->get();
    $this->assertSame($expected, $this->validate($settings));
  }

  /**
   * Provides invalid values.
   *
   * @return array<string, array<mixed>>
   *   The arguments of the test.
   */
  public static function invalidValuesProvider(): array {
    return [
      'unknown role' => [
        ['roles' => ['missing']],
        ['roles.0' => "The 'user.role.missing' config does not exist."],
      ],
      'not a boolean' => [
        ['enable' => 'yes'],
        ['enable' => 'This value should be of the correct primitive type.'],
      ],
      'unknown key' => [
        ['unknown' => 'value'],
        ['unknown' => "'unknown' is not a supported key."],
      ],
    ];
  }

  /**
   * Tests that the settings other than the address cannot be missing.
   */
  public function testRequiredSettings(): void {
    $settings = $this->config('reroute_email.settings')->get();
    unset($settings['message']);
    $this->assertSame(
      ['' => "'message' is a required key."],
      $this->validate($settings),
    );
  }

}

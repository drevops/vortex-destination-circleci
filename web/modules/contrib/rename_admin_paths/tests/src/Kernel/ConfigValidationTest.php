<?php

declare(strict_types=1);

namespace Drupal\Tests\rename_admin_paths\Kernel;

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Validates that all rename_admin_paths config fully validates.
 *
 * @group rename_admin_paths
 */
#[Group('rename_admin_paths')]
#[RunTestsInSeparateProcesses]
class ConfigValidationTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'rename_admin_paths',
    'system',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $module_list = $this->container->get('extension.list.module');
    assert($module_list instanceof ModuleExtensionList);
    $discovered_module_path = realpath(
      DRUPAL_ROOT . '/' . $module_list->getPath('rename_admin_paths')
    );
    $test_module_path = realpath(dirname(__DIR__, 3));
    if ($discovered_module_path !== $test_module_path) {
      $this->markTestSkipped('Drupal discovered a different rename_admin_paths checkout.');
    }

    $this->installConfig(['rename_admin_paths']);
  }

  /**
   * Tests that the shipped settings config object is fully valid.
   */
  public function testSettingsConfigIsFullyValid(): void {
    $this->assertConfigIsFullyValid('rename_admin_paths.settings');
  }

  /**
   * Tests that the post-update converts integer flags to booleans.
   */
  public function testPathEnabledPostUpdateConvertsValuesToBooleans(): void {
    $this->config('rename_admin_paths.settings')
      ->set('admin_path', 1)
      ->set('user_path', 0)
      ->save();

    require_once dirname(__DIR__, 3) . '/rename_admin_paths.post_update.php';
    rename_admin_paths_post_update_convert_path_enabled_to_boolean();

    $config = $this->config('rename_admin_paths.settings');
    $this->assertTrue($config->get('admin_path'));
    $this->assertFalse($config->get('user_path'));
    $this->assertConfigIsFullyValid('rename_admin_paths.settings');
  }

  /**
   * Tests that invalid settings config produces validation violations.
   *
   * @param string $key
   *   The config key to set.
   * @param mixed $value
   *   The invalid config value.
   *
   * @dataProvider invalidSettingsProvider
   */
  #[DataProvider('invalidSettingsProvider')]
  public function testInvalidSettingsConfigIsNotFullyValid(string $key, mixed $value): void {
    $this->config('rename_admin_paths.settings')
      ->set($key, $value)
      ->save();

    $this->assertConfigHasViolations('rename_admin_paths.settings');
  }

  /**
   * Provides invalid settings values.
   *
   * @return \Generator
   *   Invalid settings values keyed by test case label.
   */
  public static function invalidSettingsProvider(): \Generator {
    yield 'admin path flag integer' => ['admin_path', 1];
    yield 'admin path flag string' => ['admin_path', '1'];
    yield 'user path flag integer' => ['user_path', 0];
    yield 'user path flag string' => ['user_path', '0'];
    yield 'admin path value empty' => ['admin_path_value', ''];
    yield 'user path value empty' => ['user_path_value', ''];
    yield 'admin path value invalid character' => ['admin_path_value', 'back@end'];
    yield 'user path value invalid character' => ['user_path_value', 'mem+ber'];
    yield 'admin path value reserved path' => ['admin_path_value', 'admin'];
    yield 'user path value reserved path' => ['user_path_value', 'user'];
    yield 'admin path value reserved path case variant' => ['admin_path_value', 'Admin'];
  }

  /**
   * Asserts that a config object produces zero validation violations.
   *
   * @param string $name
   *   The config object name.
   */
  protected function assertConfigIsFullyValid(string $name): void {
    $this->assertFalse($this->config($name)->isNew(), "Config '$name' exists.");
    $messages = $this->getConfigValidationMessages($name);
    $this->assertSame([], $messages, "Config '$name' must be fully valid.");
  }

  /**
   * Asserts that a config object produces validation violations.
   *
   * @param string $name
   *   The config object name.
   */
  protected function assertConfigHasViolations(string $name): void {
    $this->assertFalse($this->config($name)->isNew(), "Config '$name' exists.");
    $messages = $this->getConfigValidationMessages($name);
    $this->assertNotSame([], $messages, "Config '$name' must not be fully valid.");
  }

  /**
   * Gets validation violation messages for a config object.
   *
   * @param string $name
   *   The config object name.
   *
   * @return string[]
   *   Validation violation messages.
   */
  private function getConfigValidationMessages(string $name): array {
    $typed_config_manager = $this->container->get(TypedConfigManagerInterface::class);
    $violations = $typed_config_manager->get($name)->validate();
    $messages = [];
    foreach ($violations as $violation) {
      $messages[] = $violation->getPropertyPath() . ': ' . (string) $violation->getMessage();
    }
    return $messages;
  }

}

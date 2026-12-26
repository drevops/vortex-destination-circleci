<?php

declare(strict_types=1);

namespace Drupal\Tests\reroute_email_symfony_mailer\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\user\Entity\Role;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the validation of the adjuster configuration against its schema.
 *
 * @group reroute_email_symfony_mailer
 */
#[Group('reroute_email_symfony_mailer')]
#[IgnoreDeprecations]
#[RunTestsInSeparateProcesses]
class AdjusterSchemaTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'filter',
    'mailer_transport',
    'symfony_mailer',
    'mailer_policy',
    'reroute_email',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installSchema('user', ['users_data']);
    $this->installConfig(['mailer_transport', 'mailer_policy']);
    $this->container->get('module_installer')->install(['reroute_email_symfony_mailer']);
    Role::create(['id' => 'editor', 'label' => 'Editor'])->save();
  }

  /**
   * Validates the adjuster configuration in the global policy.
   *
   * @param array<string, mixed> $adjuster
   *   The configuration of the adjuster.
   *
   * @return string[]
   *   The violation messages, keyed by property path.
   */
  protected function validate(array $adjuster): array {
    $data = $this->config('mailer_policy.mailer_policy._')->get();
    $data['configuration']['reroute_email'] = $adjuster;
    $violations = $this->container->get('config.typed')
      ->createFromNameAndData('mailer_policy.mailer_policy._', $data)
      ->validate();
    $messages = [];
    foreach ($violations as $violation) {
      $messages[$violation->getPropertyPath()] = (string) $violation->getMessage();
    }
    return $messages;
  }

  /**
   * Tests that the configuration added on installation is valid.
   */
  public function testInstalledConfiguration(): void {
    $adjuster = $this->config('mailer_policy.mailer_policy._')->get('configuration.reroute_email');
    $this->assertSame(['use_global' => TRUE], $adjuster);
    $this->assertSame([], $this->validate($adjuster));
  }

  /**
   * Tests the valid configurations.
   *
   * @param array<string, mixed> $adjuster
   *   The configuration of the adjuster.
   *
   * @dataProvider validProvider
   */
  #[DataProvider('validProvider')]
  public function testValid(array $adjuster): void {
    $this->assertSame([], $this->validate($adjuster));
  }

  /**
   * Provides valid configurations.
   *
   * @return array<string, array<mixed>>
   *   The arguments of the test.
   */
  public static function validProvider(): array {
    return [
      'global configuration' => [['use_global' => TRUE]],
      'empty settings' => [
        [
          'use_global' => FALSE,
          'address' => '',
          'roles' => [],
          'allowed' => '',
          'description' => FALSE,
          'message' => FALSE,
          'mailkeys' => '',
          'mailkeys_skip' => '',
        ],
      ],
      'settings' => [
        [
          'use_global' => FALSE,
          'address' => 'one@example.com, two@example.com',
          'roles' => ['editor'],
          'allowed' => '*@allowed.com',
          'description' => TRUE,
          'message' => TRUE,
          'mailkeys' => 'user_mail',
          'mailkeys_skip' => 'contact_page_mail',
        ],
      ],
      'without address' => [['use_global' => FALSE, 'description' => TRUE]],
    ];
  }

  /**
   * Tests the invalid configurations.
   *
   * @param array<string, mixed> $adjuster
   *   The configuration of the adjuster.
   * @param array<string, string> $expected
   *   The expected violation messages, keyed by property path.
   *
   * @dataProvider invalidProvider
   */
  #[DataProvider('invalidProvider')]
  public function testInvalid(array $adjuster, array $expected): void {
    $this->assertSame($expected, $this->validate($adjuster));
  }

  /**
   * Provides invalid configurations.
   *
   * @return array<string, array<mixed>>
   *   The arguments of the test.
   */
  public static function invalidProvider(): array {
    $path = 'configuration.reroute_email';
    return [
      'unknown role' => [
        ['use_global' => FALSE, 'roles' => ['missing']],
        ["$path.roles.0" => "The 'user.role.missing' config does not exist."],
      ],
      'not a boolean' => [
        ['use_global' => FALSE, 'message' => 'yes'],
        ["$path.message" => 'This value should be of the correct primitive type.'],
      ],
      'nested configuration' => [
        ['use_global' => FALSE, 'container' => ['address' => 'one@example.com']],
        ["$path.container" => "'container' is not a supported key."],
      ],
    ];
  }

}

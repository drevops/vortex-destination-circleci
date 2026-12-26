<?php

declare(strict_types=1);

namespace Drupal\Tests\reroute_email_symfony_mailer\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\SchemaCheckTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the update flattening the configuration of the adjuster in policies.
 *
 * @group reroute_email_symfony_mailer
 */
#[Group('reroute_email_symfony_mailer')]
#[IgnoreDeprecations]
#[RunTestsInSeparateProcesses]
class FlattenConfigurationUpdateTest extends KernelTestBase {

  use SchemaCheckTestTrait;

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
    $this->container->get('module_handler')->loadInclude('reroute_email_symfony_mailer', 'install');
  }

  /**
   * Tests the update of the configuration saved by the policy form.
   *
   * @param array<string, mixed> $stored
   *   The configuration of the adjuster as it was saved before the update.
   * @param array<string, mixed> $expected
   *   The expected configuration of the adjuster after the update.
   *
   * @dataProvider configurationProvider
   */
  #[DataProvider('configurationProvider')]
  public function testUpdate(array $stored, array $expected): void {
    $storage = $this->container->get('entity_type.manager')->getStorage('mailer_policy');
    $name = 'mailer_policy.mailer_policy.symfony_mailer.verify';

    // Write directly in the storage: the legacy configuration does not match
    // the schema, which is checked when the configuration is saved.
    $data = $this->config($name)->getRawData();
    $data['configuration']['reroute_email'] = $stored;
    $this->container->get('config.storage')->write($name, $data);
    $this->container->get('config.factory')->reset();
    $storage->resetCache();
    $other_configuration = $data['configuration'];
    unset($other_configuration['reroute_email']);

    reroute_email_symfony_mailer_update_10001();

    $storage->resetCache();
    $configuration = $this->loadConfiguration('symfony_mailer.verify');
    $this->assertSame($expected, $configuration['reroute_email']);
    $this->assertConfigSchema($this->container->get('config.typed'), $name, $this->config($name)->get());
    unset($configuration['reroute_email']);
    $this->assertSame($other_configuration, $configuration, 'The other adjusters are not changed.');
    $this->assertSame(['use_global' => TRUE], $this->loadConfiguration('_')['reroute_email'], 'The global policy is not changed.');

    // The update can be run again.
    reroute_email_symfony_mailer_update_10001();
    $storage->resetCache();
    $this->assertSame($expected, $this->loadConfiguration('symfony_mailer.verify')['reroute_email']);
  }

  /**
   * Loads the configuration of a mailer policy.
   *
   * @param string $id
   *   The ID of the policy.
   *
   * @return array<string, mixed>
   *   The configuration of the policy.
   */
  protected function loadConfiguration(string $id): array {
    /** @var \Drupal\mailer_policy\Entity\MailerPolicyInterface $policy */
    $policy = $this->container->get('entity_type.manager')->getStorage('mailer_policy')->load($id);
    return $policy->getConfiguration();
  }

  /**
   * Provides the configuration saved by the policy form, and the result.
   *
   * @return array<string, array<mixed>>
   *   The arguments of the test.
   */
  public static function configurationProvider(): array {
    return [
      'custom settings' => [
        [
          'use_global' => 0,
          'container' => [
            'address' => 'rerouted@example.com',
            'allowed' => '*@allowed.com',
            'roles' => ['editor' => 'editor', 'administrator' => 0],
            'description' => 1,
            'message' => 0,
            'mailkeys_wrapper' => [
              'modules' => [0 => ''],
              'mailkeys' => 'user_mail',
              'mailkeys_skip' => 'contact_page_mail',
            ],
          ],
        ],
        [
          'use_global' => FALSE,
          'address' => 'rerouted@example.com',
          'roles' => ['editor'],
          'allowed' => '*@allowed.com',
          'description' => TRUE,
          'message' => FALSE,
          'mailkeys' => 'user_mail',
          'mailkeys_skip' => 'contact_page_mail',
        ],
      ],
      'settings of a policy without mail keys' => [
        [
          'use_global' => 0,
          'container' => [
            'address' => '',
            'allowed' => '',
            'roles' => ['editor' => 0],
            'description' => 0,
            'message' => 0,
          ],
        ],
        [
          'use_global' => FALSE,
          'address' => '',
          'roles' => [],
          'allowed' => '',
          'description' => FALSE,
          'message' => FALSE,
        ],
      ],
      'global configuration' => [
        [
          'use_global' => 1,
          'container' => [
            'address' => 'rerouted@example.com',
            'roles' => [],
          ],
        ],
        ['use_global' => TRUE],
      ],
      'already normalized' => [
        ['use_global' => FALSE, 'address' => 'rerouted@example.com', 'roles' => ['editor']],
        ['use_global' => FALSE, 'address' => 'rerouted@example.com', 'roles' => ['editor']],
      ],
    ];
  }

}

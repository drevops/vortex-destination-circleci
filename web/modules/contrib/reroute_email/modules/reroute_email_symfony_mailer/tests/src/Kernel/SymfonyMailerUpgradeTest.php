<?php

declare(strict_types=1);

namespace Drupal\Tests\reroute_email_symfony_mailer\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\mailer_policy\EmailAdjusterManagerInterface;
use Drupal\symfony_mailer\EmailInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the adjuster definition and the updates with Symfony Mailer 2.x.
 *
 * @group reroute_email_symfony_mailer
 */
#[Group('reroute_email_symfony_mailer')]
#[IgnoreDeprecations]
#[RunTestsInSeparateProcesses]
class SymfonyMailerUpgradeTest extends KernelTestBase {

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
  }

  /**
   * Tests that no definition is created for an adjuster that is not found.
   *
   * With an incompatible version of Symfony Mailer, the adjuster is not
   * discovered. A definition with only a weight broke the policy list with
   * "The plugin (reroute_email) did not specify an instance class".
   */
  public function testAdjusterNotDiscovered(): void {
    $definitions = [
      'mailer_to' => ['id' => 'mailer_to', 'class' => 'Foo'],
      'mailer_inline_css' => ['id' => 'mailer_inline_css', 'class' => 'Bar', 'weight' => 900],
    ];
    $expected = $definitions;
    reroute_email_symfony_mailer_mailer_adjuster_info_alter($definitions);
    $this->assertSame($expected, $definitions);
  }

  /**
   * Tests that the adjuster runs after the others, also with phase weights.
   */
  public function testAdjusterWeight(): void {
    $definitions = $this->container->get(EmailAdjusterManagerInterface::class)->getDefinitions();
    $weight = $definitions['reroute_email']['weight'];
    $this->assertIsInt($weight);
    unset($definitions['reroute_email']);
    foreach ($definitions as $id => $definition) {
      $this->assertGreaterThan(max((array) ($definition['weight'] ?? 0)), $weight, (string) $id);
    }

    // The weight of an adjuster can be an array keyed by the phase.
    $definitions = [
      'phased' => [
        'class' => 'Foo',
        'weight' => [
          EmailInterface::PHASE_BUILD => 100,
          EmailInterface::PHASE_POST_RENDER => 2000,
        ],
      ],
      'plain' => ['class' => 'Bar', 'weight' => 900],
      'reroute_email' => ['class' => 'Baz'],
    ];
    reroute_email_symfony_mailer_mailer_adjuster_info_alter($definitions);
    $this->assertSame(2100, $definitions['reroute_email']['weight']);
  }

  /**
   * Tests that the update of the policies runs after the Symfony Mailer ones.
   *
   * When upgrading from Symfony Mailer 1.x, the policies are moved to Mailer
   * Policy and renamed by the updates of Symfony Mailer.
   */
  public function testUpdateOrder(): void {
    require_once $this->root . '/core/includes/update.inc';
    $this->container->get('module_handler')->loadAllIncludes('install');
    // The available updates were cached on the installation of the module,
    // when the updates of Symfony Mailer were not loaded yet.
    $this->container->get('kernel')->resetContainer();
    // Drupal 10 does not keep the installed schema versions after the reset,
    // and ignores the update dependencies of a module without one.
    $registry = $this->container->get('update.update_hook_registry');
    $registry->setInstalledVersion('symfony_mailer', 20000);
    $registry->setInstalledVersion('reroute_email_symfony_mailer', 10000);

    $updates = array_keys(update_resolve_dependencies([
      'reroute_email_symfony_mailer' => 10001,
      'symfony_mailer' => 20001,
    ]));
    $position = array_search('reroute_email_symfony_mailer_update_10001', $updates, TRUE);
    $this->assertIsInt($position);
    foreach (['20001', '20002', '20003', '20005'] as $number) {
      $symfonyMailerPosition = array_search('symfony_mailer_update_' . $number, $updates, TRUE);
      $this->assertIsInt($symfonyMailerPosition, $number);
      $this->assertLessThan($position, $symfonyMailerPosition, $number);
    }
  }

}

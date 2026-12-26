<?php

declare(strict_types=1);

namespace Drupal\Tests\reroute_email\Kernel;

use Drupal\Component\Utility\DeprecationHelper;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the runtime requirements (status report) of Reroute Email.
 *
 * @group reroute_email
 */
#[Group('reroute_email')]
#[IgnoreDeprecations]
#[RunTestsInSeparateProcesses]
class RequirementsTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'reroute_email'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    // Before Drupal 11.2, the severity constants are defined by this file.
    require_once $this->root . '/core/includes/install.inc';
  }

  /**
   * Tests the warning displayed when the rerouting is enabled.
   */
  public function testRerouteRequirement(): void {
    $this->assertArrayNotHasKey('reroute_email', $this->getRuntimeRequirements());

    $this->config('reroute_email.settings')
      ->set('enable', TRUE)
      ->set('address', 'rerouted@example.com')
      ->save();
    $requirements = $this->getRuntimeRequirements();
    $this->assertArrayHasKey('reroute_email', $requirements);
    $this->assertSame('Reroute Email', (string) $requirements['reroute_email']['title']);
    $this->assertStringContainsString('rerouted@example.com', (string) $requirements['reroute_email']['value']);
    $this->assertArrayHasKey('severity', $requirements['reroute_email']);

    // Without address, the emails are aborted.
    $this->config('reroute_email.settings')->set('address', '')->save();
    $requirements = $this->getRuntimeRequirements();
    $this->assertStringContainsString('aborted', (string) $requirements['reroute_email']['value']);
  }

  /**
   * Gets the requirements of the runtime phase of Reroute Email.
   *
   * @return array<string, array<string, mixed>>
   *   The requirements.
   */
  protected function getRuntimeRequirements(): array {
    // The hook_requirements() of the runtime phase is replaced by
    // hook_runtime_requirements() in Drupal 11.3.
    [$hook, $arguments] = DeprecationHelper::backwardsCompatibleCall(
      \Drupal::VERSION,
      '11.3.0',
      fn () => ['runtime_requirements', []],
      fn () => ['requirements', ['runtime']],
    );

    // Only invoke Reroute Email: the other modules need the install system.
    $requirements = [];
    $module_handler = $this->container->get('module_handler');
    // Before Drupal 11.3, hook_requirements() is defined in the install file.
    $module_handler->loadInclude('reroute_email', 'install');
    $module_handler->invokeAllWith($hook, function (callable $implementation, string $module) use (&$requirements, $arguments): void {
      if ($module === 'reroute_email') {
        $requirements = $implementation(...$arguments);
      }
    });
    return $requirements;
  }

}

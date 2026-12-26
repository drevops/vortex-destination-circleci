<?php

declare(strict_types=1);

namespace Drupal\Tests\reroute_email\Kernel;

use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the order of the hook_mail_alter() implementations.
 *
 * Reroute Email must run last, to reroute the emails altered by other modules.
 *
 * @group reroute_email
 */
#[Group('reroute_email')]
#[IgnoreDeprecations]
#[RunTestsInSeparateProcesses]
class HookOrderTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'reroute_email',
    'reroute_email_order_test',
  ];

  /**
   * Tests that Reroute Email implements hook_mail_alter() last.
   */
  public function testMailAlterIsLast(): void {
    $modules = [];
    $this->container->get('module_handler')->invokeAllWith('mail_alter', function (callable $hook, string $module) use (&$modules): void {
      $modules[] = $module;
    });

    // The test module comes after Reroute Email in the module list.
    $this->assertContains('reroute_email_order_test', $modules);
    $this->assertSame('reroute_email', end($modules), implode(', ', $modules));
  }

}

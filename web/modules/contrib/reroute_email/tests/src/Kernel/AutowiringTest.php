<?php

declare(strict_types=1);

namespace Drupal\Tests\reroute_email\Kernel;

use Drupal\Core\DependencyInjection\AutowireTrait;
use Drupal\KernelTests\KernelTestBase;
use Drupal\reroute_email\Plugin\RerouteEmailHandler\HookMailAlter;
use Drupal\reroute_email\RerouteEmailHandlerPluginManager;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the autowiring of the plugin manager and the discovery by attribute.
 *
 * @group reroute_email
 */
#[Group('reroute_email')]
#[IgnoreDeprecations]
#[RunTestsInSeparateProcesses]
class AutowiringTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'reroute_email'];

  /**
   * Tests that the plugin manager can be autowired by its class name.
   */
  public function testAutowiring(): void {
    $manager = $this->container->get('plugin.manager.reroute_email_handler');
    $this->assertSame($manager, $this->container->get(RerouteEmailHandlerPluginManager::class));

    $consumer = new class($manager) {

      use AutowireTrait;

      public function __construct(public RerouteEmailHandlerPluginManager $manager) {}

    };
    $this->assertSame($manager, $consumer::create($this->container)->manager);
  }

  /**
   * Tests that the plugins are discovered from their attribute.
   */
  public function testDiscovery(): void {
    $definition = $this->container->get(RerouteEmailHandlerPluginManager::class)->getDefinition('reroute_email_hook_mail_alter');
    $this->assertSame(HookMailAlter::class, $definition['class']);
    $this->assertSame(['hook_mail_alter'], $definition['applied']);
  }

}

<?php

declare(strict_types=1);

namespace Drupal\Tests\reroute_email_symfony_mailer\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\mailer_policy\EmailAdjusterManagerInterface;
use Drupal\reroute_email\RerouteEmailHandlerPluginManager;
use Drupal\reroute_email_symfony_mailer\Plugin\EmailAdjuster\RerouteEmailAdjuster;
use Drupal\reroute_email_symfony_mailer\Plugin\RerouteEmailHandler\SymfonyMailer;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the handler plugin and the adjuster of the submodule.
 *
 * @group reroute_email_symfony_mailer
 */
#[Group('reroute_email_symfony_mailer')]
#[IgnoreDeprecations]
#[RunTestsInSeparateProcesses]
class HandlerDiscoveryTest extends KernelTestBase {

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
   * Tests that the handler plugin is discovered from its attribute.
   */
  public function testDiscovery(): void {
    $definition = $this->container->get(RerouteEmailHandlerPluginManager::class)->getDefinition('reroute_email_symfony_mailer');
    $this->assertSame(SymfonyMailer::class, $definition['class']);
    $this->assertSame(['symfony_mailer_adjuster'], $definition['applied']);
  }

  /**
   * Tests that the adjuster is created with the autowired plugin manager.
   */
  public function testAdjusterCreation(): void {
    $adjuster = $this->container->get(EmailAdjusterManagerInterface::class)->createInstance('reroute_email', ['use_global' => TRUE]);
    $this->assertInstanceOf(RerouteEmailAdjuster::class, $adjuster);
  }

}

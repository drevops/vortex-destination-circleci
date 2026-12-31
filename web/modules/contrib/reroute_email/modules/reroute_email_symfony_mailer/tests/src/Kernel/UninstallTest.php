<?php

declare(strict_types=1);

namespace Drupal\Tests\reroute_email_symfony_mailer\Kernel;

use Drupal\Core\Config\ConfigImporterException;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\ConfigTestTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the installation and the uninstallation of the submodule.
 *
 * The 'reroute_email' email adjuster is added to the global mailer policy on
 * installation and must be removed on uninstallation, otherwise the mailer
 * policies refer to a plugin which does not exist anymore.
 *
 * @group reroute_email_symfony_mailer
 */
#[Group('reroute_email_symfony_mailer')]
#[IgnoreDeprecations]
#[RunTestsInSeparateProcesses]
class UninstallTest extends KernelTestBase {

  use ConfigTestTrait;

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
   * Tests that the adjuster is removed from the policies on uninstallation.
   */
  public function testUninstall(): void {
    $storage = $this->container->get('entity_type.manager')->getStorage('mailer_policy');

    /** @var \Drupal\mailer_policy\Entity\MailerPolicyInterface|null $policy */
    $policy = $storage->load('_');
    $this->assertNotNull($policy, 'The global mailer policy exists.');
    $this->assertSame(['use_global' => TRUE], $policy->getConfiguration()['reroute_email'], 'The adjuster is added to the global policy on installation.');
    $this->assertStringContainsString('Reroute Email', $policy->getSummary(), 'The adjuster is listed in the summary of the global policy.');

    // Add the adjuster to another policy, which is not the global one.
    /** @var \Drupal\mailer_policy\Entity\MailerPolicyInterface|null $verify_policy */
    $verify_policy = $storage->load('symfony_mailer.verify');
    $this->assertNotNull($verify_policy, 'The policy of the verify emails exists.');
    $verify_policy->setConfiguration($verify_policy->getConfiguration() + ['reroute_email' => ['use_global' => FALSE]]);
    $verify_policy->save();

    $this->container->get('module_installer')->uninstall(['reroute_email_symfony_mailer']);

    $storage = $this->container->get('entity_type.manager')->getStorage('mailer_policy');
    $storage->resetCache();
    /** @var \Drupal\mailer_policy\Entity\MailerPolicyInterface|null $policy */
    $policy = $storage->load('_');
    $this->assertNotNull($policy, 'The global mailer policy is not deleted by the uninstallation.');
    $this->assertArrayNotHasKey('reroute_email', $policy->getConfiguration(), 'The adjuster is removed from the global policy.');
    $this->assertNotNull($storage->load('symfony_mailer.verify'), 'The other policy is not deleted by the uninstallation.');
    /** @var \Drupal\mailer_policy\Entity\MailerPolicyInterface $policy */
    foreach ($storage->loadMultiple() as $policy) {
      $this->assertArrayNotHasKey('reroute_email', $policy->getConfiguration(), 'The adjuster is removed from the policy ' . $policy->id() . '.');
      // The summary, shown in the list of the policies, creates the adjusters.
      $this->assertStringNotContainsString('Reroute Email', $policy->getSummary(), 'The summary of the policy ' . $policy->id() . ' is built without the adjuster.');
    }
  }

  /**
   * Tests the uninstallation by a configuration import.
   *
   * The uninstallation hook also runs on a configuration import, but the
   * imported policies replace the policies it updated.
   */
  public function testConfigImportUninstall(): void {
    $this->installConfig(['system']);
    $sync = $this->container->get('config.storage.sync');
    $this->copyConfig($this->container->get('config.storage'), $sync);
    $extensions = $sync->read('core.extension');
    $this->assertIsArray($extensions);
    unset($extensions['module']['reroute_email_symfony_mailer']);
    $sync->write('core.extension', $extensions);

    // The import is rejected if an imported policy still contains the adjuster,
    // as the policy depends on the module which provides the adjuster.
    $config_importer = $this->configImporter();
    try {
      $config_importer->import();
      $this->fail('The import of a policy containing the adjuster is rejected.');
    }
    catch (ConfigImporterException) {
      $this->assertStringContainsString('mailer_policy.mailer_policy._', implode(' ', $config_importer->getErrors()));
    }
    $this->assertTrue($this->container->get('module_handler')->moduleExists('reroute_email_symfony_mailer'));

    // The import succeeds once the adjuster is removed from the policy.
    $policy = $sync->read('mailer_policy.mailer_policy._');
    $this->assertIsArray($policy);
    unset($policy['configuration']['reroute_email']);
    $policy['dependencies'] = [];
    $sync->write('mailer_policy.mailer_policy._', $policy);
    $this->configImporter()->import();
    $this->assertFalse($this->container->get('module_handler')->moduleExists('reroute_email_symfony_mailer'));

    $storage = $this->container->get('entity_type.manager')->getStorage('mailer_policy');
    /** @var \Drupal\mailer_policy\Entity\MailerPolicyInterface|null $policy */
    $policy = $storage->load('_');
    $this->assertNotNull($policy, 'The global mailer policy is imported.');
    $this->assertArrayNotHasKey('reroute_email', $policy->getConfiguration());
    $this->assertStringNotContainsString('Reroute Email', $policy->getSummary());
  }

}

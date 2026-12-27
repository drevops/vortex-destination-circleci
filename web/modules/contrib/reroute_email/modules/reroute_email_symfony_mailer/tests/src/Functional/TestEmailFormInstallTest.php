<?php

declare(strict_types=1);

namespace Drupal\Tests\reroute_email_symfony_mailer\Functional;

use Drupal\Tests\reroute_email\Functional\RerouteEmailBrowserTestBase;
use Drupal\symfony_mailer\MailerLookupInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the test email form after installing the submodule.
 *
 * @group reroute_email_symfony_mailer
 */
#[Group('reroute_email_symfony_mailer')]
#[IgnoreDeprecations]
#[RunTestsInSeparateProcesses]
class TestEmailFormInstallTest extends RerouteEmailBrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['symfony_mailer', 'mailer_policy', 'mailer_transport'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    // Mailer Plus (Symfony Mailer 2.x) uses typed class constants, which are a
    // parse error before PHP 8.3.
    if (PHP_VERSION_ID < 80300) {
      $this->markTestSkipped('Mailer Plus (Symfony Mailer 2.x) requires PHP 8.3 or higher.');
    }
    parent::setUp();
  }

  /**
   * Tests that the form shows the policy right after the installation.
   *
   * Mailer Plus caches its definitions: they must not be stale when the
   * submodule is installed after they were built, without clearing the caches.
   */
  public function testFormAfterInstall(): void {
    $this->assertArrayNotHasKey('reroute_email', \Drupal::service(MailerLookupInterface::class)->getDefinitions());

    \Drupal::service('module_installer')->install(['reroute_email_symfony_mailer']);

    $this->drupalGet($this->rerouteTestFormPath);
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('Mailer policy');
  }

}

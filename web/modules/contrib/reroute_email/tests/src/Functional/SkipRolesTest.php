<?php

declare(strict_types=1);

namespace Drupal\Tests\reroute_email\Functional;

use Drupal\reroute_email\Enum\RerouteEmailHeader;
use Drupal\reroute_email\Enum\RerouteEmailSetting;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Test Reroute Email's with an allow-listed permission.
 *
 * @group reroute_email
 */
#[Group('reroute_email')]
#[IgnoreDeprecations]
#[RunTestsInSeparateProcesses]
class SkipRolesTest extends RerouteEmailBrowserTestBase {

  /**
   * Basic tests for the allowlisted addresses by the permission.
   *
   * @throws \Drupal\Core\Entity\EntityStorageException
   * @throws \Behat\Mink\Exception\ResponseTextException
   */
  public function testSkipRoles(): void {

    // Create a role.
    $role = $this->drupalCreateRole([]);

    // Configure to skip rerouting by a role.
    $this->configureRerouteEmail([
      RerouteEmailSetting::Enable->value => TRUE,
      RerouteEmailSetting::Address->value => static::$rerouteDestination,
      RerouteEmailSetting::Roles->value => [$role],
    ]);

    // Create a user.
    $account = $this->drupalCreateUser();
    $account->save();

    // Submit a test email (should be rerouted).
    $this->assertMailReroutedFromTestForm(['to' => $account->getEmail()]);

    // Add a role to already existed user.
    $account->addRole($role);
    $account->save();

    // Submit a test email (should not be rerouted).
    $this->assertMailNotReroutedFromTestForm(['to' => $account->getEmail()]);
    $this->assertMailHeader(RerouteEmailHeader::Reason->value, 'ROLE');
  }

}

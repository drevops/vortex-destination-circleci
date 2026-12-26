<?php

declare(strict_types=1);

namespace Drupal\Tests\reroute_email\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\reroute_email\Enum\RerouteEmailHeader;
use Drupal\reroute_email\Enum\RerouteEmailSetting;
use Drupal\reroute_email\RerouteEmailHandlerPluginInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that the deprecated constants of the plugin interface match the enums.
 *
 * @group reroute_email
 * @group legacy
 */
#[Group('reroute_email')]
#[Group('legacy')]
#[IgnoreDeprecations]
#[RunTestsInSeparateProcesses]
class DeprecatedConstantsTest extends KernelTestBase {

  /**
   * Tests that each constant has the value of its replacement enum case.
   */
  public function testConstantsMatchEnums(): void {
    $expected = [
      'REROUTE_EMAIL_ENABLE' => RerouteEmailSetting::Enable,
      'REROUTE_EMAIL_ADDRESS' => RerouteEmailSetting::Address,
      'REROUTE_EMAIL_ALLOWLIST' => RerouteEmailSetting::Allowlist,
      'REROUTE_EMAIL_ROLES' => RerouteEmailSetting::Roles,
      'REROUTE_EMAIL_DESCRIPTION' => RerouteEmailSetting::Description,
      'REROUTE_EMAIL_MESSAGE' => RerouteEmailSetting::Message,
      'REROUTE_EMAIL_MAILKEYS_WRAPPER' => RerouteEmailSetting::MailkeysWrapper,
      'REROUTE_EMAIL_MAILKEYS' => RerouteEmailSetting::Mailkeys,
      'REROUTE_EMAIL_MAILKEYS_SKIP' => RerouteEmailSetting::MailkeysSkip,
      'HEADER_REASON' => RerouteEmailHeader::Reason,
      'HEADER_STATUS' => RerouteEmailHeader::Status,
      'HEADER_BODY_UPDATED' => RerouteEmailHeader::BodyUpdated,
      'HEADER_MAIL_ID' => RerouteEmailHeader::MailKey,
      'HEADER_FORCE_SKIP' => RerouteEmailHeader::ForceSkip,
      'HEADER_BASE_URL' => RerouteEmailHeader::BaseUrl,
      'HEADER_ORIGINAL_TO' => RerouteEmailHeader::OriginalTo,
      'HEADER_ORIGINAL_CC' => RerouteEmailHeader::OriginalCc,
      'HEADER_ORIGINAL_BCC' => RerouteEmailHeader::OriginalBcc,
    ];

    // The constants are read by reflection, so that the deprecated API is not
    // flagged by the static analysis.
    $constants = (new \ReflectionClass(RerouteEmailHandlerPluginInterface::class))->getConstants();
    $this->assertEqualsCanonicalizing(array_keys($expected), array_keys($constants), 'Each deprecated constant has a replacement.');
    foreach ($expected as $name => $case) {
      $this->assertSame($case->value, $constants[$name], "The $name constant has the value of the enum case.");
    }

    $cases = array_merge(RerouteEmailSetting::cases(), RerouteEmailHeader::cases());
    $this->assertEqualsCanonicalizing($cases, array_values($expected), 'Each enum case replaces a constant.');
  }

}

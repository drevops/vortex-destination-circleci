<?php

declare(strict_types=1);

namespace Drupal\Tests\reroute_email_symfony_mailer\Functional;

use Drupal\Tests\reroute_email\Functional\TestEmailFormTest as MainTestEmailFormTest;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Test Reroute Email's form for sending a test email.
 *
 * @group reroute_email_symfony_mailer
 */
#[Group('reroute_email_symfony_mailer')]
#[IgnoreDeprecations]
#[RunTestsInSeparateProcesses]
class TestEmailFormTest extends MainTestEmailFormTest {

  use SymfonyMailerTestTrait;

  /**
   * {@inheritdoc}
   */
  protected string $reroutePluginId = "reroute_email_symfony_mailer";


  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'reroute_email_symfony_mailer',

    // Override transport with CaptureTransport for testing.
    'symfony_mailer_test',
  ];

}

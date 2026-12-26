<?php

declare(strict_types=1);

namespace Drupal\Tests\reroute_email_symfony_mailer\Functional;

use Drupal\Tests\reroute_email\Functional\AbortedEmailLogTest as MainAbortedEmailLogTest;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Test that aborted emails are logged.
 *
 * @group reroute_email_symfony_mailer
 */
#[Group('reroute_email_symfony_mailer')]
#[IgnoreDeprecations]
#[RunTestsInSeparateProcesses]
class AbortedEmailLogTest extends MainAbortedEmailLogTest {

  /**
   * {@inheritdoc}
   */
  protected string $reroutePluginId = 'reroute_email_symfony_mailer';

  /**
   * {@inheritdoc}
   */
  protected string $mailCollectorState = 'mailer_test.emails';

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'reroute_email_symfony_mailer',
    'dblog',

    // Set email transport DSN to 'null://default'.
    'symfony_mailer_test',
  ];

}

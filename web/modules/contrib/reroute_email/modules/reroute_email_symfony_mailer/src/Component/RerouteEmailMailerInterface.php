<?php

declare(strict_types=1);

namespace Drupal\reroute_email_symfony_mailer\Component;

use Drupal\symfony_mailer\Component\ComponentMailerInterface;

/**
 * Defines the mailer interface for reroute email test emails.
 */
interface RerouteEmailMailerInterface extends ComponentMailerInterface {

  /**
   * Sends a test email from the reroute email test form.
   *
   * @param array<string, mixed> $params
   *   The form values from the test email form.
   *
   * @return bool
   *   Whether successful.
   */
  public function sendTestEmail(array $params): bool;

}

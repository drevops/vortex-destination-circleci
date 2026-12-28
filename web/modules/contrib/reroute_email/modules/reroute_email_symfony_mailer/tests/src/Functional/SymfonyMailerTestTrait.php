<?php

declare(strict_types=1);

namespace Drupal\Tests\reroute_email_symfony_mailer\Functional;

use Drupal\reroute_email\Enum\RerouteEmailHeader;
use Drupal\reroute_email\RerouteEmailHandlerPluginInterface;
use Symfony\Component\Mime\Email;

/**
 * Trait for reroute email tests using symfony_mailer 2.x.
 *
 * Overrides mail collection methods to use the CaptureTransport key-value
 * store instead of Drupal state, which is how symfony_mailer 2.x stores
 * captured test emails.
 */
trait SymfonyMailerTestTrait {

  /**
   * {@inheritdoc}
   */
  public function getRecentEmail(): RerouteEmailHandlerPluginInterface {
    $emails = \Drupal::keyValue('symfony_mailer_test')->get('emails', []);
    $email = end($emails);
    $this->assertNotFalse($email, 'A captured email was found in the keyValue store.');
    $this->assertInstanceOf(Email::class, $email);

    return $this->createSymfonyEmailHandler($email);
  }

  /**
   * Creates a handler plugin that can inspect a captured Symfony Email.
   *
   * Uses the Symfony Email structured API (getTextBody, getHeaders, etc.)
   * which returns properly decoded data after keyValue deserialization.
   *
   * @param \Symfony\Component\Mime\Email $email
   *   The captured Symfony Email object.
   *
   * @return \Drupal\reroute_email\RerouteEmailHandlerPluginInterface
   *   A handler plugin for inspection.
   */
  protected function createSymfonyEmailHandler(Email $email): RerouteEmailHandlerPluginInterface {
    $to = implode(', ', array_map(fn($a) => $a->getAddress(), $email->getTo()));

    // Build headers from the Symfony Headers object.
    $headers = [];
    foreach ($email->getHeaders()->all() as $header) {
      $headers[$header->getName()] = $header->getBodyAsString();
    }

    // Ensure reroute-specific headers are mapped to the case-sensitive keys
    // expected by the base module.
    $reroute_headers = [
      'X-Rerouted-Status' => RerouteEmailHeader::Status->value,
      'X-Rerouted-Original-to' => RerouteEmailHeader::OriginalTo->value,
      'X-Rerouted-Original-cc' => 'X-Rerouted-Original-cc',
      'X-Rerouted-Original-bcc' => 'X-Rerouted-Original-bcc',
    ];

    foreach ($reroute_headers as $sym_key => $drupal_key) {
      if (isset($headers[$sym_key])) {
        $headers[$drupal_key] = $headers[$sym_key];
      }
      elseif (isset($headers[strtolower($sym_key)])) {
        $headers[$drupal_key] = $headers[strtolower($sym_key)];
      }
    }

    // HookMailAlter checks cc/bcc with case-insensitive getHeaderAddress()
    // but case-sensitive headerExist(). Ensure lowercase keys for
    // compatibility with both lookups.
    $cc = implode(', ', array_map(fn($a) => $a->getAddress(), $email->getCc()));
    $bcc = implode(', ', array_map(fn($a) => $a->getAddress(), $email->getBcc()));
    unset($headers['Cc'], $headers['Bcc']);
    if ($cc) {
      $headers['cc'] = $cc;
    }
    if ($bcc) {
      $headers['bcc'] = $bcc;
    }

    // Use getTextBody() for decoded plain text without MIME boundaries or
    // quoted-printable encoding. Fall back to stripped HTML.
    $body = $email->getTextBody() ?? strip_tags($email->getHtmlBody() ?? '');

    // Detect email source.
    $id = 'test_email_form';
    $module = 'reroute_email';

    // Symfony Mailer doesn't add 'X-Drupal-Mail-ID' by default.
    // Try to guess from subject or other markers if needed, or fallback to
    // reroute_email test form which is the most common source in these tests.
    if (str_contains((string) $email->getSubject(), '[feedback]')) {
      $id = 'contact_page';
      $module = 'contact';
    }

    $message = [
      'id' => $id,
      'module' => $module,
      'to' => $to,
      'subject' => (string) $email->getSubject(),
      'body' => $body,
      'headers' => $headers,
    ];

    /** @var \Drupal\reroute_email\RerouteEmailHandlerPluginManager $reroute_handlers_manager */
    $reroute_handlers_manager = \Drupal::service('plugin.manager.reroute_email_handler');

    return $reroute_handlers_manager->createInstance('reroute_email_hook_mail_alter', [
      'settings' => $this->rerouteConfig->getRawData(),
      'email' => $message,
    ]);
  }

  /**
   * {@inheritdoc}
   */
  public function assertMailReroutedFromTestForm(array $post, bool $reroute_expected = TRUE): void {
    // Clear captured emails before next step.
    \Drupal::keyValue('symfony_mailer_test')->delete('emails');

    // Submit the test form.
    $this->drupalGet($this->rerouteTestFormPath);
    $this->submitForm($post, 'Send email');
    $this->assertSession()->pageTextContains('Test email submitted for delivery from test form.');

    $post['subject'] = $post['subject'] ?? $this->rerouteFormDefaultSubject;
    $post['body'] = $post['body'] ?? $this->rerouteFormDefaultBody;
    $this->assertMailRerouted($post, $reroute_expected);
  }

}

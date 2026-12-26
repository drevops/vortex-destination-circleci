<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Notify;

use DrevOps\VortexTooling\Setting;

/**
 * Sends an email with PHP's mail().
 */
class EmailChannel extends Channel {

  const LABEL = 'email';

  #[Setting('VORTEX_NOTIFY_EMAIL_BRANCHES', 'Branches to send an email for. Empty for every branch', option: 'email-branches')]
  protected array $branches = [];

  #[Setting('VORTEX_NOTIFY_BRANCH', 'Deployed branch')]
  protected string $branch;

  #[Setting('VORTEX_NOTIFY_EMAIL_EVENT', 'Event for the email', fallbacks: ['VORTEX_NOTIFY_EVENT'])]
  protected string $event = 'post_deployment';

  #[Setting('VORTEX_NOTIFY_EMAIL_PROJECT', 'Project name', fallbacks: ['VORTEX_NOTIFY_PROJECT', 'VORTEX_PROJECT'])]
  protected string $project;

  #[Setting('VORTEX_NOTIFY_EMAIL_LABEL', 'Deployment label in the email', fallbacks: ['VORTEX_NOTIFY_LABEL'])]
  protected string $label;

  #[Setting('VORTEX_NOTIFY_EMAIL_ENVIRONMENT_URL', 'Environment URL in the email', fallbacks: ['VORTEX_NOTIFY_ENVIRONMENT_URL'])]
  protected string $environmentUrl;

  #[Setting('VORTEX_NOTIFY_EMAIL_LOGIN_URL', 'Login URL in the email. Empty for the login page of the environment', fallbacks: ['VORTEX_NOTIFY_LOGIN_URL'])]
  protected string $loginUrl = '';

  #[Setting('VORTEX_NOTIFY_EMAIL_LOG', 'Include the deployment log in the email', fallbacks: ['VORTEX_NOTIFY_LOG'])]
  protected bool $log = FALSE;

  #[Setting('VORTEX_NOTIFY_EMAIL_LOG_FILE', 'Log file for the email. Empty for the collected logs', fallbacks: ['VORTEX_NOTIFY_LOG_FILE'])]
  protected string $logFile = '';

  #[Setting('VORTEX_NOTIFY_EMAIL_FROM', 'Address to send the email from', option: 'email-from', fallbacks: ['DRUPAL_SITE_EMAIL'])]
  protected string $from;

  /**
   * Addresses in the To header.
   *
   * @var list<string>
   */
  #[Setting('VORTEX_NOTIFY_EMAIL_RECIPIENTS', 'Addresses to send the email to, each as "address" or "address|name"', option: 'email-recipients')]
  protected array $recipients;

  /**
   * Addresses in the Cc header.
   *
   * @var list<string>
   */
  #[Setting('VORTEX_NOTIFY_EMAIL_CC', 'Addresses to copy the email to, each as "address" or "address|name"', option: 'email-cc')]
  protected array $cc = [];

  /**
   * Addresses in the Bcc header.
   *
   * @var list<string>
   */
  #[Setting('VORTEX_NOTIFY_EMAIL_BCC', 'Addresses to copy the email to without showing them, each as "address" or "address|name"', option: 'email-bcc')]
  protected array $bcc = [];

  #[Setting('VORTEX_NOTIFY_EMAIL_SUBJECT', 'Subject template', option: 'email-subject')]
  protected string $subject = '%project% deployment notification of %label%';

  #[Setting('VORTEX_NOTIFY_EMAIL_MESSAGE', 'Message template', option: 'email-message')]
  protected string $message = self::MESSAGE . "\n\n%deployment_log%";

  /**
   * {@inheritdoc}
   */
  protected function send(string $deployment_log): void {
    $subject = $this->replaceTokens($this->subject);
    $message = $this->replaceTokens($this->message, ['deployment_log' => $deployment_log]);

    $this->print('From           : %s', $this->from);
    $this->print('Recipients     : %s', implode(', ', $this->recipients));

    $headers = ['From' => $this->from, 'Content-Type' => 'text/plain; charset=UTF-8'];

    if ($this->cc !== []) {
      $this->print('CC             : %s', implode(', ', $this->cc));
      $headers['Cc'] = $this->formatAddresses($this->cc);
    }

    if ($this->bcc !== []) {
      $this->print('BCC            : %s', implode(', ', $this->bcc));
      $headers['Bcc'] = $this->formatAddresses($this->bcc);
    }

    $this->print('Subject        : %s', $subject);

    // 1 message for all the recipients gives each CC and BCC address 1 copy.
    if (!mail($this->formatAddresses($this->recipients), $subject, $message, $headers)) {
      throw new \RuntimeException('Failed to send email notification via mail().');
    }

    $this->print('Email notification sent successfully to %d recipient(s).', count($this->recipients));
  }

  /**
   * Formats addresses for an email header.
   *
   * @param list<string> $addresses
   *   Addresses, each as 'address' or 'address|name'.
   *
   * @return string
   *   The addresses, such as '"Jane Doe" <jane@example.com>'.
   */
  protected function formatAddresses(array $addresses): string {
    $formatted = array_map(static function (string $address): string {
      [$email, $name] = array_map(trim(...), explode('|', $address, 2)) + [1 => ''];

      return $name === '' ? $email : sprintf('"%s" <%s>', addcslashes($name, '"\\'), $email);
    }, $addresses);

    return implode(', ', $formatted);
  }

}

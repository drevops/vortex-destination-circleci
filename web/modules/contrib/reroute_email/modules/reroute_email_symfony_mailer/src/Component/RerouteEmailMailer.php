<?php

declare(strict_types=1);

namespace Drupal\reroute_email_symfony_mailer\Component;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\reroute_email\RerouteEmailHelpersTrait;
use Drupal\symfony_mailer\Attribute\MailerInfo;
use Drupal\symfony_mailer\Component\ComponentMailerBase;
use Drupal\symfony_mailer\EmailInterface;

/**
 * Defines the component mailer for reroute email test emails.
 */
#[MailerInfo(
  base_tag: "reroute_email",
  sub_defs: ["test_email_form" => new TranslatableMarkup("Test Email Form")],
)]
class RerouteEmailMailer extends ComponentMailerBase implements RerouteEmailMailerInterface {

  use RerouteEmailHelpersTrait;

  /**
   * {@inheritdoc}
   */
  public function sendTestEmail(array $params): bool {
    $email = $this->newEmail('test_email_form');
    $email->setParams($params);

    // Set the To address in INIT phase since setTo() is restricted to this
    // phase only.
    if (!empty($params['to'])) {
      $email->setTo($this->extractEmailAddresses($params['to'], FALSE));
    }

    return $email->send();
  }

  /**
   * {@inheritdoc}
   */
  public function build(EmailInterface $email): void {
    $params = $email->getParams();
    // Cc/Bcc/Subject/Body must be set in BUILD phase (not INIT).
    if (!empty($params['cc'])) {
      $email->setCc($this->extractEmailAddresses($params['cc'], FALSE));
    }
    if (!empty($params['bcc'])) {
      $email->setBcc($this->extractEmailAddresses($params['bcc'], FALSE));
    }
    if (!empty($params['subject'])) {
      $email->setSubject($params['subject']);
    }
    if (!empty($params['body'])) {
      $email->setBody(['#markup' => $params['body']]);
    }
  }

}

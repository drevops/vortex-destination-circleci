<?php

declare(strict_types=1);

namespace Drupal\reroute_email;

/**
 * Defines the interface for RerouteEmailHandler plugins.
 */
interface RerouteEmailHandlerPluginInterface {

  /**
   * The key of the 'enable' setting.
   *
   * @deprecated in reroute_email:2.3.0 and is removed from
   *   reroute_email:3.0.0. Use RerouteEmailSetting::Enable->value instead.
   *
   * @see https://www.drupal.org/node/3625222
   */
  const REROUTE_EMAIL_ENABLE = 'enable';

  /**
   * The key of the 'address' setting.
   *
   * @deprecated in reroute_email:2.3.0 and is removed from
   *   reroute_email:3.0.0. Use RerouteEmailSetting::Address->value instead.
   *
   * @see https://www.drupal.org/node/3625222
   */
  const REROUTE_EMAIL_ADDRESS = 'address';

  /**
   * The key of the 'allowed' setting.
   *
   * @deprecated in reroute_email:2.3.0 and is removed from
   *   reroute_email:3.0.0. Use RerouteEmailSetting::Allowlist->value instead.
   *
   * @see https://www.drupal.org/node/3625222
   */
  const REROUTE_EMAIL_ALLOWLIST = 'allowed';

  /**
   * The key of the 'roles' setting.
   *
   * @deprecated in reroute_email:2.3.0 and is removed from
   *   reroute_email:3.0.0. Use RerouteEmailSetting::Roles->value instead.
   *
   * @see https://www.drupal.org/node/3625222
   */
  const REROUTE_EMAIL_ROLES = 'roles';

  /**
   * The key of the 'description' setting.
   *
   * @deprecated in reroute_email:2.3.0 and is removed from
   *   reroute_email:3.0.0. Use RerouteEmailSetting::Description->value instead.
   *
   * @see https://www.drupal.org/node/3625222
   */
  const REROUTE_EMAIL_DESCRIPTION = 'description';

  /**
   * The key of the 'message' setting.
   *
   * @deprecated in reroute_email:2.3.0 and is removed from
   *   reroute_email:3.0.0. Use RerouteEmailSetting::Message->value instead.
   *
   * @see https://www.drupal.org/node/3625222
   */
  const REROUTE_EMAIL_MESSAGE = 'message';

  /**
   * The key of the 'mailkeys_wrapper' setting.
   *
   * @deprecated in reroute_email:2.3.0 and is removed from
   *   reroute_email:3.0.0. Use
   *   RerouteEmailSetting::MailkeysWrapper->value instead.
   *
   * @see https://www.drupal.org/node/3625222
   */
  const REROUTE_EMAIL_MAILKEYS_WRAPPER = 'mailkeys_wrapper';

  /**
   * The key of the 'mailkeys' setting.
   *
   * @deprecated in reroute_email:2.3.0 and is removed from
   *   reroute_email:3.0.0. Use RerouteEmailSetting::Mailkeys->value instead.
   *
   * @see https://www.drupal.org/node/3625222
   */
  const REROUTE_EMAIL_MAILKEYS = 'mailkeys';

  /**
   * The key of the 'mailkeys_skip' setting.
   *
   * @deprecated in reroute_email:2.3.0 and is removed from
   *   reroute_email:3.0.0. Use
   *   RerouteEmailSetting::MailkeysSkip->value instead.
   *
   * @see https://www.drupal.org/node/3625222
   */
  const REROUTE_EMAIL_MAILKEYS_SKIP = 'mailkeys_skip';

  /**
   * The name of the 'X-Rerouted-Reason' header.
   *
   * @deprecated in reroute_email:2.3.0 and is removed from
   *   reroute_email:3.0.0. Use RerouteEmailHeader::Reason->value instead.
   *
   * @see https://www.drupal.org/node/3625222
   */
  const HEADER_REASON = "X-Rerouted-Reason";

  /**
   * The name of the 'X-Rerouted-Status' header.
   *
   * @deprecated in reroute_email:2.3.0 and is removed from
   *   reroute_email:3.0.0. Use RerouteEmailHeader::Status->value instead.
   *
   * @see https://www.drupal.org/node/3625222
   */
  const HEADER_STATUS = "X-Rerouted-Status";

  /**
   * The name of the 'X-Rerouted-Body-Details' header.
   *
   * @deprecated in reroute_email:2.3.0 and is removed from
   *   reroute_email:3.0.0. Use RerouteEmailHeader::BodyUpdated->value instead.
   *
   * @see https://www.drupal.org/node/3625222
   */
  const HEADER_BODY_UPDATED = "X-Rerouted-Body-Details";

  /**
   * The name of the 'X-Rerouted-Mail-Key' header.
   *
   * @deprecated in reroute_email:2.3.0 and is removed from
   *   reroute_email:3.0.0. Use RerouteEmailHeader::MailKey->value instead.
   *
   * @see https://www.drupal.org/node/3625222
   */
  const HEADER_MAIL_ID = "X-Rerouted-Mail-Key";

  /**
   * The name of the 'X-Rerouted-Force' header.
   *
   * @deprecated in reroute_email:2.3.0 and is removed from
   *   reroute_email:3.0.0. Use RerouteEmailHeader::ForceSkip->value instead.
   *
   * @see https://www.drupal.org/node/3625222
   */
  const HEADER_FORCE_SKIP = "X-Rerouted-Force";

  /**
   * The name of the 'X-Rerouted-Website' header.
   *
   * @deprecated in reroute_email:2.3.0 and is removed from
   *   reroute_email:3.0.0. Use RerouteEmailHeader::BaseUrl->value instead.
   *
   * @see https://www.drupal.org/node/3625222
   */
  const HEADER_BASE_URL = "X-Rerouted-Website";

  /**
   * The name of the 'X-Rerouted-Original-to' header.
   *
   * @deprecated in reroute_email:2.3.0 and is removed from
   *   reroute_email:3.0.0. Use RerouteEmailHeader::OriginalTo->value instead.
   *
   * @see https://www.drupal.org/node/3625222
   */
  const HEADER_ORIGINAL_TO = "X-Rerouted-Original-to";

  /**
   * The name of the 'X-Rerouted-Original-cc' header.
   *
   * @deprecated in reroute_email:2.3.0 and is removed from
   *   reroute_email:3.0.0. Use RerouteEmailHeader::OriginalCc->value instead.
   *
   * @see https://www.drupal.org/node/3625222
   */
  const HEADER_ORIGINAL_CC = "X-Rerouted-Original-cc";

  /**
   * The name of the 'X-Rerouted-Original-bcc' header.
   *
   * @deprecated in reroute_email:2.3.0 and is removed from
   *   reroute_email:3.0.0. Use RerouteEmailHeader::OriginalBcc->value instead.
   *
   * @see https://www.drupal.org/node/3625222
   */
  const HEADER_ORIGINAL_BCC = "X-Rerouted-Original-bcc";

  /**
   * Get email ID.
   */
  public function getMailKey(): ?string;

  /**
   * Get email module.
   */
  public function getMailModule(): ?string;

  /**
   * Get email subject.
   */
  public function getSubject(): string;

  /**
   * Get email To address.
   *
   * @return string|null
   *   The addresses, separated by commas.
   */
  public function getAddressTo();

  /**
   * Get email To address.
   */
  public function setAddressTo(string $to): void;

  /**
   * Get email CC address(es).
   *
   * @return string|null
   *   The addresses, separated by commas.
   */
  public function getAddressCc();

  /**
   * Set email CC address(es).
   */
  public function setAddressCc(?string $cc): void;

  /**
   * Get email BCC address(es).
   *
   * @return string|null
   *   The addresses, separated by commas.
   */
  public function getAddressBcc();

  /**
   * Set email BCC address(es).
   */
  public function setAddressBcc(?string $bcc): void;

  /**
   * Get email header.
   */
  public function getHeader(string $name): ?string;

  /**
   * Set email header.
   */
  public function setHeader(string $name, string $value): void;

  /**
   * Check email header availability.
   */
  public function headerExist(string $name): bool;

  /**
   * Get email body.
   *
   * @param bool $force_plain
   *   Whether to force body as plain text.
   *
   * @return mixed
   *   The body: a string or the structure used by the email system.
   */
  public function getBody(bool $force_plain = FALSE);

  /**
   * Prepends a text value to the email body.
   *
   * @param string $prepend
   *   A plain text to be prepended to the email body.
   *   Line break tags will be added automatically in the case of HTML emails.
   */
  public function prependBody(string $prepend): void;

  /**
   * Abort sending of the email.
   */
  public function setAsAborted(bool $skip = TRUE): void;

  /**
   * Get rerouted email raw data for logging purposes.
   *
   * @return array<string, mixed>
   *   The data of the email.
   */
  public function getRawData(): array;

}

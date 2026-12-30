<?php

declare(strict_types=1);

namespace Drupal\reroute_email\Enum;

/**
 * The keys of the Reroute Email settings.
 *
 * These are the keys of the 'reroute_email.settings' configuration and of the
 * settings of the RerouteEmailHandler plugins.
 *
 * @see \Drupal\reroute_email\RerouteEmailHandlerPluginInterface
 */
enum RerouteEmailSetting: string {
  case Enable = 'enable';
  case Address = 'address';
  case Allowlist = 'allowed';
  case Roles = 'roles';
  case Description = 'description';
  case Message = 'message';
  case MailkeysWrapper = 'mailkeys_wrapper';
  case Mailkeys = 'mailkeys';
  case MailkeysSkip = 'mailkeys_skip';
}

<?php

declare(strict_types=1);

namespace Drupal\reroute_email\Enum;

/**
 * The headers added to the emails processed by Reroute Email.
 *
 * @see \Drupal\reroute_email\RerouteEmailHandlerPluginInterface
 */
enum RerouteEmailHeader: string {
  case Reason = 'X-Rerouted-Reason';
  case Status = 'X-Rerouted-Status';
  case BodyUpdated = 'X-Rerouted-Body-Details';
  case MailKey = 'X-Rerouted-Mail-Key';
  case ForceSkip = 'X-Rerouted-Force';
  case BaseUrl = 'X-Rerouted-Website';
  case OriginalTo = 'X-Rerouted-Original-to';
  case OriginalCc = 'X-Rerouted-Original-cc';
  case OriginalBcc = 'X-Rerouted-Original-bcc';
}

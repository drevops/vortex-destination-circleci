<?php

declare(strict_types=1);

namespace Drupal\reroute_email\Attribute;

use Drupal\Component\Plugin\Attribute\Plugin;

/**
 * Defines a RerouteEmailHandler attribute for plugin discovery.
 *
 * Plugin namespace: Plugin\RerouteEmailHandler.
 *
 * @see \Drupal\reroute_email\RerouteEmailHandlerPluginManager
 * @see \Drupal\reroute_email\RerouteEmailHandlerPluginInterface
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
class RerouteEmailHandler extends Plugin {

  /**
   * Constructs a RerouteEmailHandler attribute.
   *
   * @param string $id
   *   The plugin ID.
   * @param string[] $applied
   *   Where the plugin is automatically run. Allowed values:
   *   - hook_mail_alter;
   *   - symfony_mailer_adjuster.
   * @param class-string|null $deriver
   *   (optional) The deriver class.
   */
  public function __construct(
    public readonly string $id,
    public readonly array $applied,
    public readonly ?string $deriver = NULL,
  ) {}

}

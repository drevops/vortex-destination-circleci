<?php

declare(strict_types=1);

namespace Drupal\reroute_email\Annotation;

use Drupal\Component\Annotation\Plugin;

/**
 * Defines a RerouteEmailHandler item annotation object.
 *
 * Kept for backward compatibility: use the attribute class instead.
 *
 * @see \Drupal\reroute_email\Attribute\RerouteEmailHandler
 *
 * @Annotation
 */
class RerouteEmailHandler extends Plugin {

  /**
   * The plugin ID.
   *
   * @var string
   */
  public string $id;


  /**
   * Where the plugin is automatically run.
   *
   * Allowed values:
   *  - hook_mail_alter;
   *  - symfony_mailer_adjuster.
   *
   * @var string[]
   */
  public array $applied;

}

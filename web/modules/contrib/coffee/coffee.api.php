<?php

/**
 * @file
 * Hooks provided by Coffee module.
 */

use Drupal\Core\Url;
use Drupal\views\Views;

/**
 * @addtogroup hooks
 * @{
 */

/**
 * Extend the Coffee functionality with your own commands and items.
 *
 * Only return items the current user is allowed to access. Hook implementations
 * are responsible for checking access and validating allowed destinations,
 * including any user-controlled input used to construct URLs. Coffee strips
 * dangerous URL schemes but does not restrict destinations to trusted sites.
 *
 * @return array
 *   A list of command items. Each item is an associative array with these keys:
 *   - value: The destination URL string, preferably generated from a known
 *     Drupal route or entity. Selecting a result navigates to this URL. Coffee
 *     uses \Drupal\Component\Utility\UrlHelper::stripDangerousProtocols() to
 *     remove dangerous schemes such as 'javascript:'. Do not HTML-escape it.
 *   - label: The display label as plain text. Coffee HTML-escapes this value
 *     before rendering, so do not pre-escape it or include HTML markup.
 *   - command: A plain-text search string, such as ':simple' or ':x Article'.
 *     Coffee matches the user's query against this string, the label, and the
 *     URL. This value is not executed or rendered as HTML; do not HTML-escape
 *     it.
 */
function hook_coffee_commands() {
  $commands = [];

  // Basic example, for 1 result.
  $commands[] = [
    'value' => Url::fromRoute('my.simple.route')->toString(),
    'label' => 'Simple',
    // Every result should include a command.
    'command' => ':simple',
  ];

  // More advanced example to include view results.
  if ($view = Views::getView('frontpage')) {
    $view->setDisplay();
    $view->preExecute();
    $view->execute();

    foreach ($view->result as $row) {
      $entity = $row->_entity;
      if (!$entity->access('view')) {
        continue;
      }

      $commands[] = [
        'value' => $entity->toUrl()->toString(),
        'label' => 'Pub: ' . $entity->label(),
        // You can also specify commands that if the user enters, this command
        // should show.
        'command' => ':x ' . $entity->label(),
      ];
    }
  }

  return $commands;
}

/**
 * @} End of "addtogroup hooks"
 */

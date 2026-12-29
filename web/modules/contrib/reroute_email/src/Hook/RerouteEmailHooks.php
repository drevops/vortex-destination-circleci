<?php

declare(strict_types=1);

namespace Drupal\reroute_email\Hook;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Extension\ProceduralCall;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Hook\Attribute\ReorderHook;
use Drupal\Core\Hook\Order\Order;
use Drupal\Core\Hook\Order\OrderAfter;
use Drupal\Core\Link;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\reroute_email\Enum\RerouteEmailSetting;
use Drupal\reroute_email\RerouteEmailHandlerPluginManager;

/**
 * Hook implementations of Reroute Email.
 *
 * Drupal 10 and Drupal 11 before 11.1 do not discover this class: the
 * procedural implementations of reroute_email.module and
 * reroute_email.install are used instead.
 */
final class RerouteEmailHooks {

  use StringTranslationTrait;

  /**
   * Constructs a RerouteEmailHooks object.
   *
   * @param \Drupal\reroute_email\RerouteEmailHandlerPluginManager $pluginManagerRerouteEmailHandler
   *   The Reroute Email handler plugin manager.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory.
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $moduleHandler
   *   The module handler.
   */
  public function __construct(
    protected readonly RerouteEmailHandlerPluginManager $pluginManagerRerouteEmailHandler,
    protected readonly ConfigFactoryInterface $configFactory,
    protected readonly ModuleHandlerInterface $moduleHandler,
  ) {}

  /**
   * Implements hook_mail_alter().
   *
   * Alter destination of outgoing emails if reroute_email is enabled.
   *
   * Reroute Email must run last, to reroute the emails altered by other
   * modules. Before Drupal 11.2, this is done by
   * reroute_email_module_implements_alter(), which is ignored from 11.2.
   * The implementation of the Queue Mail module, which queues the emails, must
   * run after this one so that the queued emails are rerouted.
   *
   * @param mixed $message
   *   The email message.
   *
   * @throws \Drupal\Component\Plugin\Exception\PluginException
   */
  #[Hook('mail_alter')]
  #[ReorderHook('mail_alter', class: self::class, method: 'mailAlter', order: Order::Last)]
  #[ReorderHook('mail_alter', class: ProceduralCall::class, method: 'queue_mail_mail_alter', order: new OrderAfter(modules: ['reroute_email']))]
  public function mailAlter(mixed &$message): void {
    // Skip processing empty emails.
    if (empty($message) || !is_array($message)) {
      return;
    }

    $this->pluginManagerRerouteEmailHandler->processAllByType("hook_mail_alter", $message);
  }

  /**
   * Implements hook_runtime_requirements().
   *
   * Displays a warning on the status report when the rerouting is enabled, and
   * an error if Symfony Mailer is used without its submodule. Before Drupal
   * 11.3, reroute_email_requirements() is used.
   *
   * @return array<string, array<string, mixed>>
   *   The requirements.
   */
  #[Hook('runtime_requirements')]
  public function runtimeRequirements(): array {
    $requirements = [];

    $reroute_config = $this->configFactory->get('reroute_email.settings');
    if ($reroute_config->get(RerouteEmailSetting::Enable->value)) {
      $placeholders = [
        '@configure_link' => Link::createFromRoute($this->t('configure allow list'), 'reroute_email.settings')->toString(),
        '%addresses' => $reroute_config->get(RerouteEmailSetting::Address->value) ?? '',
      ];

      if (empty($placeholders['%addresses'])) {
        $message = $this->t('All outgoing emails (@configure_link) would be aborted and recorded in the recent log entries (if enabled).', $placeholders);
      }
      else {
        $message = $this->t('All outgoing emails (@configure_link) would be rerouted to: %addresses', $placeholders);
      }

      $requirements['reroute_email'] = [
        'title' => $this->t('Reroute Email'),
        'value' => $message,
        'severity' => $this->getSeverity('Warning'),
      ];
    }

    // Validate the proper work with Drupal Symfony Mailer module.
    if ($this->moduleHandler->moduleExists('symfony_mailer') &&
      !$this->moduleHandler->moduleExists('reroute_email_symfony_mailer')) {
      $requirements['reroute_email_symfony_mailer'] = [
        'title' => $this->t('Reroute Email (Symfony Mailer support)'),
        'description' => $this->t('"Reroute Email (Symfony Mailer support)" module is required to work with Symfony Mailer. You can enable it @extend_link.', [
          '@extend_link' => Link::createFromRoute($this->t('here'), 'system.modules_list')->toString(),
        ]),
        'severity' => $this->getSeverity('Error'),
      ];
    }

    return $requirements;
  }

  /**
   * Gets a requirement severity, compatible with Drupal 10.3 to 11.
   *
   * @param string $case
   *   The name of the RequirementSeverity case: "Warning" or "Error".
   *
   * @return mixed
   *   The enum case, or the REQUIREMENT_* constant before Drupal 11.2.
   */
  private function getSeverity(string $case): mixed {
    $enum = 'Drupal\\Core\\Extension\\Requirement\\RequirementSeverity';
    if (enum_exists($enum)) {
      return constant($enum . '::' . $case);
    }
    return constant('REQUIREMENT_' . strtoupper($case));
  }

}

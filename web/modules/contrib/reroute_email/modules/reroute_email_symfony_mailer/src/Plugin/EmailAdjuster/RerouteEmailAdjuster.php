<?php

declare(strict_types=1);

namespace Drupal\reroute_email_symfony_mailer\Plugin\EmailAdjuster;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\mailer_policy\Attribute\EmailAdjuster;
use Drupal\mailer_policy\EmailAdjusterBase;
use Drupal\reroute_email\Enum\RerouteEmailSetting;
use Drupal\reroute_email\Form\SettingsForm;
use Drupal\reroute_email\RerouteEmailHandlerPluginManager;
use Drupal\symfony_mailer\EmailInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Defines the Reroute Email Adjuster.
 */
#[EmailAdjuster(
  id: "reroute_email",
  label: new TranslatableMarkup("Reroute Email"),
  description: new TranslatableMarkup("Reroute Email."),
)]
class RerouteEmailAdjuster extends EmailAdjusterBase implements ContainerFactoryPluginInterface {

  /**
   * A config factory for retrieving required config settings.
   *
   * @var \Drupal\Core\Config\ConfigFactoryInterface
   */
  protected ConfigFactoryInterface $configFactory;

  /**
   * The reroute email handler plugin manager.
   *
   * @var \Drupal\reroute_email\RerouteEmailHandlerPluginManager
   */
  protected RerouteEmailHandlerPluginManager $rerouteHandlerManager;

  /**
   * {@inheritdoc}
   *
   * @param \Symfony\Component\DependencyInjection\ContainerInterface $container
   *   The service container.
   * @param array<string, mixed> $configuration
   *   The configuration of the plugin instance.
   * @param string $plugin_id
   *   The plugin ID.
   * @param mixed $plugin_definition
   *   The plugin definition.
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('config.factory'),
      $container->get(RerouteEmailHandlerPluginManager::class)
    );
  }

  /**
   * Constructs a new object.
   *
   * @param array<string, mixed> $configuration
   *   A configuration array containing information about the plugin instance.
   * @param string $plugin_id
   *   The plugin ID for the plugin instance.
   * @param mixed $plugin_definition
   *   The plugin implementation definition.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $config_factory
   *   The factory for configuration objects.
   * @param \Drupal\reroute_email\RerouteEmailHandlerPluginManager $reroute_handler_manager
   *   The reroute email handler plugin manager.
   */
  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    ConfigFactoryInterface $config_factory,
    RerouteEmailHandlerPluginManager $reroute_handler_manager,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
    $this->configFactory = $config_factory;
    $this->rerouteHandlerManager = $reroute_handler_manager;
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current state of the form.
   *
   * @return array<string, mixed>
   *   The form array.
   */
  public function settingsForm(array $form, FormStateInterface $form_state): array {
    $form = parent::settingsForm($form, $form_state);

    // The policy form saves the raw form values: normalize them on validation.
    $form['#element_validate'][] = [static::class, 'normalizeFormValues'];

    $form['use_global'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Use global configuration'),
      '#description' => $this->t('Use default settings from Reroute Email <a href="@link" target="_blank">settings page</a>.',
        ['@link' => Url::fromRoute('reroute_email.settings')->toString()]
      ),
      '#default_value' => $this->configuration['use_global'] ?? TRUE,
      '#weight' => -100,
    ];

    $form['container'] = [
      '#type' => 'container',
      '#states' => [
        'visible' => [
          ':input[name="config[reroute_email][use_global]"]' => ['checked' => FALSE],
        ],
      ],
    ];

    SettingsForm::buildSettingsForm($form['container'], $this->getParams());

    /** @var \Drupal\mailer_policy\Entity\MailerPolicyInterface $policy_entity */
    $policy_entity = $form_state->getBuildInfo()["callback_object"]->getEntity();
    if (str_contains($policy_entity->getTag(), '.')) {
      $form['container'][RerouteEmailSetting::MailkeysWrapper->value]['#access'] = FALSE;
    }

    return $form;
  }

  /**
   * Normalizes the values of the adjuster form before they are saved.
   *
   * @param array<string, mixed> $element
   *   The element of the adjuster in the policy form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current state of the form.
   */
  public static function normalizeFormValues(array &$element, FormStateInterface $form_state): void {
    $form_state->setValue($element['#parents'], static::normalizeConfiguration($form_state->getValue($element['#parents']) ?? []));
  }

  /**
   * Normalizes the configuration of the adjuster.
   *
   * The policy form saves its raw values: the settings are nested in the
   * 'container' and 'mailkeys_wrapper' elements, the values of the display-only
   * elements are included, the roles are a map with 0 for the unchecked ones
   * and the booleans are integers. The settings are only saved if the global
   * configuration is not used. A configuration which is already normalized is
   * not changed.
   *
   * @param array<string, mixed> $configuration
   *   The configuration of the adjuster.
   *
   * @return array<string, mixed>
   *   The normalized configuration.
   */
  public static function normalizeConfiguration(array $configuration): array {
    $normalized = ['use_global' => (bool) ($configuration['use_global'] ?? TRUE)];
    if ($normalized['use_global']) {
      return $normalized;
    }

    $settings = $configuration['container'] ?? $configuration;
    $settings += $settings[RerouteEmailSetting::MailkeysWrapper->value] ?? [];

    $types = [
      RerouteEmailSetting::Address->value => 'string',
      RerouteEmailSetting::Roles->value => 'array',
      RerouteEmailSetting::Allowlist->value => 'string',
      RerouteEmailSetting::Description->value => 'bool',
      RerouteEmailSetting::Message->value => 'bool',
      RerouteEmailSetting::Mailkeys->value => 'string',
      RerouteEmailSetting::MailkeysSkip->value => 'string',
    ];
    foreach ($types as $key => $type) {
      if (isset($settings[$key])) {
        $normalized[$key] = match ($type) {
          'string' => (string) $settings[$key],
          'bool' => (bool) $settings[$key],
          'array' => array_values(array_filter((array) $settings[$key])),
        };
      }
    }

    return $normalized;
  }

  /**
   * {@inheritdoc}
   */
  public function build(EmailInterface $email): void {
    $this->rerouteHandlerManager->processAllByType('symfony_mailer_adjuster', $email, TRUE, FALSE, $this->getParams());
  }

  /**
   * {@inheritdoc}
   */
  public function postRender(EmailInterface $email): void {
    $this->rerouteHandlerManager->processAllByType('symfony_mailer_adjuster', $email, FALSE, TRUE, $this->getParams());
  }

  /**
   * Provide parameters for rerouting.
   *
   * @return array<string, mixed>|null
   *   An array of parameters to be used in rerouting or null if defaulted.
   */
  private function getParams(): ?array {
    if ($this->configuration['use_global'] ?? TRUE) {
      return NULL;
    }

    return [
      RerouteEmailSetting::Address->value => $this->configuration[RerouteEmailSetting::Address->value] ?? $this->configFactory->get('system.site')->get('mail'),
      RerouteEmailSetting::Allowlist->value => $this->configuration[RerouteEmailSetting::Allowlist->value] ?? '',
      RerouteEmailSetting::Roles->value => $this->configuration[RerouteEmailSetting::Roles->value] ?? [],
      RerouteEmailSetting::Description->value => $this->configuration[RerouteEmailSetting::Description->value] ?? FALSE,
      RerouteEmailSetting::Message->value => $this->configuration[RerouteEmailSetting::Message->value] ?? FALSE,
      RerouteEmailSetting::MailkeysSkip->value => $this->configuration[RerouteEmailSetting::MailkeysSkip->value] ?? '',
      RerouteEmailSetting::Mailkeys->value => $this->configuration[RerouteEmailSetting::Mailkeys->value] ?? '',
    ];
  }

}

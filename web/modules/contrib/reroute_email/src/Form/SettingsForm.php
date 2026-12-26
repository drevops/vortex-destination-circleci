<?php

declare(strict_types=1);

namespace Drupal\reroute_email\Form;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\ConfigTarget;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\Core\Security\TrustedCallbackInterface;
use Drupal\Core\Url;
use Drupal\reroute_email\Enum\RerouteEmailSetting;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Implements a settings form for Reroute Email configuration.
 */
class SettingsForm extends ConfigFormBase implements TrustedCallbackInterface {

  /**
   * An editable config.
   *
   * @var \Drupal\Core\Config\Config
   */
  protected $rerouteConfig;

  /**
   * The module handler.
   *
   * @var \Drupal\Core\Extension\ModuleHandlerInterface
   */
  protected $moduleHandler;

  /**
   * The messenger.
   *
   * @var \Drupal\Core\Messenger\MessengerInterface
   */
  protected $messenger;

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'reroute_email_settings';
  }

  /**
   * {@inheritdoc}
   *
   * @return string[]
   *   The names of the editable configuration objects.
   */
  protected function getEditableConfigNames() {
    return ['reroute_email.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public static function trustedCallbacks() {
    return ['textareaRowsValue'];
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('config.factory'),
      $container->get('module_handler'),
      $container->get('messenger'),
      $container->get('config.typed'),
    );
  }

  /**
   * Constructs a new object.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $config_factory
   *   The factory for configuration objects.
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $module_handler
   *   The module handler.
   * @param \Drupal\Core\Messenger\MessengerInterface $messenger
   *   The messenger service.
   * @param \Drupal\Core\Config\TypedConfigManagerInterface $typed_config_manager
   *   The typed config manager.
   */
  public function __construct(
    ConfigFactoryInterface $config_factory,
    ModuleHandlerInterface $module_handler,
    MessengerInterface $messenger,
    TypedConfigManagerInterface $typed_config_manager,
  ) {
    parent::__construct(
      $config_factory,
      $typed_config_manager,
    );
    $this->rerouteConfig = $this->config('reroute_email.settings');
    $this->moduleHandler = $module_handler;
    $this->messenger = $messenger;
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
  public function buildForm(array $form, FormStateInterface $form_state): array {
    if ($this->moduleHandler->moduleExists('symfony_mailer')) {
      if ($this->moduleHandler->moduleExists('reroute_email_symfony_mailer')) {
        // Provide instruction for a user
        // how to configure rerouting for Symfony Mailer.
        $this->messenger->addMessage(
          $this->t('Drupal Symfony Mailer module is enabled. Those steps must be ensured to reroute emails properly:<br />
            1. Email rerouting should be enabled in the Reroute Email module settings (this page).<br />
            2. Reroute Email Adjuster should be added in your <a href=":mailer_policy_link">Mailer policy(ies)</a> settings of the Symfony Mailer module.', [
            ':mailer_policy_link' => Url::fromRoute('entity.mailer_policy.collection')->toString(),
          ]
          )
        );
      }
      else {
        $this->messenger->addWarning($this->t('<a href=":url">Drupal Symfony Mailer</a> module is enabled. "Reroute Email (Symfony Mailer support)" module must be enabled for the proper rerouting of emails.', [
          ':url' => Url::fromRoute('entity.mailer_policy.collection')->toString(),
        ]));
      }
    }

    $form[RerouteEmailSetting::Enable->value] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Enable rerouting'),
      '#default_value' => $this->rerouteConfig->get(RerouteEmailSetting::Enable->value),
      '#description' => $this->t('Check this box if you want to enable email rerouting. Uncheck to disable rerouting.'),
      '#config' => [
        'key' => 'reroute_email.settings:' . RerouteEmailSetting::Enable->value,
      ],
      '#config_target' => 'reroute_email.settings:' . RerouteEmailSetting::Enable->value,
    ];

    $states = [
      'visible' => [':input[name=' . RerouteEmailSetting::Enable->value . ']' => ['checked' => TRUE]],
    ];

    $form['container'] = [
      '#type' => 'container',
      '#states' => $states,
    ];

    static::buildSettingsForm($form['container'], $this->rerouteConfig->getRawData());
    $form['container'][RerouteEmailSetting::Address->value]['#config'] = [
      'key' => 'reroute_email.settings:' . RerouteEmailSetting::Address->value,
    ];
    $form['container'][RerouteEmailSetting::Address->value]['#config_target'] = 'reroute_email.settings:' . RerouteEmailSetting::Address->value;
    $form['container'][RerouteEmailSetting::Allowlist->value]['#config'] = [
      'key' => 'reroute_email.settings:' . RerouteEmailSetting::Allowlist->value,
    ];
    $form['container'][RerouteEmailSetting::Allowlist->value]['#config_target'] = 'reroute_email.settings:' . RerouteEmailSetting::Allowlist->value;
    $form['container'][RerouteEmailSetting::Roles->value]['#config'] = [
      'key' => 'reroute_email.settings:' . RerouteEmailSetting::Roles->value,
    ];
    $form['container'][RerouteEmailSetting::Roles->value]['#config_target'] = new ConfigTarget(
      'reroute_email.settings',
      RerouteEmailSetting::Roles->value,
      toConfig: fn (array $roles): array => array_values(array_filter($roles)),
    );
    $form['container'][RerouteEmailSetting::Description->value]['#config'] = [
      'key' => 'reroute_email.settings:' . RerouteEmailSetting::Description->value,
    ];
    $form['container'][RerouteEmailSetting::Description->value]['#config_target'] = 'reroute_email.settings:' . RerouteEmailSetting::Description->value;
    $form['container'][RerouteEmailSetting::Message->value]['#config'] = [
      'key' => 'reroute_email.settings:' . RerouteEmailSetting::Message->value,
    ];
    $form['container'][RerouteEmailSetting::Message->value]['#config_target'] = 'reroute_email.settings:' . RerouteEmailSetting::Message->value;
    $form['container'][RerouteEmailSetting::MailkeysWrapper->value][RerouteEmailSetting::Mailkeys->value]['#config'] = [
      'key' => 'reroute_email.settings:' . RerouteEmailSetting::Mailkeys->value,
    ];
    $form['container'][RerouteEmailSetting::MailkeysWrapper->value][RerouteEmailSetting::Mailkeys->value]['#config_target'] = 'reroute_email.settings:' . RerouteEmailSetting::Mailkeys->value;
    $form['container'][RerouteEmailSetting::MailkeysWrapper->value][RerouteEmailSetting::MailkeysSkip->value]['#config'] = [
      'key' => 'reroute_email.settings:' . RerouteEmailSetting::MailkeysSkip->value,
    ];
    $form['container'][RerouteEmailSetting::MailkeysWrapper->value][RerouteEmailSetting::MailkeysSkip->value]['#config_target'] = 'reroute_email.settings:' . RerouteEmailSetting::MailkeysSkip->value;

    return parent::buildForm($form, $form_state);
  }

  /**
   * The static list with default rows.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param array<string, mixed>|null $params
   *   The params array.
   */
  public static function buildSettingsForm(array &$form, ?array $params): void {
    $siteConfig = \Drupal::config('system.site');

    $default_address = $params[RerouteEmailSetting::Address->value] ?? NULL;
    if (NULL === $default_address) {
      $default_address = $siteConfig->get('mail');
    }

    $form[RerouteEmailSetting::Address->value] = [
      '#type' => 'textarea',
      '#rows' => 2,
      '#title' => t('Rerouting email addresses'),
      '#default_value' => $default_address,
      '#description' => t('Provide a comma-delimited list of email addresses. Every destination email address which is not fit with "Skip email rerouting for" lists will be rerouted to these addresses.<br/>If this field is empty and no value is provided, all outgoing emails would be aborted and the email would be recorded in the recent log entries (if enabled).'),
      '#element_validate' => [
        [static::class, 'validateMultipleEmails'],
        [static::class, 'validateMultipleUnique'],
      ],
      '#reroute_config_delimiter' => ', ',
      '#pre_render' => [[static::class, 'textareaRowsValue']],
    ];

    $form[RerouteEmailSetting::Allowlist->value] = [
      '#type' => 'textarea',
      '#rows' => 2,
      '#title' => t('Skip email rerouting for email addresses:'),
      '#default_value' => $params[RerouteEmailSetting::Allowlist->value] ?? '',
      '#description' => t('Provide a line-delimited list of email addresses to pass through. All emails to addresses from this list will not be rerouted.<br/>A patterns like "*@example.com" and "name+*@example.com" can be used to add all emails by its domain or the pattern.'),
      '#element_validate' => [
        [static::class, 'validateMultipleEmails'],
        [static::class, 'validateMultipleUnique'],
      ],
      '#pre_render' => [[static::class, 'textareaRowsValue']],
    ];

    $roles_storage = \Drupal::service('entity_type.manager')->getStorage('user_role');
    $roles = [];
    foreach ($roles_storage->loadMultiple() as $role) {
      /** @var \Drupal\user\RoleInterface $role */
      if ($role->id() !== 'anonymous') {
        $roles[$role->id()] = $role->get('label');
      }
    }
    $form[RerouteEmailSetting::Roles->value] = [
      '#type' => 'checkboxes',
      '#title' => t('Skip email rerouting for roles:'),
      '#description' => t("Emails that belong to users with selected roles won't be rerouted."),
      '#options' => $roles,
      '#default_value' => (array) ($params[RerouteEmailSetting::Roles->value] ?? []),
    ];

    $form[RerouteEmailSetting::Description->value] = [
      '#type' => 'checkbox',
      '#title' => t('Show rerouting description in mail body'),
      '#default_value' => $params[RerouteEmailSetting::Description->value] ?? FALSE,
      '#description' => t('Check this box if you want a message to be inserted into the email body when the mail is being rerouted. Otherwise, SMTP headers will be used to describe the rerouting. If sending rich-text email, leave this unchecked so that the body of the email will not be disturbed.'),
    ];

    $form[RerouteEmailSetting::Message->value] = [
      '#type' => 'checkbox',
      '#title' => t('Display a Drupal status message after rerouting'),
      '#default_value' => $params[RerouteEmailSetting::Message->value] ?? FALSE,
      '#description' => t('Check this box if you would like a Drupal status message to be displayed to users after submitting an email to let them know it was aborted to send or rerouted to a different email address.'),
    ];

    $form[RerouteEmailSetting::MailkeysWrapper->value] = [
      '#type' => 'details',
      '#title' => t('Mail keys settings'),
      '#open' => (!empty($params[RerouteEmailSetting::Mailkeys->value]) || !empty($params[RerouteEmailSetting::MailkeysSkip->value])),
    ];

    // Format a list of modules that implement hook_mail.
    $mail_modules = [];
    \Drupal::service('module_handler')->invokeAllWith('mail', function (callable $hook, string $module) use (&$mail_modules) {
      $mail_modules[] = t("%module's module possible mail keys are `@machine_name`, `@machine_name_%`;", [
        '%module' => \Drupal::service('extension.list.module')->getName($module),
        '@machine_name' => $module,
      ]);
    });
    $form[RerouteEmailSetting::MailkeysWrapper->value]['modules'] = [
      [
        '#type' => 'item',
        '#plain_text' => t('Here is a list of modules that send emails (`%` is one of a specific mail key provided by the module):'),
      ],
      [
        '#theme' => 'item_list',
        '#items' => $mail_modules,
      ],
      [
        '#type' => 'item',
        '#description' => t('Provide a line-delimited list of message keys to be rerouted in the text areas below.<br/>Either module machine name or specific mail key can be used for that. If left empty (as it is by default), all emails will be selected for rerouting.'),
      ],
    ];

    $form[RerouteEmailSetting::MailkeysWrapper->value][RerouteEmailSetting::Mailkeys->value] = [
      '#title' => t('Filter emails FOR rerouting by their mail keys:'),
      '#type' => 'textarea',
      '#rows' => 2,
      '#element_validate' => [[static::class, 'validateMultipleUnique']],
      '#pre_render' => [[static::class, 'textareaRowsValue']],
      '#default_value' => $params[RerouteEmailSetting::Mailkeys->value] ?? '',
      '#description' => t('Use case: we need to reroute only a few specific mail keys (specified mail keys will be rerouted, all other emails will NOT be rerouted).'),
    ];

    $form[RerouteEmailSetting::MailkeysWrapper->value][RerouteEmailSetting::MailkeysSkip->value] = [
      '#title' => t('Filter emails FROM rerouting by their mail keys:'),
      '#type' => 'textarea',
      '#rows' => 2,
      '#element_validate' => [[static::class, 'validateMultipleUnique']],
      '#pre_render' => [[static::class, 'textareaRowsValue']],
      '#default_value' => $params[RerouteEmailSetting::MailkeysSkip->value] ?? '',
      '#description' => t('Use case: we need to reroute all outgoing emails except a few mail keys (specified mail keys will NOT be rerouted, all other emails will be rerouted).'),
    ];
  }

  /**
   * Adjust rows value according to the content size.
   *
   * @param array<string, mixed> $element
   *   The render array to add the access denied message to.
   *
   * @return array<string, mixed>
   *   The updated render array.
   */
  public static function textareaRowsValue(array $element): array {
    $size = mb_substr_count($element['#default_value'] ?? '', PHP_EOL) + 1;
    if ($size > $element['#rows']) {
      $element['#rows'] = min($size, 10);
    }
    return $element;
  }

  /**
   * Validate multiple email addresses field.
   *
   * @param array<string, mixed> $element
   *   A field array to validate.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current state of the form.
   */
  public static function validateMultipleEmails(array $element, FormStateInterface $form_state): void {
    // Allow only valid email addresses.
    // The element can be nested, e.g. in the form of a mailer policy.
    $addresses = reroute_email_split_string($form_state->getValue($element['#parents']));
    foreach ($addresses as $address) {
      if (!\Drupal::service('email.validator')->isValid($address)) {
        $form_state->setError($element, t('@address is not a valid email address.', ['@address' => $address]));
      }
    }
  }

  /**
   * Validate multiple email addresses field.
   *
   * @param array<string, mixed> $element
   *   A field array to validate.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current state of the form.
   */
  public static function validateMultipleUnique(array $element, FormStateInterface $form_state): void {
    // String "email@example.com; ;; , ,," save just as "email@example.com".
    // This will be ignored if any validation errors occur.
    $form_state->setValue($element['#parents'], implode($element['#reroute_config_delimiter'] ?? PHP_EOL, reroute_email_split_string($form_state->getValue($element['#parents']))));
  }

}

<?php

declare(strict_types=1);

namespace Drupal\rename_admin_paths\Form;

use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Routing\RouteBuilderInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\rename_admin_paths\Config;
use Drupal\rename_admin_paths\EventSubscriber\RenameAdminPathsEventSubscriber;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Settings form for the Rename Admin Paths module.
 */
final class RenameAdminPathsSettingsForm extends ConfigFormBase {

  use StringTranslationTrait;

  public function __construct(
    ConfigFactoryInterface $config_factory,
    TypedConfigManagerInterface $typed_config_manager,
    protected Config $config,
    protected RouteBuilderInterface $routeBuilder,
    protected CacheBackendInterface $cache,
    protected ModuleHandlerInterface $moduleHandler,
    protected EntityTypeManagerInterface $entityTypeManager,
  ) {
    parent::__construct($config_factory, $typed_config_manager);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public static function create(ContainerInterface $container): self {
    return new self(
      $container->get('config.factory'),
      $container->get('config.typed'),
      $container->get(Config::class),
      $container->get('router.builder'),
      $container->get('cache.default'),
      $container->get('module_handler'),
      $container->get('entity_type.manager'),
    );
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function getFormId(): string {
    return 'rename_admin_paths_settings_form';
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function getEditableConfigNames(): array {
    return [
      Config::CONFIG_KEY,
    ];
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['admin_path'] = [
      '#type'  => 'fieldset',
      '#title' => $this->t('Rename admin path'),
    ];

    $form['admin_path']['admin_path'] = [
      '#type'          => 'checkbox',
      '#title'         => $this->t('Rename admin path'),
      '#default_value' => $this->config->isPathEnabled('admin'),
      '#description'   => $this->t(
        'If checked, "admin" will be replaced by the following term in admin path.'
      ),
    ];

    $form['admin_path']['admin_path_value'] = [
      '#type'             => 'textfield',
      '#title'            => $this->t('Replace "admin" in admin path by'),
      '#default_value'    => $this->config->getPathValue('admin'),
      '#description'      => $this->t(
        'This value will replace "admin" in admin path.'
      ),
      '#element_validate' => [$this->validate(...)],
    ];

    $form['user_path'] = [
      '#type'  => 'fieldset',
      '#title' => $this->t('Rename user path'),
    ];

    $form['user_path']['user_path'] = [
      '#type'          => 'checkbox',
      '#title'         => $this->t('Rename user path'),
      '#default_value' => $this->config->isPathEnabled('user'),
      '#description'   => $this->t(
        'If checked, "user" will be replaced by the following term in user path.'
      ),
    ];

    $form['user_path']['user_path_value'] = [
      '#type'             => 'textfield',
      '#title'            => $this->t('Replace "user" in user path by'),
      '#default_value'    => $this->config->getPathValue('user'),
      '#description'      => $this->t(
        'This value will replace "user" in user path.'
      ),
      '#element_validate' => [$this->validate(...)],
    ];

    return parent::buildForm($form, $form_state);
  }

  /**
   * Validates a form element.
   *
   * @param array $element
   *   The form element to validate.
   * @param \Drupal\Core\Form\FormStateInterface $formState
   *   The form state.
   */
  public function validate(array &$element, FormStateInterface $formState): void {
    if ($element['#value'] === '' || $element['#value'] === NULL) {
      $formState->setError(
        $element,
        $this->t('Path replacement value must contain a value.')
      );
    }
    elseif (!RenameAdminPathsValidator::isValidPath($element['#value'])) {
      $formState->setError(
        $element,
        $this->t(
          'Path replacement value must contain only letters, numbers, hyphens and underscores.'
        )
      );
    }
    elseif (RenameAdminPathsValidator::isDefaultPath($element['#value'])) {
      $formState->setError(
        $element,
          $this->t('Renaming to a default name (@s) is not allowed.',
            ['@s' => implode(', ', RenameAdminPathsEventSubscriber::ADMIN_PATHS)]
          )
      );
    }
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $dynamic_prefix = $form_state->getValue('admin_path_value');
    $prev_prefix = $this->config->getPathValue('admin');

    // Check if the admin path has been disabled (unchecked).
    if ((bool) $form_state->getValue('admin_path') === FALSE) {
      // If the path is disabled, revert the views' paths to the original ones.
      $this->updateOrRevertViewPaths($prev_prefix, TRUE);
    }
    else {
      // If path was unchecked use default admin value.
      if (!$this->config->isPathEnabled('admin') || strcmp($prev_prefix, $dynamic_prefix) === 0) {
        $prev_prefix = 'admin';
      }

      // If enabled, update the views' paths to reflect the new value.
      $this->updateOrRevertViewPaths($dynamic_prefix, FALSE, $prev_prefix);
    }

    $this->saveConfiguration($form_state);

    // At this stage we rebuild all routes to use the new renamed paths.
    $this->routeBuilder->rebuild();

    // Add confirmation message.
    parent::submitForm($form, $form_state);

    // Make sure we end up at the same form again using the new path.
    $form_state->setRedirect('rename_admin_paths.admin');
  }

  /**
   * Saves the module configuration.
   *
   * @param \Drupal\Core\Form\FormStateInterface $formState
   *   The form state interface.
   */
  private function saveConfiguration(FormStateInterface $formState): void {
    $this->config->setPathEnabled('admin', (bool) $formState->getValue('admin_path'));
    $this->config->setPathValue(
      'admin',
      $formState->getValue('admin_path_value')
    );
    $this->config->setPathEnabled('user', (bool) $formState->getValue('user_path'));
    $this->config->setPathValue(
      'user',
      $formState->getValue('user_path_value')
    );
    $this->config->save();
  }

  /**
   * Updates or reverts the view paths based on the given flag.
   *
   * @param string $dynamic_prefix
   *   The dynamic prefix (e.g., 'backend') to use in the path.
   * @param bool $revert
   *   If TRUE, reverts paths from the dynamic prefix to 'admin'.
   *   If FALSE, updates paths from 'admin' to the dynamic prefix.
   * @param string $prev_prefix
   *   The previous prefix that was used in the path.
   */
  private function updateOrRevertViewPaths(string $dynamic_prefix, bool $revert = FALSE, string $prev_prefix = 'admin'): void {
    if (!$this->moduleHandler->moduleExists('views')) {
      return;
    }

    // Load all views.
    $views = $this->entityTypeManager->getStorage('view')->loadMultiple();

    // Iterate through all the views.
    foreach ($views as $view) {
      // Get the executable view object.
      $executable = $view->getExecutable();

      // Loop through all displays in the view.
      foreach ($view->get('display') as $display_id => $display) {
        // Check if the display has a path.
        if (isset($display['display_options']['path'])) {
          $current_path = $display['display_options']['path'];

          // Modify the path based on whether we're updating or reverting.
          if ($revert && str_starts_with($current_path, $dynamic_prefix . '/')) {
            // Revert the dynamic prefix to 'admin'.
            $new_path = str_replace($dynamic_prefix, 'admin', $current_path);
          }
          elseif (!$revert && str_starts_with($current_path, $prev_prefix . '/')) {
            // Update previous prefix to the dynamic prefix.
            $new_path = str_replace($prev_prefix, $dynamic_prefix, $current_path);
          }
          else {
            // Skip if no change is needed.
            continue;
          }

          // Set the display and update the path.
          $executable->setDisplay($display_id);
          $executable->display_handler->setOption('path', $new_path);
        }
      }

      // Save the updated view.
      $view->save();
    }

    // Optionally clear the cache to ensure the changes are reflected.
    $this->cache->deleteAll();
  }

}

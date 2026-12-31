<?php

namespace Drupal\schema_metatag\Plugin\schema_metatag;

use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Plugin\DefaultPluginManager;
use Drupal\schema_metatag\Annotation\SchemaPropertyType as SchemaPropertyTypeAnnotation;
use Drupal\schema_metatag\Attribute\SchemaPropertyType as SchemaPropertyTypeAttribute;

/**
 * Provides the Property type plugin manager.
 */
class PropertyTypeManager extends DefaultPluginManager {

  /**
   * Constructs a new PropertyTypeManager object.
   *
   * @param \Traversable $namespaces
   *   An object that implements \Traversable which contains the root paths
   *   keyed by the corresponding namespace to look for plugin implementations.
   * @param \Drupal\Core\Cache\CacheBackendInterface $cache_backend
   *   Cache backend instance to use.
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $module_handler
   *   The module handler to invoke the alter hook with.
   */
  public function __construct(
    \Traversable $namespaces,
    CacheBackendInterface $cache_backend,
    ModuleHandlerInterface $module_handler,
  ) {
    $arguments = [
      'Plugin/schema_metatag/PropertyType',
      $namespaces,
      $module_handler,
      PropertyTypeInterface::class,
    ];
    // Attributes are supported since Drupal 10.2.
    if (version_compare(\Drupal::VERSION, '10.2', '>=')) {
      $arguments[] = SchemaPropertyTypeAttribute::class;
    }
    $arguments[] = SchemaPropertyTypeAnnotation::class;
    parent::__construct(...$arguments);

    $this->alterInfo('schema_metatag_property_type_plugins');
    $this->setCacheBackend($cache_backend, 'schema_metatag_property_type_plugins');
  }

}

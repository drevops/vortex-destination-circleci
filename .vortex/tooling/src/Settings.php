<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;

/**
 * The settings that an object declares with '#[Setting]' attributes.
 */
class Settings {

  /**
   * Source of a value that was given as a command line option.
   */
  const COMMAND_LINE = 'command line';

  /**
   * The settings, keyed by property name.
   *
   * @var array<string, \DrevOps\VortexTooling\Setting>
   */
  protected array $settings = [];

  /**
   * The properties, keyed by property name.
   *
   * @var array<string, \ReflectionProperty>
   */
  protected array $properties = [];

  /**
   * Constructs the settings.
   *
   * @param object $owner
   *   The object with the settings.
   */
  public function __construct(protected object $owner) {
    foreach ((new \ReflectionObject($owner))->getProperties() as $property) {
      foreach ($property->getAttributes(Setting::class) as $attribute) {
        $this->settings[$property->getName()] = $attribute->newInstance();
        $this->properties[$property->getName()] = $property;
      }
    }
  }

  /**
   * Gets the settings.
   *
   * @return array<string, \DrevOps\VortexTooling\Setting>
   *   The settings, keyed by property name.
   */
  public function all(): array {
    return $this->settings;
  }

  /**
   * Gets a setting's shipped default, as it would be written in '.env'.
   *
   * @param string $name
   *   The property name.
   *
   * @return string|null
   *   The default, or NULL if the setting is required.
   */
  public function getDefault(string $name): ?string {
    if (!$this->properties[$name]->hasDefaultValue()) {
      return NULL;
    }

    $default = $this->properties[$name]->getDefaultValue();

    return match (TRUE) {
      is_bool($default) => $default ? '1' : '0',
      is_array($default) => implode(',', array_filter($default, is_scalar(...))),
      is_scalar($default) => (string) $default,
      default => '',
    };
  }

  /**
   * Creates the command line options of the settings.
   *
   * @return list<\Symfony\Component\Console\Input\InputOption>
   *   The options.
   */
  public function createOptions(): array {
    $options = [];

    foreach ($this->settings as $name => $setting) {
      if ($setting->option !== NULL) {

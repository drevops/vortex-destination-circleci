<?php

declare(strict_types=1);

namespace Drupal\sdc_devel\Plugin\TwigValidatorRule;

use Drupal\Core\Logger\RfcLogLevel;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\sdc_devel\Attribute\TwigValidatorRule;
use Drupal\sdc_devel\TwigValidator\TwigNodeFinder;
use Drupal\sdc_devel\TwigValidatorRulePluginBase;
use Drupal\sdc_devel\ValidatorMessage;
use Twig\Node\Expression\Binary\ConcatBinary;
use Twig\Node\Expression\ConstantExpression;
use Twig\Node\Node;

/**
 * Plugin implementation of the twig_validator_rule.
 *
 * @see https://www.drupal.org/docs/develop/theming-drupal/twig-in-drupal/functions-in-twig-templates
 * @see web/core/lib/Drupal/Core/Template/TwigExtension.php
 */
#[TwigValidatorRule(
  id: 'function',
  twig_node_type: 'Twig\Node\Expression\FunctionExpression',
  rule_on_name: [
    self::RULE_NAME_IGNORE => [
      // Internal drupal render function that run on all variables.
      'render_var',
    ],
    self::RULE_NAME_WARN => [
      'source' => 'Bad architecture, but sometimes needed for shared static files.',
    ],
    self::RULE_NAME_FORBID => [
      'active_theme' => 'Keep components sandboxed by avoiding functions calling Drupal application.',
      'active_theme_path' => 'Keep components sandboxed by avoiding functions calling Drupal application.',
      'attach_library' => 'The asset library attachment would be more discoverable if declared in the component definition.',
      // @todo see if possible.
      // 'block' => '',
      'constant' => 'Keep components sandboxed by avoiding functions calling Drupal application.',
      'date' => 'Too business & l10n related.',
      'file_url' => 'Should avoid using.',
      'link' => 'PHP URL object, or useless if URL string.',
      'parent' => 'Use slots instead of hard embedding a component in the template with `parent`.',
      'path' => 'Keep components sandboxed by avoiding functions calling Drupal application.',
      'url' => 'Keep components sandboxed by avoiding functions calling Drupal application.',
    ],
    self::RULE_NAME_DEPRECATE => [
      // @todo hard to detect with GetAttrExpression.
      // 'attribute' => '',
      'component' => 'Replace with Twig function include().',
      'pattern' => 'Replace with Twig function include().',
    ],
    self::RULE_NAME_ALLOW => [
      'create_attribute',
      'cycle',
      'max',
      'min',
      'random',
      'range',
      'include',
      'icon',
      'html_cva',
    ],
  ],
  label: new TranslatableMarkup('Function rules'),
  description: new TranslatableMarkup('Rules around Twig functions.'),
)]
final class TwigValidatorRuleFunction extends TwigValidatorRulePluginBase {

  /**
   * {@inheritdoc}
   */
  public function processNode(string $id, Node $node, array $definition, array $variableSet): array {
    if (!$node->hasAttribute('name')) {
      return [];
    }

    $name = $node->getAttribute('name');

    $errors = $this->ruleAllowedForbiddenDeprecated($id, $node, $name, 'function');

    if ($func = $this->getRuleMethodToCall($name)) {
      $errors = \array_merge($errors, $this::$func($id, $node));
    }

    return $errors;
  }

  /**
   * Check function random.
   *
   * @param string $id
   *   The ID of the node.
   * @param \Twig\Node\Node $node
   *   The Twig node being processed.
   *
   * @return \Drupal\sdc_devel\ValidatorMessage[]
   *   An array of errors encountered during the validation process.
   */
  private static function random(string $id, Node $node): array {
    $errors = [];

    $inDefaultFilter = TwigNodeFinder::findParentIs(
      $node,
      'Twig\Node\Expression\Filter\DefaultFilter'
    );

    if (!$inDefaultFilter) {
      $errors[] = ValidatorMessage::createForNode($id, $node, new TranslatableMarkup('Function `random()` must be used in a `default()` filter!'));
    }

    return $errors;
  }

  /**
   * Check function include is used for components with `with_context: false`.
   *
   * @param string $id
   *   The ID of the node.
   * @param \Twig\Node\Node $node
   *   The Twig node being processed.
   *
   * @return \Drupal\sdc_devel\ValidatorMessage[]
   *   An array of errors encountered during the validation process.
   */
  private static function include(string $id, Node $node): array {
    if (!$node->hasNode('arguments')) {
      return [];
    }

    $args = \iterator_to_array($node->getNode('arguments'));
    $template = $args[0] ?? NULL;

    if (\count($args) === 1 && self::includeIsSvg($template)) {
      $message = new TranslatableMarkup('Use function `source()` instead of `include()` to embed an SVG.');
    }
    elseif (!$template instanceof ConstantExpression || \str_ends_with((string) $template->getAttribute('value'), '.twig')) {
      // A dynamic template name can not be checked, and the Constant rule
      // already reports Twig files.
      return [];
    }
    elseif (!\is_string($template->getAttribute('value')) || !\preg_match('/^[a-z][a-zA-Z0-9_-]*:[a-z][a-zA-Z0-9_-]*$/', $template->getAttribute('value'))) {
      $message = new TranslatableMarkup('Function `include()` must only be used for component inclusion.');
    }
    else {
      $withContext = $args['with_context'] ?? NULL;

      if ($withContext instanceof ConstantExpression && $withContext->getAttribute('value') === FALSE) {
        return [];
      }

      $message = new TranslatableMarkup('Function `include()` requires `with_context: false` as the third parameter!');
    }

    return [ValidatorMessage::createForNode($id, $node, $message, RfcLogLevel::WARNING)];
  }

  /**
   * Checks if an include template name ends with `.svg`.
   *
   * @param \Twig\Node\Node|null $template
   *   The first argument of the include function.
   *
   * @return bool
   *   TRUE if the literal end of the template name is an SVG file.
   */
  private static function includeIsSvg(?Node $template): bool {
    if ($template instanceof ConcatBinary) {
      $template = $template->getNode('right');
    }

    return $template instanceof ConstantExpression
      && \is_string($template->getAttribute('value'))
      && \str_ends_with($template->getAttribute('value'), '.svg');
  }

}

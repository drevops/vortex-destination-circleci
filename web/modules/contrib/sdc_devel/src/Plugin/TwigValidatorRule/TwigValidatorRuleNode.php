<?php

declare(strict_types=1);

namespace Drupal\sdc_devel\Plugin\TwigValidatorRule;

use Drupal\Core\Logger\RfcLogLevel;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\sdc_devel\Attribute\TwigValidatorRule;
use Drupal\sdc_devel\TwigValidator\NodeAttribute;
use Drupal\sdc_devel\TwigValidatorRulePluginBase;
use Drupal\sdc_devel\ValidatorMessage;
use Twig\Node\Expression\FilterExpression;
use Twig\Node\Expression\NameExpression;
use Twig\Node\Expression\Test\TrueTest;
use Twig\Node\ForLoopNode;
use Twig\Node\Node;
use Twig\Node\Nodes;
use Twig\Node\PrintNode;
use Twig\Node\SetNode;
use Twig\Node\TextNode;

/**
 * Plugin implementation of the twig_validator_rule.
 */
#[TwigValidatorRule(
  id: 'node',
  twig_node_type: 'Twig\Node\Node',
  rule_on_name: [],
  label: new TranslatableMarkup('Node rules'),
  description: new TranslatableMarkup('Rules around Twig node.'),
)]
final class TwigValidatorRuleNode extends TwigValidatorRulePluginBase {

  private const VOID_ELEMENTS = [
    'area', 'base', 'br', 'col', 'embed', 'hr', 'img',
    'input', 'link', 'meta', 'source', 'track', 'wbr',
  ];

  private const ATTRIBUTES_MARKER = "\0attributes\0";

  /**
   * {@inheritdoc}
   */
  public function processNode(string $id, Node $node, array $definition, array $variableSet): array {
    $class = \get_class($node);

    switch ($class) {
      case 'Twig\Node\SandboxNode':
        $message = new TranslatableMarkup('Bad architecture for sandbox: Component calling components.');

        return [ValidatorMessage::createForNode($id, $node, $message)];

      case 'Twig\Node\FlushNode':
        $message = new TranslatableMarkup('Cache management outside of Drupal.');

        return [ValidatorMessage::createForNode($id, $node, $message)];

      case 'Twig\Node\ModuleNode':
        return $this->checkRootAttributes($id, $node);

      case 'Twig\Node\IfNode':
        if (!$this->isConditionOnSlotPrint($node, $definition)) {
          break;
        }

        $message = new TranslatableMarkup('An empty slot is not printed, the condition around it is not needed.');

        return [ValidatorMessage::createForNode($id, $node, $message, RfcLogLevel::NOTICE)];

      case 'Twig\Node\ForNode':
        $errors = [];

        if ($this->isLoopOnSlotPrint($node, $definition)) {
          $message = new TranslatableMarkup('A slot prints its list of renderables as a whole, the loop is not needed.');
          $errors[] = ValidatorMessage::createForNode($id, $node, $message, RfcLogLevel::NOTICE);
        }

        if ($this->isLoopInCondition($node)) {
          $message = new TranslatableMarkup('Loop in a condition can be replaced by compact syntax without if.');
          $errors[] = ValidatorMessage::createForNode($id, $node, $message, RfcLogLevel::NOTICE);
        }

        return $errors;
    }

    return [];
  }

  /**
   * Check a loop is the only content of a condition on the same variable.
   *
   * @param \Twig\Node\Node $forNode
   *   The for node.
   *
   * @return bool
   *   If the condition can be dropped.
   */
  private function isLoopInCondition(Node $forNode): bool {
    if (!$forNode->hasAttribute(NodeAttribute::PARENT)) {
      return FALSE;
    }

    $parent = $forNode->getAttribute(NodeAttribute::PARENT);

    if (!$parent->hasAttribute(NodeAttribute::PARENT)) {
      return FALSE;
    }

    $firstParent = $parent->getAttribute(NodeAttribute::PARENT);

    return \is_a($firstParent, 'Twig\Node\IfNode') && $this->checkIfVariableName($forNode, $firstParent);
  }

  /**
   * Check every root element prints `attributes` in its opening tag.
   *
   * Display Builder wraps the component in an extra element when the render
   * has several root elements, or a root without the attributes.
   *
   * @param string $id
   *   The ID of the component.
   * @param \Twig\Node\Node $module
   *   The template module node.
   *
   * @return \Drupal\sdc_devel\ValidatorMessage[]
   *   The messages.
   */
  private function checkRootAttributes(string $id, Node $module): array {
    if (!$module->hasNode('body')) {
      return [];
    }

    $prints = [];
    $html = self::bodyText($module->getNode('body'), $prints);

    // A template never printing attributes is reported as unused variable.
    if ($prints === []) {
      return [];
    }

    \preg_match_all('#<(/?)([a-z][a-z0-9-]*)([^>]*?)(/?)>#is', $html, $tags, \PREG_SET_ORDER);
    $depth = 0;

    foreach ($tags as [, $closing, $tag, $inside, $selfClosing]) {
      if ($closing !== '') {
        $depth = \max(0, $depth - 1);

        continue;
      }

      if ($depth === 0 && !\str_contains($inside, self::ATTRIBUTES_MARKER)) {
        $message = new TranslatableMarkup('Print `attributes` on the single root element, or Display Builder wraps the component in an extra element.');

        return [ValidatorMessage::createForNode($id, $prints[0], $message, RfcLogLevel::NOTICE)];
      }

      if ($selfClosing === '' && !\in_array(\strtolower($tag), self::VOID_ELEMENTS, TRUE)) {
        ++$depth;
      }
    }

    return [];
  }

  /**
   * Collect the text of a template body, with a marker for each attributes.
   *
   * @param \Twig\Node\Node $node
   *   The node to walk.
   * @param \Twig\Node\Node[] $prints
   *   The nodes printing attributes, collected so far.
   *
   * @return string
   *   The text.
   */
  private static function bodyText(Node $node, array &$prints): string {
    if ($node instanceof TextNode) {
      return $node->getAttribute('data');
    }

    // A captured `{% set %}` is not printed where it is declared.
    if ($node instanceof SetNode) {
      return '';
    }

    if ($node instanceof PrintNode) {
      if (self::baseVariable($node) !== 'attributes') {
        // Any other print stands for text, or a dynamic tag name.
        return 'x';
      }

      $prints[] = $node;

      return self::ATTRIBUTES_MARKER;
    }

    $html = '';

    foreach ($node as $child) {
      $html .= self::bodyText($child, $prints);
    }

    return $html;
  }

  /**
   * Get the variable an expression starts from, like `foo` in `foo.bar|baz`.
   *
   * @param \Twig\Node\Node $node
   *   The node.
   *
   * @return string|null
   *   The variable name, NULL if the expression does not start from one.
   */
  private static function baseVariable(Node $node): ?string {
    while (!$node instanceof NameExpression) {
      if ($node->hasNode('expr')) {
        $node = $node->getNode('expr');
      }
      elseif ($node->hasNode('node')) {
        $node = $node->getNode('node');
      }
      else {
        return NULL;
      }
    }

    return $node->getAttribute('name');
  }

  /**
   * Check `{% if slot %}{{ slot }}{% endif %}`.
   *
   * @param \Twig\Node\Node $ifNode
   *   The if node.
   * @param array $definition
   *   The component flatten slot and props as name => type.
   *
   * @return bool
   *   If the condition only prints the slot it tests.
   */
  private function isConditionOnSlotPrint(Node $ifNode, array $definition): bool {
    $tests = $ifNode->getNode('tests');

    if ($ifNode->hasNode('else') || \count($tests) !== 2) {
      return FALSE;
    }

    $slot = self::slotName($tests->getNode('0'), $definition);

    return $slot !== NULL && self::printedName($tests->getNode('1')) === $slot;
  }

  /**
   * Check `{% for item in slot %}{{ item }}{% endfor %}`.
   *
   * @param \Twig\Node\Node $forNode
   *   The for node.
   * @param array $definition
   *   The component flatten slot and props as name => type.
   *
   * @return bool
   *   If the loop only prints each item of a slot.
   */
  private function isLoopOnSlotPrint(Node $forNode, array $definition): bool {
    if ($forNode->hasNode('else') || self::slotName($forNode->getNode('seq'), $definition) === NULL) {
      return FALSE;
    }

    return self::printedName($forNode->getNode('body')) === $forNode->getNode('value_target')->getAttribute('name');
  }

  /**
   * Get the slot name of a variable node.
   *
   * @param \Twig\Node\Node $node
   *   The node, a `{% if foo %}` condition is wrapped in a `true` test.
   * @param array $definition
   *   The component flatten slot and props as name => type.
   *
   * @return string|null
   *   The slot name, NULL if the node is not a slot variable.
   */
  private static function slotName(Node $node, array $definition): ?string {
    if ($node instanceof TrueTest) {
      $node = $node->getNode('node');
    }

    if (!$node instanceof NameExpression) {
      return NULL;
    }

    $name = $node->getAttribute('name');

    return ($definition[$name] ?? NULL) === 'slot' ? $name : NULL;
  }

  /**
   * Get the variable name printed by a body made of a single print.
   *
   * @param \Twig\Node\Node $body
   *   The body node.
   *
   * @return string|null
   *   The variable name, NULL if the body does more than printing a variable.
   */
  private static function printedName(Node $body): ?string {
    $prints = \array_filter(self::flattenBody($body), static fn (Node $child) => !($child instanceof ForLoopNode || ($child instanceof TextNode && \trim($child->getAttribute('data')) === '')));
    $print = \reset($prints);

    if (\count($prints) !== 1 || !$print instanceof PrintNode) {
      return NULL;
    }

    $expr = $print->getNode('expr');

    // Drupal wraps the variable in to string checks and an escape filter.
    while ($expr->hasNode('expr') || ($expr instanceof FilterExpression && $expr->hasAttribute('name') && $expr->getAttribute('name') === 'escape')) {
      $expr = $expr->hasNode('expr') ? $expr->getNode('expr') : $expr->getNode('node');
    }

    return $expr instanceof NameExpression ? $expr->getAttribute('name') : NULL;
  }

  /**
   * Flatten the generic container nodes of a body.
   *
   * @param \Twig\Node\Node $body
   *   The body node.
   *
   * @return \Twig\Node\Node[]
   *   The nodes with a meaning of their own.
   */
  private static function flattenBody(Node $body): array {
    if (!\in_array(\get_class($body), [Node::class, Nodes::class], TRUE)) {
      return [$body];
    }

    $children = [];

    foreach ($body as $child) {
      $children = \array_merge($children, self::flattenBody($child));
    }

    return $children;
  }

  /**
   * Check variable name between 2 nodes.
   *
   * @param \Twig\Node\Node $forNode
   *   The for node.
   * @param \Twig\Node\Node $ifNode
   *   The if node.
   *
   * @return bool
   *   If the variable name is the same.
   */
  private function checkIfVariableName(Node $forNode, Node $ifNode): bool {
    if (!$forNode->hasNode('seq')) {
      return FALSE;
    }

    $seq = $forNode->getNode('seq');

    if (!$seq->hasAttribute('name')) {
      return FALSE;
    }

    $forVariableName = $seq->getAttribute('name');

    if (!$ifNode->hasNode('tests')) {
      return FALSE;
    }

    $ifNodes = $ifNode->getNode('tests');

    foreach ($ifNodes->getIterator() as $value) {
      $ifVariableName = FALSE;

      // Twig wraps a `{% if foo %}` condition in a `true` test, the variable
      // is under the `node` node.
      if (\is_a($value, 'Twig\Node\Expression\Test\TrueTest') && $value->hasNode('node')) {
        $value = $value->getNode('node');
      }

      if ($value->hasAttribute('name')) {
        $ifVariableName = $value->getAttribute('name');
      }

      if ($value->hasNode('left')) {
        $left = $value->getNode('left');

        if (!$left->hasAttribute('name')) {
          return FALSE;
        }
        $ifVariableName = $left->getAttribute('name');
      }

      if ($ifVariableName === $forVariableName) {
        return TRUE;
      }
    }

    return FALSE;
  }

}

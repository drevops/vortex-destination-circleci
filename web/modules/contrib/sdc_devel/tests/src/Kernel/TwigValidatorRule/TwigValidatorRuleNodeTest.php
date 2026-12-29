<?php

declare(strict_types=1);

namespace Drupal\Tests\sdc_devel\Kernel\TwigValidatorRule;

use Drupal\Core\Logger\RfcLogLevel;
use Drupal\sdc_devel\Plugin\TwigValidatorRule\TwigValidatorRuleNode;
use Drupal\Tests\sdc_devel\Kernel\TwigValidatorTestBase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Test the TwigValidatorRuleNode.
 *
 * CSpell:disable.
 *
 * @internal
 */
#[CoversClass(TwigValidatorRuleNode::class)]
#[Group('sdc_devel')]
#[RunTestsInSeparateProcesses]
final class TwigValidatorRuleNodeTest extends TwigValidatorTestBase {

  public function testTwigValidatorNodeSlotSyntax(): void {
    $component_id = 'sdc_devel_theme_test:slot_syntax';
    $this->twigValidator->validateComponent($component_id, $this->componentPluginManager->find($component_id));

    $lines = [];

    foreach ($this->twigValidator->getMessagesSortedByGroupAndLine() as $error) {
      $lines[] = [$error->line(), $error->level()];
    }

    self::assertSame([
      [2, RfcLogLevel::NOTICE],
      [3, RfcLogLevel::NOTICE],
      [4, RfcLogLevel::NOTICE],
    ], $lines);
  }

  #[DataProvider('providerTestTwigValidatorNode')]
  public function testTwigValidatorNode(string $source, array $expected): void {
    $this->runTestSourceTwigValidator($source, $expected);
  }

  /**
   * Provides tests data for testTwigValidatorNode.
   *
   * @return array
   *   An array of test data:
   *   - twig template source string
   *   - array of error line and levels expected.
   */
  public static function providerTestTwigValidatorNode(): array {
    return [
      [
        "{% flush %}
        {% set foo = false %}{% set bar = 'bar' %}{{ foo ? bar }} {# do false positive #}
        {% set foo = ['foo', 'bar'] %}
        {% for item in foo %}{{ item }}{% else %}No foo{% endfor %} {# valid, no message #}
        {% if foo %}{% for item in foo %}{{ item }}{% endfor %}{% else %}No foo{% endif %}
        {% if foo %}<span>{% for item in foo %}{{ item }}{% endfor %}{% else %}No foo</span>{% endif %} {# ignored because string #}
        ",
        [
          [1, RfcLogLevel::ERROR],
          [5, RfcLogLevel::NOTICE],
        ],
      ],
      'root prints attributes' => [
        "{# A comment. #}
        <div{{ attributes.addClass('foo') }}><p>Text</p><br></div>
        ",
        [],
      ],
      'root per branch' => [
        '{% set foo = true %}
        {% if foo %}<a{{ attributes }}>Link</a>{% else %}<span{{ attributes }}>Text</span>{% endif %}
        ',
        [],
      ],
      'dynamic tag and captured set' => [
        "{% set tag = 'ul' %}{% set label %}<span>Label</span>{% endset %}
        <{{ tag }}{{ attributes }}><li>{{ label }}</li></{{ tag }}>
        ",
        [],
      ],
      'attributes inside a wrapper' => [
        '<div class="wrapper">
          <div{{ attributes }}></div>
        </div>
        ',
        [
          [2, RfcLogLevel::NOTICE],
        ],
      ],
      'several roots' => [
        '<div{{ attributes }}></div>
        <div></div>
        ',
        [
          [1, RfcLogLevel::NOTICE],
        ],
      ],
    ];
  }

}

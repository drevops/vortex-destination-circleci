<?php

declare(strict_types=1);

namespace Drupal\Tests\sdc_devel\Kernel;

use Drupal\Core\Logger\RfcLogLevel;
use Drupal\sdc_devel\TwigValidator\TwigValidator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Test the notice on schema defaults not repeated in the template.
 *
 * @internal
 */
#[CoversClass(TwigValidator::class)]
#[Group('sdc_devel')]
#[RunTestsInSeparateProcesses]
final class TwigValidatorPropDefaultTest extends TwigValidatorTestBase {

  public function testPropDefault(): void {
    $component_id = 'sdc_devel_theme_test:prop_default';
    $this->twigValidator->validateComponent($component_id, $this->componentPluginManager->find($component_id));

    $messages = [];

    foreach ($this->twigValidator->getMessagesSortedByGroupAndLine() as $message) {
      $messages[] = [$message->line(), $message->level(), (string) $message->message()];
    }

    self::assertSame([
      [2, RfcLogLevel::NOTICE, 'Prop `size` has a default in its schema, which SDC does not apply: repeat it in the template, like `size|default(...)`.'],
      [4, RfcLogLevel::NOTICE, 'Prop `dismissible` has a default in its schema, which SDC does not apply: repeat it in the template, like `dismissible|default(...)`.'],
    ], $messages);
  }

}

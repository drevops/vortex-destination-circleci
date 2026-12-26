<?php

declare(strict_types=1);

namespace Drupal\Tests\reroute_email\Kernel;

use Drupal\Component\Render\FormattableMarkup;
use Drupal\Core\Render\Markup;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\KernelTests\KernelTestBase;
use Drupal\reroute_email\Enum\RerouteEmailSetting;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Tests the normalization of the email body by the hook_mail_alter handler.
 *
 * Core expects the body of an email to be an array of strings or markup
 * objects, but some modules provide a string or a markup object.
 *
 * @group reroute_email
 */
#[Group('reroute_email')]
#[IgnoreDeprecations]
#[RunTestsInSeparateProcesses]
class PrependBodyTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'reroute_email'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installConfig(['system', 'reroute_email']);
  }

  /**
   * Tests that the text is prepended whatever the structure of the body is.
   *
   * @param mixed $body
   *   The body of the email as provided to the handler.
   * @param array<mixed> $expected
   *   The expected body after the text 'Prepended' has been prepended.
   *
   * @dataProvider bodyProvider
   */
  #[DataProvider('bodyProvider')]
  public function testPrependBody(mixed $body, array $expected): void {
    $email = ['body' => $body];
    $handler = $this->container->get('plugin.manager.reroute_email_handler')
      ->createInstance('reroute_email_hook_mail_alter', [
        'settings' => [],
        'email' => &$email,
      ]);

    $handler->prependBody('Prepended');

    $this->assertSame($expected, $email['body']);
  }

  /**
   * Provides the different structures of email body.
   *
   * @return array<string, array{mixed, array<mixed>}>
   *   The body provided to the handler and the expected body.
   */
  public static function bodyProvider(): array {
    $markup = Markup::create('<p>Markup</p>');
    $other_markup = Markup::create('<p>Other markup</p>');
    $translatable = new TranslatableMarkup('Translatable markup');
    $formattable = new FormattableMarkup('Formattable @markup', ['@markup' => 'markup']);
    // A serializable object with a string conversion, which is not markup.
    $stringable = new Reference('stringable');

    return [
      'string' => ['Body', ['Prepended', 'Body']],
      'array of strings' => [['Body 1', 'Body 2'], ['Prepended', 'Body 1', 'Body 2']],
      'markup' => [$markup, ['Prepended', $markup]],
      'array of markup' => [[$markup, $other_markup], ['Prepended', $markup, $other_markup]],
      'translatable markup' => [$translatable, ['Prepended', $translatable]],
      'formattable markup' => [$formattable, ['Prepended', $formattable]],
      'stringable object' => [$stringable, ['Prepended', 'stringable']],
      'integer' => [123, ['Prepended', '123']],
      'empty array' => [[], ['Prepended']],
      'null' => [NULL, ['Prepended']],
      'object that is not stringable' => [new \stdClass(), ['Prepended']],
    ];
  }

  /**
   * Tests that a rerouted email with a markup body keeps its markup.
   *
   * The 'description' setting adds the rerouting details to the body.
   */
  public function testReroutedEmailWithMarkupBody(): void {
    $this->config('reroute_email.settings')
      ->set(RerouteEmailSetting::Enable->value, TRUE)
      ->set(RerouteEmailSetting::Address->value, 'rerouted@example.com')
      ->set(RerouteEmailSetting::Description->value, TRUE)
      ->save();

    $markup = Markup::create('<p>Original body</p>');
    $message = [
      'id' => 'reroute_email_test',
      'module' => 'reroute_email',
      'key' => 'test',
      'to' => 'original@example.com',
      'subject' => 'Subject',
      'body' => $markup,
      'params' => [],
      'headers' => [],
      'send' => TRUE,
    ];

    $this->container->get('plugin.manager.reroute_email_handler')
      ->processAllByType('hook_mail_alter', $message);

    $this->assertSame('rerouted@example.com', $message['to']);
    $this->assertIsArray($message['body']);
    $this->assertCount(2, $message['body']);
    $this->assertStringContainsString('Originally to: original@example.com', $message['body'][0]);
    $this->assertSame($markup, $message['body'][1], 'The original markup object is kept in the body.');
  }

}

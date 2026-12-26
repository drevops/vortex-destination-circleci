<?php

declare(strict_types=1);

namespace Drupal\Tests\views_bulk_operations\Kernel;

use Drupal\Core\Form\FormState;
use Drupal\Core\Url;
use Drupal\views\Views;
use Drupal\views_bulk_operations\Plugin\views\field\ViewsBulkOperationsBulkForm;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/**
 * Tests bulk form exposed input that contains an empty array.
 *
 * @see https://www.drupal.org/project/views_bulk_operations/issues/3625570
 */
#[CoversClass(ViewsBulkOperationsBulkForm::class)]
#[Group('views_bulk_operations')]
#[RunTestsInSeparateProcesses]
final class ViewsBulkOperationsExposedInputTest extends ViewsBulkOperationsKernelTestBase {

  /**
   * {@inheritdoc}
   */
  public function setUp(): void {
    parent::setUp();

    $this->createTestNodes([
      'page' => [
        'count' => 1,
      ],
    ]);
  }

  /**
   * Empty arrays in exposed input are kept and do not recurse.
   */
  public function testExposedInputWithEmptyArray(): void {
    $request = Request::create('/views-bulk-operations-test', 'GET', ['_wrapper_format' => 'drupal_ajax']);
    $request->setSession(new Session(new MockArraySessionStorage()));
    $this->container->get('request_stack')->push($request);

    $view = Views::getView('views_bulk_operations_test');
    self::assertNotNull($view);
    $view->setDisplay('page_1');
    // Top-level and nested empty arrays, plus unsorted keys so the
    // recursive sort is still asserted. The sticky filter default is set
    // explicitly, Drupal 10 adds it to the raw input otherwise.
    // @phpstan-ignore argument.type
    $view->setExposedInput([
      '_wrapper_format' => 'drupal_ajax',
      'ajax_form' => '1',
      'zeta' => 'last',
      'sticky' => 'All',
      'empty' => [],
      'nested' => [
        'inner_empty' => [],
        'b' => 'second',
        'a' => 'first',
      ],
      'alpha' => 'first',
    ]);
    $view->execute();

    $field = $view->field['views_bulk_operations_bulk_form'];
    self::assertInstanceOf(ViewsBulkOperationsBulkForm::class, $field);

    $form = [];
    $form_state = new FormState();
    $form_state->setUserInput([]);
    $field->viewsForm($form, $form_state);

    self::assertArrayHasKey('views_bulk_operations_bulk_form', $form);

    $stored = $this->container->get('tempstore.private')
      ->get('views_bulk_operations_views_bulk_operations_test_page_1')
      ->get((string) $this->container->get('current_user')->id());

    self::assertIsArray($stored);
    self::assertSame([
      'alpha' => 'first',
      'empty' => [],
      'nested' => [
        'a' => 'first',
        'b' => 'second',
        'inner_empty' => [],
      ],
      'sticky' => 'All',
      'zeta' => 'last',
    ], $stored['exposed_input']);

    // Clearing the selection returns to the view without AJAX parameters.
    $field->clearSelection($form, $form_state);
    $redirect = $form_state->getRedirect();
    self::assertInstanceOf(Url::class, $redirect);
    self::assertSame($stored['exposed_input'], $redirect->getOption('query'));

    // The total results count is skipped when "select all" is always hidden.
    $view = Views::getView('views_bulk_operations_test');
    $view->setDisplay('page_1');
    $view->setHandlerOption('page_1', 'field', 'views_bulk_operations_bulk_form', 'show_select_all', 'always_hide');
    $view->execute();
    self::assertNotTrue($view->get_total_rows);

    /** @var \Drupal\views_bulk_operations\Plugin\views\field\ViewsBulkOperationsBulkForm $field */
    $field = $view->field['views_bulk_operations_bulk_form'];
    $form = [];
    $field->viewsForm($form, $form_state);
    $stored = $this->container->get('tempstore.private')
      ->get('views_bulk_operations_views_bulk_operations_test_page_1')
      ->get((string) $this->container->get('current_user')->id());
    self::assertSame(0, $stored['total_results']);
  }

}

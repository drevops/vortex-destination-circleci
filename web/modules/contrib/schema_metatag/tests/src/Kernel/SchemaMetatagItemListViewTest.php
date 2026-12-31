<?php

namespace Drupal\Tests\schema_metatag\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\views\Entity\View;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the items of an ItemList that is filled by a view.
 *
 * @group schema_metatag
 */
#[Group('schema_metatag')]
#[RunTestsInSeparateProcesses]
class SchemaMetatagItemListViewTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'field',
    'metatag',
    'node',
    'schema_metatag',
    'system',
    'text',
    'token',
    'user',
    'views',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installConfig(['system', 'user']);
    NodeType::create(['type' => 'page', 'name' => 'Page'])->save();
    // The first user has all permissions.
    $this->createUser();
    foreach (['First' => 1, 'Second' => 0, 'Third' => 1] as $title => $status) {
      Node::create(['type' => 'page', 'title' => $title, 'status' => $status])->save();
    }
  }

  /**
   * Tests that the list contains the pages the current user can open.
   */
  public function testItemsMatchVisiblePages(): void {
    $this->createItemListView(['type' => 'none']);

    $this->setUpCurrentUser([], ['access content']);
    $items = $this->getItems();
    // The positions have no gaps.
    $this->assertSame([1 => 'First', 2 => 'Third'], array_map(fn (array $item) => $item['name'], $items));

    $this->setUpCurrentUser([], ['access content', 'bypass node access']);
    $this->assertSame(['First', 'Second', 'Third'], array_column($this->getItems(), 'name'));
  }

  /**
   * Tests that the access settings of the view are used.
   */
  public function testAccessSettingsOfView(): void {
    $this->createItemListView([
      'type' => 'perm',
      'options' => ['perm' => 'access content overview'],
    ]);

    $this->setUpCurrentUser([], ['access content']);
    $this->assertSame([], $this->getItems());

    $this->setUpCurrentUser([], ['access content', 'access content overview']);
    $this->assertSame(['First', 'Third'], array_column($this->getItems(), 'name'));
  }

  /**
   * Creates a view that lists all nodes.
   *
   * @param array $access
   *   The access settings of the view.
   */
  protected function createItemListView(array $access): void {
    View::create([
      'id' => 'test_item_list',
      'base_table' => 'node_field_data',
      'base_field' => 'nid',
      'display' => [
        'default' => [
          'id' => 'default',
          'display_title' => 'Default',
          'display_plugin' => 'default',
          'position' => 0,
          'display_options' => [
            'access' => $access,
            'row' => ['type' => 'entity:node'],
            'sorts' => [
              'nid' => [
                'id' => 'nid',
                'table' => 'node_field_data',
                'field' => 'nid',
                'order' => 'ASC',
                'plugin_id' => 'standard',
                'entity_type' => 'node',
                'entity_field' => 'nid',
              ],
            ],
          ],
        ],
      ],
    ])->save();
  }

  /**
   * Gets the items of the view.
   *
   * @return array
   *   The items.
   */
  protected function getItems(): array {
    return $this->container->get('plugin.manager.schema_property_type')
      ->createInstance('item_list_element')
      ->getItems('test_item_list:default');
  }

}

<?php

namespace Drupal\Tests\schema_recipe\Functional;

use Drupal\Tests\schema_metatag\Functional\SchemaMetatagTagsTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that each of the Schema Metatag Articles tags work correctly.
 *
 * @group schema_metatag
 * @group schema_recipe
 */
#[Group('schema_metatag')]
#[Group('schema_recipe')]
#[RunTestsInSeparateProcesses]
class SchemaRecipeTest extends SchemaMetatagTagsTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['schema_metatag_test', 'schema_recipe'];

  /**
   * {@inheritdoc}
   */
  public $moduleName = 'schema_recipe';

  /**
   * {@inheritdoc}
   */
  public $groupName = 'schema_recipe';

}

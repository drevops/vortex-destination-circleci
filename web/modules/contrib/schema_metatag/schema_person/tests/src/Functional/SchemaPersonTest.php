<?php

namespace Drupal\Tests\schema_person\Functional;

use Drupal\Tests\schema_metatag\Functional\SchemaMetatagTagsTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that each of the Schema Metatag Articles tags work correctly.
 *
 * @group schema_metatag
 * @group schema_person
 */
#[Group('schema_metatag')]
#[Group('schema_person')]
#[RunTestsInSeparateProcesses]
class SchemaPersonTest extends SchemaMetatagTagsTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['schema_metatag_test', 'schema_person'];

  /**
   * {@inheritdoc}
   */
  public $moduleName = 'schema_person';

  /**
   * {@inheritdoc}
   */
  public $groupName = 'schema_person';

}

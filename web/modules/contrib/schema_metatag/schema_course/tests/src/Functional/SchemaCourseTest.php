<?php

namespace Drupal\Tests\schema_course\Functional;

use Drupal\Tests\schema_metatag\Functional\SchemaMetatagTagsTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that each of the Schema Metatag Articles tags work correctly.
 *
 * @group schema_metatag
 * @group schema_course
 */
#[Group('schema_metatag')]
#[Group('schema_course')]
#[RunTestsInSeparateProcesses]
class SchemaCourseTest extends SchemaMetatagTagsTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['schema_metatag_test', 'schema_course'];

  /**
   * {@inheritdoc}
   */
  public $moduleName = 'schema_course';

  /**
   * {@inheritdoc}
   */
  public $groupName = 'schema_course';

}

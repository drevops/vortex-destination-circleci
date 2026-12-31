<?php

namespace Drupal\Tests\schema_defined_term_set\Functional;

use Drupal\Tests\schema_metatag\Functional\SchemaMetatagTagsTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that each of the Schema Metatag DefinedTermSet tags work correctly.
 *
 * @group schema_metatag
 * @group schema_defined_term
 */
#[Group('schema_metatag')]
#[Group('schema_defined_term')]
#[RunTestsInSeparateProcesses]
class SchemaDefinedTermSetTest extends SchemaMetatagTagsTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['schema_metatag_test', 'schema_defined_term_set'];

  /**
   * {@inheritdoc}
   */
  public $moduleName = 'schema_defined_term_set';

  /**
   * {@inheritdoc}
   */
  public $groupName = 'schema_defined_term_set';

}

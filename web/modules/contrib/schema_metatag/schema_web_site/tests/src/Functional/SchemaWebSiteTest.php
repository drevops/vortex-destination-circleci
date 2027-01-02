<?php

namespace Drupal\Tests\schema_web_site\Functional;

use Drupal\Tests\schema_metatag\Functional\SchemaMetatagTagsTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that each of the Schema Metatag Articles tags work correctly.
 *
 * @group schema_metatag
 * @group schema_web_site
 */
#[Group('schema_metatag')]
#[Group('schema_web_site')]
#[RunTestsInSeparateProcesses]
class SchemaWebSiteTest extends SchemaMetatagTagsTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['schema_metatag_test', 'schema_web_site'];

  /**
   * {@inheritdoc}
   */
  public $moduleName = 'schema_web_site';

  /**
   * {@inheritdoc}
   */
  public $groupName = 'schema_web_site';

}

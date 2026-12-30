<?php

declare(strict_types=1);

namespace Drupal\Tests\rename_admin_paths\Functional;

use Drupal\Tests\BrowserTestBase;
use Drupal\views\Entity\View;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests to ensure that the views renaming works correctly.
 */
#[Group('rename_admin_paths')]
#[RunTestsInSeparateProcesses]
class ViewsRenamingTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['file', 'views', 'views_ui', 'rename_admin_paths'];

  /**
   * Setup admin user.
   */
  #[\Override]
  protected function setUp(): void {
    parent::setUp();

    $admin = $this->drupalCreateUser(['administer modules', 'administer site configuration', 'administer views'], 'administrator', TRUE);
    $this->drupalLogin($admin);
  }

  /**
   * Tests admin routes and the files view path are renamed.
   */
  public function testViewsPathReplacements(): void {
    $output = $this->drupalGet('user/1');
    $this->assertStringContainsString('Member for', $output);

    $this->assertFilesViewPath('admin/content/files');

    $this->drupalGet('admin/structure/views');
    $this->assertSession()->statusCodeEquals(200);

    $this->drupalGet('admin/content/files');
    $this->assertSession()->statusCodeEquals(200);

    $this->setAndCheckViewsPath('admin', 'hello');
    $this->setAndCheckViewsPath('hello', 'goodbye');
  }

  /**
   * Tests admin routes and the files view path are reverted on uninstall.
   */
  public function testUninstalledViewsPathReplacements(): void {
    $output = $this->drupalGet('user/1');
    $this->assertStringContainsString('Member for', $output);

    $this->assertFilesViewPath('admin/content/files');

    $this->drupalGet('admin/structure/views');
    $this->assertSession()->statusCodeEquals(200);

    $this->drupalGet('admin/content/files');
    $this->assertSession()->statusCodeEquals(200);

    $this->setAndCheckViewsPath('admin', 'hello');
    $this->setAndCheckViewsPath('hello', 'goodbye');

    // Uninstall module and check reverted views path.
    $this->container->get('module_installer')->uninstall(['rename_admin_paths']);

    $this->assertFilesViewPath('admin/content/files');

    $this->drupalGet('goodbye/structure/views');
    $this->assertSession()->statusCodeEquals(404);

    $this->drupalGet('admin/structure/views');
    $this->assertSession()->statusCodeEquals(200);

    $this->drupalGet('hello/content/files');
    $this->assertSession()->statusCodeEquals(404);

    $this->drupalGet('goodbye/content/files');
    $this->assertSession()->statusCodeEquals(404);

    $this->drupalGet('admin/content/files');
    $this->assertSession()->statusCodeEquals(200);
  }

  /**
   * Tests admin routes and the files view path are reverted when disabled.
   */
  public function testDisabledAdminPathRevertsViewsPath(): void {
    $output = $this->drupalGet('user/1');
    $this->assertStringContainsString('Member for', $output);

    $this->assertFilesViewPath('admin/content/files');

    $this->drupalGet('admin/structure/views');
    $this->assertSession()->statusCodeEquals(200);

    $this->setAndCheckViewsPath('admin', 'hello');

    $this->drupalGet('hello/config/system/rename-admin-paths');

    $this->submitForm([
      'admin_path' => FALSE,
      'admin_path_value' => 'hello',
      'user_path' => FALSE,
      'user_path_value' => 'member',
    ], 'Save configuration');

    $this->assertRenameAdminPathFormIsVisible();
    $this->assertFilesViewPath('admin/content/files');

    $this->drupalGet('hello/structure/views');
    $this->assertSession()->statusCodeEquals(404);

    $this->drupalGet('admin/structure/views');
    $this->assertSession()->statusCodeEquals(200);

    $this->drupalGet('hello/content/files');
    $this->assertSession()->statusCodeEquals(404);

    $this->drupalGet('admin/content/files');
    $this->assertSession()->statusCodeEquals(200);
  }

  /**
   * Set new path and test views path.
   *
   * @param string $old_path
   *   The old path prefix.
   * @param string $new_path
   *   The new path prefix.
   */
  private function setAndCheckViewsPath(string $old_path, string $new_path): void {
    $this->drupalGet($old_path . '/config/system/rename-admin-paths');

    $this->submitForm([
      'admin_path' => TRUE,
      'admin_path_value' => $new_path,
      'user_path' => FALSE,
      'user_path_value' => 'member',
    ], 'Save configuration');

    $this->assertRenameAdminPathFormIsVisible();

    $this->assertSession()->fieldValueEquals('admin_path_value', $new_path);

    $this->assertFilesViewPath($new_path . '/content/files');

    $this->drupalGet($old_path . '/structure/views');
    $this->assertSession()->statusCodeEquals(404);

    $this->drupalGet($new_path . '/structure/views');
    $this->assertSession()->statusCodeEquals(200);

    $this->drupalGet($old_path . '/content/files');
    $this->assertSession()->statusCodeEquals(404);

    $this->drupalGet($new_path . '/content/files');
    $this->assertSession()->statusCodeEquals(200);
  }

  /**
   * Asserts the files view page display path.
   *
   * @param string $expected_path
   *   The expected files view display path.
   */
  private function assertFilesViewPath(string $expected_path): void {
    $view = View::load('files');
    $this->assertNotNull($view);
    $display = $view->get('display');
    $this->assertSame($expected_path, $display['page_1']['display_options']['path']);
  }

  /**
   * Test to confirm that the module settings form appears properly.
   */
  private function assertRenameAdminPathFormIsVisible(): void {
    $output = $this->getSession()->getPage()->getContent();
    $this->assertStringContainsString('Rename admin path', $output);
    $this->assertStringContainsString('Replace "admin" in admin path by', $output);
    $this->assertStringContainsString('Rename user path', $output);
    $this->assertStringContainsString('Replace "user" in user path by', $output);
  }

}

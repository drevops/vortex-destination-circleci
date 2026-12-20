# SDC Devel

SDC Devel checks your [Single-Directory Components](https://www.drupal.org/docs/develop/theming-drupal/using-single-directory-components) without rendering them.\
It validates each component definition, then reads its Twig template for errors and bad practices.\
A component stays a sandbox: portable, testable, and ready for a display builder.

## What it checks

- **Definition**: on top of core's schema validation, such as a default
  outside its enum, or a required prop without a default.
- **Template**: parsed, never rendered. Calls to the Drupal application like
  `path()` or `|render`, forbidden or deprecated filters, unused variables.
- **Display builder readiness**: `attributes` on a single root, schema
  defaults repeated in the template, simpler slot syntax.

Each message has a severity, from Notice to Critical, and a tip. See
[all the rules](https://project.pages.drupalcode.org/sdc_devel/rules/).

## In the admin UI

**Reports > UI components** lists every component of the site with its
messages, and opens the details of each one.

![The UI components report](https://www.drupal.org/files/sdc_devel.png)

## With Drush

Validate the components of a module or a theme, even one not installed yet
with `--install`:

```
 $ vendor/bin/drush sdcv --install my_theme
 [notice] Start validation of my_theme...
  -----------------
  Component          Severity   Message
 -----------------
local-tasks          Warning    Deprecated Twig filter: `spaceless`. The spaceless filter is deprecated as o
page                 Warning    Use slots instead of hard embedding a component in the template with `embed`
form-element-label   Error      Unknown variable: `title_display`.
form-element-label   Notice     Print `attributes` on the single root element, or Display Builder wraps th
dropdown-menu        Error      Array of empty object.
dropdown-menu        Warning    `is iterable` test is too ambiguous. Use `is sequence` or `is mapping`.
```

## In your CI

Extend the kernel test base, and your test fails when a component raises a
Warning or worse:

```php
use Drupal\Tests\sdc_devel\Kernel\SdcDevelComponentKernelTestBase;
use PHPUnit\Framework\Attributes\CoversNothing;

#[CoversNothing]
final class ComponentValidatorTest extends SdcDevelComponentKernelTestBase {

  protected static $modules = ['my_module_with_components'];

  protected static $themes = ['my_theme_with_components'];

}
```

The severities, providers and components it reports are configurable, see the
[usage documentation](https://project.pages.drupalcode.org/sdc_devel/usage/).

## Installation

```
composer require --dev drupal/sdc_devel
drush en sdc_devel
```

## UI Suite

SDC Devel was `ui_patterns_devel`, part of
[UI Patterns 2](https://www.drupal.org/project/ui_patterns). It works on its
own, and shines with the other
[UI Suite](https://www.drupal.org/project/ui_suite) modules and
[Display Builder](https://www.drupal.org/project/display_builder).

<h2 id="module-project--similar-projects">Similar projects</h2>

[Component Libraries: Devel](https://www.drupal.org/project/cl_devel) also
validates component definitions, focused on JSON schema.

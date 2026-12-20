<div align="center">
  <a href="https://www.drupal.org/project/deploy_steps" rel="noopener">
  <img width=200px height=200px src="logo.png" alt="Deploy Steps logo"></a>
</div>

<h1 align="center">Deploy Steps</h1>

<div align="center">

[![GitHub Issues](https://img.shields.io/github/issues/drevops/deploy_steps.svg)](https://github.com/drevops/deploy_steps/issues)
[![GitHub Pull Requests](https://img.shields.io/github/issues-pr/drevops/deploy_steps.svg)](https://github.com/drevops/deploy_steps/pulls)
[![Build, test and deploy](https://github.com/drevops/deploy_steps/actions/workflows/test.yml/badge.svg)](https://github.com/drevops/deploy_steps/actions/workflows/test.yml)
[![codecov](https://codecov.io/gh/drevops/deploy_steps/graph/badge.svg)](https://codecov.io/gh/drevops/deploy_steps)
![GitHub release (latest by date)](https://img.shields.io/github/v/release/drevops/deploy_steps)
![License: GPL-2.0-or-later](https://img.shields.io/badge/license-GPL--2.0--or--later-orange.svg)
![Renovate](https://img.shields.io/badge/renovate-enabled-green?logo=renovatebot)

![PHP 8.3](https://img.shields.io/badge/PHP-8.3-777BB4.svg)
![PHP 8.4](https://img.shields.io/badge/PHP-8.4-777BB4.svg)
![PHP 8.5](https://img.shields.io/badge/PHP-8.5-777BB4.svg)
![Drupal 11](https://img.shields.io/badge/Drupal-11-006AA9.svg)
![Drupal 12](https://img.shields.io/badge/Drupal-12-004B7A.svg)

[![Vortex Ecosystem](https://img.shields.io/badge/%F0%9F%8C%80-Vortex%20Ecosystem-2C5A68?style=for-the-badge&labelColor=65ACBC)](https://github.com/drevops/vortex)

</div>

---

Runs repeatable, run-on-every-deploy logic as discoverable **deploy step** plugins.

## 💡 Why this module exists

Drupal and Drush record their run-once hooks (`hook_update_N()`, `hook_post_update_NAME()`, `hook_deploy_NAME()`) as completed and never run them again. They can't express "run on every deploy". This module adds that layer: the repeatable counterpart to run-once `hook_deploy_NAME()`.

The module owns the single pair of Drush hooks that run before and after `deploy:hook`. On every deploy, it **discovers** every `DeployStep` plugin from every enabled module and groups the plugins by phase. It orders each phase by weight, checks each plugin's skip reason and runs the rest. Any enabled module contributes steps by declaring a plugin, with no Drush wiring of its own.

## 📋 Requirements

- Drupal `^10.3 || ^11 || ^12`
- PHP `8.3+`
- [Drush](https://www.drush.org/) `^12.5 || ^13 || ^14`, because the module runs its steps from the `deploy:hook` command

## 📦 Installation

```bash
composer require drupal/deploy_steps
drush pm:install deploy_steps
```

To enable the bundled example steps from the `deploy_steps_example` submodule:

```bash
drush pm:install deploy_steps_example
```

## 🔄 How it runs

The module hooks into `drush deploy:hook`, the command that runs pending `hook_deploy_NAME()` hooks. `drush deploy` calls it last, after the database updates and the configuration import. Pre-phase steps run before the `deploy:hook` body. Post-phase steps assume the deploy hooks completed, so they run only after `deploy:hook` succeeds. A failed deploy hook or a `deploy:hook` error skips them.

On Drush 12 and 13, the module runs the phases from `pre-command` and `post-command` command hooks. Drush 14 implements `deploy:hook` as a Symfony Console command, which command hooks don't reach. On Drush 14, the module listens for the command's Console events instead. Both phases behave the same on every Drush version, and each runs once per deploy.

The steps run only when your deploy pipeline calls `drush deploy:hook`, usually through `drush deploy`. To use this module, call `drush deploy` or `drush deploy:hook` in your deploy process.

## 🧱 Add a deploy step

Create a plugin class in the `src/Plugin/DeployStep/` directory of any enabled module:

```php
namespace Drupal\my_module\Plugin\DeployStep;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\deploy_steps\Attribute\DeployStep;
use Drupal\deploy_steps\DeployStepBase;
use Drupal\deploy_steps\DeployStepInterface;
use Drupal\deploy_steps\EnvironmentTrait;

#[DeployStep(
  id: 'rebuild_search_index',
  label: new TranslatableMarkup('Rebuild the search index'),
  weight: 10,
  phase: DeployStepInterface::PHASE_POST,
)]
final class RebuildSearchIndex extends DeployStepBase {

  // Opt in to the environment() helper used by skip() below.
  use EnvironmentTrait;

  // Return NULL to run, or a human-readable reason to skip (logged verbatim).
  public function skip(): ?string {
    return $this->environment() === 'prod' ? 'production environment' : NULL;
  }

  public function run(): void {
    // Idempotent work - it runs on every deploy.
  }

}
```

- **`weight`** sets the run order within the phase. Lower weights run first.
- **`phase`** sets when the step runs: `PHASE_PRE` before the `deploy:hook` body, or `PHASE_POST` after it. `PHASE_POST` is the default.
- **`skip()`** returns `NULL` to run the step, or a *reason* to skip it. The deploy log shows the reason, so every skip is explained. [The environment convention](#the-environment-convention) covers the common case of skipping by environment.
- **`run()`** is the step. It must be idempotent. Throw an exception to stop the deploy.
- Every step gets the common services injected: `$this->moduleHandler`, `$this->state`, `$this->entityTypeManager` and `$this->configFactory`. For any other service, override `create()`, call `parent::create()` and assign the service to a property.

A module can declare any number of steps. Each step is its own plugin with its own ID.

### Long-running and memory-bound work

`DrushTrait` provides a `drush()` helper for heavy work, such as migrations, source-DB import or bulk reindex. Compose it into a step with `use`. `drush()` runs a Drush sub-command in its own process, with a fresh memory ceiling and bootstrap and no timeout. Output streams to the deploy log, and a non-zero exit throws an exception that stops the deploy.

When `drush()` runs a command that builds a Drupal batch, such as `migrate:import` or `search-api:index`, Drush processes the batch across subprocesses that restart as memory fills up. Drush re-enters a `hook_update_N()` that uses `$sandbox` the same way.

### Run an external command

`ExecTrait` provides an `exec()` helper for running a non-Drush program. Compose it into a step with `use`. `exec()` runs the command through Symfony's `Process` and streams its output to the deploy log. A non-zero exit throws an exception that stops the deploy.

The signature is `exec(string $command, array $arguments = [], array $inputs = [], array $env = [], int $timeout = 60, int $idle_timeout = 30)`. For long-running work, pass `0` for either timeout to disable it.

### The environment convention

`EnvironmentTrait` provides an `environment()` helper. Compose it into a step with `use`. `environment()` reads the environment marker, `$settings['environment']`, which the site sets in `settings.php`. To gate a step, compare the value to your environment marker, for example `$this->environment() === 'prod'`. The module hardcodes no project-specific environment names.

### Read environment variables

`EnvTrait` provides an `env($name, $default)` helper that reads an environment variable your deploy pipeline exports. Compose it into a step with `use`. `ImportMigrationsDeployStep` reads `DRUPAL_MIGRATION_*` variables this way to skip itself and shape the import.

`env()` reads a raw shell environment variable. `environment()`, from [the environment convention](#the-environment-convention), reads the Drupal environment marker from `settings.php`.

### Test a deploy step

To unit test a step that calls `drush()` or `exec()`, mock that method so no real Drush or process runs. Then assert the command the step would run. Declare the step class without `final`, because PHPUnit can't mock a final class:

```php
$step = $this->getMockBuilder(RunExternalCommandDeployStep::class)
  ->setConstructorArgs([[], 'run_external_command', []])
  ->onlyMethods(['exec'])
  ->getMock();
$step->expects($this->once())->method('exec')->with('/path/to/script');
$step->run();
```

The `deploy_steps_example` submodule ships a unit test to copy for each of its steps: `ImportMigrationsDeployStepTest`, `ReindexSearchApiDeployStepTest` and `RunExternalCommandDeployStepTest`.

## 🧩 Example submodule

The optional `deploy_steps_example` submodule demonstrates these patterns in 3 steps. Model your own steps and their unit tests on them. Each step skips itself when its prerequisite is missing, so enabling the submodule never breaks a deploy on its own:

- `ImportMigrationsDeployStep` runs `migrate:import` through `drush()`, shaped by the environment variables in the following table. It skips when the `migrate_tools` module isn't enabled.
- `ReindexSearchApiDeployStep` runs `search-api:index` through `drush()`. It skips unless the `search_api` module is enabled.
- `RunExternalCommandDeployStep` runs an external program through `ExecTrait` and gates itself on the environment through `EnvironmentTrait`. It skips on the `local` environment, and when `$settings['deploy_steps_example_command']` is unset or names a missing file.

`ImportMigrationsDeployStep` always passes `--all` to `migrate:import`. Your deploy pipeline shapes the rest with these variables:

| Variable | Default | Effect |
|---|---|---|
| `DRUPAL_MIGRATION_SKIP` | `0` | `1` skips the step |
| `DRUPAL_MIGRATION_IMPORT_LIMIT` | `50` | Sets `--limit`. `0` imports every item |
| `DRUPAL_MIGRATION_UPDATE` | `0` | `1` adds `--update` |

`ImportMigrationsDeployStep` and `ReindexSearchApiDeployStep` show the bulk-work pattern from [Long-running and memory-bound work](#long-running-and-memory-bound-work). `ReindexSearchApiDeployStep` needs `search_api`, which this module's `composer.json` suggests. `ImportMigrationsDeployStep` needs `migrate_tools`, which needs `migrate_plus` to enable:

```bash
composer require drupal/search_api
composer require drupal/migrate_tools drupal/migrate_plus
```

`RunExternalCommandDeployStep` uses `ExecTrait` in place of a raw `shell_exec()`, because `ExecTrait` streams output and throws on a non-zero exit. To enable the step, point the `deploy_steps_example_command` setting at an executable:

```php
// settings.php
$settings['deploy_steps_example_command'] = '/path/to/post-deploy.sh';
```

## 🤝 Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md) for local development, building the site, checking coding standards and running the tests. Maintainers release new versions as [RELEASING.md](RELEASING.md) describes.

## 🔒 Security

Report a vulnerability privately, as [SECURITY.md](SECURITY.md) describes.

---
_This repository was created using the [Eddy](https://github.com/drevops/eddy) project template_

<div align="center">
  <a href="https://www.drupal.org/project/deploy_steps" rel="noopener">
  <img width=400px src="logo.png" alt="Deploy Steps logo"></a>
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
[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/drevops/deploy_steps/badge)](https://scorecard.dev/viewer/?uri=github.com/drevops/deploy_steps)
[![OpenSSF Best Practices](https://www.bestpractices.dev/projects/18504/badge)](https://www.bestpractices.dev/projects/18504)

![PHP 8.3](https://img.shields.io/badge/PHP-8.3-777BB4.svg)
![PHP 8.4](https://img.shields.io/badge/PHP-8.4-777BB4.svg)
![PHP 8.5](https://img.shields.io/badge/PHP-8.5-777BB4.svg)
![Drupal 11](https://img.shields.io/badge/Drupal-11-006AA9.svg)
![Drupal 12](https://img.shields.io/badge/Drupal-12-004B7A.svg)

[![Vortex Ecosystem](https://img.shields.io/badge/%F0%9F%8C%80-Vortex%20Ecosystem-2C5A68?style=for-the-badge&labelColor=65ACBC)](https://github.com/drevops/vortex)

</div>

---

**Deploy Steps** runs repeatable tasks on every Drupal deploy, such as reindexing search or importing migrations. Drupal and Drush record their run-once hooks (`hook_update_N()`, `hook_post_update_NAME()`, `hook_deploy_NAME()`) as completed and never run them again, so they can't express "run on every deploy". Deploy Steps is for site developers who need that layer: any enabled module declares a deploy step plugin, and Deploy Steps runs it from `drush deploy:hook` on every deploy.

## ✨ Features

- **Runs on every deploy** - Each step runs every time `drush deploy:hook` runs, as the repeatable counterpart to run-once `hook_deploy_NAME()`.
- **Plugin discovery** - Any enabled module adds steps by declaring plugins, with no Drush wiring of its own.
- **Pre and post phases** - A step runs before the deploy hooks, or after they succeed.
- **Weighted order** - Steps run in ascending weight within each phase.
- **Explained skips** - A step returns a reason to skip, and the deploy log shows that reason.
- **Helpers for heavy work** - Traits run Drush sub-commands and external programs in their own processes and stream their output to the deploy log.
- **Consistent phases** - Both phases behave the same on Drush 12, 13, 14 and 15. Each phase runs once per `deploy:hook`.

## 📦 Installation

```bash
composer require drupal/deploy_steps
drush pm:install deploy_steps
```

Drush 15 adds its commands to `dr`, the command line of Drupal core, and drops the `drush` command. On Drush 15, replace `drush` with `dr` in the commands on this page.

## 🚀 Post-installation

1. Call `drush deploy` or `drush deploy:hook` in your deploy pipeline. The steps run only when the pipeline calls `drush deploy:hook`, which `drush deploy` calls after the configuration import.
2. Add a deploy step plugin to a module, as [Add a deploy step](#add-a-deploy-step) shows.

Deploy Steps has no settings page and no permissions.

### How it runs

The module owns the single pair of Drush hooks that run before and after `deploy:hook`. On every deploy, it discovers every `DeployStep` plugin from every enabled module and groups the plugins by phase. It orders each phase by weight, checks each plugin's skip reason and runs the rest.

`deploy:hook` is the command that runs pending `hook_deploy_NAME()` hooks. `drush deploy` calls it after the database updates and the configuration import. On Drush 13.5 and later, `drush deploy` then runs `cache:warm`, so the deploy can still fail after the post-phase steps finish. Pre-phase steps run before the `deploy:hook` body. Post-phase steps assume the deploy hooks completed, so they run only after `deploy:hook` succeeds. A failed deploy hook, a `deploy:hook` error or an interrupted `deploy:hook` skips them.

On Drush 12 and 13, the module runs the phases from `pre-command` and `post-command` command hooks. Drush 14 implements `deploy:hook` as a Symfony Console command, which command hooks don't reach. On Drush 14, the module listens for the command's Console events instead. On Drush 15, `dr` sends the same events to Drupal's event dispatcher, where an event subscriber of the module runs the phases.

### Add a deploy step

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

- **`id`** is the plugin ID. It's the only required argument of the attribute.
- **`label`** names the step in the deploy log. It defaults to the plugin ID.
- **`weight`** sets the run order within the phase. Lower weights run first, and the default is `0`.
- **`phase`** sets when the step runs: `PHASE_PRE` before the `deploy:hook` body, or `PHASE_POST` after it. `PHASE_POST` is the default. A step with any other phase doesn't run, and each deploy logs a warning with the step's plugin ID.
- **`skip()`** returns `NULL` to run the step, or a *reason* to skip it. The deploy log shows the reason, so every skip is explained. [The environment convention](#the-environment-convention) covers the common case of skipping by environment.
- **`run()`** is the step. It must be idempotent. Throw an exception to stop the deploy.
- Every step gets the common services injected: `$this->moduleHandler`, `$this->state`, `$this->entityTypeManager` and `$this->configFactory`. For any other service, override `create()`, call `parent::create()` and assign the service to a property.

A module can declare any number of steps. Each step is its own plugin with its own ID. To change the weight or phase of a step from another module, implement `hook_deploy_step_info_alter()`. It receives the plugin definitions, keyed by plugin ID. When a step overrides `getWeight()` or `getPhase()`, the value that the method returns applies instead.

#### Long-running and memory-bound work

`DrushTrait` provides a `drush()` helper for heavy work, such as migrations, source database imports or bulk reindexing. Compose it into a step with `use`. `drush()` runs a Drush sub-command in its own process, with a fresh memory ceiling and bootstrap and no timeout. Output streams to the deploy log, and a non-zero exit throws an exception that stops the deploy.

The signature is `drush(string $command, array $args = [], array $options = [])`. Pass the options as an array keyed by option name, such as `['limit' => 50]`.

When `drush()` runs a command that builds a Drupal batch, such as `search-api:index`, Drush processes the batch across subprocesses that restart as memory fills up. Drush re-enters a `hook_update_N()` that uses `$sandbox` the same way.

`drush()` runs the sub-command with `dr` when `dr` runs the deploy. Drush 15 doesn't load the Drush command classes of other modules and drops the `migrate:*` commands. Before you move to Drush 15, run `dr list` to check that it lists each command your steps call. A missing command stops the deploy.

#### Run an external command

`ExecTrait` provides an `exec()` helper for running a non-Drush program. Compose it into a step with `use`. `exec()` runs the command through Symfony's `Process` and streams its output to the deploy log. A non-zero exit throws an exception that stops the deploy.

The signature is `exec(string $command, array $arguments = [], array $inputs = [], array $env = [], int $timeout = 60, int $idle_timeout = 30)`. `$inputs` holds the lines to send to the program's standard input. Both timeouts are in seconds. For long-running work, pass `0` for either timeout to disable it.

#### The environment convention

`EnvironmentTrait` provides an `environment()` helper. Compose it into a step with `use`. `environment()` reads the environment marker, `$settings['environment']`, which the site sets in `settings.php`. It returns an empty string when the site sets no marker. To gate a step, compare the value to your environment marker, for example `$this->environment() === 'prod'`. The module hardcodes no project-specific environment names.

#### Read environment variables

`EnvTrait` provides an `env($name, $default)` helper that reads an environment variable your deploy pipeline exports. It returns `$default`, an empty string unless you pass one, when the variable is unset. Compose it into a step with `use`. `ImportMigrationsDeployStep` reads `DRUPAL_MIGRATION_*` variables this way to skip itself and shape the import.

`env()` reads a raw shell environment variable. `environment()`, from [the environment convention](#the-environment-convention), reads the Drupal environment marker from `settings.php`.

#### Test a deploy step

To unit test a step that calls `drush()` or `exec()`, mock that method so no real Drush or process runs. Then assert the command the step would run. Declare the step class without `final`, because PHPUnit can't mock a final class:

```php
new Settings(['deploy_steps_example_command' => '/path/to/script']);
$step = $this->getMockBuilder(RunExternalCommandDeployStep::class)
  ->setConstructorArgs([[], 'run_external_command', []])
  ->onlyMethods(['exec'])
  ->getMock();
$step->expects($this->once())->method('exec')->with('/path/to/script');
$step->run();
```

The source repository holds a [unit test to copy](https://github.com/drevops/deploy_steps/tree/1.x/modules/deploy_steps_example/tests/src/Unit) for each step of the `deploy_steps_example` submodule: `ImportMigrationsDeployStepTest`, `ReindexSearchApiDeployStepTest` and `RunExternalCommandDeployStepTest`. The release archives leave the tests out.

## 📋 Additional requirements

- [Drush](https://www.drush.org/) `^12.5 || ^13 || ^14 || ^15`, because the module runs its steps from the `deploy:hook` command. Drush 15 needs Drupal 11.5 or later.
- On Drupal 12, Drush 15, because Drush 13 doesn't support Drupal 12 and Drush 14 has no stable release. A site that still needs the `drush` command can use the `14.x-dev` branch. To let Composer install the branch, set `minimum-stability` to `dev` and `prefer-stable` to `true` in your site's `composer.json`.

## 🧰 Recommended modules

None.

## 🔍 Similar projects

- [Drush Pre Deploy](https://www.drupal.org/project/drush_pre_deploy) - Adds deploy hooks that run once, before the others. Deploy Steps runs its steps on every deploy.
- [Persistent Update API](https://www.drupal.org/project/persistent_update) - Adds `hook_persistent_update()`, which runs on every `drush updb`. Deploy Steps runs from `deploy:hook`, as weighted plugins that explain each skip.

## 💖 Supporting this project

- [DrevOps on GitHub Sponsors](https://github.com/sponsors/drevops) - Funds the development of Deploy Steps.

## 📚 Community documentation

- [The `deploy_steps_example` submodule](modules/deploy_steps_example) - 3 working deploy steps, each with a unit test to copy.

## 🧩 Example submodule

The optional `deploy_steps_example` submodule demonstrates these patterns in 3 steps. Model your own steps and their unit tests on them. Each step skips itself when the module or setting it needs is missing. On Drush 15, also check that `dr list` lists the commands these steps run. To enable it:

```bash
drush pm:install deploy_steps_example
```

The submodule holds these steps:

- `ImportMigrationsDeployStep` runs `migrate:import` through `drush()`, shaped by the environment variables in the following table. It skips when the `migrate_tools` module isn't enabled.
- `ReindexSearchApiDeployStep` runs `search-api:index` through `drush()`. It skips unless the `search_api` module is enabled.
- `RunExternalCommandDeployStep` runs an external program through `ExecTrait` and gates itself on the environment through `EnvironmentTrait`. It skips on the `local` environment, and when `$settings['deploy_steps_example_command']` is unset or names a missing file.

`ImportMigrationsDeployStep` always passes `--all` to `migrate:import`. Your deploy pipeline shapes the rest with these variables:

| Variable | Default | Effect |
|---|---|---|
| `DRUPAL_MIGRATION_SKIP` | `0` | `1` skips the step |
| `DRUPAL_MIGRATION_IMPORT_LIMIT` | `50` | Sets `--limit`, the number of items to process in each migration. `0` imports every item, and an empty value uses the default. Any other value that isn't a whole number stops the deploy |
| `DRUPAL_MIGRATION_UPDATE` | `0` | `1` adds `--update` |

`ImportMigrationsDeployStep` and `ReindexSearchApiDeployStep` show the bulk-work pattern from [Long-running and memory-bound work](#long-running-and-memory-bound-work). `ReindexSearchApiDeployStep` needs `search_api`, which this module's `composer.json` suggests. `ImportMigrationsDeployStep` needs `migrate_tools`. Enable `migrate_plus` too, because `migrate_tools` ignores `--limit` without it. To add the modules to your site:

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

See [CONTRIBUTING.md](CONTRIBUTING.md) for local development, building the site, checking coding standards, running the tests and submitting a change. Maintainers release new versions as [RELEASING.md](RELEASING.md) describes.

## 🔒 Security

Report a vulnerability privately, as [SECURITY.md](SECURITY.md) describes.

---
_This repository was created using the [Eddy](https://github.com/drevops/eddy) project template_

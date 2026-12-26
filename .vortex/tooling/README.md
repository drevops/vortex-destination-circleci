# Vortex Tooling

The `vortex` command line application and the helper scripts that ship with
[Vortex](https://github.com/drevops/vortex), the Drupal project template by
[DrevOps](https://www.drevops.com). They run the host-side and in-container
operations your project relies on.

Composer distributes this package as `drevops/vortex-tooling`. Add it to
your Drupal consumer project.

## Installation

```bash
composer require drevops/vortex-tooling:~2.0.0
```

Always install with a `~` constraint. It accepts patch releases but holds
the minor version, so a new minor release can't reach your deployments
until you raise the constraint yourself:

```json
"drevops/vortex-tooling": "~2.0.0",
```

After installing, run the shipped scripts as Composer binaries from
`vendor/bin/vortex-<script-name>`.

The package needs PHP 8.3 or later.

## The `vortex` application

Composer installs the application as `vendor/bin/vortex`, together with the
libraries it uses. Run it from your project's root directory:

```bash
vendor/bin/vortex list                 # List the commands
vendor/bin/vortex show variables       # Print every value and its source
vendor/bin/vortex help show variables  # Show a command's help
vendor/bin/vortex notify slack,email   # Tell people about a deployment
```

Type command names in full. An abbreviation such as `vortex show` stops with
an error that suggests the full name.

### Where a value comes from

A command takes each of its settings from the first place that has it:

1. The command line
2. The shell, which includes CI and hosting variables
3. `.env.local`
4. `.env`
5. The default that ships with the command

An empty value counts as a value. `VORTEX_EXAMPLE=` in `.env.local` hides
the value in `.env` and turns the setting off. A setting whose help says
"Also read from" takes the first variable that isn't empty instead.

`vortex show variables` prints the variables that start with `VORTEX_` and
hides secrets.

### Options for every command

Every command accepts these options:

| Option | What it does |
|--------|--------------|
| `--dry-run` | Prints what the command would do, and changes nothing |
| `--yes`, `-y` | Approves the command without asking, the same as `VORTEX_YES=1` |
| `--correction-delay` | Sets the seconds to wait before a corrected command runs, the same as `VORTEX_CORRECTION_DELAY`. The default is `3`. |

### Approve a command

A command that changes something prints its steps first. What happens next
depends on the change:

- When a command can't run as you typed it, but another form is as safe, it
  shows the corrected command and waits. Press <kbd>Ctrl+C</kbd> to stop it.
- Most other changes need a yes or no. `--yes` answers yes. Without a
  terminal, as in CI, the command runs without asking.
- A command that replaces Production's database or files asks you to type
  the environment's name. It refuses to run with `--yes` or without a
  terminal. The exception is `VORTEX_PROVISION_OVERRIDE_DB=1`, which lets
  every deployment replace Production's database. Set it on Production only
  when you want that.

### Settings that `.env` can't contain

Every developer, CI, and every hosting environment shares `.env`. A command
stops and names the variable when `.env` contains any of the following:

| Variable | Refused value |
|----------|---------------|
| `VORTEX_YES` | Any |
| `VORTEX_PROVISION_FROM` | Any |
| `VORTEX_PROVISION_SANITIZE` | Any value except `1` |
| `VORTEX_DB_EXPORT_SANITIZE`, and the same for `DB2`, `FILES`, and `FILES2` | Any value except `1` |

Set them in the shell, `.env.local`, CI, or hosting instead.

## Host requirements

The scripts are PHP and use PHP internals wherever possible:

- HTTP requests go through the PHP `curl` extension.
- The `zlib` stream wrapper decompresses gzip archives.
- File discovery, comparison, and removal are native PHP.

The remaining external commands are the tools whose job can't run
in-process:

- `docker` (with the `compose` plugin) - all container operations.
- `git` - repository reset and artifact deployment.
- `ssh-keygen`, `ssh-agent`, `ssh-add` - SSH key loading for deployments
  and database downloads.
- `unzip` - only when fetching a database dump from a `.zip` URL.
- `pygmy`, `ahoy`, `lsof` - local development stack checks in
  `vortex-doctor` (`lsof` is used only for the port check on macOS).
- Hosting provider CLIs (`lagoon`, `acli`) - downloaded automatically when
  not already installed on the host.

Scripts that run inside the CLI container (`vortex-login`,
`vortex-logout`, `vortex-info`, `vortex-provision`, database
import/export) also rely on the project's `vendor/bin/drush` and the
database client in the container image.

## Read-only mirror

> [!IMPORTANT]
> This repository is a **read-only mirror** of the
> [`.vortex/tooling/`](https://github.com/drevops/vortex/tree/main/.vortex/tooling)
> directory in the [`drevops/vortex`](https://github.com/drevops/vortex)
> monorepo. **Do not open issues or pull requests here.** All development
> happens in the parent repository.

| You want to                          | Go to                                                                       |
|--------------------------------------|-----------------------------------------------------------------------------|
| Report a bug                         | [drevops/vortex/issues](https://github.com/drevops/vortex/issues)           |
| Propose a change                     | [drevops/vortex/pulls](https://github.com/drevops/vortex/pulls)             |
| Browse the source of truth           | [drevops/vortex/.vortex/tooling](https://github.com/drevops/vortex/tree/main/.vortex/tooling) |
| Read the documentation               | [www.vortextemplate.com](https://www.vortextemplate.com)                    |

Each commit in this repository corresponds to a commit in the parent
repository. The commit message body records the source commit SHA.

## Extending provisioning

Logic that must run on every deploy, such as enabling modules, running
migrations, or seeding content, is a `DeployStep` plugin. The
[`deploy_steps`](https://www.drupal.org/project/deploy_steps) module
discovers these plugins. The `provision` script runs `drush deploy:hook`
after the core provisioning steps: database import or profile install,
database updates, configuration import, and cache rebuild. The plugins run
around `deploy:hook`, grouped by phase and ordered by weight.

Add a plugin in any enabled module's `src/Plugin/DeployStep/` namespace.
See the
[provisioning documentation](https://www.vortextemplate.com/docs/drupal/provision)
and the
[deployment documentation](https://www.vortextemplate.com/docs/deployment)
for the full reference.

## Customization

Patch a script only when [extending provisioning](#extending-provisioning)
isn't enough. That's the case when you need to change how a shipped script
*itself* behaves: alter a step it already runs, change a default, or fix
something upstream that no `DeployStep` plugin can reach.

Composer installs the scripts into `vendor/`, and the next
`composer update` overwrites any edit made there. Don't fork the scripts
or edit them in place. Apply a patch with
[`cweagans/composer-patches`](https://github.com/cweagans/composer-patches)
instead, declared in your project's `composer.json`. Composer re-applies
the patch whenever it installs or updates the package, so your
customization survives dependency updates and stays in version control
with the rest of your project.

## Testing

The scripts are tested at 2 levels:

- **Unit tests** - [PHPUnit](https://phpunit.de/) tests provide full unit
  coverage of the scripts, with external commands mocked. They live in
  [`tests/`](https://github.com/drevops/vortex/tree/main/.vortex/tooling/tests)
  in the source repository.
- **Integration tests** - the
  [functional tests](https://github.com/drevops/vortex/tree/main/.vortex/tests)
  of the parent project, [Vortex](https://github.com/drevops/vortex),
  provision a real project and run the scripts to check that they work
  together.

## License

[GPL-3.0-or-later](https://www.gnu.org/licenses/gpl-3.0.html)

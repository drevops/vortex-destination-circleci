<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Command;

use DrevOps\PhpTui\Answers\Answers;
use DrevOps\PhpTui\Tui as Engine;
use DrevOps\VortexCustomizer\Form\VortexForm;
use DrevOps\VortexCustomizer\Process\Processor;
use DrevOps\VortexCustomizer\Prompts\Handlers\Webroot;
use DrevOps\VortexCustomizer\Task\Task;
use DrevOps\VortexCustomizer\Utils\Config;
use DrevOps\VortexCustomizer\Utils\File;
use DrevOps\VortexCustomizer\Utils\OptionsResolver;
use DrevOps\VortexCustomizer\Utils\Project;
use DrevOps\VortexCustomizer\Utils\Tui;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Configure command.
 *
 * Changes a project, or a template that is not customized yet, in place and
 * without a download. Answers are pre-filled from an existing project.
 *
 * @package DrevOps\VortexCustomizer\Command
 */
class ConfigureCommand extends Command {

  use AgentSurfaceTrait;
  use DestinationAwareTrait;
  use WriteApprovalTrait;

  const OPTION_NO_INTERACTION = 'no-interaction';

  const OPTION_CONFIG = 'config';

  /**
   * Defines default command name.
   *
   * @var string
   */
  public static $defaultName = 'configure';

  /**
   * {@inheritdoc}
   */
  protected function configure(): void {
    $this->setName('configure');
    $this->setDescription('Configure a project in place, without downloading a template.');
    $this->setHelp(<<<EOF
  <info>Ask the questions, show the answers and write them to the project:</info>
  php customizer.phar configure

  <info>Read the answers without changing anything:</info>
  php customizer.phar configure --no-interaction --dry-run

  <info>Answer up front and write the result without asking:</info>
  php customizer.phar configure --yes --prompts='{"name":"My Project"}'

  <info>Configure a project in another directory:</info>
  php customizer.phar configure --destination=path/to/project

  Answers are pre-filled from an existing project. No template is downloaded,
  so the project is both the source the answers are read from and the tree they
  are written to. A copy of the template that is not customized yet starts with
  the default answers.
EOF
    );
    $this->addDestinationOption();
    $this->addOption(static::OPTION_NO_INTERACTION, 'n', InputOption::VALUE_NONE, 'Do not ask any interactive question.');
    $this->addOption(static::OPTION_CONFIG, 'c', InputOption::VALUE_REQUIRED, 'A JSON string with options or a path to a JSON file.');
    $this->addWriteApprovalOptions();
    $this->addAgentSurfaceOptions();
  }

  /**
   * {@inheritdoc}
   */
  protected function execute(InputInterface $input, OutputInterface $output): int {
    if ($input->getOption('help')) {
      $output->write($this->getHelp());

      return Command::SUCCESS;
    }

    $agent_surface = $this->handleAgentSurface($input, $output);
    if ($agent_surface !== NULL) {
      return $agent_surface;
    }

    Tui::init($output);

    $is_dry_run = $this->isDryRun($input);
    $interactive = FALSE;

    try {
      $config = $this->resolveConfig($input);
      $interactive = $this->isInteractiveRun($input, $config);

      Tui::init($output, $interactive);

      if (!$is_dry_run) {
        $this->assertConfigurable($config);

        if (!$interactive && !$input->getOption(static::OPTION_YES)) {
          throw new \RuntimeException('Nobody can approve the changes. Use --yes to write the answers, or --dry-run to read them.');
        }
      }

      $tui = new Engine(VortexForm::create($config), [VortexForm::HANDLER_NAMESPACE]);
      $answers = $tui->run($this->promptsOption($input), (string) $this->getApplication()?->getVersion(), (string) $config->getDst(), $interactive, $config->isVortexProject());

      if ($interactive) {
        Tui::box($answers->toSummary(), 'Configuration summary');
      }

      if (!$is_dry_run) {
        if (!$this->isWriteApproved($input, (string) $config->getDst(), $interactive)) {
          return static::EXIT_CANCELLED;
        }

        $this->apply($answers, $tui, $config, $interactive);
      }
    }
    catch (\Exception $exception) {
      Tui::output()->setVerbosity(OutputInterface::VERBOSITY_NORMAL);
      Tui::error('Configuration failed with an error: ' . $exception->getMessage());

      return Command::FAILURE;
    }

    if ($interactive) {
      $this->footer(!$is_dry_run);
    }
    else {
      // The answers are this command's data output: a scripted caller reads
      // them from stdout, so nothing else is written there.
      $output->writeln((string) json_encode($answers->values, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    return Command::SUCCESS;
  }

  /**
   * Resolve the configuration for an in-place run.
   *
   * @param \Symfony\Component\Console\Input\InputInterface $input
   *   The input.
   *
   * @return \DrevOps\VortexCustomizer\Utils\Config
   *   The resolved configuration.
   */
  protected function resolveConfig(InputInterface $input): Config {
    // Resolved to an absolute path first: a relative "." would otherwise reach
    // basename() literally and derive a bogus default site name.
    $destination = $this->getDestination($input);

    $options = $input->getOptions();
    $options['destination'] = $destination;

    [$config] = OptionsResolver::resolve($options);

    // Nothing is downloaded, so the project is both the tree the handlers read
    // and the tree they write to. Set past the environment: an ambient working
    // directory variable must not redirect the write target.
    $config->set(Config::TMP, $destination, TRUE);

    // Version placeholders are stamped from the build rather than from a
    // downloaded release, since there is no release to take it from.
    $config->set(Config::VERSION, (string) $this->getApplication()?->getVersion(), TRUE);

    return $config;
  }

  /**
   * Refuse to write to a directory that holds neither a project nor a template.
   *
   * Applying answers rewrites files in place, so the target is checked before
   * anything is written.
   *
   * @param \DrevOps\VortexCustomizer\Utils\Config $config
   *   The resolved configuration.
   *
   * @throws \RuntimeException
   *   When the destination has nothing to configure.
   */
  protected function assertConfigurable(Config $config): void {
    if ($config->isVortexProject() || Project::isTemplate((string) $config->getDst())) {
      return;
    }

    throw new \RuntimeException(sprintf('"%s" is not a Vortex project, so there is nothing to configure. Install Vortex into it first.', $config->getDst()));
  }

  /**
   * Write the collected answers to the project.
   *
   * @param \DrevOps\PhpTui\Answers\Answers $answers
   *   The collected answers.
   * @param \DrevOps\PhpTui\Tui $tui
   *   The form engine resolving a question id to its handler.
   * @param \DrevOps\VortexCustomizer\Utils\Config $config
   *   The configuration the handlers operate on.
   * @param bool $interactive
   *   Whether a person is watching.
   */
  protected function apply(Answers $answers, Engine $tui, Config $config, bool $interactive): void {
    $webroot = $answers->values[Webroot::id()] ?? NULL;
    $webroots = [Webroot::WEB];

    if (is_string($webroot) && $webroot !== Webroot::WEB) {
      $webroots[] = $webroot;
    }

    $action = function () use ($answers, $tui, $config, $webroots): void {
      File::protectGenerated((string) $config->getDst(), $webroots);

      try {
        (new Processor())->apply($answers, $tui->registry(), $config, VortexForm::PROCESSORS, VortexForm::WEIGHTS);
      }
      finally {
        File::protectGenerated(NULL);
      }
    };

    if (!$interactive) {
      $action();

      return;
    }

    Task::action(
      label: 'Applying answers to the project',
      action: $action,
      success: 'Answers applied to the project',
    );
  }

  /**
   * Show what happened and what to do next.
   *
   * @param bool $applied
   *   Whether the answers were written to the project.
   */
  protected function footer(bool $applied): void {
    if (!$applied) {
      Tui::box('No files were changed. Run again without --dry-run to write these answers to the project.', 'Finished collecting answers');

      return;
    }

    Tui::box('Please review the changes and commit the required files.', 'Finished configuring Vortex');
  }

}

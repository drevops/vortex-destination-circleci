<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Fixtures\Command;

use DrevOps\VortexTooling\Command\EnvironmentsTrait;
use DrevOps\VortexTooling\Command\VortexCommand;
use DrevOps\VortexTooling\Decision\Decision;
use DrevOps\VortexTooling\Decision\Facts;
use DrevOps\VortexTooling\Decision\Location;
use DrevOps\VortexTooling\Decision\Operation;
use DrevOps\VortexTooling\Decision\PlaceType;
use DrevOps\VortexTooling\Decision\Reach;
use DrevOps\VortexTooling\EnvironmentName;
use DrevOps\VortexTooling\HostingEnvironment;
use DrevOps\VortexTooling\Setting;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * A command that needs an approval and takes an environment after '--from'.
 *
 * Prints what the hosting's CLI takes to name the environment.
 */
#[AsCommand('use environment', 'Use an environment')]
class EnvironmentCommand extends VortexCommand {

  use EnvironmentsTrait;

  #[Setting('VORTEX_DB_PULL_FROM', 'The environment to use', option: 'from')]
  protected string $from;

  /**
   * Constructs the command.
   *
   * @param bool $hasTerminal
   *   Whether a person can answer.
   */
  public function __construct(protected bool $hasTerminal = FALSE) {
    parent::__construct();
  }

  /**
   * {@inheritdoc}
   */
  protected function hasTerminal(): bool {
    return $this->hasTerminal;
  }

  /**
   * {@inheritdoc}
   */
  protected function collectFacts(): Facts {
    return $this->createFacts($this->findEnvironment(new EnvironmentName($this->from)));
  }

  /**
   * {@inheritdoc}
   */
  protected function ask(Decision $decision, Facts $facts): ?Facts {
    return $this->chooseEnvironment() ? $this->createFacts(Reach::Available) : NULL;
  }

  /**
   * {@inheritdoc}
   */
  protected function explain(Decision $decision): string {
    return $this->explainEnvironment('from');
  }

  /**
   * {@inheritdoc}
   */
  protected function describe(Decision $decision, Facts $facts): array {
    return parent::describe($decision, $facts) + ['From' => (string) $this->environment?->describe()];
  }

  /**
   * {@inheritdoc}
   */
  protected function handle(): void {
    $this->step('use-environment', 'Use the environment', function (): void {
      $this->output->writeln('Used ' . ($this->environment instanceof HostingEnvironment ? $this->environment->id : 'nothing'));
    }, 'the database');
  }

  /**
   * Creates the facts.
   */
  protected function createFacts(Reach $reach): Facts {
    return new Facts(Operation::Provision, Location::Local, hosting: $this->getHosting(), place: PlaceType::Environment, placeReach: $reach, isPlaceNamed: TRUE);
  }

}

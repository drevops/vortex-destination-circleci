<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\EnvironmentName;
use DrevOps\VortexTooling\HostingEnvironment;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Helper\Table;

/**
 * Prints which environment each name means and what each environment runs.
 */
#[AsCommand('list environments', 'Print what prod, stage, uat and dev mean here, and what each environment runs')]
class ListEnvironmentsCommand extends VortexCommand {

  use EnvironmentsTrait;

  /**
   * {@inheritdoc}
   */
  protected function handle(): void {
    $this->step('print-environments', 'Print the environments', $this->printEnvironments(...));
  }

  /**
   * Prints the environments of each role, then the ones that no role finds.
   */
  protected function printEnvironments(): void {
    $environments = $this->loadEnvironments();
    $others = $environments->all();

    $table = new Table($this->output);
    $table->setStyle('compact');
    $table->setHeaders(['Name', 'Environment', 'Type', 'Branch']);

    foreach (EnvironmentName::ROLES as $role) {
      $matches = $environments->find(new EnvironmentName($role));
      $others = array_filter($others, static fn(HostingEnvironment $environment): bool => !in_array($environment, $matches, TRUE));

      foreach ($matches as $environment) {
        $table->addRow($this->formatRow($role, $environment));
      }

      if ($matches === []) {
        $table->addRow([$role, '-', '-', '-']);
      }
    }

    usort($others, static fn(HostingEnvironment $a, HostingEnvironment $b): int => strnatcmp($a->name, $b->name));

    foreach ($others as $environment) {
      $table->addRow($this->formatRow('-', $environment));
    }

    $table->render();
  }

  /**
   * Formats a row of the table.
   *
   * @param string $role
   *   The role that finds the environment, or a hyphen.
   * @param \DrevOps\VortexTooling\HostingEnvironment $environment
   *   The environment.
   *
   * @return list<string>
   *   The cells.
   */
  protected function formatRow(string $role, HostingEnvironment $environment): array {
    $branch = $environment->branch === '' ? '-' : $environment->branch;

    return array_map(OutputFormatter::escape(...), [$role, $environment->name, $environment->type, $branch]);
  }

}

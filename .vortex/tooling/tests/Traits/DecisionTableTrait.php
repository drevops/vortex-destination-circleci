<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Traits;

use DrevOps\VortexTooling\Decision\Decision;
use DrevOps\VortexTooling\Decision\Facts;
use DrevOps\VortexTooling\Decision\Outcome;

/**
 * Reads the truth table and lists the combinations of facts that it covers.
 */
trait DecisionTableTrait {

  /**
   * Loads the truth table.
   *
   * @return array<string, array{facts: string, rows: array<string, string>}>
   *   The sections, keyed by title.
   */
  protected static function loadTable(): array {
    return require __DIR__ . '/../Fixtures/Decision/table.php';
  }

  /**
   * Lists every value of every fact, keyed by fact and by the table's word.
   *
   * @return array<string, array<string, mixed>>
   *   The values.
   */
  protected static function listValues(): array {
    $values = [];

    foreach ((new \ReflectionMethod(Facts::class, '__construct'))->getParameters() as $parameter) {
      $type = $parameter->getType();

      if (!$type instanceof \ReflectionNamedType || $type->getName() === 'string') {
        continue;
      }

      $name = $parameter->getName();
      $values[$name] = $type->allowsNull() ? ['-' => NULL] : [];

      if ($type->getName() === 'bool') {
        $values[$name] += ['no' => FALSE, 'yes' => TRUE];
        continue;
      }

      /** @var class-string<\BackedEnum> $enum */
      $enum = $type->getName();

      foreach ($enum::cases() as $case) {
        $values[$name][strtolower((string) $case->value)] = $case;
      }
    }

    return $values;
  }

  /**
   * Reads conditions such as 'mark=raw copy=raw|-'.
   *
   * @param string $conditions
   *   The conditions.
   *
   * @return array<string, array<string, mixed>>
   *   The values that each named fact may have, keyed by fact and by word.
   */
  protected static function parseConditions(string $conditions): array {
    $all = self::listValues();
    $parsed = [];

    foreach (array_filter(explode(' ', $conditions)) as $condition) {
      [$name, $words] = explode('=', $condition, 2);

      if ($words === '*') {
        $parsed[$name] = $all[$name];
        continue;
      }

      foreach (explode('|', $words) as $word) {
        if (!array_key_exists($word, $all[$name] ?? [])) {
          throw new \UnexpectedValueException(sprintf('The table has an unknown value in "%s".', $condition));
        }

        $parsed[$name][$word] = $all[$name][$word];
      }
    }

    return $parsed;
  }

  /**
   * Lists every combination of values.
   *
   * @param array<string, array<string, mixed>> $values
   *   The values of each fact, keyed by fact and by word.
   *
   * @return \Generator<int, array<string, string>>
   *   The word of each fact, keyed by fact.
   */
  protected static function combine(array $values): \Generator {
    $names = array_keys($values);
    $words = array_map(array_keys(...), array_values($values));
    $total = array_product(array_map(count(...), $words));

    for ($index = 0; $index < $total; $index++) {
      $rest = $index;
      $combination = [];

      foreach ($names as $position => $name) {
        $count = count($words[$position]);
        $combination[$name] = (string) $words[$position][$rest % $count];
        $rest = intdiv($rest, $count);
      }

      yield $combination;
    }
  }

  /**
   * Creates the facts of a combination.
   *
   * @param array<string, string> $combination
   *   The word of each fact, keyed by fact.
   * @param array<string, array<string, mixed>> $values
   *   The values, as listValues() returns them.
   *
   * @return \DrevOps\VortexTooling\Decision\Facts
   *   The facts.
   */
  protected static function createFacts(array $combination, array $values): Facts {
    $arguments = [];

    foreach ($combination as $name => $word) {
      $arguments[$name] = $values[$name][$word];
    }

    // @phpstan-ignore-next-line
    return new Facts(...$arguments);
  }

  /**
   * Writes a combination as the table does.
   *
   * @param array<string, string> $combination
   *   The word of each fact, keyed by fact.
   *
   * @return string
   *   The combination.
   */
  protected static function formatCombination(array $combination): string {
    return implode(' ', array_map(static fn(string $name, string $word): string => $name . '=' . $word, array_keys($combination), $combination));
  }

  /**
   * Writes a decision as the table does.
   *
   * @param \DrevOps\VortexTooling\Decision\Decision $decision
   *   The decision.
   *
   * @return string
   *   The decision.
   */
  protected static function formatDecision(Decision $decision): string {
    $word = $decision->outcome === Outcome::Run ? $decision->level->value : $decision->reason?->value;

    return rtrim(sprintf('%s %s %s', $decision->outcome->value, $word, $decision->data?->value));
  }

}

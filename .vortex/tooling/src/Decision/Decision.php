<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Decision;

/**
 * What happens to a command, and how much approval it needs.
 */
readonly class Decision {

  /**
   * Constructs a decision.
   *
   * @param \DrevOps\VortexTooling\Decision\Outcome $outcome
   *   What happens to the command.
   * @param \DrevOps\VortexTooling\Decision\Level $level
   *   The approval that the command needs.
   * @param \DrevOps\VortexTooling\Decision\Reason|null $reason
   *   Why the command does not run as it was typed, or NULL if it does.
   * @param \DrevOps\VortexTooling\Decision\Mark|null $data
   *   The mark of the data that the command brings, sends, saves or loads.
   *   NULL if it moves none.
   */
  protected function __construct(
    public Outcome $outcome,
    public Level $level = Level::None,
    public ?Reason $reason = NULL,
    public ?Mark $data = NULL,
  ) {}

  /**
   * Runs the command as it was typed.
   *
   * @param \DrevOps\VortexTooling\Decision\Level $level
   *   The approval that it needs.
   * @param \DrevOps\VortexTooling\Decision\Mark|null $data
   *   The mark of the data that it moves.
   *
   * @return self
   *   The decision.
   */
  public static function run(Level $level, ?Mark $data = NULL): self {
    return new self(Outcome::Run, $level, data: $data);
  }

  /**
   * Runs the command in another form.
   *
   * @param \DrevOps\VortexTooling\Decision\Reason $reason
   *   What is changed.
   * @param \DrevOps\VortexTooling\Decision\Mark $data
   *   The mark of the data that it moves.
   *
   * @return self
   *   The decision.
   */
  public static function correct(Reason $reason, Mark $data): self {
    return new self(Outcome::Correct, Level::Timeout, $reason, $data);
  }

  /**
   * Asks a person a question before anything else is decided.
   *
   * @param \DrevOps\VortexTooling\Decision\Reason $reason
   *   What to ask.
   *
   * @return self
   *   The decision.
   */
  public static function ask(Reason $reason): self {
    return new self(Outcome::Ask, reason: $reason);
  }

  /**
   * Refuses the command.
   *
   * @param \DrevOps\VortexTooling\Decision\Reason $reason
   *   Why.
   *
   * @return self
   *   The decision.
   */
  public static function refuse(Reason $reason): self {
    return new self(Outcome::Refuse, reason: $reason);
  }

}

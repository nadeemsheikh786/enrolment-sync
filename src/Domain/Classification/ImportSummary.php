<?php

declare(strict_types=1);

namespace EnrolmentSync\Domain\Classification;

/** Counts for 1 import run. Immutable: each change returns a new object. */
final readonly class ImportSummary
{
    /**
     * @param array<string, int> $actions counts keyed by Action value
     * @param array<string, int> $reasons counts keyed by ReasonCode value
     */
    public function __construct(
        public array $actions = [],
        public array $reasons = [],
        public int $removals = 0,
    ) {
    }

    public function with(RowOutcome $outcome): self
    {
        $actions = $this->actions;
        $reasons = $this->reasons;
        $actions[$outcome->action->value] = ($actions[$outcome->action->value] ?? 0) + 1;
        $reasons[$outcome->reason->value] = ($reasons[$outcome->reason->value] ?? 0) + 1;

        return new self($actions, $reasons, $this->removals);
    }

    public function withRemovals(int $removals): self
    {
        return new self($this->actions, $this->reasons, $removals);
    }

    public function count(Action $action): int
    {
        return $this->actions[$action->value] ?? 0;
    }

    public function total(): int
    {
        return array_sum($this->actions);
    }

    public function rejected(): int
    {
        return $this->count(Action::Skip) + $this->count(Action::Conflict);
    }

    /** @return array{total: int, actions: array<string, int>, reasons: array<string, int>, removals: int} */
    public function toArray(): array
    {
        $actions = [];
        foreach (Action::cases() as $action) {
            $actions[$action->value] = $this->count($action);
        }
        $reasons = [];
        foreach (ReasonCode::cases() as $reason) {
            $reasons[$reason->value] = $this->reasons[$reason->value] ?? 0;
        }

        return ['total' => $this->total(), 'actions' => $actions, 'reasons' => $reasons, 'removals' => $this->removals];
    }
}

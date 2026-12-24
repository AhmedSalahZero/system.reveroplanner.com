<?php

namespace App\Support\Database;

/**
 * Read once, reuse. While a page is only being shown, the same question to the database is answered from
 * memory the second time: the result pages ask for the same phases, buildings and plans once per phase and
 * per table. Anything that changes data empties the memory, and it is emptied when the page is finished.
 */
trait ReadsOnce
{
    /** @var array<string, array>|null  null = switched off */
    private ?array $reads = null;

    public function readOnce(callable $work): mixed
    {
        if ($this->reads !== null) {
            return $work();
        }
        $this->reads = [];
        $this->results = [];
        try {
            return $work();
        } finally {
            $this->reads = null;
            $this->results = [];
        }
    }

    /** @var array<string, mixed>  results worked out from those reads; emptied together with them */
    private array $results = [];

    public function remember(callable $key, callable $work): mixed
    {
        if ($this->reads === null) {
            return $work();
        }
        $k = $key();
        if (! array_key_exists($k, $this->results)) {
            $this->results[$k] = $work();
        }

        return $this->results[$k];
    }

    public function select($query, $bindings = [], $useReadPdo = true)
    {
        if ($this->reads === null || $this->pretending() || ! $this->isPlainRead($query)) {
            return parent::select($query, $bindings, $useReadPdo);
        }
        $key = serialize([$query, $this->prepareBindings($bindings), $useReadPdo]);
        $rows = $this->reads[$key] ??= parent::select($query, $bindings, $useReadPdo);

        // copies, so changing a row never changes what the next reader gets
        return array_map(fn ($row) => is_object($row) ? clone $row : $row, $rows);
    }

    public function statement($query, $bindings = [])
    {
        $this->forgetReads();

        return parent::statement($query, $bindings);
    }

    public function affectingStatement($query, $bindings = [])
    {
        $this->forgetReads();

        return parent::affectingStatement($query, $bindings);
    }

    public function unprepared($query)
    {
        $this->forgetReads();

        return parent::unprepared($query);
    }

    public function rollBack($toLevel = null)
    {
        $this->forgetReads();

        parent::rollBack($toLevel);
    }

    private function forgetReads(): void
    {
        if ($this->reads !== null) {
            $this->reads = [];
            $this->results = [];
        }
    }

    private function isPlainRead(string $query): bool
    {
        return stripos(ltrim($query, " (\n"), 'select') === 0 && stripos($query, ' for update') === false;
    }
}

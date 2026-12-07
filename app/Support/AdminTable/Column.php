<?php

namespace App\Support\AdminTable;

/**
 * One column of an admin list page, declared once in the controller. The same
 * declaration drives the query (search, filter, sort) and the page (header,
 * filter bar, phone card), so the two cannot disagree.
 *
 * `field` is the SQL the column searches and sorts on. It comes from code,
 * never from the request: the request only ever names a column by its key,
 * and AdminTable looks the key up here.
 */
final class Column
{
    public const TEXT = 'text';

    public const NUMBER = 'number';

    public const DATE = 'date';

    public const CHOICE = 'choice';

    public const BOOLEAN = 'boolean';

    private string $field;

    private bool $searchable = false;

    private bool $sortable = false;

    /** @var array<string, string>|null value => label, for a choice filter */
    private ?array $options = null;

    private function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly string $type,
    ) {
        $this->field = $key;
    }

    public static function text(string $key, string $label): self
    {
        return new self($key, $label, self::TEXT);
    }

    public static function number(string $key, string $label): self
    {
        return new self($key, $label, self::NUMBER);
    }

    public static function date(string $key, string $label): self
    {
        return new self($key, $label, self::DATE);
    }

    public static function boolean(string $key, string $label): self
    {
        return new self($key, $label, self::BOOLEAN);
    }

    /**
     * A column whose values come from a fixed list, filtered by a select.
     *
     * @param  array<string, string>  $options  value => label
     */
    public static function choice(string $key, string $label, array $options): self
    {
        $column = new self($key, $label, self::CHOICE);
        $column->options = $options;

        return $column;
    }

    /** The SQL to search and sort on, when it is not the key itself (a qualified or aliased column). */
    public function field(string $sql): self
    {
        $this->field = $sql;

        return $this;
    }

    public function searchable(): self
    {
        $this->searchable = true;

        return $this;
    }

    public function sortable(): self
    {
        $this->sortable = true;

        return $this;
    }

    public function sqlField(): string
    {
        return $this->field;
    }

    public function isSearchable(): bool
    {
        return $this->searchable;
    }

    public function isSortable(): bool
    {
        return $this->sortable;
    }

    /** @return array<string, string>|null */
    public function options(): ?array
    {
        return $this->options;
    }

    /** The direction a first click on the header sorts in: biggest and newest first, text A to Z. */
    public function firstDirection(): string
    {
        return in_array($this->type, [self::NUMBER, self::DATE], true) ? 'desc' : 'asc';
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'label' => $this->label,
            'type' => $this->type,
            'sortable' => $this->sortable,
            'first_dir' => $this->firstDirection(),
        ];
    }
}

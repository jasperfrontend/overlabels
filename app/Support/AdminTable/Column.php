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

    public const USER = 'user';

    private string $field;

    private bool $range = false;

    private ?string $hint = null;

    /** For a user column: the SQL holding the user's id, and an extra join condition. */
    private ?string $userForeignKey = null;

    private ?string $userJoinCondition = null;

    private bool $searchable = false;

    private bool $sortable = false;

    /** @var array<string, string>|null value => label, for a choice filter */
    private ?array $options = null;

    /** The choice in effect when the request names none, e.g. bans open on "active". */
    private ?string $defaultChoice = null;

    /** What the filter's "All" sends when there is a default: empty would mean the default. */
    public const ALL = 'all';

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

    /**
     * An account, joined from `users` on `$foreignKey`: searched by name and
     * Twitch id (case-insensitive) and sorted by name. The row receives
     * `<key>_user_id` and `<key>_user_name`; soft-deleted accounts still join,
     * an erased one leaves both null.
     */
    public static function user(string $key, string $label, string $foreignKey): self
    {
        $column = new self($key, $label, self::USER);
        $column->userForeignKey = $foreignKey;
        $column->field = $column->userAlias().'.name';

        return $column;
    }

    /** An extra SQL condition on a user column's join, e.g. only rows whose target is a user. */
    public function joinWhen(string $sqlCondition): self
    {
        $this->userJoinCondition = $sqlCondition;

        return $this;
    }

    /** A short explanation, shown when hovering the column header. */
    public function hint(string $hint): self
    {
        $this->hint = $hint;

        return $this;
    }

    /** A date column that can also be filtered from/to, from the filter bar. */
    public function range(): self
    {
        $this->range = true;

        return $this;
    }

    public function hasRange(): bool
    {
        return $this->range;
    }

    public function userAlias(): string
    {
        return $this->key.'_user';
    }

    public function userForeignKey(): ?string
    {
        return $this->userForeignKey;
    }

    public function userJoinCondition(): ?string
    {
        return $this->userJoinCondition;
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

    /** A choice the list opens on. "All" is then sent as Column::ALL. */
    public function defaultChoice(string $value): self
    {
        $this->defaultChoice = $value;

        return $this;
    }

    public function getDefaultChoice(): ?string
    {
        return $this->defaultChoice;
    }

    /** The direction a first click on the header sorts in: biggest and newest first, text A to Z. */
    public function firstDirection(): string
    {
        return in_array($this->type, [self::NUMBER, self::DATE, self::BOOLEAN], true) ? 'desc' : 'asc';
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
            'hint' => $this->hint,
        ];
    }
}

<?php

namespace App\Support\AdminTable;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;
use LogicException;

/**
 * The one way an admin list page turns a query into a page of rows: search,
 * filters, toggles, sorting and paging, all in the query so they reach every
 * row and not only the page on screen. A controller declares its columns and
 * passes the result straight to Inertia:
 *
 *     return Inertia::render('admin/users/index', AdminTable::for($query)
 *         ->columns([...])
 *         ->project(fn (User $u) => [...])
 *         ->resolve($request));
 *
 * The page receives `rows` (the paginator) and `table` (the description
 * AdminTable.vue draws the filter bar, headers and phone cards from).
 *
 * Plan and decisions: docs/private/archive/admin-lists-milestones.md.
 */
final class AdminTable
{
    /** @var array<string, Column> */
    private array $columns = [];

    /** @var array<string, array{label: string, apply: Closure}> */
    private array $toggles = [];

    private ?string $defaultSort = null;

    private string $defaultDirection = 'desc';

    /** Null = one page holding every row (unpaginated()). */
    private ?int $perPage = 25;

    /** Null = `<base table>.id`, qualified so a join cannot make it ambiguous. */
    private ?string $primaryKey = null;

    private string $primaryKeyDirection = 'desc';

    /** @var list<string> extra SQL the free-text search also looks in (a JSON column, say) */
    private array $alsoSearch = [];

    private ?Closure $project = null;

    private ?Closure $after = null;

    /** @var array<string, string> query parameters every reload keeps (a tab, say) */
    private array $keep = [];

    private string $searchPlaceholder = 'Search...';

    private function __construct(private readonly EloquentBuilder|QueryBuilder $query) {}

    public static function for(EloquentBuilder|QueryBuilder $query): self
    {
        return new self($query);
    }

    /** @param  list<Column>  $columns */
    public function columns(array $columns): self
    {
        foreach ($columns as $column) {
            $this->columns[$column->key] = $column;
        }

        return $this;
    }

    /**
     * An on/off switch in the filter bar. `$apply` receives the query and
     * whether the switch is on, so a toggle can narrow the list either way
     * ("include deleted" narrows when it is OFF).
     *
     * @param  Closure(EloquentBuilder|QueryBuilder, bool): mixed  $apply
     */
    public function toggle(string $key, string $label, Closure $apply): self
    {
        $this->toggles[$key] = ['label' => $label, 'apply' => $apply];

        return $this;
    }

    /** The order with no sort chosen: a column key, or a plain SQL column. */
    public function defaultSort(string $key, string $direction = 'desc'): self
    {
        $this->defaultSort = $key;
        $this->defaultDirection = $direction === 'asc' ? 'asc' : 'desc';

        return $this;
    }

    public function perPage(int $perPage): self
    {
        $this->perPage = $perPage;

        return $this;
    }

    /**
     * Every row on one page, for a short list whose order matters as a whole
     * (dashboard highlights). The page still receives a paginator, of one page.
     */
    public function unpaginated(): self
    {
        $this->perPage = null;

        return $this;
    }

    /**
     * The tiebreaker on every sort, so equal values keep one order across
     * pages. Qualify it when joining. Newest first unless the page's own
     * order says otherwise (highlights: oldest first, like the dashboard).
     */
    public function primaryKey(string $sql, string $direction = 'desc'): self
    {
        $this->primaryKey = $sql;
        $this->primaryKeyDirection = $direction === 'asc' ? 'asc' : 'desc';

        return $this;
    }

    /**
     * What a row sends to the page. Required: admin list pages never paginate
     * a whole model (CLAUDE.md, privacy sweep), so this is the only way out.
     */
    public function project(Closure $project): self
    {
        $this->project = $project;

        return $this;
    }

    /**
     * Enrich the page's projected rows after paging, for values that only
     * exist for the rows on screen (a count from another table, a ban mark).
     * Such a column cannot be sorted or searched: declare it without either.
     *
     * @param  Closure(list<array<string, mixed>>): list<array<string, mixed>>  $after
     */
    public function after(Closure $after): self
    {
        $this->after = $after;

        return $this;
    }

    /**
     * Query parameters the page needs on every reload that are not filters,
     * such as which tab is open. The filter bar sends them back unchanged.
     *
     * @param  array<string, string>  $params
     */
    public function keep(array $params): self
    {
        $this->keep = $params;

        return $this;
    }

    public function searchPlaceholder(string $placeholder): self
    {
        $this->searchPlaceholder = $placeholder;

        return $this;
    }

    /** Extra SQL the free-text search looks in without being a column of its own, such as a JSON payload. */
    public function alsoSearch(string ...$sqlFields): self
    {
        array_push($this->alsoSearch, ...$sqlFields);

        return $this;
    }

    /** @return array{rows: LengthAwarePaginator, table: array<string, mixed>} */
    public function resolve(Request $request): array
    {
        if ($this->project === null) {
            throw new LogicException('AdminTable needs project(): admin list pages never send whole models.');
        }

        $query = $this->query;

        $this->joinUsers($query);

        $search = trim((string) $request->input('search', ''));
        $this->applySearch($query, $search);

        $ranges = [];
        foreach ($this->rangeColumns() as $column) {
            $from = $this->date($request->input($column->key.'_from'));
            $to = $this->date($request->input($column->key.'_to'));
            $ranges[$column->key] = ['from' => $from?->toDateString() ?? '', 'to' => $to?->toDateString() ?? ''];
            if ($from) {
                $query->where($column->sqlField(), '>=', $from->startOfDay());
            }
            if ($to) {
                $query->where($column->sqlField(), '<=', $to->endOfDay());
            }
        }

        $filters = [];
        foreach ($this->choiceColumns() as $column) {
            $value = $request->input($column->key);
            $default = $column->getDefaultChoice();
            if ($default !== null && $value === Column::ALL) {
                $filters[$column->key] = Column::ALL;

                continue;
            }
            $valid = is_string($value) && array_key_exists($value, $column->options() ?? []);
            if (! $valid && $default !== null) {
                [$value, $valid] = [$default, true];
            }
            $filters[$column->key] = $valid ? $value : '';
            if ($valid) {
                // Raw, so a choice can be computed (a CASE over two columns) and not only a column name.
                $query->whereRaw("{$column->sqlField()} = ?", [$value]);
            }
        }

        $toggles = [];
        foreach ($this->toggles as $key => $toggle) {
            $on = $request->boolean($key);
            $toggles[$key] = $on;
            ($toggle['apply'])($query, $on);
        }

        [$sortKey, $direction] = $this->applySort($query, $request);

        $perPage = $this->perPage ?? max(1, (clone $query)->count());
        $rows = $query->paginate($perPage)->withQueryString()->through($this->project);
        if ($this->after !== null) {
            $rows->setCollection(collect(($this->after)($rows->getCollection()->values()->all())));
        }

        return [
            'rows' => $rows,
            'table' => [
                'url' => $request->url(),
                'keep' => (object) $this->keep,
                'columns' => array_values(array_map(fn (Column $c) => $c->toArray(), $this->columns)),
                'search' => [
                    'enabled' => $this->searchableColumns() !== [],
                    'placeholder' => $this->searchPlaceholder,
                ],
                'filters' => array_map(fn (Column $c) => [
                    'key' => $c->key,
                    'label' => $c->label,
                    // The value the filter starts on, and what its "All" sends (empty unless there is a default).
                    'default' => $c->getDefaultChoice() ?? '',
                    'all' => $c->getDefaultChoice() === null ? '' : Column::ALL,
                    'options' => array_map(
                        fn ($value, $label) => ['value' => (string) $value, 'label' => $label],
                        array_keys($c->options() ?? []),
                        array_values($c->options() ?? []),
                    ),
                ], $this->choiceColumns()),
                'toggles' => array_map(
                    fn ($key, $toggle) => ['key' => $key, 'label' => $toggle['label']],
                    array_keys($this->toggles),
                    array_values($this->toggles),
                ),
                'ranges' => array_map(fn (Column $c) => ['key' => $c->key, 'label' => $c->label], $this->rangeColumns()),
                'state' => [
                    'search' => $search,
                    'sort' => $sortKey,
                    'dir' => $direction,
                    'filters' => (object) $filters,
                    'toggles' => (object) $toggles,
                    'ranges' => (object) $ranges,
                ],
            ],
        ];
    }

    /**
     * Case-insensitive, and the term is matched literally: % and _ are
     * escaped, so "100%" finds "100%" and not everything starting with 100.
     * Backslash is Postgres's default LIKE escape character.
     */
    private function applySearch(EloquentBuilder|QueryBuilder $query, string $search): void
    {
        $fields = $this->searchFields();
        if ($search === '' || $fields === []) {
            return;
        }

        $like = '%'.addcslashes($search, '\\%_').'%';

        $query->where(function ($q) use ($fields, $like) {
            foreach ($fields as $field) {
                $q->orWhereRaw("CAST({$field} AS text) ILIKE ?", [$like]);
            }
        });
    }

    /**
     * Every SQL expression the free-text search looks in: searchable columns
     * (a user column by name AND Twitch id) plus alsoSearch().
     *
     * @return list<string>
     */
    private function searchFields(): array
    {
        $fields = [];
        foreach ($this->searchableColumns() as $column) {
            $fields[] = $column->sqlField();
            if ($column->type === Column::USER) {
                $fields[] = $column->userAlias().'.twitch_id';
            }
        }

        return [...$fields, ...$this->alsoSearch];
    }

    /**
     * One LEFT JOIN on `users` per user column, aliased `<key>_user`, so a
     * missing (erased) account keeps its row. The base table's own columns
     * are selected explicitly first, so the join cannot overwrite `id`.
     */
    private function joinUsers(EloquentBuilder|QueryBuilder $query): void
    {
        $userColumns = array_values(array_filter($this->columns, fn (Column $c) => $c->type === Column::USER));
        if ($userColumns === []) {
            return;
        }

        $base = $query instanceof EloquentBuilder ? $query->getQuery() : $query;
        if ($base->columns === null) {
            $base->select($this->baseTable().'.*');
        }

        foreach ($userColumns as $column) {
            $alias = $column->userAlias();
            $base->leftJoin("users as {$alias}", function ($join) use ($alias, $column) {
                $join->on("{$alias}.id", '=', $column->userForeignKey());
                if ($column->userJoinCondition() !== null) {
                    $join->whereRaw($column->userJoinCondition());
                }
            });
            $base->addSelect(["{$alias}.id as {$alias}_id", "{$alias}.name as {$alias}_name"]);
        }
    }

    private function baseTable(): string
    {
        $from = $this->query instanceof EloquentBuilder ? $this->query->getModel()->getTable() : $this->query->from;

        // "sessions as s" -> "s"
        return (string) str($from)->afterLast(' ');
    }

    /** A Y-m-d date from the request, or null for anything else. */
    private function date(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        $date = CarbonImmutable::createFromFormat('Y-m-d', $value);

        return $date && $date->format('Y-m-d') === $value ? $date : null;
    }

    /** @return list<Column> */
    private function rangeColumns(): array
    {
        return array_values(array_filter($this->columns, fn (Column $c) => $c->hasRange()));
    }

    /**
     * Only a column declared sortable can be sorted; anything else in the
     * request falls back to the default order. Empty values go last both
     * ways, and the primary key breaks ties so paging is stable.
     *
     * @return array{0: string|null, 1: string} the sort key in effect (null = default) and its direction
     */
    private function applySort(EloquentBuilder|QueryBuilder $query, Request $request): array
    {
        $requested = $request->input('sort');
        $column = is_string($requested) ? ($this->columns[$requested] ?? null) : null;

        if ($column !== null && $column->isSortable()) {
            $direction = in_array($request->input('dir'), ['asc', 'desc'], true)
                ? $request->input('dir')
                : $column->firstDirection();
            $query->orderByRaw("{$column->sqlField()} {$direction} NULLS LAST");
            $sortKey = $column->key;
        } else {
            $direction = $this->defaultDirection;
            if ($this->defaultSort !== null) {
                $field = ($this->columns[$this->defaultSort] ?? null)?->sqlField() ?? $this->defaultSort;
                $query->orderByRaw("{$field} {$direction} NULLS LAST");
            }
            $sortKey = null;
        }

        $query->orderBy($this->primaryKey ?? $this->baseTable().'.id', $this->primaryKeyDirection);

        return [$sortKey, $direction];
    }

    /** @return list<Column> */
    private function searchableColumns(): array
    {
        return array_values(array_filter($this->columns, fn (Column $c) => $c->isSearchable()));
    }

    /** @return list<Column> */
    private function choiceColumns(): array
    {
        return array_values(array_filter($this->columns, fn (Column $c) => $c->type === Column::CHOICE));
    }
}

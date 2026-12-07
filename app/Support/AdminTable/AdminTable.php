<?php

namespace App\Support\AdminTable;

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
 * Plan and decisions: docs/private/admin-lists-milestones.md.
 */
final class AdminTable
{
    /** @var array<string, Column> */
    private array $columns = [];

    /** @var array<string, array{label: string, apply: Closure}> */
    private array $toggles = [];

    private ?string $defaultSort = null;

    private string $defaultDirection = 'desc';

    private int $perPage = 25;

    private string $primaryKey = 'id';

    private ?Closure $project = null;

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

    /** The tiebreaker on every sort, so equal values keep one order across pages. Qualify it when joining. */
    public function primaryKey(string $sql): self
    {
        $this->primaryKey = $sql;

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

    public function searchPlaceholder(string $placeholder): self
    {
        $this->searchPlaceholder = $placeholder;

        return $this;
    }

    /** @return array{rows: LengthAwarePaginator, table: array<string, mixed>} */
    public function resolve(Request $request): array
    {
        if ($this->project === null) {
            throw new LogicException('AdminTable needs project(): admin list pages never send whole models.');
        }

        $query = $this->query;

        $search = trim((string) $request->input('search', ''));
        $this->applySearch($query, $search);

        $filters = [];
        foreach ($this->choiceColumns() as $column) {
            $value = $request->input($column->key);
            $valid = is_string($value) && array_key_exists($value, $column->options() ?? []);
            $filters[$column->key] = $valid ? $value : '';
            if ($valid) {
                $query->where($column->sqlField(), $value);
            }
        }

        $toggles = [];
        foreach ($this->toggles as $key => $toggle) {
            $on = $request->boolean($key);
            $toggles[$key] = $on;
            ($toggle['apply'])($query, $on);
        }

        [$sortKey, $direction] = $this->applySort($query, $request);

        $rows = $query->paginate($this->perPage)->withQueryString()->through($this->project);

        return [
            'rows' => $rows,
            'table' => [
                'url' => $request->url(),
                'columns' => array_values(array_map(fn (Column $c) => $c->toArray(), $this->columns)),
                'search' => [
                    'enabled' => $this->searchableColumns() !== [],
                    'placeholder' => $this->searchPlaceholder,
                ],
                'filters' => array_map(fn (Column $c) => [
                    'key' => $c->key,
                    'label' => $c->label,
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
                'state' => [
                    'search' => $search,
                    'sort' => $sortKey,
                    'dir' => $direction,
                    'filters' => (object) $filters,
                    'toggles' => (object) $toggles,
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
        $columns = $this->searchableColumns();
        if ($search === '' || $columns === []) {
            return;
        }

        $like = '%'.addcslashes($search, '\\%_').'%';

        $query->where(function ($q) use ($columns, $like) {
            foreach ($columns as $column) {
                $q->orWhereRaw("CAST({$column->sqlField()} AS text) ILIKE ?", [$like]);
            }
        });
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

        $query->orderBy($this->primaryKey, 'desc');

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

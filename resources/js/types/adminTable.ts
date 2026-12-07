/**
 * The shape App\Support\AdminTable sends to an admin list page: `table`
 * describes the columns and filters, `rows` is the Laravel paginator.
 * AdminTable.vue draws everything from these two.
 */

/** A `user` column's row carries `<key>_id` and `<key>_name` (null when the account is gone). */
export type AdminColumnType = 'text' | 'number' | 'date' | 'choice' | 'boolean' | 'user';

export type SortDirection = 'asc' | 'desc';

export interface AdminColumn {
  key: string;
  label: string;
  type: AdminColumnType;
  sortable: boolean;
  /** The direction a first click on the header sorts in. */
  first_dir: SortDirection;
  /** Shown when hovering the header. */
  hint: string | null;
}

export interface AdminChoiceFilter {
  key: string;
  label: string;
  /** The value the list opens on ('' = no filter). */
  default: string;
  /** What "All" sends: '' normally, 'all' when there is a default to override. */
  all: string;
  options: { value: string; label: string }[];
}

export interface AdminToggle {
  key: string;
  label: string;
}

/** A date column filtered from/to, sent as `<key>_from` / `<key>_to` (Y-m-d). */
export interface AdminRange {
  key: string;
  label: string;
}

export interface AdminTableState {
  search: string;
  /** Null = the page's default order. */
  sort: string | null;
  dir: SortDirection;
  filters: Record<string, string>;
  toggles: Record<string, boolean>;
  ranges: Record<string, { from: string; to: string }>;
}

export interface AdminTableSpec {
  url: string;
  /** Query parameters every reload sends back unchanged (a tab, say). */
  keep: Record<string, string>;
  columns: AdminColumn[];
  search: { enabled: boolean; placeholder: string };
  filters: AdminChoiceFilter[];
  toggles: AdminToggle[];
  ranges: AdminRange[];
  state: AdminTableState;
}

export interface AdminPaginator<T> {
  data: T[];
  current_page: number;
  last_page: number;
  from: number | null;
  to: number | null;
  total: number;
  per_page: number;
  links: { url: string | null; label: string; page: number | null; active: boolean }[];
}

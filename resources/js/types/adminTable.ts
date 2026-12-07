/**
 * The shape App\Support\AdminTable sends to an admin list page: `table`
 * describes the columns and filters, `rows` is the Laravel paginator.
 * AdminTable.vue draws everything from these two.
 */

export type AdminColumnType = 'text' | 'number' | 'date' | 'choice' | 'boolean';

export type SortDirection = 'asc' | 'desc';

export interface AdminColumn {
  key: string;
  label: string;
  type: AdminColumnType;
  sortable: boolean;
  /** The direction a first click on the header sorts in. */
  first_dir: SortDirection;
}

export interface AdminChoiceFilter {
  key: string;
  label: string;
  options: { value: string; label: string }[];
}

export interface AdminToggle {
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
}

export interface AdminTableSpec {
  url: string;
  columns: AdminColumn[];
  search: { enabled: boolean; placeholder: string };
  filters: AdminChoiceFilter[];
  toggles: AdminToggle[];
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

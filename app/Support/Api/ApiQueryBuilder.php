<?php

namespace App\Support\Api;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class ApiQueryBuilder
{
    /**
     * @param  Builder<*>  $query
     * @param  list<string>  $searchable
     * @param  list<string>  $filterable
     * @param  list<string>  $sortable
     */
    public static function paginate(
        Builder $query,
        Request $request,
        array $searchable = [],
        array $filterable = [],
        array $sortable = ['id'],
        string $defaultSort = '-id'
    ): LengthAwarePaginator {
        self::applySearch($query, $request, $searchable);
        self::applyFilters($query, $request, $filterable);
        self::applySort($query, (string) $request->query('sort', $defaultSort), $sortable, $defaultSort);

        $perPage = min(max((int) $request->query('per_page', 15), 1), 100);

        return $query->paginate($perPage)->withQueryString();
    }

    /**
     * @param  Builder<*>  $query
     * @param  list<string>  $searchable
     */
    private static function applySearch(Builder $query, Request $request, array $searchable): void
    {
        $term = trim((string) ($request->query('search') ?? $request->query('q') ?? ''));

        if ($term === '' || $searchable === []) {
            return;
        }

        $query->where(function (Builder $builder) use ($searchable, $term): void {
            foreach ($searchable as $column) {
                $builder->orWhere($column, 'like', '%'.$term.'%');
            }
        });
    }

    /**
     * @param  Builder<*>  $query
     * @param  list<string>  $filterable
     */
    private static function applyFilters(Builder $query, Request $request, array $filterable): void
    {
        $filters = (array) $request->query('filter', []);

        foreach ($filterable as $column) {
            $value = $filters[$column] ?? $request->query($column);

            if ($value === null || $value === '') {
                continue;
            }

            is_array($value)
                ? $query->whereIn($column, $value)
                : $query->where($column, $value);
        }
    }

    /**
     * @param  Builder<*>  $query
     * @param  list<string>  $sortable
     */
    private static function applySort(Builder $query, string $sorts, array $sortable, string $defaultSort): void
    {
        $parts = collect(explode(',', $sorts))
            ->map(fn (string $part): string => trim($part))
            ->filter()
            ->values();

        if ($parts->isEmpty()) {
            $parts = collect([$defaultSort]);
        }

        foreach ($parts as $part) {
            $direction = str_starts_with($part, '-') ? 'desc' : 'asc';
            $column = ltrim($part, '-');

            if (! in_array($column, $sortable, true)) {
                continue;
            }

            $query->orderBy($column, $direction);
        }
    }
}

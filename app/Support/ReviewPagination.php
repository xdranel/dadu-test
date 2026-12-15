<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

final class ReviewPagination
{
    public const OPTIONS = ['10', '15', '20', '50', '100', 'all'];

    public const BULK_LIMIT = 100;

    public static function selection(Request $request): string
    {
        $size = $request->query->all()['per_page'] ?? null;

        return in_array($size, self::OPTIONS, true) ? $size : '15';
    }

    public static function paginate(Builder $query, Request $request, array $filters): LengthAwarePaginator
    {
        $size = self::selection($request);
        if ($size === 'all') {
            $rows = $query->get();
            $pagination = new LengthAwarePaginator($rows, $rows->count(), max(1, $rows->count()), 1, [
                'path' => $request->url(),
            ]);
        } else {
            $pagination = $query->paginate((int) $size);
        }

        return $pagination->appends($filters + ['per_page' => $size]);
    }
}

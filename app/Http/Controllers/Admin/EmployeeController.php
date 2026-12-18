<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\ExamProctorAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EmployeeController extends Controller
{
    public function index(Request $request, ExamProctorAccess $access): View
    {
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:100']], [
            'q.*' => 'Pencarian maksimal 100 karakter.',
        ]);
        $search = trim($filters['q'] ?? '');
        $employees = $access->employees()->with('unit')
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereLike('name', '%'.$search.'%')->orWhereLike('sso_staff_number', '%'.$search.'%')))
            ->orderBy('name')->paginate(20)->withQueryString();

        return view('employees.index', compact('employees', 'search'));
    }
}

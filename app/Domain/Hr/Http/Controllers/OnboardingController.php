<?php

namespace App\Domain\Hr\Http\Controllers;

use App\Domain\Hr\Models\Employee;
use App\Domain\Hr\Models\OnboardingTask;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Daftar onboarding karyawan baru: tiap butir dicentang SDM sampai semuanya selesai. */
class OnboardingController extends Controller
{
    public function index(): Response
    {
        $employees = Employee::whereHas('onboardingTasks')->with(['onboardingTasks' => fn ($q) => $q->orderBy('sort')])->orderByDesc('join_date')->limit(60)->get();

        return Inertia::render('admin/hr/onboarding/index', [
            'employees' => $employees->map(fn (Employee $e) => [
                'id' => $e->id, 'name' => $e->full_name, 'job_title' => $e->job_title, 'join_date' => $e->join_date?->toDateString(), 'employee_url' => route('admin.hr.employees.show', $e),
                'done' => $e->onboardingTasks->whereNotNull('done_at')->count(), 'total' => $e->onboardingTasks->count(),
                'tasks' => $e->onboardingTasks->map(fn (OnboardingTask $t) => ['id' => $t->id, 'title' => $t->title, 'done' => $t->done_at !== null, 'toggle_url' => route('admin.hr.onboarding.toggle', $t)])->all(),
            ])->sortBy(fn (array $e) => $e['done'] === $e['total'] ? 1 : 0)->values()->all(),
        ]);
    }

    public function toggle(Request $request, OnboardingTask $onboardingTask): RedirectResponse
    {
        $onboardingTask->toggle($request->user() ?? abort(403));

        return back();
    }
}

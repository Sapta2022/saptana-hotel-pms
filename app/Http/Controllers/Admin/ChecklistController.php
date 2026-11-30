<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\OnboardingTask;
use App\Services\Onboarding;

class ChecklistController extends Controller
{
    public function index()
    {
        Onboarding::seed();

        return view('admin.checklist.index', ['tasks' => OnboardingTask::query()->orderBy('sort')->get(), 'progress' => Onboarding::progress(), 'info' => Onboarding::TASKS]);
    }

    public function refresh()
    {
        $n = Onboarding::refresh();

        return back()->with('ok', $n ? $n.' step(s) ticked because the system can see they are done.' : 'Nothing new to tick.');
    }

    public function toggle(OnboardingTask $task)
    {
        $task->update(['done' => ! $task->done, 'done_at' => $task->done ? null : now()]);

        return back();
    }
}

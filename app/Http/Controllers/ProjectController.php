<?php

namespace App\Http\Controllers;

use App\Actions\CreateProject;
use App\Http\Requests\StoreProjectRequest;
use App\Models\Project;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ProjectController extends Controller
{
    public function home(): RedirectResponse
    {
        $project = Project::orderBy('id')->first();

        return $project ? redirect()->route('dashboard', $project) : redirect()->route('projects.index');
    }

    public function index(): View
    {
        return view('projects.index', ['projects' => Project::withCount('issues')->orderBy('name')->get()]);
    }

    public function store(StoreProjectRequest $request, CreateProject $create): RedirectResponse
    {
        Gate::authorize('create', Project::class);

        $project = $create->handle($request->validated('name'));

        return redirect()->route('projects.index')->with('status', "Project {$project->name} created. Its ingest token is shown below.");
    }

    public function rotate(Project $project, CreateProject $create): RedirectResponse
    {
        Gate::authorize('update', $project);

        $create->rotateToken($project);

        return redirect()->route('projects.index')->with('status', "A new ingest token was issued for {$project->name}. The old one stops working now.");
    }
}

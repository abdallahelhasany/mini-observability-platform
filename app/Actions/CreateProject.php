<?php

namespace App\Actions;

use App\Models\Project;
use Illuminate\Support\Str;

class CreateProject
{
    public function handle(string $name): Project
    {
        $base = Str::slug($name) ?: 'project';
        $slug = $base;
        $i = 2;
        while (Project::where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        $token = $this->newToken();

        return Project::create([
            'name' => $name,
            'slug' => $slug,
            'token' => $token,
            'token_hash' => Project::hashToken($token),
        ]);
    }

    public function rotateToken(Project $project): Project
    {
        $token = $this->newToken();
        $project->update(['token' => $token, 'token_hash' => Project::hashToken($token)]);

        return $project;
    }

    private function newToken(): string
    {
        return 'obs_'.Str::random(40);
    }
}

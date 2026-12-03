<?php

namespace App\Http\Middleware;

use App\Models\Project;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateIngestToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken() ?: $request->header('X-Observe-Token');
        $project = $token ? Project::findByToken($token) : null;

        if (! $project) {
            return response()->json(['message' => 'A valid ingest token is required.'], 401);
        }

        $request->attributes->set('project', $project);

        return $next($request);
    }
}

<?php

namespace App\Http\Controllers;

class DeploymentStatusController extends Controller
{
    public function __invoke()
    {
        $path = storage_path('app/private/deployment-verification.json');
        $verification = is_file($path) ? json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR) : ['status' => 'pending'];

        return response()->json([
            'application' => 'PesoLens', 'php' => PHP_VERSION, 'database' => config('database.default'),
            'hosted' => config('sahodcheck.hosted'), 'verification' => $verification,
        ])->header('Cache-Control', 'no-store');
    }
}

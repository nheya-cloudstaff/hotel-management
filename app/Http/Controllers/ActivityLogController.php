<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\ActivityFeed;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ActivityLogController extends Controller
{
    public function index(Request $request, ActivityFeed $feed): Response
    {
        $filters = $feed->filters($request->query('date'), $request->query('user'));

        return Inertia::render('activity-log', [
            'entries' => $feed->entries($filters),
            'filters' => $filters,
            'staff' => User::orderBy('name')->get(['id', 'name'])->map->only(['id', 'name']),
        ]);
    }
}

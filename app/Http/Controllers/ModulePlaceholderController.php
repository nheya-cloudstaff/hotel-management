<?php

namespace App\Http\Controllers;

use App\Enums\Module;
use Inertia\Inertia;
use Inertia\Response;

class ModulePlaceholderController extends Controller
{
    public function __invoke(Module $module): Response
    {
        return Inertia::render('module-placeholder', [
            'title' => $module->title(),
        ]);
    }
}

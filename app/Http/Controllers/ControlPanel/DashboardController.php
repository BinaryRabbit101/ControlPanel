<?php

namespace App\Http\Controllers\ControlPanel;

use App\Http\Controllers\Controller;
use App\Models\ActionLog;
use App\Support\ControlPanel\ActionRegistry;
use App\Support\ControlPanel\BackupStatus;
use App\Support\ControlPanel\Projects;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(ActionRegistry $registry): View
    {
        $categoryOrder = ['Gemini', 'Franklin', 'Mini-PC'];

        $actions = collect($registry->all())
            ->reject(fn ($action) => $action->hidden)
            ->groupBy('category')
            ->sortBy(fn ($group, $category) => array_search($category, $categoryOrder, true));

        return view('control-panel.dashboard', [
            'actions' => $actions,
            'logs' => ActionLog::with('user')->latest()->limit(15)->get(),
            'sites' => config('control_panel.sites', []),
            'devices' => config('control_panel.devices', []),
            'projects' => Projects::labels(),
            'models' => config('control_panel.models', []),
            'backups' => BackupStatus::load(),
        ]);
    }
}

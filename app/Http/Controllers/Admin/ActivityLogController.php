<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\Request;

class ActivityLogController extends Controller
{
    public function index(Request $request)
    {
        $query = ActivityLog::with('admin');

        if ($action = trim((string) $request->query('action'))) {
            $query->where('action', 'like', "%{$action}%");
        }

        if ($adminId = $request->query('admin_id')) {
            $query->where('admin_id', (int) $adminId);
        }

        $logs = $query->latest('id')->paginate(50)->withQueryString();
        $admins = User::orderBy('name')->get();

        return view('admin.activity-logs.index', compact('logs', 'admins'));
    }
}

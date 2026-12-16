<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ApiLog;
use Illuminate\Http\Request;

class ApiLogController extends Controller
{
    public function index(Request $request)
    {
        $query = ApiLog::with(['license.customer', 'activation']);

        if ($endpoint = trim((string) $request->query('endpoint'))) {
            $query->where('endpoint', 'like', "%{$endpoint}%");
        }

        if ($status = $request->query('status')) {
            $query->where('request_status', $status);
        }

        if ($ip = trim((string) $request->query('ip'))) {
            $query->where('ip_address', $ip);
        }

        if ($licenseId = $request->query('license_id')) {
            $query->where('license_id', (int) $licenseId);
        }

        $logs = $query->latest('id')->paginate(50)->withQueryString();

        $stats = [
            'total' => ApiLog::where('created_at', '>=', now()->subDay())->count(),
            'errors' => ApiLog::where('created_at', '>=', now()->subDay())->where('response_status', '>=', 400)->count(),
        ];

        return view('admin.api-logs.index', compact('logs', 'stats'));
    }
}

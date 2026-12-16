<?php

namespace App\Services;

use App\Models\Activation;
use App\Models\ActivityLog;
use App\Models\License;
use App\Models\LicenseEvent;
use Illuminate\Http\Request;

class AuditLogger
{
    public static function log(
        string $action,
        ?object $entity = null,
        ?string $description = null,
        ?int $adminId = null,
        ?Request $request = null
    ): ActivityLog {
        return ActivityLog::create([
            'admin_id' => $adminId ?? auth()->id(),
            'action' => $action,
            'entity_type' => $entity ? class_basename($entity) : null,
            'entity_id' => $entity->id ?? null,
            'description' => $description,
            'ip_address' => $request?->ip() ?? request()->ip(),
            'created_at' => now(),
        ]);
    }

    public static function licenseEvent(
        License $license,
        string $type,
        ?string $description = null,
        ?Activation $activation = null,
        array $meta = []
    ): void {
        LicenseEvent::create([
            'license_id' => $license->id,
            'activation_id' => $activation?->id,
            'type' => $type,
            'description' => $description,
            'ip_address' => request()->ip(),
            'meta' => $meta,
            'created_at' => now(),
        ]);
    }
}

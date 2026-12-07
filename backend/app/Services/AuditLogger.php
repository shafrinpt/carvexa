<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;

class AuditLogger
{
    private const REDACT = ['password', 'remember_token', 'gateway_signature', 'public_id'];

    public function log(string $action, ?Model $subject = null, array $old = [], array $new = []): AuditLog
    {
        $request = request();

        return AuditLog::create([
            'user_id' => $request?->user()?->id,
            'action' => $action,
            'auditable_type' => $subject?->getMorphClass(),
            'auditable_id' => $subject?->getKey(),
            'old_values' => $this->clean($old) ?: null,
            'new_values' => $this->clean($new) ?: null,
            'ip_address' => $request?->ip(),
            'user_agent' => substr((string) $request?->userAgent(), 0, 500),
        ]);
    }

    /** Log the dirty attributes of a model that was just saved. */
    public function changes(string $action, Model $model): void
    {
        $changes = $model->getChanges();
        unset($changes['updated_at']);
        if ($model->wasRecentlyCreated) {
            $this->log($action, $model, [], $model->getAttributes());

            return;
        }
        if ($changes) {
            $this->log($action, $model, array_intersect_key($model->getOriginal(), $changes), $changes);
        }
    }

    private function clean(array $values): array
    {
        foreach (self::REDACT as $k) {
            if (array_key_exists($k, $values)) {
                $values[$k] = '[redacted]';
            }
        }

        return $values;
    }
}

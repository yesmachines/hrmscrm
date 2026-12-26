<?php

namespace App\Models;

use App\Models\SalesCrm\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Registered FCM device token for a Sales CRM / HRMS user.
 *
 * @property int $id
 * @property int $user_id
 * @property string $token
 * @property ?string $platform
 * @property string|null $device_name
 * @property Carbon|null $last_used_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User|null $user
 */
#[Fillable(['user_id', 'token', 'platform', 'device_name', 'last_used_at'])]
class DeviceToken extends Model
{
    public const PLATFORMS = ['android', 'ios', 'web'];

    public function getConnectionName(): ?string
    {
        return (string) config('database.default');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'last_used_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}

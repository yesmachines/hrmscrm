<?php

namespace App\Models;

use App\Models\SalesCrm\Employee;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;

/**
 * HRMS notification record stored on the default HRMS database.
 *
 * @property string $id
 * @property string $type
 * @property string $notifiable_type
 * @property int|string $notifiable_id
 * @property int|null $employee_id
 * @property string $recipient_type
 * @property string|null $module
 * @property array<string, mixed> $data
 * @property Carbon|null $read_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Employee|null $employee
 */
class HrmsNotification extends DatabaseNotification
{
    protected $table = 'notifications';

    public function getConnectionName(): ?string
    {
        return (string) config('database.default');
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    /**
     * Scope notifications to a recipient type ('employee' or 'hr').
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeForRecipientType(Builder $query, string $recipientType): Builder
    {
        return $query->where('recipient_type', $recipientType);
    }

    /**
     * Scope HR/management notifications to those matching at least one of the user's roles.
     *
     * @param  Builder<self>  $query
     * @param  list<string>  $roles
     * @return Builder<self>
     */
    public function scopeForRoles(Builder $query, array $roles): Builder
    {
        $roles = array_values(array_unique(array_filter(array_map(
            fn (string $role): string => strtolower(trim($role)),
            $roles,
        ))));

        if ($roles === []) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $roleQuery) use ($roles): void {
            foreach ($roles as $role) {
                $roleQuery->orWhereJsonContains('data->target_roles', $role);
            }
        });
    }
}

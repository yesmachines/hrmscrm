<?php

namespace App\Models;

use App\Models\SalesCrm\Employee;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Audit trail of employee profile imports (creates and updates).
 *
 * @property int $id
 * @property string $batch_id
 * @property int $employee_id
 * @property string $emp_num
 * @property string|null $employee_name
 * @property string $action
 * @property int|null $actor_id
 * @property string|null $actor_name
 * @property array<string, array{old: mixed, new: mixed}> $changes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'batch_id',
    'employee_id',
    'emp_num',
    'employee_name',
    'action',
    'actor_id',
    'actor_name',
    'changes',
])]
class EmployeeImportLog extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'employee_id' => 'integer',
            'actor_id' => 'integer',
            'changes' => 'array',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }
}

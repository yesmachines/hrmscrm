<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'deduction_name',
    'short_code',
    'details',
    'status',
    'details',
])]

class DeductionType extends Model
{
    /** @use HasFactory<\Database\Factories\DeductionTypeFactory> */
    use HasFactory;
 
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => 'integer',
        ];
    }

    public function deductions(): HasMany
    {
        return $this->hasMany(Deduction::class, 'deduction_type_id', 'id');
    }

    /**
     * Scope a query to only active deduction types.
     *
     * @param  Builder<self>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('status', 1);
    }

}

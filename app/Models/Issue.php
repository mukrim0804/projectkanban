<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Issue extends Model
{
    public const TYPES = ['feature', 'bug', 'refactor'];

    public const PRIORITIES = ['low', 'medium', 'high', 'urgent'];

    protected $fillable = [
        'sandbox_token',
        'column_id',
        'assignee_id',
        'ticket_code',
        'title',
        'description',
        'type',
        'priority',
        'position',
    ];

    protected $casts = [
        'column_id' => 'integer',
        'assignee_id' => 'integer',
        'position' => 'decimal:10',
    ];

    public function column(): BelongsTo
    {
        return $this->belongsTo(Column::class, 'column_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'assignee_id');
    }

    public function scopeForSandbox(Builder $query, string $sandboxToken): Builder
    {
        return $query->where('sandbox_token', $sandboxToken);
    }
}

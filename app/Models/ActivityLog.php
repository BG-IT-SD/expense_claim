<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

class ActivityLog extends Model
{
    protected $fillable = [
        'action', 'model', 'description',
        'user_id', 'user_name', 'ip_address', 'url','json'
    ];

    public static function headApproverChangesFor(string $expenseId): Collection
    {
        return static::query()
            ->where('action', 'change-head-approver')
            ->where('model', 'Approve')
            ->where('json->expense_id', $expenseId)
            ->withCasts(['json' => 'array'])
            ->latest('id')
            ->get(['id', 'json', 'user_name', 'created_at']);
    }
}

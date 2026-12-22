<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExpenseReopen extends Model
{
    protected $connection = 'mysql';

    protected $table = 'expense_reopens';

    protected $fillable = [
        'bookid',
        'empid',
        'reopened_by',
        'reopened_at',
        'booking_saved_on',
        'expires_at',
        'reason',
        'expense_id',
    ];

    protected function casts(): array
    {
        return [
            'bookid' => 'integer',
            'reopened_at' => 'immutable_datetime',
            'booking_saved_on' => 'immutable_date',
            'expires_at' => 'immutable_datetime',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class, 'bookid');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'empid', 'empid');
    }

    public function reopenedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reopened_by', 'empid');
    }

    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class, 'expense_id');
    }
}

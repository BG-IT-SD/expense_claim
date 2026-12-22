<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class Approve extends Model
{
    public const STATUS_REASSIGNED = -1;

    protected $table = 'approve';

    protected $fillable = [
        'exid',
        'typeapprove',
        'empid',
        'email',
        'approvename',
        'emailstatus',
        'statusapprove',
        'created_by',
        'modified_by',
        'status',
        'deleted',
        'login_token',
        'token_expires_at',
        'remark',
        'exgroup',
    ];


    public function expense()
    {
        return $this->belongsTo(Expense::class, 'exid', 'id');
    }

    public function isSingleHeadApproval(): bool
    {
        return (int) $this->typeapprove === 1 && $this->exgroup === null;
    }

    public function isPendingHeadFor(Expense $expense): bool
    {
        return $this->isSingleHeadApproval()
            && (string) $this->exid === (string) $expense->id
            && (int) $this->statusapprove === 0
            && (int) $this->status === 1
            && (int) $this->deleted === 0
            && (int) $expense->status === 1
            && (int) $expense->deleted === 0
            && $expense->exgroup === null;
    }

    public function CreatedBy()
    {
        return $this->belongsTo(User::class, 'created_by', 'id');
    }

    public function ModifiedBy()
    {
        return $this->belongsTo(User::class, 'modified_by', 'id');
    }

    public function exgroupRef()
    {
        return $this->belongsTo(Exgroup::class, 'exgroup', 'id');
    }

    // ตั้งค่า 'create_by' อัตโนมัติเมื่อสร้างข้อมูลใหม่
    protected static function boot()
    {
        parent::boot();
        static::creating(function ($userrole) {
            $userrole->created_by = Auth::id();
        });

        // Set updated_by when updating
        static::updating(function ($userrole) {
            $userrole->modified_by = Auth::id();
        });
    }
}

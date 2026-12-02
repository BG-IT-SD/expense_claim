<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Collection;

class Plant extends Model
{
    use HasFactory;

    protected $table = 'plants';

    // Define fillable fields to allow mass assignment
    protected $fillable = [
        'plant_code',
        'plantname',
        'province',
        'created_by',
        'modified_by',
        'status',
        'deleted',
    ];

    public function getDisplayNameAttribute(): string
    {
        if (in_array($this->plant_code, ['BGCI-PT', 'BGCI-AY'], true) && !empty($this->province)) {
            return "BGCI ({$this->province})";
        }

        return $this->plantname;
    }

    public static function forBookingDestination(Model $booking, Collection $plants): ?self
    {
        $locationId = (int) $booking->locationid;
        if ($locationId === 12) {
            return null;
        }

        if ($locationId > 0) {
            $code = trim((string) $booking->getConnection()
                ->table('location')
                ->where('id', $locationId)
                ->value('expense_plant_code'));

            if ($code !== '') {
                $plant = $plants->firstWhere('plant_code', $code);
                if ($plant) {
                    return $plant;
                }
            }
        }

        return $plants->firstWhere('plantname', $booking->locationbu);
    }

public function CreatedBy(){
        return $this->belongsTo(User::class, 'created_by', 'id');
}

public function ModifiedBy(){
        return $this->belongsTo(User::class, 'modified_by', 'id');
}
}

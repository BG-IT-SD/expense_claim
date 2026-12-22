<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\ExpenseReopen;
use App\Models\GroupSpecial;
use App\Models\User;
use App\Models\Vbookingall;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class ExpenseReopening
{
    public const FIRST_DAY = 8;
    public const LAST_DAY = 60;

    public function eligibleBookings(): Builder
    {
        $now = CarbonImmutable::now();
        $today = $now->toDateString();

        return Vbookingall::query()
            ->where('date_booking', '>=', $now->startOfDay()->subDays(self::LAST_DAY))
            ->where('date_booking', '<', $now->startOfDay()->subDays(self::FIRST_DAY - 1))
            ->where(function (Builder $query) use ($now, $today) {
                $query->where('return_date', '<', $today)
                    ->orWhere(function (Builder $query) use ($now, $today) {
                        $query->where('return_date', $today)
                            ->where('return_time', '<=', $now->toTimeString());
                    });
            });
    }

    public function forEmployee(Builder $bookings, string $empid): Builder
    {
        return $bookings->where(function (Builder $query) use ($empid) {
            $query->where('booking_emp_id', $empid)->orWhere('passenger_empid', $empid);
        });
    }

    public function activeExpenses(string $empid): Builder
    {
        return Expense::query()->where('empid', $empid)->where('status', 1)->where('deleted', 0);
    }

    public function grantForEmployees(int $bookid, array $empids, User $hr, ?string $reason): Collection
    {
        return (new ExpenseReopen)->getConnection()->transaction(function () use ($bookid, $empids, $hr, $reason) {
            $bookings = $this->eligibleBookings()->whereKey($bookid)->get();
            if ($bookings->isEmpty()) {
                throw ValidationException::withMessages(['bookid' => 'เรียกคืนได้เฉพาะใบจองที่เดินทางเสร็จแล้วและอยู่ในวันที่ 8–60 จากวันบันทึก']);
            }

            $participants = $bookings->pluck('booking_emp_id')->merge($bookings->pluck('passenger_empid'))->filter();
            $outsideBooking = collect($empids)->diff($participants)->first();
            if ($outsideBooking !== null) {
                throw ValidationException::withMessages(['empids' => "พนักงาน {$outsideBooking} ไม่อยู่ในใบจองนี้"]);
            }

            // Use the same employee locks as expense submission before checking for claims.
            $employees = User::on('mysql')->whereIn('empid', $empids)
                ->where('status', 1)->where('deleted', 0)->orderBy('id')->lockForUpdate()->pluck('empid');
            $specialEmployees = GroupSpecial::whereIn('empid', $employees)->pluck('empid');
            $ineligible = collect($empids)->diff($employees->diff($specialEmployees))->first();
            if ($ineligible !== null) {
                throw ValidationException::withMessages(['empids' => "พนักงาน {$ineligible} ไม่สามารถเบิกผ่านเมนูเบิกค่าใช้จ่ายทั่วไปได้"]);
            }

            $savedOn = CarbonImmutable::parse($bookings->first()->date_booking)->startOfDay();
            $now = now();
            $attributes = [
                'reopened_by' => $hr->empid,
                'reopened_at' => $now,
                'booking_saved_on' => $savedOn,
                'expires_at' => $savedOn->addDays(self::LAST_DAY + 1),
                'reason' => $reason,
            ];

            return collect($empids)->map(function (string $empid) use ($bookid, $attributes, $now) {
                if ($this->activeExpenses($empid)->where('bookid', $bookid)->exists()) {
                    throw ValidationException::withMessages(['empids' => "พนักงาน {$empid} ส่งเบิกรายการนี้แล้ว"]);
                }

                $grant = ExpenseReopen::firstOrCreate(['bookid' => $bookid, 'empid' => $empid], $attributes);
                if ($grant->expense_id !== null || $grant->expires_at->lte($now)) {
                    throw ValidationException::withMessages(['empids' => "พนักงาน {$empid} ใช้สิทธิ์เรียกคืนแล้วหรือสิทธิ์หมดอายุ"]);
                }

                return $grant;
            });
        }, 3);
    }

    public function revokeGrant(int $bookid, string $empid, int $grantId): void
    {
        (new ExpenseReopen)->getConnection()->transaction(function () use ($bookid, $empid, $grantId) {
            // Serialize cancellation with granting and submitting for this employee.
            User::on('mysql')->where('empid', $empid)->orderBy('id')->lockForUpdate()->pluck('id');
            $grant = ExpenseReopen::where('bookid', $bookid)->where('empid', $empid)
                ->lockForUpdate()->find($grantId);

            if (!$grant) {
                throw ValidationException::withMessages(['grant_id' => 'สิทธิ์นี้ถูกเปลี่ยนแปลงแล้ว กรุณาเปิดใบจองใหม่']);
            }

            if ($grant->expense_id !== null || $this->activeExpenses($empid)->where('bookid', $bookid)->exists()
                || Expense::where('empid', $empid)->where('bookid', $bookid)
                    ->where('created_at', '>=', $grant->reopened_at)->exists()) {
                throw ValidationException::withMessages(['empid' => "พนักงาน {$empid} ส่งเบิกใบจองนี้แล้ว จึงยกเลิกสิทธิ์ไม่ได้"]);
            }

            logAction('revoke', 'ExpenseReopen', "ยกเลิกสิทธิ์เบิกใบจอง {$bookid} ของพนักงาน {$empid}", $grant->toJson());
            $grant->delete();
        }, 3);
    }

    public function bookingForGrant(?ExpenseReopen $grant, int $bookid, string $empid): Vbookingall
    {
        if (!$grant || $grant->bookid !== $bookid || (string) $grant->empid !== $empid) {
            throw ValidationException::withMessages(['bookid' => 'รายการนี้ต้องได้รับสิทธิ์เรียกคืนจาก HR ก่อนส่งเบิก']);
        }

        if ($grant->expense_id !== null) {
            throw ValidationException::withMessages(['bookid' => 'สิทธิ์เรียกคืนรายการนี้ถูกใช้แล้ว']);
        }

        if ($grant->expires_at->lte(now())) {
            throw ValidationException::withMessages(['bookid' => 'รายการนี้หมดสิทธิ์เรียกคืนเมื่อเกิน 60 วันจากวันบันทึกใบจอง']);
        }

        return $this->findEligibleBooking($bookid, $empid);
    }

    private function findEligibleBooking(int $bookid, string $empid): Vbookingall
    {
        $booking = $this->forEmployee($this->eligibleBookings(), $empid)->find($bookid);

        if (!$booking) {
            throw ValidationException::withMessages(['bookid' => 'เรียกคืนได้เฉพาะใบจองของพนักงานที่เดินทางเสร็จแล้วและอยู่ในวันที่ 8–60 จากวันบันทึก']);
        }

        return $booking;
    }
}

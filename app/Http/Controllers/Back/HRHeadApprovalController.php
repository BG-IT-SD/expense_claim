<?php

namespace App\Http\Controllers\Back;

use App\Http\Controllers\Controller;
use App\Models\Approve;
use App\Models\Approvespecial;
use App\Models\Expense;
use App\Models\Valldataemp;
use App\Services\ExpenseApprovalMail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class HRHeadApprovalController extends Controller
{
    public function __construct(private ExpenseApprovalMail $mail)
    {
    }

    public function search(Request $request): JsonResponse
    {
        $validated = $request->validate(['q' => ['nullable', 'string', 'max:100']]);
        $search = trim($validated['q'] ?? '');
        $keyword = '%'.$search.'%';

        $specials = $this->specialApprovers()->orderBy('id')->get(['empid', 'email', 'fullname']);
        $members = $specials->unique('empid')
            ->filter(fn (Approvespecial $person) => $search === '' || Str::contains(
                $person->empid.' '.$person->email.' '.$person->fullname,
                $search,
                ignoreCase: true
            ))
            ->take(20)
            ->map(fn (Approvespecial $person) => [
                'id' => (string) $person->empid,
                'text' => $person->fullname.' | '.$person->email,
            ]);

        $employees = $this->eligibleEmployees()
            ->whereNotIn('CODEMPID', $specials->pluck('empid')->filter()->all())
            ->where(function (Builder $query) use ($keyword) {
                $query->where('CODEMPID', 'like', $keyword)
                    ->orWhere('EMAIL', 'like', $keyword)
                    ->orWhere('NAMFIRSTT', 'like', $keyword)
                    ->orWhere('NAMLASTT', 'like', $keyword);
            })
            ->orderBy('NAMFIRSTT')->orderBy('NAMLASTT')->orderBy('CODEMPID')
            ->limit(20)
            ->get(['CODEMPID', 'EMAIL', 'NAMFIRSTT', 'NAMLASTT'])
            ->map(fn (Valldataemp $employee) => [
                'id' => (string) $employee->CODEMPID,
                'text' => trim($employee->NAMFIRSTT.' '.$employee->NAMLASTT).' | '.$employee->EMAIL,
            ]);

        return response()->json(['results' => collect([
            ['text' => 'ผู้อนุมัติพิเศษ M3', 'children' => $members->values()],
            ['text' => 'พนักงาน Level 10 ขึ้นไป', 'children' => $employees],
        ])->filter(fn (array $group) => $group['children']->isNotEmpty())->values()]);
    }

    public function update(Request $request, Expense $expense): RedirectResponse
    {
        $validated = $request->validate([
            'approval_id' => ['required', 'integer'],
            'current_empid' => ['nullable', 'string', 'max:20'],
            'approver_empid' => ['required', 'string', 'max:20', 'different:current_empid'],
            'reason' => ['required', 'string', 'max:255'],
        ], [
            'approver_empid.different' => 'กรุณาเลือกผู้อนุมัติคนใหม่',
            'reason.required' => 'กรุณาระบุเหตุผลที่เปลี่ยนผู้อนุมัติ',
            'reason.max' => 'เหตุผลที่เปลี่ยนผู้อนุมัติต้องไม่เกิน 255 ตัวอักษร',
        ]);

        $approve = $expense->getConnection()->transaction(function () use ($expense, $validated) {
            $approve = $this->lockPendingApproval($expense, $validated);
            $empid = $validated['approver_empid'];
            $special = $this->specialApprovers()->where('empid', $empid)->orderBy('id')->first();
            $employee = $special ? null : $this->eligibleEmployees()->where('CODEMPID', $empid)->first();

            if (!$special && !$employee) {
                throw ValidationException::withMessages([
                    'approver_empid' => 'กรุณาเลือกผู้อนุมัติ M3 ที่เปิดใช้งาน หรือพนักงาน Level 10 ขึ้นไป',
                ]);
            }

            $name = $special ? $special->fullname : trim($employee->NAMFIRSTT.' '.$employee->NAMLASTT);
            $email = trim($special ? $special->email ?? '' : $employee->EMAIL ?? '');
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw ValidationException::withMessages(['approver_empid' => 'อีเมลของผู้อนุมัติที่เลือกไม่ถูกต้อง']);
            }

            $previous = $approve->only(['empid', 'approvename', 'email', 'remark']);
            $approve->update([
                'statusapprove' => Approve::STATUS_REASSIGNED,
                'status' => 0,
                'remark' => $validated['reason'],
                'login_token' => null,
                'token_expires_at' => null,
            ]);

            $replacement = Approve::create([
                'exid' => $approve->exid,
                'typeapprove' => $approve->typeapprove,
                'empid' => $empid,
                'approvename' => $name,
                'email' => $email,
                'statusapprove' => 0,
                'status' => 1,
                'deleted' => 0,
                'login_token' => Str::random(64),
                'token_expires_at' => now()->addDays(30),
                'emailstatus' => 0,
            ]);

            logAction('change-head-approver', 'Approve', 'เปลี่ยนผู้อนุมัติใบเบิก '.$expense->id, json_encode([
                'expense_id' => $expense->id,
                'previous_approve_id' => $approve->id,
                'approve_id' => $replacement->id,
                'previous' => $previous,
                'current' => $replacement->only(['empid', 'approvename', 'email']),
                'reason' => $validated['reason'],
            ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

            return $replacement;
        });

        return $this->sendApprovalMail($expense, $approve, changed: true);
    }

    public function resend(Request $request, Expense $expense): RedirectResponse
    {
        $validated = $request->validate([
            'approval_id' => ['required', 'integer'],
            'current_empid' => ['nullable', 'string', 'max:20'],
        ]);

        $approve = $expense->getConnection()->transaction(function () use ($expense, $validated) {
            $approve = $this->lockPendingApproval($expense, $validated);
            if ((string) $approve->emailstatus !== '0' || !filter_var($approve->email, FILTER_VALIDATE_EMAIL)) {
                throw ValidationException::withMessages(['approver_empid' => 'รายการนี้ไม่อยู่ในสถานะที่ต้องส่งอีเมลอีกครั้ง']);
            }

            if (!$approve->login_token || !$approve->token_expires_at || now()->greaterThan($approve->token_expires_at)) {
                $approve->update([
                    'login_token' => Str::random(64),
                    'token_expires_at' => now()->addDays(30),
                ]);
            }

            return $approve;
        });

        return $this->sendApprovalMail($expense, $approve);
    }

    private function specialApprovers(): Builder
    {
        return Approvespecial::query()->where('status', 1)->where('deleted', 0)
            ->whereNotNull('empid')->where('empid', '!=', '');
    }

    private function eligibleEmployees(): Builder
    {
        return Valldataemp::query()->where('status', 1)->where('deleted', 0)
            ->where('STAEMP', '!=', 9)->where('NUMLVL', '>=', 10);
    }

    private function lockPendingApproval(Expense $expense, array $validated): Approve
    {
        $currentExpense = Expense::query()->lockForUpdate()->findOrFail($expense->id);
        $approve = Approve::query()->where('exid', $currentExpense->id)
            ->where('status', 1)->where('deleted', 0)
            ->latest('id')->lockForUpdate()->first();

        if (!$approve?->isPendingHeadFor($currentExpense)
            || (string) $approve->id !== (string) $validated['approval_id']
            || (string) $approve->empid !== (string) ($validated['current_empid'] ?? '')) {
            throw ValidationException::withMessages([
                'approver_empid' => 'รายการอนุมัติมีการเปลี่ยนแปลง กรุณาตรวจสอบสถานะและผู้อนุมัติล่าสุด',
            ]);
        }

        return $approve;
    }

    private function sendApprovalMail(Expense $expense, Approve $approve, bool $changed = false): RedirectResponse
    {
        $redirect = redirect()->route('HR.view', ['id' => $expense->id, 'type' => 0]);
        $current = Approve::query()->whereKey($approve->id)->where('login_token', $approve->login_token);
        if (!(clone $current)->where('statusapprove', 0)->where('status', 1)->where('deleted', 0)->exists()) {
            return $redirect->with('head_approval_warning', 'รายการอนุมัติมีการเปลี่ยนแปลง กรุณาตรวจสอบสถานะล่าสุด');
        }

        try {
            $approve->setRelation('expense', $expense);
            $this->mail->send($approve, $approve->login_token);
        } catch (Throwable $exception) {
            report($exception);

            return $redirect->with('head_approval_warning', $changed
                ? 'เปลี่ยนผู้อนุมัติแล้ว แต่ส่งอีเมลไม่สำเร็จ กรุณากดส่งอีเมลอีกครั้ง'
                : 'ส่งอีเมลไม่สำเร็จ กรุณาลองอีกครั้ง');
        }

        $current->update(['emailstatus' => 1]);

        return $redirect->with('head_approval_success', $changed
            ? 'เปลี่ยนผู้อนุมัติและส่งอีเมลอนุมัติไปยัง '.$approve->approvename.' แล้ว'
            : 'ส่งอีเมลอนุมัติไปยัง '.$approve->approvename.' อีกครั้งแล้ว');
    }
}

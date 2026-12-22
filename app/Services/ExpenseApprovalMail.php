<?php

namespace App\Services;

use App\Helpers\MailHelper;
use App\Models\Approve;
use Carbon\Carbon;
use RuntimeException;

class ExpenseApprovalMail
{
    public function send(Approve $approve, string $token): void
    {
        $mail = $this->payload($approve, $token);
        $response = MailHelper::sendExternalMail(
            $approve->email,
            $mail['subject'],
            $mail['view'],
            $mail['data'],
            $mail['from']
        );

        if ($response === false) {
            throw new RuntimeException('บริการส่งอีเมลไม่ตอบกลับ');
        }
    }

    public function payload(Approve $approve, string $token): array
    {
        return [
            'subject' => 'อนุมัติการเบิกเบี้ยเลี้ยง',
            'view' => 'mails.exapprove',
            'data' => [
                'type' => 1,
                'title' => 'แจ้งเตือนการอนุมัติการเบิกเบี้ยเลี้ยง',
                'name' => $approve->approvename ?: '-',
                'full_name' => $this->requesterName($approve),
                'departuredate' => $this->departureDate($approve),
                'link' => route('approve.magic.login', ['token' => $token]),
            ],
            'from' => 'Expense Claim System EX'.$approve->exid,
        ];
    }

    public function requesterName(Approve $approve): string
    {
        $expense = $approve->expense;

        if (!$expense) {
            return '-';
        }

        return in_array((int) $expense->extype, [2, 3], true)
            ? optional($expense->tech)->fullname ?? '-'
            : optional($expense->user)->fullname ?? '-';
    }

    private function departureDate(Approve $approve): string
    {
        $expense = $approve->expense;
        $booking = (int) optional($expense)->extype === 2
            ? optional($expense)->vbookingdrv
            : optional($expense)->vbooking;

        if (!$booking || !$booking->departure_date) {
            return '-';
        }

        $departure = Carbon::parse($booking->departure_date)->format('d/m/Y');
        $return = $booking->return_date
            ? Carbon::parse($booking->return_date)->format('d/m/Y')
            : null;

        return $return && $return !== $departure
            ? $departure.' - '.$return
            : $departure;
    }
}

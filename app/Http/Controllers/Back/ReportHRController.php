<?php

namespace App\Http\Controllers\Back;

use App\Exports\BookingUnclaimedExport;
use App\Exports\ReportHRExport;
use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\ExpenseReopen;
use App\Models\GroupSpecial;
use App\Models\Plant;
use App\Models\User;
use App\Models\Vbookingall;
use App\Services\ExpenseReopening;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Carbon\Carbon;
use Maatwebsite\Excel\Facades\Excel;


class ReportHRController extends Controller
{
    public function __construct(private ExpenseReopening $reopening) {}

    public function index(Request $request)
    {
        $plants = Plant::where('status', 1)->where('deleted', 0)->get();
        $statusList = searchStatus();

        return view('back.hr.report.index', compact('plants', 'statusList'));
    }

    public function data(Request $request)
    {
        // กันเคสยังไม่เลือกวัน (DataTables จะได้ไม่ 500)
        if (!$request->filled('exdate') || !$request->filled('end_exdate')) {
            return response()->json([
                'draw' => (int) $request->draw,
                'recordsTotal' => 0,
                'recordsFiltered' => 0,
                'data' => [],
            ]);
        }

        $start = Carbon::parse($request->exdate)->startOfDay();
        $end   = Carbon::parse($request->end_exdate)->endOfDay();

        $query = Expense::query()
            ->select([
                'id',
                'extype',
                'empid',
                'bookid',
                'created_at',
                'departuretime',
                'returntime',
                'totaldistance',
                'distancemore',
                'costoffood',
                'gasolinecost',
                'expresswaytoll',
                'publictransportfare',
                'otherexpenses',
                'totalprice',
                'departurefrom',
                'map_a_name',
                'exgroup'
            ])
            ->with([
                // ใช้ approves ชุดเดียวหา latest + สายอนุมัติ
                'approves:id,exid,typeapprove,statusapprove,approvename,remark',

                'user:empid,fullname,bu',
                'tech:empid,fullname,bu',
                'userhr:CODEMPID,DEPT,JOBGRADE_TITLE,NUMBANK',
                'vbooking:id,departure_date,return_date',
                'vbookingdrv:id,departure_date,return_date',
                // 'vbookingreport:id,bu,title,car_status,passengers,person_type,driver_name,departure_time,return_time,location_name,locationid,locationbu',
                'vbookingreport:id,passenger_empid,booked_by,person_type,passengers,title,car_status,driver_name,departure_time,return_time,location_name,locationid,locationbu,bu',
                'logs:id,exid,remark,bookid',
                'exgroupData:id,paymentdate'

            ])
            ->whereIn('extype', [1, 2, 3])
            ->where('deleted', 0)
            ->where('status', 1)
            ->whereBetween('created_at', [$start, $end]);

        // Filter BU (จากฟอร์ม)
        if ($request->filled('bu')) {
            $bu = $request->bu;
            $query->where(function ($q) use ($bu) {
                $q->whereHas('user', fn($qq) => $qq->where('bu', $bu))
                    ->orWhereHas('tech', fn($qq) => $qq->where('bu', $bu));
            });
        }

        if ($request->filled('status')) {
            $status = (int) $request->status;

            $query->whereHas('approves', function ($q) use ($status) {
                $q->where('statusapprove', $status)
                    ->whereRaw('approve.id = (
                    SELECT MAX(a2.id)
                    FROM approve a2
                    WHERE a2.exid = approve.exid
                      AND a2.deleted = 0
                )');
            });
        }

        $total = $query->count();

        $items = $query
            ->orderByDesc('id')
            ->skip((int) $request->start)
            ->take((int) $request->length)
            ->get();

        // คำนวณ latest approve + สายอนุมัติ
        $items->each(function ($expense) {
            $approves = $expense->approves ?? collect();

            // latest = record ล่าสุด (ตาม id มากสุด)
            $latest = $approves->sortByDesc('id')->first();

            $expense->latestApproveObj = $latest;

            $line = resolveApproveLineFromApprove($approves, (int) $expense->extype);
            $expense->approve_cur  = $line['approve_cur'] ?? '-';
            $expense->approve_next = $line['approve_next'] ?? '-';
        });

        return response()->json([
            'draw' => (int) $request->draw,
            'recordsTotal' => $total,
            'recordsFiltered' => $total,
            'data' => $items->map(function ($e) {

                $fullname = in_array($e->extype, [2, 3])
                    ? (optional($e->tech)->fullname ?? '-')
                    : (optional($e->user)->fullname ?? '-');

                // extype == 2 ใช้ vbookingdrv, อื่นๆ ใช้ vbooking
                // extype == 2 ใช้ vbookingdrv, อื่นๆ ใช้ vbooking
                $booking = $e->extype == 2 ? $e->vbookingdrv : $e->vbooking;

                $startDate = optional($booking)->departure_date;
                $endDate = null;

                if ($e->extype == 2) {
                    $logs = $e->logs ?? collect();

                    // ถ้า logs มี bookid และอยากให้ตรง booking จริง ๆ ให้ใช้บรรทัดนี้
                    // $logs = $logs->where('bookid', optional($booking)->id);

                    $lastLog = $logs->sortByDesc('id')->first();

                    if ($lastLog && preg_match('/\d{4}-\d{2}-\d{2}/', $lastLog->remark ?? '', $m)) {
                        $endDate = $m[0];
                    } else {
                        $endDate = optional($booking)->return_date; // fallback
                    }
                } else {
                    $endDate = optional($booking)->return_date;
                }

                $days = ($startDate && $endDate)
                    ? Carbon::parse($startDate)->diffInDays(Carbon::parse($endDate), true) + 1
                    : 0;

                // $carTitle  = optional($e->vbookingreport)->title;
                // $carStatus = optional($e->vbookingreport)->car_status;
                $reports = $e->vbookingreport ?? collect();

                // เลือก record ให้ตรง empid ของ expense
                // 1) ถ้า empid เป็น passenger ให้จับ passenger_empid ก่อน
                // 2) ถ้าไม่เจอ ค่อยจับ booked_by (กรณีคนขอ)
                // 3) ถ้ายังไม่เจอ ใช้อันแรกกันพัง
                $reportRow =
                    $reports->firstWhere('passenger_empid', (string)$e->empid)
                    ?? $reports->firstWhere('booked_by', (string)$e->empid)
                    ?? $reports->first();

                $carTitle  = optional($reportRow)->title;
                $carStatus = optional($reportRow)->car_status;

                $passengers  = optional($reportRow)->passengers ?? 0;
                $personType  = optional($reportRow)->person_type ?? '-';

                $driver = optional($reportRow)->driver_name ?? $fullname;

                $from = ($e->departurefrom == 2)
                    ? ($e->map_a_name ?? '-')
                    : (optional($reportRow)->bu ?? '-');

                $to = optional($reportRow)->display_location
                    ?? (optional($reportRow)->location_name ?? '-');


                // latest approve จาก approves (ไม่ใช้ latestApprove relation)
                $latest = $e->latestApproveObj ?? null;

                $type   = optional($latest)->typeapprove;
                $status = optional($latest)->statusapprove;

                $totle_dis = ($e->totaldistance ?? 0) + ($e->distancemore ?? 0);


                return [
                    'company'        => PlantDisplayName(in_array($e->extype, [2, 3]) ? (optional($e->tech)->bu ?? '-') : (optional($e->user)->bu ?? '-')),
                    'empid'          => $e->empid ?? '-',
                    'fullname'       => $fullname,
                    'dept'           => optional($e->userhr)->DEPT ?? '-',
                    'grade'          => optional($e->userhr)->JOBGRADE_TITLE ?? '-',
                    'bank'           => optional($e->userhr)->NUMBANK ?? '-',

                    'bookid'         => $e->bookid ?? '-',

                    //ประเภทรถ + ใส่วงเล็บปิด
                    'cartype'        => $carTitle
                        ? $carTitle . (filled($carStatus) ? ' (' . $carStatus . ')' : '')
                        : '-',

                    'cartype'     => $carTitle ? $carTitle . (filled($carStatus) ? " ({$carStatus})" : '') : '-',
                    'passengers'  => $passengers,
                    'person_type' => $personType,
                    'driver'      => $driver,
                    'from'        => PlantDisplayName($from),
                    'to'          => PlantDisplayName($to),

                    'departuretime' => $e->departuretime ?? ($depTime ?? '-'),
                    'returntime'    => $e->returntime ?? ($retTime ?? '-'),

                    'distance1'      => $e->totaldistance ?? 0,
                    'distance2'      => $e->distancemore ?? 0,
                    'distance_total' => number_format((float) ($totle_dis ?? 0), 2),

                    // ($e->totaldistance ?? 0) + ($e->distancemore ?? 0),

                    'exid'           => 'EX' . $e->id,

                    //  วันตาม booking ที่ถูกกับ extype
                    // 'startdate'      => optional($booking)->departure_date ?? '-',
                    // 'enddate'        => optional($booking)->return_date ?? '-',
                    'startdate' => $startDate ? Carbon::parse($startDate)->format('Y-m-d') : '-',
                    'enddate'   => $endDate ? Carbon::parse($endDate)->format('Y-m-d') : '-',
                    'days'      => $days ?: '-',

                    //  เวลาออก/ถึง
                    // 'departuretime'  => $e->departuretime ?? (optional($e->vbookingreport)->departure_time ?? '-'),
                    // 'returntime'     => $e->returntime ?? (optional($e->vbookingreport)->return_time ?? '-'),

                    // 'days'           => '',

                    'food'    => number_format((float) ($e->costoffood ?? 0), 2),
                    'gas'     => number_format((float) ($e->gasolinecost ?? 0), 2),
                    'express' => number_format((float) ($e->expresswaytoll ?? 0), 2),
                    'public'  => number_format((float) ($e->publictransportfare ?? 0), 2),
                    'other'   => number_format((float) ($e->otherexpenses ?? 0), 2),
                    'total' => number_format(round((float) ($e->totalprice ?? 0)), 2),




                    //  ใช้ latest จาก approves
                    'approve_type'        => $type ?? '-',
                    'approve_status'      => $status ?? '-',

                    //  เพิ่ม text-only (ใช้ไปโชว์ในตาราง/Excel ได้เลย)
                    'approve_type_text'   => $type !== null ? hr_type_approve_text_only($type, $status) : '-',
                    'approve_status_text' => $status !== null ? hr_status_approve_text_only($status, $type) : '-',

                    'approve_cur'    => $e->approve_cur ?? '-',
                    'approve_next'   => $e->approve_next ?? '-',

                    'remark'         => optional($latest)->remark ?? '',
                    'paymentdate'    => optional($e->exgroupData)->paymentdate ?? '-',
                ];
            })->values(),
        ]);
    }

    public function export(Request $request)
    {
        ini_set('max_execution_time', 300);
        ini_set('memory_limit', '1024M');

        // กันเคสยังไม่เลือกวัน
        if (!$request->filled('exdate') || !$request->filled('end_exdate')) {
            return back()->with('error', 'กรุณาเลือกช่วงวันที่ก่อน Export');
        }

        $filename = 'HR_Report_' . now()->format('Ymd_His') . '.xlsx';

        return Excel::download(
            new ReportHRExport($request),
            $filename
        );
    }

    /**
     * สร้างช่วงวันที่สำหรับ query:
     * - default start = วันนี้ - 7 วัน
     * - default end   = วันนี้
     * - clamp start ไม่ให้เกิน 30 วันย้อนหลัง
     */
    // private function resolveDateRange(Request $request): array
    // {
    //     $today = Carbon::today();

    //     // ✅ end = วันนี้ - 7 (เส้นตาย) ถ้า user ไม่ส่งมา
    //     $end = $request->filled('end_exdate')
    //         ? Carbon::parse($request->input('end_exdate'))
    //         : $today->copy()->subDays(7);

    //     // ✅ start = end - 30 ถ้า user ไม่ส่งมา
    //     $start = $request->filled('exdate')
    //         ? Carbon::parse($request->input('exdate'))
    //         : $end->copy()->subDays(30);

    //     // ✅ clamp: start ต้องไม่เก่ากว่า end-30
    //     $min = $end->copy()->subDays(30);
    //     if ($start->lt($min)) {
    //         $start = $min;
    //     }

    //     // กัน user ใส่ end < start
    //     if ($end->lt($start)) {
    //         $end = $start->copy();
    //     }

    //     return [$start->startOfDay(), $end->endOfDay()];
    // }


    /**
     * ดึง “รายการที่ยังเบิกไม่ครบ” (1 แถวต่อ 1 คนที่ยังไม่เบิก)
     * สำคัญ: ห้าม join เพราะคนละ MySQL server
     */
    // private function buildUnclaimedRows(Request $request)
    // {
    //     [$startDate, $endDate] = $this->resolveDateRange($request);

    //     // 1) booking ช่วงวันที่ (เลือก field ที่คุณใช้จริง)
    //     // จากรูปคุณมี return_date (datetime)
    //     $bookings = Vbookingall::query()
    //         ->whereBetween('return_date', [$startDate, $endDate])
    //         ->select([
    //             'id',
    //             'passenger_empid',
    //             'booked_by',
    //             'booking_name',
    //             'booking_department',
    //             'return_date',
    //             // ถ้ามี field อื่น เช่น booking_emp_id / booking_emp_name ก็เติมได้
    //         ])
    //         ->orderByDesc('return_date')
    //         ->get();

    //     if ($bookings->isEmpty()) {
    //         return collect();
    //     }

    //     // 2) สร้างคู่ (bookid, empid) ที่ “ควรมีการเบิก”
    //     $pairs = collect();
    //     foreach ($bookings as $b) {
    //         if (!empty($b->passenger_empid)) {
    //             $pairs->push(['bookid' => $b->id, 'empid' => (string)$b->passenger_empid, 'role' => 'passenger']);
    //         }
    //         if (!empty($b->booked_by)) {
    //             $pairs->push(['bookid' => $b->id, 'empid' => (string)$b->booked_by, 'role' => 'booked_by']);
    //         }
    //     }
    //     $pairs = $pairs->unique(fn($x) => $x['bookid'] . '|' . $x['empid'])->values();

    //     // 3) ดึง expense เฉพาะที่เกี่ยวข้อง (เร็วกว่า OR เยอะ ๆ)
    //     $bookIds = $bookings->pluck('id')->unique()->values();
    //     $empIds  = $pairs->pluck('empid')->unique()->values();

    //     $claimedSet = Expense::query()
    //         ->select(['bookid', 'empid'])
    //         ->whereIn('bookid', $bookIds)
    //         ->whereIn('empid', $empIds)
    //         ->get()
    //         ->map(fn($e) => $e->bookid . '|' . $e->empid)
    //         ->flip(); // set

    //     // 4) ปั้นผลลัพธ์เป็น "แถว" ต่อคนที่ยังไม่เบิก
    //     //    เงื่อนไข: ถ้า passenger + booked_by เบิกครบแล้ว => ไม่มีแถว
    //     $rows = collect();

    //     foreach ($bookings as $b) {
    //         $needPassenger = !empty($b->passenger_empid);
    //         $needBookedBy  = !empty($b->booked_by);

    //         $passClaimed = $needPassenger
    //             ? $claimedSet->has($b->id . '|' . $b->passenger_empid)
    //             : true;

    //         $bookClaimed = $needBookedBy
    //             ? $claimedSet->has($b->id . '|' . $b->booked_by)
    //             : true;

    //         // ถ้าเบิกครบทั้งคู่ → ข้าม
    //         if ($passClaimed && $bookClaimed) {
    //             continue;
    //         }

    //         // 🔥 กรณี empid เดียวกัน (passenger = booked_by)
    //         if ($needPassenger && $needBookedBy && $b->passenger_empid == $b->booked_by) {

    //             // ถ้ายังไม่เบิก → แสดงแค่ booked_by
    //             if (!$bookClaimed) {
    //                 $rows->push([
    //                     'booking_id'    => $b->id,
    //                     'datetime_book' => Carbon::parse($b->return_date)->format('Y-m-d H:i:s'),
    //                     'empid'         => (string)$b->booked_by,
    //                     'role'          => 'booked_by',
    //                     'fullname' => !empty($b->booked_by) ? (FullnameEmp($b->booked_by) ?? '-') : '-',
    //                     'booking_name'  => $b->booking_name,
    //                     'booking_dept'  => $b->booking_department,
    //                 ]);
    //             }

    //             // สำคัญ: ข้าม passenger ไปเลย
    //             continue;
    //         }

    //         // --------- กรณีปกติ (empid ไม่ซ้ำ) ---------

    //         if ($needPassenger && !$passClaimed) {
    //             $rows->push([
    //                 'booking_id'    => $b->id,
    //                 'datetime_book' => Carbon::parse($b->return_date)->format('Y-m-d H:i:s'),
    //                 'empid'         => (string)$b->passenger_empid,
    //                 'role'          => 'passenger',
    //                 'fullname' => !empty($b->passenger_empid) ? (FullnameEmp($b->passenger_empid) ?? '-') : '-',
    //                 'booking_name'  => $b->booking_name,
    //                 'booking_dept'  => $b->booking_department,
    //             ]);
    //         }

    //         if ($needBookedBy && !$bookClaimed) {
    //             $rows->push([
    //                 'booking_id'    => $b->id,
    //                 'datetime_book' => Carbon::parse($b->return_date)->format('Y-m-d H:i:s'),
    //                 'empid'         => (string)$b->booked_by,
    //                 'role'          => 'booked_by',
    //                 'fullname'      => '-',
    //                 'booking_name'  => $b->booking_name,
    //                 'booking_dept'  => $b->booking_department,
    //             ]);
    //         }
    //     }


    //     // filter เพิ่มตาม status (ถ้าคุณมี statusList ที่หน้า)
    //     // ตัวอย่าง: status=passenger หรือ booked_by
    //     if ($request->filled('status')) {
    //         $status = $request->input('status');
    //         $rows = $rows->filter(fn($r) => $r['role'] === $status)->values();
    //     }

    //     return $rows->values();
    // }

        private function resolveDateRange(Request $request): array
    {
        $today = Carbon::today();

        // ✅ end = วันนี้ - 7 (เส้นตาย) ถ้า user ไม่ส่งมา
        $end = $request->filled('end_exdate')
            ? Carbon::parse($request->input('end_exdate'))
            : $today->copy()->subDays(7);

        // ✅ start = end - 30 ถ้า user ไม่ส่งมา
        $start = $request->filled('exdate')
            ? Carbon::parse($request->input('exdate'))
            : $end->copy()->subDays(30);

        // ✅ clamp: start ต้องไม่เก่ากว่า end-30
        $min = $end->copy()->subDays(30);
        if ($start->lt($min)) {
            $start = $min;
        }

        // กัน user ใส่ end < start
        if ($end->lt($start)) {
            $end = $start->copy();
        }

        return [$start->startOfDay(), $end->endOfDay()];
    }

    private function buildUnclaimedRows(Request $request)
    {
        [$startDate, $endDate] = $this->resolveDateRange($request);

        $bookings = Vbookingall::query()
            ->whereBetween('return_date', [$startDate, $endDate])
            ->when($request->filled('bookid'), fn ($query) => $query->where('id', $request->input('bookid')))
            ->select([
                'id',
                'passenger_empid',
                'booked_by',
                'booking_name',
                'booking_department',
                'return_date',
            ])
            ->orderByDesc('return_date')
            ->get();

        if ($bookings->isEmpty()) {
            return collect();
        }

        // 2) สร้างคู่ (bookid, empid)
        $pairs = collect();
        foreach ($bookings as $b) {
            if (!empty($b->passenger_empid)) {
                $pairs->push(['bookid' => $b->id, 'empid' => (string)$b->passenger_empid, 'role' => 'passenger']);
            }
            if (!empty($b->booked_by)) {
                $pairs->push(['bookid' => $b->id, 'empid' => (string)$b->booked_by, 'role' => 'booked_by']);
            }
        }
        $pairs = $pairs->unique(fn($x) => $x['bookid'] . '|' . $x['empid'])->values();

        $bookIds = $bookings->pluck('id')->unique()->values();
        $empIds  = $pairs->pluck('empid')->unique()->values();

        // 3) ดึง expense ที่เกี่ยวข้อง + เอาชื่อเต็มจาก user/tech ตาม extype
        $expenses = Expense::with(['user', 'tech'])
            ->select(['id', 'bookid', 'empid', 'extype']) // เลือกเท่าที่ใช้
            ->whereIn('bookid', $bookIds)
            ->whereIn('empid', $empIds)
            ->get();

        // set: ใช้เช็คว่าเบิกแล้วไหม
        $claimedSet = $expenses
            ->map(fn($e) => $e->bookid . '|' . $e->empid)
            ->flip();

        $userNames = User::query()
            ->whereIn('empid', $empIds)
            ->get(['empid', 'fullname'])
            ->mapWithKeys(fn($u) => [(string)$u->empid => $u->fullname]);

        $techNames = GroupSpecial::query()
            ->whereIn('empid', $empIds)
            ->get(['empid', 'fullname'])
            ->mapWithKeys(fn($t) => [(string)$t->empid => $t->fullname]);

        // รวม map (user มาก่อน tech)
        $fullnameMap = $userNames->union($techNames);
        // dd($fullnameMap->take(5));

        // 4) สร้าง rows
        $rows = collect();

        foreach ($bookings as $b) {
            $needPassenger = !empty($b->passenger_empid);
            $needBookedBy  = !empty($b->booked_by);

            $passKey = $b->id . '|' . (string)$b->passenger_empid;
            $bookKey = $b->id . '|' . (string)$b->booked_by;

            $passClaimed = $needPassenger ? $claimedSet->has($passKey) : true;
            $bookClaimed = $needBookedBy  ? $claimedSet->has($bookKey) : true;

            if ($passClaimed && $bookClaimed) {
                continue;
            }

            // passenger == booked_by => แสดงแค่ booked_by
            if ($needPassenger && $needBookedBy && $b->passenger_empid == $b->booked_by) {
                if (!$bookClaimed) {
                    $rows->push([
                        'booking_id'    => $b->id,
                        'datetime_book' => Carbon::parse($b->return_date)->format('Y-m-d H:i:s'),
                        'empid'         => (string)$b->booked_by,
                        'role'          => 'booked_by',
                        'fullname' => $fullnameMap->get((string)$b->booked_by, 'ยังไม่ได้ลงทะเบียนในระบบ'),

                        'booking_name'  => $b->booking_name,
                        'booking_dept'  => $b->booking_department,
                    ]);
                }
                continue;
            }

            if ($needPassenger && !$passClaimed) {
                $rows->push([
                    'booking_id'    => $b->id,
                    'datetime_book' => Carbon::parse($b->return_date)->format('Y-m-d H:i:s'),
                    'empid'         => (string)$b->passenger_empid,
                    'role'          => 'passenger',
                    'fullname' => $fullnameMap->get((string)$b->passenger_empid, 'ยังไม่ได้ลงทะเบียนในระบบ'),

                    'booking_name'  => $b->booking_name,
                    'booking_dept'  => $b->booking_department,
                ]);
            }

            if ($needBookedBy && !$bookClaimed) {
                $rows->push([
                    'booking_id'    => $b->id,
                    'datetime_book' => Carbon::parse($b->return_date)->format('Y-m-d H:i:s'),
                    'empid'         => (string)$b->booked_by,
                    'role'          => 'booked_by',
                    'fullname' => $fullnameMap->get((string)$b->booked_by, 'ยังไม่ได้ลงทะเบียนในระบบ'),
                    'booking_name'  => $b->booking_name,
                    'booking_dept'  => $b->booking_department,
                ]);
            }
        }

        if ($request->filled('status')) {
            $status = $request->input('status');
            $rows = $rows->filter(fn($r) => $r['role'] === $status)->values();
        }

        return $rows->values();
    }


    public function reportover(Request $request)
    {
        $statusList = [
            'passenger' => 'ผู้โดยสาร',
            'booked_by' => 'ผู้จอง',
        ];

        $reopenMode = $request->query('mode') === 'reopen';
        $firstSavedOn = today()->subDays(ExpenseReopening::LAST_DAY)->toDateString();
        $lastSavedOn = today()->subDays(ExpenseReopening::FIRST_DAY)->toDateString();

        return view('back.hr.report.reporthrover', compact('statusList', 'reopenMode', 'firstSavedOn', 'lastSavedOn'));
    }

    private function reopenCandidates(Request $request)
    {
        $filters = $request->validate([
            'exdate' => ['nullable', 'date_format:Y-m-d'],
            'end_exdate' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $bookings = $this->reopening->eligibleBookings()
            ->when($request->filled('bookid'), fn ($query) => $query->where('id', $request->input('bookid')))
            ->when($filters['exdate'] ?? null, fn ($query, $date) => $query->where('date_booking', '>=', $date))
            ->when($filters['end_exdate'] ?? null, fn ($query, $date) => $query->where('date_booking', '<', Carbon::parse($date)->addDay()->toDateString()))
            ->orderByDesc('date_booking')
            ->get(['id', 'passenger_empid', 'booked_by', 'booking_name', 'date_booking', 'return_date']);

        $pairs = $bookings->flatMap(function (Vbookingall $booking) {
            return collect(['booked_by' => $booking->booked_by, 'passenger' => $booking->passenger_empid])
                ->filter()
                ->map(fn ($empid, $role) => [
                    'booking_id' => $booking->id,
                    'booker_empid' => $booking->booked_by ? (string) $booking->booked_by : null,
                    'booker_name' => trim((string) $booking->booking_name) ?: null,
                    'empid' => (string) $empid,
                    'role' => $role,
                    'saved_on' => Carbon::parse($booking->date_booking)->toDateString(),
                    'datetime_book' => $booking->return_date,
                ])->values();
        })->unique(fn ($pair) => $pair['booking_id'] . '|' . $pair['empid']);

        if ($pairs->isEmpty()) {
            return collect();
        }

        $empids = $pairs->pluck('empid')->unique();
        $specialEmployees = GroupSpecial::whereIn('empid', $empids)->pluck('empid');
        $employeeNames = User::whereIn('empid', $empids->diff($specialEmployees))
            ->where('status', 1)->where('deleted', 0)->pluck('fullname', 'empid');
        $claimed = Expense::whereIn('bookid', $bookings->pluck('id')->unique())
            ->whereIn('empid', $employeeNames->keys())
            ->where('status', 1)->where('deleted', 0)
            ->get(['bookid', 'empid'])->keyBy(fn (Expense $expense) => $expense->bookid . '|' . $expense->empid);

        return $pairs->filter(fn ($pair) => $employeeNames->has($pair['empid'])
                && !$claimed->has($pair['booking_id'] . '|' . $pair['empid']))
            ->map(fn ($pair) => $pair + [
                'fullname' => $employeeNames->get($pair['empid']),
                'booker_claimed' => $claimed->has($pair['booking_id'] . '|' . $pair['booker_empid']),
            ])
            ->values();
    }

    /**
     * DataTables serverSide (จาก Collection)
     */
    public function overdata(Request $request)
    {
        $request->validate(['bookid' => ['nullable', 'integer', 'min:1', 'max:2147483647']]);
        $draw = (int) $request->input('draw', 1);
        $start = max(0, (int) $request->input('start', 0));
        $length = min(100, max(1, (int) $request->input('length', 10)));

        $reopenMode = $request->query('mode') === 'reopen';
        $rows = $reopenMode
            ? $this->reopenCandidates($request)->groupBy('booking_id')
                ->when($request->filled('status'), fn ($bookings) => $bookings->filter(
                    fn ($employees) => $employees->contains('role', $request->input('status'))
                ))->values()
            : $this->buildUnclaimedRows($request);

        $page = $rows->slice($start, $length)->values();
        $data = $reopenMode ? $this->reopenBookingRows($page) : $page->map(fn ($row, $index) => [
            'DT_RowIndex' => $start + $index + 1,
            'booking_id' => $row['booking_id'],
            'datetime_book' => $row['datetime_book'],
            'empid' => $row['empid'],
            'fullname' => $row['fullname'],
            'role' => $row['role'],
        ]);

        return response()->json([
            'draw' => $draw,
            'recordsTotal' => $rows->count(),
            'recordsFiltered' => $rows->count(),
            'data' => $data,
        ]);
    }

    private function reopenBookingRows(Collection $bookings): Collection
    {
        $pairs = $bookings->flatten(1);
        $grants = ExpenseReopen::whereIn('bookid', $pairs->pluck('booking_id')->unique())
            ->whereIn('empid', $pairs->pluck('empid')->unique())->get()
            ->keyBy(fn (ExpenseReopen $grant) => $grant->bookid . '|' . $grant->empid);
        $bookerAccounts = User::whereIn('empid', $pairs->pluck('booker_empid')->filter()->unique())
            ->pluck('fullname', 'empid');

        return $bookings->map(function ($employees) use ($grants, $bookerAccounts) {
            $booking = $employees->first();
            $employees = $employees->map(function ($employee) use ($grants) {
                $grant = $grants->get($employee['booking_id'] . '|' . $employee['empid']);

                return [
                    'empid' => $employee['empid'],
                    'fullname' => $employee['fullname'],
                    'role' => $employee['role'],
                    'status' => $grant?->expense_id !== null ? 'used' : ($grant ? 'opened' : 'available'),
                    'grant_id' => $grant && $grant->expense_id === null ? $grant->id : null,
                    'last_claim_day' => $grant?->expires_at->subDay()->toDateString(),
                ];
            })->values();

            $recipientCount = $employees->count();
            $bookerEmpid = $booking['booker_empid'];
            if (!$employees->contains('role', 'booked_by') && ($bookerEmpid !== null || $booking['booker_name'] !== null)) {
                $employees->prepend([
                    'empid' => $bookerEmpid,
                    'fullname' => $booking['booker_name'] ?? $bookerAccounts->get($bookerEmpid) ?? '–',
                    'role' => 'booked_by',
                    'status' => match (true) {
                        $bookerEmpid === null || !$bookerAccounts->has($bookerEmpid) => 'unregistered',
                        $booking['booker_claimed'] => 'submitted',
                        default => 'unavailable',
                    },
                    'grant_id' => null,
                    'last_claim_day' => null,
                ]);
            }

            return [
                'booking_id' => $booking['booking_id'],
                'booker_name' => $booking['booker_name'],
                'saved_on' => $booking['saved_on'],
                'datetime_book' => $booking['datetime_book'],
                'last_claim_day' => Carbon::parse($booking['saved_on'])->addDays(ExpenseReopening::LAST_DAY)->toDateString(),
                'available_count' => $employees->where('status', 'available')->count(),
                'recipient_count' => $recipientCount,
                'employees' => $employees,
            ];
        });
    }

    public function reopen(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'bookid' => ['required', 'integer', 'min:1', 'max:2147483647'],
            'empids' => ['required_without:empid', 'prohibits:empid', 'array', 'list', 'min:1'],
            'empids.*' => ['required', 'string', 'max:20', 'distinct:ignore_case'],
            'empid' => ['required_without:empids', 'string', 'max:20'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $grants = $this->reopening->grantForEmployees(
            (int) $validated['bookid'], $validated['empids'] ?? [$validated['empid']], $request->user(), $validated['reason'] ?? null
        );

        return response()->json([
            'message' => 'เปิดสิทธิ์เบิกให้พนักงาน ' . $grants->count() . ' คนแล้ว',
            'last_claim_day' => $grants->min(fn (ExpenseReopen $grant) => $grant->expires_at->subDay()->toDateString()),
        ]);
    }

    public function revokeReopen(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'bookid' => ['required', 'integer', 'min:1', 'max:2147483647'],
            'empid' => ['required', 'string', 'max:20'],
            'grant_id' => ['required', 'integer', 'min:1'],
        ]);

        $this->reopening->revokeGrant((int) $validated['bookid'], $validated['empid'], (int) $validated['grant_id']);

        return response()->json(['message' => 'ยกเลิกสิทธิ์เบิกเรียบร้อยแล้ว']);
    }

    public function overexport(Request $request)
    {
        $request->validate(['bookid' => ['nullable', 'integer', 'min:1', 'max:2147483647']]);
        $rows = $request->query('mode') === 'reopen'
            ? $this->reopenCandidates($request)->when($request->filled('status'), fn ($rows) => $rows->where('role', $request->input('status')))
            : $this->buildUnclaimedRows($request);

        $fileName = 'HR_Unclaimed_Booking_' . now()->format('Y-m-d_His') . '.xlsx';

        return Excel::download(
            new BookingUnclaimedExport($rows, $request->all()),
            $fileName
        );
    }
}

@extends('layouts.template')

@section('csscustom')
    <style>
        .booking-report .report-nav {
            display: inline-flex;
            flex-direction: row;
            flex-wrap: nowrap;
            background: var(--bs-paper-bg, #fff);
            border: 1px solid var(--bs-border-color, #e4e6eb);
            border-radius: .65rem;
            padding: .25rem;
        }

        .booking-report .report-nav-link {
            color: var(--bs-body-color);
            border-radius: .4rem;
            padding: .55rem .8rem;
            text-align: center;
            white-space: nowrap;
        }

        .booking-report .report-nav-link.active {
            background: var(--bs-primary);
            color: #fff;
        }

        .booking-report .report-nav-link:not(.active):hover {
            background: rgba(var(--bs-primary-rgb), .06);
            color: var(--bs-primary);
        }

        .booking-report .booking-table th {
            background: rgba(var(--bs-primary-rgb), .06);
            white-space: nowrap;
        }

        .booking-report .booking-table td {
            vertical-align: middle;
        }

        .booking-report .recipient-option {
            border: 1px solid var(--bs-border-color, #e4e6eb);
            border-radius: .5rem;
            padding: .7rem .85rem;
        }

        .booking-report .recipient-option:has(input:checked) {
            background-color: rgba(var(--bs-primary-rgb), .06);
            border-color: var(--bs-primary);
        }

        @media (max-width: 575.98px) {
            .booking-report .report-nav {
                display: grid;
                width: 100%;
            }

            .booking-report .booking-table th,
            .booking-report .booking-table td {
                padding-inline: .65rem;
            }

            .booking-report .booking-table .badge {
                white-space: normal;
            }
        }
    </style>
@endsection

@section('content')
    @php
        $canReopen = isset($userModuleRoles['AllSystems']) ||
            collect($userModuleRoles['HR'] ?? [])->flatten()->intersect(['Admin', 'SuperAdmin'])->isNotEmpty();
    @endphp

    <div class="booking-report container-xxl flex-grow-1 container-p-y" id="booking-report"
        data-reopen-mode="{{ $reopenMode ? '1' : '0' }}"
        data-data-url="{{ route('HR.reporthr.overdata') }}"
        data-export-url="{{ route('HR.reporthr.overexport') }}"
        data-reopen-url="{{ route('HR.reporthr.reopen') }}"
        data-revoke-url="{{ route('HR.reporthr.revokeReopen') }}"
        data-first-date="{{ $reopenMode ? $firstSavedOn : now()->subDays(37)->toDateString() }}"
        data-last-date="{{ $reopenMode ? $lastSavedOn : now()->subDays(7)->toDateString() }}">

        <header class="d-flex flex-wrap align-items-end justify-content-between gap-3 mb-4">
            <div>
                <h1 class="h4 mb-1">{{ $reopenMode ? 'เรียกคืนใบจองเพื่อเปิดสิทธิ์เบิก' : 'รายการเกิน 7 วัน' }}</h1>
                @if ($reopenMode && $canReopen)
                    <p class="text-muted mb-0">เลือกใบจองทีละรายการ แล้วตรวจรายชื่อผู้รับสิทธิ์ก่อนยืนยัน</p>
                @endif
            </div>
            @if ($canReopen)
                <nav class="report-nav gap-1" aria-label="รายการค้างเบิก">
                    <a href="{{ route('HR.reporthrover') }}" class="report-nav-link {{ $reopenMode ? '' : 'active' }}"
                        @if (!$reopenMode) aria-current="page" @endif>รายการเกิน 7 วัน</a>
                    <a href="{{ route('HR.reporthrover', ['mode' => 'reopen']) }}" class="report-nav-link {{ $reopenMode ? 'active' : '' }}"
                        @if ($reopenMode) aria-current="page" @endif>เรียกคืนทีละใบจอง</a>
                </nav>
            @endif
        </header>

        <div id="booking-report-notice" class="alert alert-success d-none" role="status"></div>

        <section class="card mb-4" aria-labelledby="booking-filters-title">
            <div class="card-body">
                <h2 id="booking-filters-title" class="h6 mb-3">ค้นหาใบจอง</h2>
                <form id="searchForm" method="GET" action="{{ route('HR.reporthrover') }}">
                    @if ($reopenMode)
                        <input type="hidden" name="mode" value="reopen">
                    @endif
                    <div class="row g-3 align-items-end">
                        <div class="col-sm-6 col-xl-2">
                            <label class="form-label" for="bookid">เลขที่ใบจอง</label>
                            <input class="form-control" type="number" id="bookid" name="bookid" min="1" max="2147483647"
                                value="{{ request('bookid') }}" placeholder="ระบุเลขที่ใบจอง">
                        </div>
                        <div class="col-6 col-md-3 col-xl-2">
                            <label class="form-label" for="exdate">ตั้งแต่{{ $reopenMode ? 'วันที่บันทึก' : 'วันที่เดินทางกลับ' }}</label>
                            <input class="form-control" type="text" id="exdate" name="exdate"
                                value="{{ request('exdate', $reopenMode ? $firstSavedOn : now()->subDays(37)->toDateString()) }}">
                        </div>
                        <div class="col-6 col-md-3 col-xl-2">
                            <label class="form-label" for="end_exdate">ถึงวันที่</label>
                            <input class="form-control" type="text" id="end_exdate" name="end_exdate"
                                value="{{ request('end_exdate', $reopenMode ? $lastSavedOn : now()->subDays(7)->toDateString()) }}">
                        </div>
                        <div class="col-sm-6 col-xl-3">
                            <label class="form-label" for="status">ประเภทพนักงาน</label>
                            <select name="status" id="status" class="form-select">
                                <option value="">ทั้งหมด</option>
                                @foreach ($statusList as $key => $text)
                                    <option value="{{ $key }}" @selected(request('status') === $key)>{{ $text }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12 col-xl-3">
                            <div class="d-flex flex-wrap gap-2">
                                <button type="submit" class="btn btn-primary"><i class="mdi mdi-magnify me-1" aria-hidden="true"></i>ค้นหา</button>
                                <a href="{{ route('HR.reporthrover', $reopenMode ? ['mode' => 'reopen'] : []) }}" class="btn btn-outline-secondary">ล้างตัวกรอง</a>
                            </div>
                        </div>
                    </div>
                </form>
                @if ($reopenMode)
                    <p class="small text-muted mb-0 mt-3">แสดงใบจองที่เดินทางเสร็จแล้วและอยู่ในช่วงวันที่ 8–60 นับจากวันบันทึก</p>
                @endif
            </div>
        </section>

        <section class="card mb-4" aria-labelledby="booking-results-title">
            <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2 py-3">
                <h2 id="booking-results-title" class="h5 mb-0">{{ $reopenMode ? 'ใบจองสำหรับเรียกคืน' : 'รายการที่ยังเบิกไม่ครบ' }}</h2>
                <button type="button" id="btnExport" class="btn btn-sm btn-outline-success">
                    <i class="mdi mdi-file-excel-outline me-1" aria-hidden="true"></i>ส่งออก Excel
                </button>
            </div>
            <table class="table table-hover booking-table mb-0" id="listexpense" aria-labelledby="booking-results-title">
                <thead>
                    @if ($reopenMode)
                        <tr>
                            <th scope="col">เลขที่ใบจอง</th>
                            <th scope="col" class="d-none d-md-table-cell">ชื่อผู้จอง</th>
                            <th scope="col" class="d-none d-md-table-cell">วันที่บันทึก</th>
                            <th scope="col" class="d-none d-md-table-cell">วันเดินทางกลับ</th>
                            <th scope="col">พนักงาน</th>
                            <th scope="col">ดำเนินการ</th>
                        </tr>
                    @else
                        <tr>
                            <th scope="col">ลำดับ</th>
                            <th scope="col">เลขที่ใบจอง</th>
                            <th scope="col">วันเดินทางกลับ</th>
                            <th scope="col">รหัสพนักงาน</th>
                            <th scope="col">ชื่อพนักงาน</th>
                            <th scope="col">ประเภท</th>
                        </tr>
                    @endif
                </thead>
                <tbody></tbody>
            </table>
        </section>

        @if ($reopenMode && $canReopen)
            <div class="modal fade" id="reopen-booking-modal" tabindex="-1" aria-labelledby="reopen-booking-title" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
                    <form id="confirm-reopen-form" class="modal-content">
                        <div class="modal-header border-bottom pb-3">
                            <div>
                                <h2 class="modal-title h5" id="reopen-booking-title">จัดการสิทธิ์เบิก</h2>
                                <p class="mb-0 mt-1 text-muted">ใบจอง <strong id="reopen-booking-number" class="text-body"></strong></p>
                            </div>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="ปิด"></button>
                        </div>
                        <div class="modal-body">
                            <dl class="d-flex flex-wrap gap-4 rounded-3 bg-label-primary p-3 mb-4">
                                <div>
                                    <dt class="small fw-normal">วันที่บันทึกใบจอง</dt>
                                    <dd class="fw-semibold mb-0" id="reopen-booking-saved"></dd>
                                </div>
                                <div>
                                    <dt class="small fw-normal">วันเดินทางกลับ</dt>
                                    <dd class="fw-semibold mb-0" id="reopen-booking-return"></dd>
                                </div>
                                <div>
                                    <dt class="small fw-normal">ส่งเบิกได้ถึง</dt>
                                    <dd class="fw-semibold mb-0" id="reopen-booking-deadline"></dd>
                                </div>
                            </dl>
                            <fieldset aria-describedby="reopen-recipients-hint">
                                <legend class="h6 float-none mb-2">พนักงานผู้รับสิทธิ์</legend>
                                <p id="reopen-recipients-hint" class="small text-muted mb-2">เลือกผู้จองและผู้โดยสารที่เปิดสิทธิ์ได้ไว้ให้แล้ว เอาเครื่องหมายออกได้ตามต้องการ</p>
                                <div class="form-check mb-2">
                                    <input type="checkbox" class="form-check-input" id="reopen-select-all" aria-controls="reopen-recipients">
                                    <label class="form-check-label fw-semibold" for="reopen-select-all">เลือกทั้งหมด</label>
                                </div>
                                <div id="reopen-recipients" class="d-grid gap-2"></div>
                            </fieldset>
                            <div id="reopen-revoke-panel" class="alert alert-warning d-none mt-3 mb-0" role="group" aria-labelledby="reopen-revoke-message">
                                <p id="reopen-revoke-message" class="text-body mb-2"></p>
                                <div class="d-flex flex-wrap gap-2">
                                    <button type="button" class="btn btn-sm btn-outline-secondary" id="reopen-revoke-back">เก็บสิทธิ์ไว้</button>
                                    <button type="button" class="btn btn-sm btn-danger" id="reopen-revoke-confirm">ยืนยันยกเลิกสิทธิ์</button>
                                </div>
                            </div>
                            <div class="alert alert-success d-none mt-3 mb-0" role="status" id="reopen-revoke-result"></div>
                            <div class="mt-3" id="reopen-reason-field">
                                <label for="reopen-reason" class="form-label">เหตุผลที่เปิดสิทธิ์ <span class="text-muted">(ระบุได้)</span></label>
                                <textarea id="reopen-reason" name="reason" class="form-control" rows="2" maxlength="500"></textarea>
                            </div>
                            <div class="alert alert-danger d-none mt-3 mb-0" role="alert" id="reopen-error"></div>
                        </div>
                        <div class="modal-footer border-top pt-3">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">กลับ</button>
                            <button type="submit" class="btn btn-primary" id="reopen-confirm" disabled>ยืนยันเปิดสิทธิ์</button>
                        </div>
                    </form>
                </div>
            </div>
        @endif
    </div>
@endsection

@section('jscustom')
    <script src="{{ URL::signedRoute('secure.js', ['filename' => 'js/hr/booking-report.js', 'v' => filemtime(storage_path('app/private/js/hr/booking-report.js'))]) }}"></script>
@endsection

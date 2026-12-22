@extends('layouts.template')
@php
    $pendingHead = $approvals->last();
    if ($isView != 0 || !$pendingHead?->isPendingHeadFor($expense)) {
        $pendingHead = null;
    }
@endphp
@section('content')
    <div class="container-xxl flex-grow-1 container-p-y">
        @if (session('head_approval_success'))
            <div class="alert alert-success" role="status">{{ session('head_approval_success') }}</div>
        @elseif (session('head_approval_warning'))
            <div class="alert alert-warning" role="alert">{{ session('head_approval_warning') }}</div>
        @elseif ($errors->hasAny(['approval_id', 'current_empid', 'approver_empid', 'reason']))
            <div class="alert alert-danger" role="alert">
                {{ $errors->first('approver_empid') ?: ($errors->first('reason') ?: 'ข้อมูลรายการอนุมัติไม่ถูกต้อง') }}
            </div>
        @endif
        {{-- <h4 class="py-3 mb-4 bg-secondary"><span class="text-muted fw-light ">Form/</span> เบิกเบี้ยงเลี้ยง/อาหาร/ค่าเดินทาง</h4> --}}
        <div class="expense-summary-card mb-3 shadow-sm">
            <h4>เบิกเบี้ยเลี้ยง / อาหาร / ค่าเดินทาง</h4>

            <div class="expense-summary-grid">
                <div class="expense-summary-item">
                    <strong>ชื่อ – สกุล:</strong>
                    <span>{{ optional($expense->userhr)->NAMFIRSTT . ' ' . optional($expense->userhr)->NAMLASTT ?? '-' }}</span>
                </div>

                <div class="expense-summary-item">
                    <strong>รหัสพนักงาน:</strong>
                    <span>{{ $expense->empid ?? '-' }}</span>
                </div>

                <div class="expense-summary-item">
                    <strong>ระดับ (Level):</strong>
                    <span>{{ optional($expense->userhr)->JOBGRADE_TITLE ?? '-' }}</span>
                </div>

                <div class="expense-summary-item">
                    <strong>สถานที่ทำงาน:</strong>
                    <span>{{ optional($expense->userhr)->DESCUDT ?? '-' }}</span>
                </div>

                <div class="expense-summary-item">
                    <strong>เลขที่เอกสาร (Expense No.):</strong>
                    <span>{{ $expense->id ?? '-' }}</span>
                </div>

                <div class="expense-summary-item">
                    <strong>วันที่เดินทางไป:</strong>
                    <span>
                        {{ optional($expense->vbooking)->departure_date
                            ? \Carbon\Carbon::parse($expense->vbooking->departure_date)->format('d/m/Y')
                            : '-' }}
                    </span>
                </div>

                <div class="expense-summary-item">
                    <strong>วันที่เดินทางกลับ:</strong>
                    <span>
                        {{ optional($expense->vbooking)->return_date
                            ? \Carbon\Carbon::parse($expense->vbooking->return_date)->format('d/m/Y')
                            : '-' }}
                    </span>
                </div>
            </div>
        </div>

        <!-- Default -->
        <div class="row">
            <!-- <div class="col-12">
                                                <h5>Default</h5>
                                            </div> -->

            <!-- Default Wizard -->
            <div class="col-12 mb-4">
                <!-- <small class="text-light fw-medium">Basic</small> -->
                <div class="bs-stepper wizard-numbered mt-2">
                    <div class="bs-stepper-header">
                        <div class="step crossed" data-target="#account-details">
                            <button type="button" class="step-trigger" aria-selected="false">
                                <span class="bs-stepper-circle"><i class="mdi mdi-check"></i></span>
                                <span class="bs-stepper-label">
                                    <span class="bs-stepper-number">01</span>
                                    <span class="d-flex flex-column gap-1 ms-2">
                                        <span class="bs-stepper-title">การขออนุมัติการไปปฏิบัติงานนอกสถานที่</span>
                                        <span class="bs-stepper-subtitle">Booking ID :</span>
                                    </span>
                                </span>
                            </button>
                        </div>
                        <div class="line"></div>
                        <div class="step crossed" data-target="#personal-info">
                            <button type="button" class="step-trigger" aria-selected="false">
                                <span class="bs-stepper-circle"><i class="mdi mdi-check"></i></span>
                                <span class="bs-stepper-label">
                                    <span class="bs-stepper-number">02</span>
                                    <span class="d-flex flex-column gap-1 ms-2">
                                        <span class="bs-stepper-title">การขออนุมัติเบิกค่าเบี้ยเลี้ยง</span>
                                        <span class="bs-stepper-subtitle">ค่าอาหาร</span>
                                    </span>
                                </span>
                            </button>
                        </div>
                        <div class="line"></div>
                        <div class="step active" data-target="#social-links">
                            <button type="button" class="step-trigger" aria-selected="true">
                                <span class="bs-stepper-circle"><i class="mdi mdi-check"></i></span>
                                <span class="bs-stepper-label">
                                    <span class="bs-stepper-number">03</span>
                                    <span class="d-flex flex-column gap-1 ms-2">
                                        <span class="bs-stepper-title">การขออนุมัติเบิกค่าเบี้ยเลี้ยง</span>
                                        <span class="bs-stepper-subtitle">ค่าเดินทาง</span>
                                    </span>
                                </span>
                            </button>
                        </div>
                    </div>
                    <div class="bs-stepper-content">
                        <form id="expensefrmview" method="POST" enctype="multipart/form-data">
                            @csrf
                            @if ($isView == 1)
                                @method('PUT')
                            @endif
                            {{-- hidden --}}
                            <input type="hidden" name="page_mode" id="page_mode" value="{{ $isView ?? 99 }}">
                            {{-- <input type="hidden" name="extype" value="{{ $typegroup }}">
                            <input type="hidden" name="bookid" value="{{ $booking->id }}"> --}}
                            <input type="hidden" name="empid" value="{{ $empid }}">
                            {{-- <input type="hidden" name="locationbu" value="{{ $booking->locationbu }}">
                            <input type="hidden" name="locationid" value="{{ $booking->locationid }}"> --}}
                            <input type="hidden" id="expense_id" name="expense_id" value="{{ $expense->id }}">
                            @if ($expense->extype == 3 || $expense->extype == 2)
                                <input type="hidden" id="empfullname" name="empfullname"
                                    value="{{ $expense->tech->fullname }}">
                            @else
                                <input type="hidden" id="empfullname" name="empfullname"
                                    value="{{ $expense->user->fullname }}">
                            @endif

                            {{-- hidden --}}
                            <!-- Tab1 Details -->
                            @include('front.expenses.views.expenset1')
                            <!-- Tab2 Info -->
                            @include('front.expenses.views.expenset2')
                            <!-- Tab3 Links -->
                            @include('front.expenses.views.expenset3')
                        </form>
                    </div>
                </div>
            </div>
            <!-- /Default Wizard -->


        </div>
        <hr class="container-m-nx mb-5">

        @if ($pendingHead)
            @if ((string) $pendingHead->emailstatus === '0')
                <form id="resend-head-approval" method="POST"
                    action="{{ route('HR.headApprovers.resend', $expense) }}">
                    @csrf
                    <input type="hidden" name="approval_id" value="{{ $pendingHead->id }}">
                    <input type="hidden" name="current_empid" value="{{ $pendingHead->empid }}">
                </form>
            @endif

            <div class="modal fade" id="change-head-approver" tabindex="-1"
                aria-labelledby="change-head-approver-title" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <form class="modal-content" method="POST" action="{{ route('HR.headApprovers.update', $expense) }}">
                        @csrf
                        <input type="hidden" name="approval_id" value="{{ $pendingHead->id }}">
                        <input type="hidden" name="current_empid" value="{{ $pendingHead->empid }}">
                        <div class="modal-header">
                            <h5 class="modal-title" id="change-head-approver-title">เปลี่ยนผู้อนุมัติ</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="ปิด"></button>
                        </div>
                        <div class="modal-body">
                            <p>ผู้อนุมัติปัจจุบัน {{ $pendingHead->approvename }}</p>
                            <div class="mb-3">
                                <label class="form-label" for="new-head-approver">ผู้อนุมัติใหม่</label>
                                <select class="form-select" id="new-head-approver" name="approver_empid" required
                                    data-search-url="{{ route('HR.headApprovers.search') }}">
                                    <option value=""></option>
                                </select>
                            </div>
                            <label class="form-label" for="head-approval-reason">เหตุผลที่เปลี่ยน</label>
                            <textarea class="form-control" id="head-approval-reason" name="reason" rows="3"
                                maxlength="255" required>{{ old('reason') }}</textarea>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">ยกเลิก</button>
                            <button type="submit" class="btn btn-primary">บันทึกและส่งอีเมล</button>
                        </div>
                    </form>
                </div>
            </div>
        @endif
    </div>
    </div>
    {{-- @include('front.expenses.modal') --}}
@endsection
@section('csscustom')
    <style>
        #map {
            height: 500px;
        }


        .controls {
            margin-top: 10px;
            border: 1px solid transparent;
            border-radius: 2px 0 0 2px;
            box-sizing: border-box;
            -moz-box-sizing: border-box;
            height: 32px;
            outline: none;
            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.3);
        }

        #origin-input,
        #destination-input {
            background-color: #fff;
            font-family: Roboto;
            font-size: 15px;
            font-weight: 300;
            margin-left: 12px;
            padding: 0 11px 0 13px;
            text-overflow: ellipsis;
            width: 200px;
        }

        #origin-input:focus,
        #destination-input:focus {
            border-color: #4d90fe;
        }

        #mode-selector {
            color: #fff;
            background-color: #4d90fe;
            margin-left: 12px;
            padding: 5px 11px 0px 11px;
        }

        #mode-selector label {
            font-family: Roboto;
            font-size: 13px;
            font-weight: 300;
        }

        /* timeline approve */
        .timeline-horizontal {
            position: relative;
            display: flex;
            justify-content: flex-start;
            /* 👈 เปลี่ยนจาก space-between เป็น flex-start */
            align-items: flex-start;
            flex-wrap: nowrap;
            gap: 50px;
            /* เพิ่มระยะห่างระหว่างจุด */
            padding: 30px 10px;
        }

        .timeline-horizontal::before {
            content: "";
            position: absolute;
            top: 40px;
            left: 0;
            right: 0;
            height: 2px;
            background-color: #ccc;
            z-index: 0;
        }

        .timeline-step {
            position: relative;
            text-align: center;
            z-index: 1;
            flex: 1;
            min-width: 140px;
        }

        .timeline-step .circle {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            margin: 0 auto 8px;
            line-height: 40px;
            font-weight: bold;
            color: #fff;
            background-color: #0F4CAF;
        }

        .timeline-step .status-badge {
            margin-top: 5px;
        }

        .timeline-step .timestamp {
            font-size: 12px;
            color: #888;
        }

        .timeline-step .label {
            font-size: 14px;
            margin-bottom: 2px;
            font-weight: bold;
        }

        .timeline-step .approver {
            font-size: 13px;
            color: #555;
        }



        .expense-summary-card {
            background-color: #f9fafb;
            border: 1px solid #d0d7de;
            border-radius: 10px;
            padding: 1.25rem 1.5rem;
            color: #495057;
        }

        .expense-summary-card h4 {
            font-weight: 600;
            color: #2f3e46;
            border-left: 4px solid #4b9e5f;
            padding-left: 10px;
            margin-bottom: 1rem;
        }

        .expense-summary-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 0.625rem 1.25rem;
        }

        .expense-summary-item {
            min-width: 0;
            overflow-wrap: anywhere;
        }

        .expense-summary-item strong {
            color: #111827;
        }

        /* ✨ จัดระยะห่างระหว่างหัวข้อ */
        .expense-summary-item span {
            color: #4b5563;
        }

        @media (max-width: 768px) {
            .expense-summary-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }
    </style>
    <link rel="stylesheet" href="{{ asset('template/assets/vendor/libs/perfect-scrollbar/perfect-scrollbar.css') }}" />
    <link rel="stylesheet" href="{{ asset('template/assets/vendor/libs/typeahead-js/typeahead.css') }}" />
    <link rel="stylesheet" href="{{ asset('template/assets/vendor/libs/bs-stepper/bs-stepper.css') }}" />
    <link rel="stylesheet" href="{{ asset('template/assets/vendor/libs/bootstrap-select/bootstrap-select.css') }}" />
    <link rel="stylesheet" href="{{ asset('template/assets/vendor/libs/select2/select2.css') }}" />
    <link rel="stylesheet" href="{{ asset('template/assets/vendor/libs/@form-validation/umd/styles/index.min.css') }}" />
    <link rel="stylesheet" href="{{ asset('template/assets/vendor/libs/jquery-timepicker/jquery-timepicker.css') }}" />
    <link rel="stylesheet" href="{{ asset('template/assets/vendor/libs/pickr/pickr-themes.css') }}" />
    <link rel="stylesheet" href="{{ asset('template/assets/vendor/libs/dropzone/dropzone.css') }}" />
@endsection


@section('jsvendor')
    <script src="{{ asset('template/assets/vendor/libs/apex-charts/apexcharts.js') }}"></script>

    <script src="{{ asset('template/assets/vendor/libs/bs-stepper/bs-stepper.js') }}"></script>
    <script src="{{ asset('template/assets/vendor/libs/bootstrap-select/bootstrap-select.js') }}"></script>
    <script src="{{ asset('template/assets/vendor/libs/select2/select2.js') }}"></script>
    <script src="{{ asset('template/assets/vendor/libs/@form-validation/umd/bundle/popular.min.js') }}"></script>
    <script src="{{ asset('template/assets/vendor/libs/@form-validation/umd/plugin-bootstrap5/index.min.js') }}"></script>
    <script src="{{ asset('template/assets/vendor/libs/@form-validation/umd/plugin-auto-focus/index.min.js') }}"></script>
    <script src="{{ asset('template/assets/vendor/libs/typeahead-js/typeahead.js') }}"></script>
    <script src="{{ asset('template/assets/vendor/libs/dropzone/dropzone.js') }}"></script>
@endsection

@section('jscustom')
    <script src="{{ asset('template/assets/js/dashboards-analytics.js') }}"></script>
    <script src="{{ asset('template/assets/vendor/libs/jquery-timepicker/jquery-timepicker.js') }}"></script>
    <script src="{{ asset('template/assets/vendor/libs/pickr/pickr.js') }}"></script>

    {{-- <script src="{{ asset('template/assets/js/form-wizard-numbered.js') }}"></script> --}}
    <script src="{{ asset('template/assets/js/form-wizard-validation.js') }}"></script>

    <script src="{{ URL::signedRoute('secure.js', ['filename' => 'js/expense/expense.js']) }}"></script>
    <script src="{{ URL::signedRoute('secure.js', ['filename' => 'js/expense/multi-step-view.js']) }}"></script>
    @if ($pendingHead)
        <script>
            $(function () {
                const modal = $('#change-head-approver');
                const approver = $('#new-head-approver');

                approver.select2({
                    dropdownParent: modal,
                    width: '100%',
                    placeholder: 'ค้นหาด้วยชื่อ รหัสพนักงาน หรืออีเมล',
                    ajax: {
                        url: approver.data('search-url'),
                        dataType: 'json',
                        delay: 250,
                        data: function (params) {
                            return { q: params.term };
                        }
                    }
                });

                modal.find('form').add('#resend-head-approval').on('submit', function () {
                    $(this.elements).filter(':submit').prop('disabled', true);
                });
            });
        </script>
    @endif
@endsection

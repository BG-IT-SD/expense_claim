@extends('layouts.template')
@section('content')
{{-- @dd($userModuleRoles) --}}
    <div class="container-xxl flex-grow-1 container-p-y">
        @if (session('error'))
            <div class="alert alert-danger" role="alert">{{ session('error') }}</div>
        @endif
        {{-- Search --}}
        <div class="row">
            <!-- Basic Layout -->
            <div class="col-xxl">
                <div class="card mb-4">
                    <div class="card-header d-flex align-items-center justify-content-between">
                        <h5 class="mb-0"><span class="mdi mdi-file-search-outline"></span> ค้นหาข้อมูล</h5>
                    </div>
                    <div class="card-body">

                        <form id="searchExpense" action="{{ route('Expense.index') }}" method="GET">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <div class="row">
                                        <label class="col-sm-3 col-form-label text-sm-end" for="exid">Expense
                                            ID</label>
                                        <div class="col-sm-9">
                                            <input type="text" id="exid" name="exid" class="form-control"
                                                placeholder="">
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="row">
                                        <label class="col-sm-3 col-form-label text-sm-end" for="bookid">Booking
                                            ID</label>
                                        <div class="col-sm-9">
                                            <input type="text" id="bookid" name="bookid" class="form-control"
                                                placeholder="">
                                        </div>
                                    </div>
                                </div>


                                <div class="col-md-6">
                                    <div class="row">
                                        <label class="col-sm-3 col-form-label text-sm-end" for="exdate">Start Date</label>
                                        <div class="col-sm-9">
                                            <input type="text" id="exdate" name="exdate"
                                                value="{{ request('exdate') }}"
                                                class="form-control dob-picker flatpickr-input" placeholder="YYYY-MM-DD">
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="row">
                                        <label class="col-sm-3 col-form-label text-sm-end" for="end_exdate">End Date</label>
                                        <div class="col-sm-9">
                                            <input type="text" id="end_exdate" name="end_exdate"
                                                value="{{ request('end_exdate') }}"
                                                class="form-control dob-picker flatpickr-input" placeholder="YYYY-MM-DD">
                                        </div>
                                    </div>

                                </div>
                            </div>
                            <div class="row mt-4">
                                <div class="col-md-6"></div>
                                <div class="col-md-6">
                                    <div class="row justify-content-end">
                                        <div class="col-sm-9">
                                            <button type="submit"
                                                class="btn btn-primary me-sm-3 me-1 waves-effect waves-light"><span
                                                    class="mdi mdi-file-search-outline"></span></button>
                                                    <a href="{{ route('Expense.index') }}" class="btn btn-outline-secondary">Reset</a>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </form>

                    </div>
                </div>
            </div>
        </div>
        {{-- End Search --}}
        <div class="row">
            <div class="col-12 mb-4">
                <div class="card">
                    <h5 class="card-header"><i class="mdi mdi-view-list"></i> รายการเบิก</h5>
                    <div class="table-responsive text-nowrap">
                        <table class="table" id="ExpenseList">
                            <thead class="table-dark">
                                <tr>
                                    <th>Expense ID</th>
                                    <th>Date Time</th>
                                    <th>Booking ID</th>
                                    <th>Location</th>
                                    <th>Type Approve</th>
                                    <th>Approve</th>
                                    <th>Approve Name</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody class="table-border-bottom-0">
                                @foreach ($bookings as $booking)
                                    @php
                                        $expense = optional($booking->expense);
                                        $approve = optional($expense->latestApprove);
                                        $grant = $grants->get($booking->id);
                                    @endphp
                                    <tr>
                                        <td>{{ $expense->prefix . $expense->id }}</td>
                                        <td>{{ $booking->departure_date . ' - ' . $booking->return_date }}</td>
                                        <td>{{ $booking->id }}</td>
                                        <td>{{ $booking->location_name }}</td>
                                        <td>
                                            @if (!is_null($approve->typeapprove))
                                                {!! type_approve_text($approve->typeapprove) !!}
                                            @endif
                                        </td>
                                        <td>
                                            @if (!is_null($approve->statusapprove))
                                                {!! status_approve_badge($approve->statusapprove, $approve->typeapprove) !!}
                                            @endif

                                        </td>
                                        <td>
                                            @if (!is_null($approve->approvename))
                                                {{ $approve->approvename }}
                                            @endif
                                        </td>
                                        <td>
                                            {{-- เบิกได้ภายใน 7 วันหลังการเดินทาง --}}
                                            @if (!is_null($expense->id))
                                                <a href="{{ route('Expense.show', $expense->id) }}" class="btn btn-sm btn-info" ><span class="mdi mdi-eye-arrow-right-outline"></span> View</a>
                                            @elseif ($grant)
                                                <a href="{{ route('Expense.createReopened', $booking->id) }}" class="btn btn-sm btn-primary">ทำเบิก</a>
                                                <span class="badge bg-label-info">HR เปิดสิทธิ์แล้ว</span>
                                                <small class="d-block mt-1">ส่งได้ถึง {{ $grant->expires_at->subDay()->format('d/m/Y') }}</small>
                                            @else
                                                <button class="btn btn-sm btn-primary"
                                                    onclick="window.location.href='{{ route('Expense.create', $booking->id) }}'"><span
                                                        class="mdi mdi-pencil-circle-outline"></span> เบิก</button>
                                            @endif
                                            @if (!is_null($approve->typeapprove))
                                                @if ($approve->typeapprove == 1 && $approve->statusapprove == 0)
                                                <button class="btn btn-sm btn-danger" onclick="cancelExpense({{ $expense->id }})">
                                                    <i class="mdi mdi-close-circle-outline"></i> ยกเลิก
                                                </button>
                                                @endif

                                             @endif



                                        </td>
                                    </tr>
                                @endforeach


                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
@section('jscustom')
    @if (session('message'))
        <script>
            Swal.fire({
                title: {!! json_encode(session('message')) !!}, // ✅ ป้องกัน Error ใน JavaScript
                icon: {!! json_encode(session('class')) !!},
                customClass: {
                    confirmButton: 'btn btn-primary waves-effect waves-light'
                },
                buttonsStyling: false
            });
        </script>
    @endif
    <script src="{{ URL::signedRoute('secure.js', ['filename' => 'js/expense/listexpense.js']) }}"></script>
@endsection


<div id="account-details" class="content" step="1">
    <div class="alert alert-primary mb-3 mt-3">
        <h6 class="mb-0">ส่วนที่ 1</h6>
        <small>การออกเดินทาง</small>
    </div>
    <div class="row g-4">
        <div class="col-sm-6">
            <div class="form-floating form-floating-outline">
                <input type="text" id="expense_t1" class="form-control" value="{{ $expense->vbooking->location_name }}"
                    disabled>
                <label for="expense_t1">สถานที่ปฏิบัติงาน</label>
            </div>
        </div>
        <div class="col-sm-6">
            <div class="form-floating form-floating-outline">
                <input type="text" id="expense_t2" class="form-control" value="{{ $departure_date }}" disabled>
                <input type="hidden" name="departuredatemail" value="{{ $departure_date . ' - ' . $return_date }}">
                <label for="expense_t2">วันเวลาที่ออกปฏิบัติงาน</label>
            </div>
        </div>
        <div class="col-sm-6 form-password-toggle">
            <div class="input-group input-group-merge">
                <div class="form-floating form-floating-outline">
                    <select id="departurefrom" name="departurefrom" class="form-control w-100 text-dark"
                        data-style="btn-default" tabindex="null" @if ($isView == 0) disabled @endif>
                        <!-- <option>เลือกสถานที่</option> -->
                        {{-- ถ้าเดินทางแบบรถส่วนตัวให้เลือกทั้งสองรายการ แต่ถ้าเดินทางจากรถบริษัทมีแค่บริษัทอย่างเดียว --}}
                        @if ($expense->vbooking->type_reserve == 4)
                            <option value="1" {{ $expense->departurefrom == 1 ? 'selected' : '' }}>บริษัท</option>
                            <option value="2" {{ $expense->departurefrom == 2 ? 'selected' : '' }}>สถานที่พัก
                            </option>
                        @else
                            <option value="1" {{ $expense->departurefrom == 1 ? 'selected' : '' }}>บริษัท</option>
                        @endif

                    </select>
                    <label for="departurefrom">ออกเดินทางจาก</label>
                </div>

            </div>
        </div>

        {{-- กรณีไป Plant ปกติ --}}
        <div class="col-sm-6 form-password-toggle">
            <div class="input-group input-group-merge">
                <div class="form-floating form-floating-outline">
                    {{-- <input type="text" id="confirm-password" class="form-control" value="{{ $expense->vbooking->bu }}"
                        aria-describedby="confirm-password2"> --}}

                    @php
                        $selectedPlant = $plants->firstWhere('plantname', $expense->vbooking->bu);
                    @endphp

                    @if ($expense->vbooking->locationid == 12)
                        @if ($expense->vbooking->type_reserve == 1 || $expense->vbooking->type_reserve == 3)
                            <select id="departureplant2" name="departureplant2" class="form-control w-100 text-dark"
                                data-style="btn-default" tabindex="null" disabled>
                                @foreach ($plants as $plant)
                                    <option value="{{ $plant->id }}"
                                        {{ $selectedPlant?->id == $plant->id ? 'selected' : '' }}>
                                        {{ $plant->display_name }}
                                    </option>
                                @endforeach
                            </select>
                            <input type="hidden" name="departureplant" value="{{ $selectedPlant?->id }}">
                            <label for="departureplant">รายละเอียดสถานที่</label>
                        @else
                        @endif
                    @else
                        <select id="departureplant2" name="departureplant2" class="form-control w-100 text-dark"
                            data-style="btn-default" tabindex="null" disabled>
                            @foreach ($plants as $plant)
                                <option value="{{ $plant->id }}"
                                    {{ $selectedPlant?->id == $plant->id ? 'selected' : '' }}>
                                    {{ $plant->display_name }}
                                </option>
                            @endforeach
                        </select>
                        <input type="hidden" name="departureplant" value="{{ $selectedPlant?->id }}">
                        <label for="departureplant">รายละเอียดสถานที่</label>
                    @endif

                </div>

            </div>
        </div>
        {{-- Map --}}
        @if ($expense->vbooking->type_reserve == 4 && $passengertype == 0)
            <div class="col-sm-3">
                <span class="badge rounded-pill bg-warning"><span class="mdi mdi-map-marker-multiple"></span> สถานที่
                    จาก google map</span>
                @if ($expense->google_maps_url)
                    <hr>
                    <a href="{{ $expense->google_maps_url }}" target="_blank" class="btn btn-sm btn-primary">
                        <i class="mdi mdi-map-marker-multiple"></i> View Google Maps
                    </a>
                @endif
            </div>
            <div class="col-sm-9">
            </div>
            <div class="col-sm-6">
                <div class="form-floating form-floating-outline">
                    <input type="text" id="expense_t7" class="form-control" value="{{ $expense->map_a_name ?? '' }}"
                        disabled>
                    <label for="expense_t7">สถานที่ต้นทาง</label>
                </div>
            </div>
            <div class="col-sm-6">
                <div class="form-floating form-floating-outline">
                    <input type="text" id="expense_t8" class="form-control" value="{{ $expense->map_b_name ?? '' }}"
                        disabled>
                    <label for="expense_t8">สถานที่ปลายทาง</label>
                </div>
            </div>
        @endif
        {{-- Map --}}
    </div>

    <div class="alert alert-primary mb-3 mt-3">
        <h6 class="mb-0">ส่วนที่ 1</h6>
        <small>เดินทางกลับ</small>
    </div>
    <div class="row g-4">

        <div class="col-sm-6">
            <div class="form-floating form-floating-outline">
                <input type="text" id="expense_t3" class="form-control" value="{{ $return_date }}" disabled>
                <label for="expense_t3">วันเวลาที่เดินทางกลับ</label>
            </div>
        </div>

        <div class="col-sm-6 form-password-toggle">
            <div class="input-group input-group-merge">
                <div class="form-floating form-floating-outline">
                    <select id="returnfrom" name="returnfrom" class="form-control w-100 text-dark"
                        data-style="btn-default" tabindex="null" @if ($isView == 0) disabled @endif>
                        @if ($expense->vbooking->type_reserve == 4 && $expense->vbooking->locationid == 12)
                            <option value="2" {{ $expense->returnfrom == 2 ? 'selected' : '' }}>สถานที่อื่นๆ
                            </option>
                        @elseif($expense->vbooking->type_reserve == 4 && $expense->locationid != 12)
                            <option value="1" {{ $expense->returnfrom == 1 ? 'selected' : '' }}>บริษัท</option>
                        @elseif($expense->vbooking->type_reserve == 1 && $expense->vbooking->locationid == 12)
                            <option value="2" {{ $expense->returnfrom == 2 ? 'selected' : '' }}>สถานที่อื่นๆ
                            </option>
                        @else
                            <option value="1" {{ $expense->returnfrom == 1 ? 'selected' : '' }}>บริษัท</option>
                        @endif

                    </select>
                    <label for="returnfrom">ออกเดินทางจาก</label>
                </div>

            </div>
        </div>

        <div class="col-sm-6 form-password-toggle">
            <div class="input-group input-group-merge">
                <div class="form-floating form-floating-outline">
                    @if ($expense->vbooking->locationid == 12)
                        @if (
                            $expense->vbooking->type_reserve == 1 ||
                                $expense->vbooking->type_reserve == 3 ||
                                $expense->vbooking->type_reserve == 4)
                            <input type="text" class="form-control" name="returnfromtext2"
                                value="{{ $expense->vbooking->location_name }}" disabled>
                            <input type="hidden" class="form-control" name="returnfromtext"
                                value="{{ $expense->vbooking->location_name }}">
                            <label for="returnfromtext2">รายละเอียดสถานที่</label>
                        @else
                        @endif
                    @else
                        @php
                            $selectedReturnPlant = ($expense->returnplant
                                ? $plants->firstWhere('id', $expense->returnplant)
                                : null)
                                ?? \App\Models\Plant::forBookingDestination($expense->vbooking, $plants);
                        @endphp
                        <select id="returnplant2" name="returnplant2" class="form-control w-100 text-dark"
                            data-style="btn-default" tabindex="null" disabled>
                            @if (!$selectedReturnPlant)
                                <option value="" selected>{{ $expense->vbooking->location_name }}</option>
                            @endif
                            @foreach ($plants as $plant)
                                <option value="{{ $plant->id }}"
                                    @selected($plant->id === $selectedReturnPlant?->id)>
                                    {{ $plant->display_name }}
                                </option>
                            @endforeach
                        </select>
                        <input type="hidden" name="returnplant" value="{{ $selectedReturnPlant?->id }}">
                    @endif
                    <label for="returnplant">รายละเอียดสถานที่</label>
                </div>

            </div>
        </div>
        <div class="col-sm-6">

            <div class="form-floating form-floating-outline">
                <input type="text" id="departuretime" name="departuretime" class="form-control"
                    value="{{ $expense->departuretime }}" required
                    @if ($isView == 0) disabled @endif />
                <label for="เวลาที่เริ่มเดินทางจริง">เวลาที่เริ่มเดินทางจริง</label>
            </div>
        </div>
        <div class="col-sm-6">
            <div class="form-floating form-floating-outline">
                <input type="text" id="totaldistance_text" name="totaldistance_text" class="form-control"
                    value="{{ $expense->totaldistance }}"
                    @if ($isView == 1) {{-- HR / ผู้แก้ไข: พิมพ์ได้ --}}
           @else
             disabled {{-- อย่าใส่ disabled --}} @endif>
                <input type="hidden" id="totaldistance" name="totaldistance"
                    value="{{ $expense->totaldistance }}">
                <label for="totaldistance_text">ระยะทางไป-กลับ</label>

                @if ($isView == 1)
                    <small class="text-muted" id="hr-distance-hint">
                        💡 สามารถแก้ไขระยะทางได้ (ระบบจะคำนวณค่าน้ำมันใหม่อัตโนมัติ)
                    </small>
                @endif
            </div>
        </div>
        <div class="col-sm-6">

            <div class="form-floating form-floating-outline">
                <input type="text" id="returntime" name="returntime" class="form-control"
                    value="{{ $expense->returntime }}" required @if ($isView == 0) disabled @endif />
                <label for="returntime">เวลาที่ถึงจริง</label>
            </div>
        </div>


    </div>
    <div class="alert alert-primary mb-3 mt-3">
        <h6 class="mb-0">ส่วนที่ 1</h6>
        <small>วัตถุประสงค์</small>
    </div>
    <div class="row g-4">
        <div class="col-sm-12">
            @foreach ($reasons as $key => $label)
                <label class="form-check-inline me-3">
                    <input class="form-check-input" type="radio" name="purpose" value="{{ $label }}"
                        {{ $expense->vbooking->objname == $label ? 'checked disabled' : 'disabled' }}>
                    {{ $label }}
                </label>
            @endforeach


        </div>
        @if ($expense->vbooking->objid == 7)
            <div class="col-sm-12">
                <div class="form-floating form-floating-outline mb-4">
                    <textarea class="form-control h-px-100" id="exampleFormControlTextarea1" disabled>{{ $expense->vbooking->remark }}</textarea>
                    <label for="exampleFormControlTextarea1">อื่่นๆ</label>
                </div>
            </div>
        @endif
        <div class="col-sm-12">
            <div class="form-floating form-floating-outline mb-4">
                <textarea class="form-control h-px-100" id="remarknew" name="remarknew"
                    @if ($isView == 0) disabled @endif>{{ $expense->remarknew }}</textarea>
                <label for="remarknew">หมายเหตุ</label>
            </div>
        </div>
        <div class="col-12 d-flex justify-content-between">
            <button type="button" class="btn btn-outline-secondary btn-prev waves-effect" disabled="">
                <i class="mdi mdi-arrow-left me-sm-1 me-0"></i>
                <span class="align-middle d-sm-inline-block d-none">Previous</span>
            </button>
            <button type="button" class="btn btn-primary btn-next waves-effect waves-light">
                <span class="align-middle d-sm-inline-block d-none me-sm-1">Next</span>
                <i class="mdi mdi-arrow-right"></i>
            </button>
        </div>
    </div>
</div>

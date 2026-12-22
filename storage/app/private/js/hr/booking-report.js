document.addEventListener('DOMContentLoaded', () => {
    const report = document.getElementById('booking-report');
    const filtersForm = document.getElementById('searchForm');
    const reopenMode = report.dataset.reopenMode === '1';
    const modalElement = document.getElementById('reopen-booking-modal');
    const datePattern = 'Y-m-d';
    const dates = new Intl.DateTimeFormat('th-TH', { dateStyle: 'medium', calendar: 'gregory' });
    const roles = { booked_by: 'ผู้จอง', passenger: 'ผู้โดยสาร' };
    const textColumn = $.fn.dataTable.render.text();

    function displayDate(value) {
        const date = value && flatpickr.parseDate(value.slice(0, 10), datePattern);
        return date ? dates.format(date) : '–';
    }

    const startPicker = flatpickr('#exdate', {
        dateFormat: datePattern,
        defaultDate: filtersForm.elements.exdate.value || report.dataset.firstDate
    });
    const endPicker = flatpickr('#end_exdate', {
        dateFormat: datePattern,
        defaultDate: filtersForm.elements.end_exdate.value || report.dataset.lastDate,
        minDate: reopenMode ? report.dataset.firstDate : null,
        maxDate: report.dataset.lastDate,
        onChange: syncStartDate
    });

    function syncStartDate() {
        const end = endPicker.selectedDates[0] || flatpickr.parseDate(report.dataset.lastDate, datePattern);
        const earliest = reopenMode ? flatpickr.parseDate(report.dataset.firstDate, datePattern) : new Date(end);
        if (!reopenMode) earliest.setDate(earliest.getDate() - 30);

        const start = startPicker.selectedDates[0];
        startPicker.set('minDate', earliest);
        startPicker.set('maxDate', end);
        if (!start || start < earliest) startPicker.setDate(earliest);
        if (start && start > end) startPicker.setDate(end);
    }

    if (!endPicker.selectedDates.length) endPicker.setDate(report.dataset.lastDate);
    syncStartDate();
    let filters = Object.fromEntries(new FormData(filtersForm));

    const reportColumns = [
        { data: 'DT_RowIndex' },
        { data: 'booking_id', render: textColumn },
        { data: 'datetime_book', render: displayDate },
        { data: 'empid', render: textColumn },
        { data: 'fullname', render: textColumn },
        { data: 'role', render: role => roles[role] || '–' }
    ];

    const reopenColumns = [
        {
            data: 'booking_id', className: 'fw-semibold', render: textColumn,
            createdCell(cell, _id, booking) {
                if (!booking.booker_name) return;

                const booker = document.createElement('small');
                booker.className = 'd-block d-md-none fw-normal text-muted text-break';
                booker.textContent = booking.booker_name;
                cell.append(booker);
            }
        },
        { data: 'booker_name', className: 'd-none d-md-table-cell', defaultContent: '–', render: textColumn },
        { data: 'saved_on', className: 'd-none d-md-table-cell', render: displayDate },
        { data: 'datetime_book', className: 'd-none d-md-table-cell', render: displayDate },
        {
            data: 'recipient_count',
            render(total, _type, booking) {
                const available = Number(booking.available_count);
                return available
                    ? '<span class="badge bg-label-primary">เปิดสิทธิ์ได้ ' + available + ' จาก ' + total + ' คน</span>'
                    : '<span class="badge bg-label-secondary">' + total + ' คน · ดำเนินการแล้ว</span>';
            }
        },
        {
            data: 'available_count',
            render(available, _type, booking) {
                if (!modalElement) return '–';

                const number = Number(booking.booking_id);
                return available
                    ? '<button type="button" class="btn btn-sm btn-outline-primary select-booking" aria-label="เลือกใบจอง ' + number + '">เลือกใบจอง</button>'
                    : '<button type="button" class="btn btn-sm btn-outline-secondary select-booking" aria-label="ดูสิทธิ์ใบจอง ' + number + '">ดูสิทธิ์</button>';
            }
        }
    ];

    const table = $('#listexpense').DataTable({
        processing: true,
        serverSide: true,
        searching: false,
        ordering: false,
        autoWidth: false,
        lengthMenu: [10, 25, 50],
        dom: '<"px-4 py-2"l>r<"table-responsive"t><"d-flex flex-wrap align-items-center justify-content-between gap-2 px-4 py-3"ip>',
        language: {
            processing: 'กำลังโหลดข้อมูล…',
            lengthMenu: 'แสดง _MENU_ รายการ',
            emptyTable: 'ไม่พบใบจองตามตัวกรองที่เลือก',
            info: 'แสดง _START_–_END_ จาก _TOTAL_ รายการ',
            infoEmpty: '0 รายการ',
            infoFiltered: '',
            paginate: { previous: 'ก่อนหน้า', next: 'ถัดไป' }
        },
        ajax: {
            url: report.dataset.dataUrl,
            data: request => Object.assign(request, filters)
        },
        columns: reopenMode ? reopenColumns : reportColumns
    });

    filtersForm.addEventListener('submit', event => {
        event.preventDefault();
        if (!endPicker.selectedDates.length) endPicker.setDate(report.dataset.lastDate);
        syncStartDate();
        filters = Object.fromEntries(new FormData(filtersForm));
        table.ajax.reload();
    });

    document.getElementById('btnExport').addEventListener('click', () => {
        window.location.assign(report.dataset.exportUrl + '?' + new URLSearchParams(filters));
    });

    if (!modalElement) return;

    const modal = bootstrap.Modal.getOrCreateInstance(modalElement);
    const form = document.getElementById('confirm-reopen-form');
    const recipients = document.getElementById('reopen-recipients');
    const selectAll = document.getElementById('reopen-select-all');
    const recipientField = recipients.closest('fieldset');
    const recipientHint = document.getElementById('reopen-recipients-hint');
    const confirm = document.getElementById('reopen-confirm');
    const reasonField = document.getElementById('reopen-reason-field');
    const errorNotice = document.getElementById('reopen-error');
    const successNotice = document.getElementById('booking-report-notice');
    const revokePanel = document.getElementById('reopen-revoke-panel');
    const revokeMessage = document.getElementById('reopen-revoke-message');
    const revokeBack = document.getElementById('reopen-revoke-back');
    const revokeConfirm = document.getElementById('reopen-revoke-confirm');
    const revokeResult = document.getElementById('reopen-revoke-result');
    let booking = null;
    let trigger = null;
    let submitting = false;
    let pendingRevocation = null;
    let refreshAfterClose = false;

    function recipientOption(employee, checked = true) {
        const option = document.createElement('div');
        option.className = 'recipient-option d-flex flex-wrap align-items-center gap-2';
        const label = document.createElement('label');
        label.className = 'd-flex flex-grow-1 align-items-start gap-2';

        const checkbox = document.createElement('input');
        checkbox.type = 'checkbox';
        checkbox.name = 'empids[]';
        checkbox.value = employee.empid ?? '';
        checkbox.className = 'form-check-input flex-shrink-0';
        checkbox.disabled = employee.status !== 'available';
        checkbox.checked = !checkbox.disabled && checked;

        const details = document.createElement('span');
        const name = document.createElement('strong');
        name.className = 'd-block';
        name.textContent = employee.fullname;

        const description = document.createElement('span');
        description.className = 'small text-muted';
        const statuses = {
            used: 'ใช้สิทธิ์แล้ว',
            opened: 'เปิดสิทธิ์ถึง ' + displayDate(employee.last_claim_day),
            unregistered: 'ยังไม่ได้ลงทะเบียน',
            submitted: 'ส่งเบิกแล้ว',
            unavailable: 'เปิดสิทธิ์ผ่านเมนูนี้ไม่ได้'
        };
        description.textContent = [employee.empid, roles[employee.role], statuses[employee.status]].filter(Boolean).join(' · ');
        details.append(name, description);
        label.append(checkbox, details);
        option.append(label);

        if (employee.status === 'opened' && employee.grant_id) {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'btn btn-sm btn-outline-danger';
            button.textContent = 'ยกเลิกสิทธิ์';
            button.setAttribute('aria-label', 'ยกเลิกสิทธิ์ของ ' + employee.fullname);
            button.addEventListener('click', () => {
                pendingRevocation = { employee, option, button };
                revokeMessage.textContent = 'ยกเลิกสิทธิ์เบิกของ ' + employee.fullname + ' (' + employee.empid + ') ในใบจอง ' + booking.booking_id + '?';
                revokeResult.classList.add('d-none');
                errorNotice.classList.add('d-none');
                revokePanel.classList.remove('d-none');
                updateConfirmation();
                revokeBack.focus();
            });
            option.append(button);
        }

        return option;
    }

    $('#listexpense').on('click', '.select-booking', function () {
        booking = table.row(this.closest('tr')).data();
        trigger = this;
        form.reset();
        errorNotice.classList.add('d-none');
        revokeResult.classList.add('d-none');
        document.getElementById('reopen-booking-number').textContent = booking.booking_id;
        document.getElementById('reopen-booking-saved').textContent = displayDate(booking.saved_on);
        document.getElementById('reopen-booking-return').textContent = displayDate(booking.datetime_book);
        document.getElementById('reopen-booking-deadline').textContent = displayDate(booking.last_claim_day);
        recipients.replaceChildren(...booking.employees.map(employee => recipientOption(employee)));

        updateConfirmation();
        modal.show(trigger);
    });

    function selectedRecipients() {
        return Array.from(recipients.querySelectorAll('input:checked:not(:disabled)'), input => input.value);
    }

    function updateConfirmation() {
        const count = selectedRecipients().length;
        const available = recipients.querySelectorAll('input:enabled').length;
        selectAll.disabled = available === 0;
        selectAll.checked = available > 0 && count === available;
        selectAll.indeterminate = count > 0 && count < available;
        confirm.classList.toggle('d-none', available === 0);
        reasonField.classList.toggle('d-none', available === 0);
        recipientHint.classList.toggle('d-none', available === 0);
        confirm.disabled = !count || Boolean(pendingRevocation);
        confirm.textContent = count ? 'ยืนยันเปิดสิทธิ์ (' + count + ' คน)' : 'ยืนยันเปิดสิทธิ์';
    }

    selectAll.addEventListener('change', () => {
        recipients.querySelectorAll('input:enabled').forEach(input => {
            input.checked = selectAll.checked;
        });
        updateConfirmation();
    });

    recipients.addEventListener('change', updateConfirmation);

    modalElement.addEventListener('hide.bs.modal', event => {
        if (submitting) event.preventDefault();
    });

    modalElement.addEventListener('hidden.bs.modal', () => {
        booking = null;
        pendingRevocation = null;
        revokePanel.classList.add('d-none');
        trigger?.focus();
        trigger = null;
        if (refreshAfterClose) {
            refreshAfterClose = false;
            table.ajax.reload(null, false);
        }
    });

    function setSubmitting(value) {
        submitting = value;
        recipientField.disabled = value;
        form.elements.reason.disabled = value;
        revokeBack.disabled = value;
        revokeConfirm.disabled = value;
        if (value) {
            confirm.disabled = true;
            errorNotice.classList.add('d-none');
        } else {
            updateConfirmation();
        }
    }

    async function saveRights(url, method, request, fallback) {
        const response = await fetch(url, {
            method,
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
            },
            body: JSON.stringify(request)
        });
        const result = await response.json().catch(() => null);
        if (!response.ok || !result?.message) throw new Error(result?.message || fallback);
        return result;
    }

    function showError(error) {
        errorNotice.textContent = error.message;
        errorNotice.classList.remove('d-none');
    }

    revokeBack.addEventListener('click', () => {
        const button = pendingRevocation?.button;
        pendingRevocation = null;
        revokePanel.classList.add('d-none');
        errorNotice.classList.add('d-none');
        updateConfirmation();
        button?.focus();
    });

    revokeConfirm.addEventListener('click', async () => {
        if (!booking || !pendingRevocation || submitting) return;

        const { employee, option } = pendingRevocation;
        const request = { bookid: booking.booking_id, empid: employee.empid, grant_id: employee.grant_id };
        const fallback = 'ยกเลิกสิทธิ์ไม่สำเร็จ กรุณาลองอีกครั้ง';
        let replacement;
        setSubmitting(true);
        refreshAfterClose = true;
        revokeConfirm.textContent = 'กำลังยกเลิก…';

        try {
            const result = await saveRights(report.dataset.revokeUrl, 'DELETE', request, fallback);
            employee.status = 'available';
            employee.grant_id = null;
            employee.last_claim_day = null;
            replacement = recipientOption(employee, false);
            option.replaceWith(replacement);
            pendingRevocation = null;
            revokePanel.classList.add('d-none');
            revokeResult.textContent = result.message + ' · ' + employee.fullname;
            revokeResult.classList.remove('d-none');
        } catch (error) {
            showError(error);
        } finally {
            revokeConfirm.textContent = 'ยืนยันยกเลิกสิทธิ์';
            setSubmitting(false);
            replacement?.querySelector('input').focus();
        }
    });

    form.addEventListener('submit', async event => {
        event.preventDefault();

        const empids = selectedRecipients();
        if (!booking || empids.length === 0 || submitting || pendingRevocation) return;

        const bookid = booking.booking_id;
        const request = { bookid, empids, reason: form.elements.reason.value };
        setSubmitting(true);
        confirm.textContent = 'กำลังเปิดสิทธิ์…';

        try {
            const result = await saveRights(report.dataset.reopenUrl, 'POST', request, 'เปิดสิทธิ์ไม่สำเร็จ กรุณาลองอีกครั้ง');

            submitting = false;
            refreshAfterClose = true;
            modal.hide();
            successNotice.textContent = 'ใบจอง ' + bookid + ' · ' + result.message + ' · ส่งเบิกได้ถึง ' + displayDate(result.last_claim_day);
            successNotice.classList.remove('d-none');
        } catch (error) {
            showError(error);
        } finally {
            setSubmitting(false);
        }
    });
});

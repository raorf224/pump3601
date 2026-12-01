@extends('partials.layouts.master')

@section('title', 'Customer Coupons | ' . Auth::user()->full_name)
@section('title-sub', 'Loyalty')
@section('pagetitle', 'Customer Coupons')

@section('css')
<link rel="stylesheet" href="{{ asset('assets/libs/choices.js/public/assets/styles/choices.min.css') }}">
@endsection

@section('content')
<div id="layout-wrapper">
    <div class="container-fluid mt-4">
        <div id="reportMessage" class="alert d-none" role="alert"></div>

        <div class="card mb-4">
            <div class="card-header">
                <h5 class="mb-0">Customer Coupon History</h5>
            </div>
            <div class="card-body">
                <form id="couponReportFilters" class="row g-3 align-items-end">
                    <div class="col-lg-5">
                        <label for="reportCustomer" class="form-label">Customer</label>
                        <select id="reportCustomer" class="form-select">
                            <option value="">All Customers</option>
                        </select>
                    </div>
                    <div class="col-lg-2 col-md-4">
                        <label for="reportFrom" class="form-label">From</label>
                        <input id="reportFrom" type="date" class="form-control">
                    </div>
                    <div class="col-lg-2 col-md-4">
                        <label for="reportTo" class="form-label">To</label>
                        <input id="reportTo" type="date" class="form-control">
                    </div>
                    <div class="col-lg-3 col-md-4 d-flex gap-2">
                        <button id="applyReportFilters" type="submit" class="btn btn-primary flex-grow-1" disabled>
                            <i class="bi bi-funnel me-1"></i>Apply Filters
                        </button>
                        <button id="resetReportFilters" type="button" class="btn btn-outline-secondary">
                            Reset
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <ul class="nav nav-tabs card-header-tabs" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link active" id="assigned-tab" data-bs-toggle="tab"
                            data-bs-target="#assigned-pane" type="button" role="tab"
                            aria-controls="assigned-pane" aria-selected="true">
                            Coupons Assigned to Customer
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="used-tab" data-bs-toggle="tab"
                            data-bs-target="#used-pane" type="button" role="tab"
                            aria-controls="used-pane" aria-selected="false">
                            Coupons Used by Customer
                        </button>
                    </li>
                </ul>
            </div>
            <div class="card-body">
                <div class="tab-content">
                    <div class="tab-pane fade show active" id="assigned-pane" role="tabpanel"
                        aria-labelledby="assigned-tab" tabindex="0">
                        <div class="table-responsive">
                            <table class="table table-striped align-middle">
                                <thead>
                                    <tr>
                                        <th>Customer</th>
                                        <th>Coupon</th>
                                        <th>Coupon For</th>
                                        <th>Discount</th>
                                        <th>Validity</th>
                                        <th>Used</th>
                                        <th>Usable</th>
                                        <th>Assigned At</th>
                                        <th>Last Used</th>
                                    </tr>
                                </thead>
                                <tbody id="assignedCouponsBody">
                                    <tr><td colspan="9" class="text-center text-muted">Loading assigned coupons for all customers...</td></tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <div class="tab-pane fade" id="used-pane" role="tabpanel"
                        aria-labelledby="used-tab" tabindex="0">
                        <div class="table-responsive">
                            <table class="table table-striped align-middle">
                                <thead>
                                    <tr>
                                        <th>Customer</th>
                                        <th>Coupon</th>
                                        <th>Discount</th>
                                        <th>Station</th>
                                        <th>Original Amount</th>
                                        <th>Discount Amount</th>
                                        <th>Paid Amount</th>
                                        <th>Used At</th>
                                    </tr>
                                </thead>
                                <tbody id="usedCouponsBody">
                                    <tr><td colspan="8" class="text-center text-muted">Open this tab to load used coupons for all customers.</td></tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@section('js')
<script src="{{ asset('assets/libs/choices.js/public/assets/scripts/choices.min.js') }}"></script>
<script>
    const customerCouponReportOptionsUrl = "{{ url('/api/loyalty/coupons-used/options') }}";
    const customerCouponReportDataUrl = "{{ url('/api/loyalty/coupons-used/data') }}";
    const reportFilters = document.getElementById('couponReportFilters');
    const customerSelect = document.getElementById('reportCustomer');
    const fromInput = document.getElementById('reportFrom');
    const toInput = document.getElementById('reportTo');
    const applyButton = document.getElementById('applyReportFilters');
    const resetButton = document.getElementById('resetReportFilters');
    const reportMessage = document.getElementById('reportMessage');
    const assignedCouponsBody = document.getElementById('assignedCouponsBody');
    const usedCouponsBody = document.getElementById('usedCouponsBody');
    const csrfToken = document.querySelector('meta[name="csrf-token"]').content;
    let customerChoices = null;
    let activeReportType = 'assigned';

    function showReportMessage(message, type) {
        reportMessage.textContent = message;
        reportMessage.className = `alert alert-${type}`;
    }

    function clearReportMessage() {
        reportMessage.className = 'alert d-none';
        reportMessage.textContent = '';
    }

    function appendCell(row, value) {
        const cell = document.createElement('td');
        cell.textContent = value === null || value === undefined || value === '' ? '—' : String(value);
        row.appendChild(cell);
    }

    function formatMoney(value) {
        if (value === null || value === undefined || value === '') {
            return '—';
        }
        const amount = Number(value);
        return Number.isFinite(amount) ? `Rs. ${amount.toFixed(2)}` : '—';
    }

    function formatDiscount(value, type) {
        if (value === null || value === undefined || value === '') {
            return '—';
        }
        return type === 'percent' ? `${Number(value)}%` : formatMoney(value);
    }

    function formatDate(value) {
        return value ? String(value).replace('T', ' ').slice(0, 19) : '—';
    }

    function couponForLabel(value) {
        return value === 'referall' ? 'Referral' : value;
    }

    function renderEmptyRow(tableBody, columnCount, message) {
        const row = document.createElement('tr');
        const cell = document.createElement('td');
        cell.colSpan = columnCount;
        cell.className = 'text-center text-muted';
        cell.textContent = message;
        row.appendChild(cell);
        tableBody.replaceChildren(row);
    }

    function renderAssignedCoupons(coupons) {
        assignedCouponsBody.replaceChildren();
        if (coupons.length === 0) {
            renderEmptyRow(assignedCouponsBody, 9, 'No assigned coupons found for these filters.');
            return;
        }

        coupons.forEach(coupon => {
            const row = document.createElement('tr');
            appendCell(row, `${coupon.customer_name} (ID: ${coupon.customer_id})`);
            appendCell(row, coupon.name);
            appendCell(row, couponForLabel(coupon.coupon_for));
            appendCell(row, formatDiscount(coupon.value, coupon.coupon_type));
            appendCell(row, `${coupon.valid_from || '—'} – ${coupon.valid_to || '—'}`);
            appendCell(row, coupon.is_used ? 'Yes' : 'No');
            appendCell(row, coupon.usable ? 'Yes' : 'No');
            appendCell(row, formatDate(coupon.assigned_at));
            appendCell(row, formatDate(coupon.last_used_at));
            assignedCouponsBody.appendChild(row);
        });
    }

    function renderUsedCoupons(coupons) {
        usedCouponsBody.replaceChildren();
        if (coupons.length === 0) {
            renderEmptyRow(usedCouponsBody, 8, 'No used coupons found for these filters.');
            return;
        }

        coupons.forEach(coupon => {
            const row = document.createElement('tr');
            const station = [coupon.station_name, coupon.station_address, coupon.station_city]
                .filter(Boolean)
                .join(', ');
            appendCell(row, `${coupon.customer_name} (ID: ${coupon.customer_id})`);
            appendCell(row, coupon.coupon_name);
            appendCell(row, formatDiscount(coupon.coupon_value, coupon.coupon_type));
            appendCell(row, station);
            appendCell(row, formatMoney(coupon.original_amount));
            appendCell(row, formatMoney(coupon.discount_amount));
            appendCell(row, formatMoney(coupon.paid_amount));
            appendCell(row, formatDate(coupon.used_at));
            usedCouponsBody.appendChild(row);
        });
    }

    async function readJson(response) {
        const result = await response.json();
        if (!response.ok) {
            throw new Error(result.message || 'Could not load customer coupon history.');
        }
        return result;
    }

    async function loadCustomers() {
        const response = await fetch(customerCouponReportOptionsUrl, {
            headers: { 'Accept': 'application/json' },
            credentials: 'same-origin'
        });
        const result = await readJson(response);
        result.data.forEach(customer => {
            customerSelect.add(new Option(
                `${customer.name} (ID: ${customer.id}) - ${customer.phone || 'No phone'}`,
                customer.id
            ));
        });
        customerSelect.disabled = result.data.length === 0;
        customerChoices = new Choices(customerSelect, {
            searchEnabled: true,
            shouldSort: false,
            itemSelectText: '',
            placeholderValue: 'All Customers'
        });
        applyButton.disabled = false;
        if (result.data.length === 0) {
            showReportMessage('No customers are available.', 'info');
        }
        await loadCouponReport();
    }

    async function loadCouponReport() {
        const customerId = customerSelect.value;
        clearReportMessage();
        applyButton.disabled = true;
        const activeBody = activeReportType === 'assigned' ? assignedCouponsBody : usedCouponsBody;
        const columnCount = activeReportType === 'assigned' ? 9 : 8;
        renderEmptyRow(activeBody, columnCount, 'Loading coupon history...');

        try {
            const response = await fetch(customerCouponReportDataUrl, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                },
                credentials: 'same-origin',
                body: JSON.stringify({
                    report_type: activeReportType,
                    customer_id: customerId || null,
                    from: fromInput.value || null,
                    to: toInput.value || null
                })
            });
            const result = await readJson(response);
            if (activeReportType === 'assigned') {
                renderAssignedCoupons(result.data);
            } else {
                renderUsedCoupons(result.data);
            }
        } catch (error) {
            renderEmptyRow(activeBody, columnCount, 'Could not load coupon history.');
            showReportMessage(error.message, 'danger');
        } finally {
            applyButton.disabled = false;
        }
    }

    reportFilters.addEventListener('submit', event => {
        event.preventDefault();
        loadCouponReport();
    });

    customerSelect.addEventListener('change', () => {
        applyButton.disabled = false;
    });

    document.getElementById('assigned-tab').addEventListener('shown.bs.tab', () => {
        activeReportType = 'assigned';
        loadCouponReport();
    });

    document.getElementById('used-tab').addEventListener('shown.bs.tab', () => {
        activeReportType = 'used';
        loadCouponReport();
    });

    resetButton.addEventListener('click', () => {
        customerChoices.removeActiveItems();
        fromInput.value = '';
        toInput.value = '';
        applyButton.disabled = false;
        clearReportMessage();
        loadCouponReport();
    });

    loadCustomers().catch(error => {
        showReportMessage(error.message, 'danger');
    });
</script>
@endsection

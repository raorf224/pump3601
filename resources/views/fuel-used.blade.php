@extends('partials.layouts.master')

@section('title', 'Fuel Coupons | ' . Auth::user()->full_name)
@section('title-sub', 'Loyalty')
@section('pagetitle', 'Fuel Coupons')

@section('css')
<link rel="stylesheet" href="{{ asset('assets/libs/choices.js/public/assets/styles/choices.min.css') }}">
@endsection

@section('content')
<div id="layout-wrapper">
    <div class="container-fluid mt-4">
        <div id="fuelReportMessage" class="alert d-none" role="alert"></div>

        <div class="card mb-4">
            <div class="card-header">
                <h5 class="mb-0">Fuel Coupon History</h5>
            </div>
            <div class="card-body">
                <form id="fuelReportFilters" class="row g-3 align-items-end">
                    <div class="col-lg-5">
                        <label for="fuelReportCustomer" class="form-label">Customer</label>
                        <select id="fuelReportCustomer" class="form-select">
                            <option value="">All Customers</option>
                        </select>
                    </div>
                    <div class="col-lg-2 col-md-4">
                        <label for="fuelReportFrom" class="form-label">From</label>
                        <input id="fuelReportFrom" type="date" class="form-control">
                    </div>
                    <div class="col-lg-2 col-md-4">
                        <label for="fuelReportTo" class="form-label">To</label>
                        <input id="fuelReportTo" type="date" class="form-control">
                    </div>
                    <div class="col-lg-3 col-md-4 d-flex gap-2">
                        <button id="applyFuelReportFilters" type="submit" class="btn btn-primary flex-grow-1" disabled>
                            <i class="bi bi-funnel me-1"></i>Apply Filters
                        </button>
                        <button id="resetFuelReportFilters" type="button" class="btn btn-outline-secondary">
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
                        <button class="nav-link active" id="fuel-assigned-tab" data-bs-toggle="tab"
                            data-bs-target="#fuel-assigned-pane" type="button" role="tab"
                            aria-controls="fuel-assigned-pane" aria-selected="true">
                            Fuel Coupons Assigned
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="fuel-used-tab" data-bs-toggle="tab"
                            data-bs-target="#fuel-used-pane" type="button" role="tab"
                            aria-controls="fuel-used-pane" aria-selected="false">
                            Fuel Coupons Used So Far
                        </button>
                    </li>
                </ul>
            </div>
            <div class="card-body">
                <div class="tab-content">
                    <div class="tab-pane fade show active" id="fuel-assigned-pane" role="tabpanel"
                        aria-labelledby="fuel-assigned-tab" tabindex="0">
                        <div class="table-responsive">
                            <table class="table table-striped align-middle">
                                <thead>
                                    <tr>
                                        <th>Customer</th>
                                        <th>Discount Quantity</th>
                                        <th>Discount per Liter</th>
                                        <th>Quantity Assigned</th>
                                        <th>Quantity Used</th>
                                        <th>Remaining</th>
                                        <th>Status</th>
                                        <th>Assigned At</th>
                                    </tr>
                                </thead>
                                <tbody id="fuelAssignedBody">
                                    <tr><td colspan="8" class="text-center text-muted">Loading fuel assignments for all customers...</td></tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <div class="tab-pane fade" id="fuel-used-pane" role="tabpanel"
                        aria-labelledby="fuel-used-tab" tabindex="0">
                        <div class="table-responsive">
                            <table class="table table-striped align-middle">
                                <thead>
                                    <tr>
                                        <th>Customer</th>
                                        <th>Product</th>
                                        <th>Product ID</th>
                                        <th>Liters Consumed</th>
                                        <th>Used At</th>
                                    </tr>
                                </thead>
                                <tbody id="fuelUsedBody">
                                    <tr><td colspan="5" class="text-center text-muted">Open this tab to load fuel usage for all customers.</td></tr>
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
    const fuelReportOptionsUrl = "{{ url('/api/loyalty/coupons-used/options') }}";
    const fuelReportDataUrl = "{{ url('/api/loyalty/fuel-used/data') }}";
    const fuelReportFilters = document.getElementById('fuelReportFilters');
    const fuelCustomerSelect = document.getElementById('fuelReportCustomer');
    const fuelFromInput = document.getElementById('fuelReportFrom');
    const fuelToInput = document.getElementById('fuelReportTo');
    const fuelApplyButton = document.getElementById('applyFuelReportFilters');
    const fuelResetButton = document.getElementById('resetFuelReportFilters');
    const fuelReportMessage = document.getElementById('fuelReportMessage');
    const fuelAssignedBody = document.getElementById('fuelAssignedBody');
    const fuelUsedBody = document.getElementById('fuelUsedBody');
    const fuelCsrfToken = document.querySelector('meta[name="csrf-token"]').content;
    let fuelCustomerChoices = null;
    let activeFuelReportType = 'assigned';

    function showFuelReportMessage(message, type) {
        fuelReportMessage.textContent = message;
        fuelReportMessage.className = `alert alert-${type}`;
    }

    function clearFuelReportMessage() {
        fuelReportMessage.className = 'alert d-none';
        fuelReportMessage.textContent = '';
    }

    function appendFuelCell(row, value) {
        const cell = document.createElement('td');
        cell.textContent = value === null || value === undefined || value === '' ? '—' : String(value);
        row.appendChild(cell);
    }

    function formatFuelQuantity(value) {
        const quantity = Number(value);
        return Number.isFinite(quantity) ? `${quantity.toFixed(2)} L` : '—';
    }

    function formatFuelDate(value) {
        return value ? String(value).replace('T', ' ').slice(0, 19) : '—';
    }

    function renderFuelEmptyRow(tableBody, columnCount, message) {
        const row = document.createElement('tr');
        const cell = document.createElement('td');
        cell.colSpan = columnCount;
        cell.className = 'text-center text-muted';
        cell.textContent = message;
        row.appendChild(cell);
        tableBody.replaceChildren(row);
    }

    function renderFuelAssignments(assignments) {
        fuelAssignedBody.replaceChildren();
        if (assignments.length === 0) {
            renderFuelEmptyRow(fuelAssignedBody, 8, 'No fuel coupon assignments found for these filters.');
            return;
        }

        assignments.forEach(assignment => {
            const row = document.createElement('tr');
            appendFuelCell(row, `${assignment.customer_name} (ID: ${assignment.customer_id})`);
            appendFuelCell(row, formatFuelQuantity(assignment.discountqty));
            appendFuelCell(row, `Rs. ${Number(assignment.discount_rate_per_liter).toFixed(2)}`);
            appendFuelCell(row, formatFuelQuantity(assignment.qty_assigned));
            appendFuelCell(row, formatFuelQuantity(assignment.qty_used));
            appendFuelCell(
                row,
                formatFuelQuantity(Number(assignment.qty_assigned) - Number(assignment.qty_used))
            );
            appendFuelCell(row, assignment.discount_status);
            appendFuelCell(row, formatFuelDate(assignment.assigned_at));
            fuelAssignedBody.appendChild(row);
        });
    }

    function renderFuelUsage(usages) {
        fuelUsedBody.replaceChildren();
        if (usages.length === 0) {
            renderFuelEmptyRow(fuelUsedBody, 5, 'No fuel usage found for these filters.');
            return;
        }

        usages.forEach(usage => {
            const row = document.createElement('tr');
            appendFuelCell(row, `${usage.customer_name} (ID: ${usage.customer_id})`);
            appendFuelCell(row, usage.product_name || `Product ${usage.product_id}`);
            appendFuelCell(row, usage.product_id);
            appendFuelCell(row, formatFuelQuantity(usage.liters_consumed));
            appendFuelCell(row, formatFuelDate(usage.used_at));
            fuelUsedBody.appendChild(row);
        });
    }

    async function readFuelJson(response) {
        const result = await response.json();
        if (!response.ok) {
            throw new Error(result.message || 'Could not load fuel coupon history.');
        }
        return result;
    }

    async function loadFuelCustomers() {
        const response = await fetch(fuelReportOptionsUrl, {
            headers: { 'Accept': 'application/json' },
            credentials: 'same-origin'
        });
        const result = await readFuelJson(response);
        result.data.forEach(customer => {
            fuelCustomerSelect.add(new Option(
                `${customer.name} (ID: ${customer.id}) - ${customer.phone || 'No phone'}`,
                customer.id
            ));
        });
        fuelCustomerSelect.disabled = result.data.length === 0;
        fuelCustomerChoices = new Choices(fuelCustomerSelect, {
            searchEnabled: true,
            shouldSort: false,
            itemSelectText: '',
            placeholderValue: 'All Customers'
        });
        fuelApplyButton.disabled = false;
        if (result.data.length === 0) {
            showFuelReportMessage('No customers are available.', 'info');
        }
        await loadFuelReport();
    }

    async function loadFuelReport() {
        const activeBody = activeFuelReportType === 'assigned' ? fuelAssignedBody : fuelUsedBody;
        const columnCount = activeFuelReportType === 'assigned' ? 8 : 5;
        clearFuelReportMessage();
        fuelApplyButton.disabled = true;
        renderFuelEmptyRow(activeBody, columnCount, 'Loading fuel history...');

        try {
            const response = await fetch(fuelReportDataUrl, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': fuelCsrfToken
                },
                credentials: 'same-origin',
                body: JSON.stringify({
                    report_type: activeFuelReportType,
                    customer_id: fuelCustomerSelect.value || null,
                    from: fuelFromInput.value || null,
                    to: fuelToInput.value || null
                })
            });
            const result = await readFuelJson(response);
            if (activeFuelReportType === 'assigned') {
                renderFuelAssignments(result.data);
            } else {
                renderFuelUsage(result.data);
            }
        } catch (error) {
            renderFuelEmptyRow(activeBody, columnCount, 'Could not load fuel history.');
            showFuelReportMessage(error.message, 'danger');
        } finally {
            fuelApplyButton.disabled = false;
        }
    }

    fuelReportFilters.addEventListener('submit', event => {
        event.preventDefault();
        loadFuelReport();
    });

    fuelCustomerSelect.addEventListener('change', () => {
        fuelApplyButton.disabled = false;
    });

    document.getElementById('fuel-assigned-tab').addEventListener('shown.bs.tab', () => {
        activeFuelReportType = 'assigned';
        loadFuelReport();
    });

    document.getElementById('fuel-used-tab').addEventListener('shown.bs.tab', () => {
        activeFuelReportType = 'used';
        loadFuelReport();
    });

    fuelResetButton.addEventListener('click', () => {
        fuelCustomerChoices.removeActiveItems();
        fuelFromInput.value = '';
        fuelToInput.value = '';
        fuelApplyButton.disabled = false;
        clearFuelReportMessage();
        loadFuelReport();
    });

    loadFuelCustomers().catch(error => {
        showFuelReportMessage(error.message, 'danger');
    });
</script>
@endsection

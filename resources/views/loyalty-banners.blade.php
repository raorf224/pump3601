@extends('partials.layouts.master')

@section('title', 'Loyalty Banners | ' . Auth::user()->full_name)
@section('title-sub', 'Loyalty')
@section('pagetitle', 'Banners')

@section('content')
<div id="layout-wrapper">
    <div class="container-fluid mt-4">
        <div id="bannerMessage" class="alert d-none" role="alert"></div>

        <div class="row g-4">
            <div id="bannerCreateSection" class="col-lg-4 d-none">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">Add Banner</h5>
                    </div>
                    <div class="card-body">
                        <form id="bannerForm">
                            <div class="mb-3">
                                <label for="bannerImage" class="form-label">Banner image</label>
                                <input id="bannerImage" name="image" type="file" accept="image/jpeg,image/png,image/webp"
                                    class="form-control" required>
                                <div class="form-text">JPG, PNG, or WebP; maximum 5 MB.</div>
                            </div>

                            <div class="mb-3">
                                <label for="bannerStatus" class="form-label">Status</label>
                                <select id="bannerStatus" name="status" class="form-select" required>
                                    <option value="active">Active</option>
                                    <option value="inactive">Inactive</option>
                                </select>
                            </div>

                            <div id="bannerPreviewContainer" class="mb-3 d-none">
                                <img id="bannerPreview" class="img-fluid rounded border" alt="Selected banner preview"
                                    style="max-height: 180px;">
                            </div>

                            <button id="bannerSubmitButton" type="submit" class="btn btn-primary">
                                <i class="bi bi-upload me-1"></i>Upload Banner
                            </button>
                        </form>
                    </div>
                </div>
            </div>

            <div id="bannerListSection" class="col-lg-12">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">Loyalty Banners</h5>
                    </div>
                    <div class="card-body table-responsive">
                        <table class="table table-striped align-middle">
                            <thead>
                                <tr>
                                    <th>Preview</th>
                                    <th>Status</th>
                                    <th>Created</th>
                                </tr>
                            </thead>
                            <tbody id="bannersTableBody">
                                <tr><td colspan="3" class="text-center text-muted">Loading banners...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@section('js')
<script>
    const bannersApiUrl = "{{ url('/api/loyalty/banners') }}";
    const bannersManageApiUrl = `${bannersApiUrl}/manage`;
    const bannersTableBody = document.getElementById('bannersTableBody');
    const bannerMessage = document.getElementById('bannerMessage');
    const bannerForm = document.getElementById('bannerForm');
    const bannerCreateSection = document.getElementById('bannerCreateSection');
    const bannerListSection = document.getElementById('bannerListSection');
    const bannerPermissions = { canCreate: false, canUpdate: false };

    function showBannerMessage(message, type) {
        bannerMessage.textContent = message;
        bannerMessage.className = `alert alert-${type}`;
    }

    function appendCell(row, value) {
        const cell = document.createElement('td');
        cell.textContent = value ?? '';
        row.appendChild(cell);
        return cell;
    }

    async function readBannerResponse(response) {
        const result = await response.json();
        if (!response.ok) {
            throw new Error(result.message || 'Banner request failed.');
        }
        return result;
    }

    function renderBanners(banners) {
        bannersTableBody.replaceChildren();
        if (banners.length === 0) {
            const row = document.createElement('tr');
            const cell = appendCell(row, 'No banners have been uploaded.');
            cell.colSpan = 3;
            cell.className = 'text-center text-muted';
            bannersTableBody.appendChild(row);
            return;
        }

        banners.forEach(banner => {
            const row = document.createElement('tr');
            const previewCell = document.createElement('td');
            const image = document.createElement('img');
            image.src = banner.image_url;
            image.alt = 'Loyalty banner';
            image.className = 'img-thumbnail';
            image.style.maxWidth = '220px';
            image.style.maxHeight = '100px';
            previewCell.appendChild(image);
            row.appendChild(previewCell);

            const statusCell = document.createElement('td');
            if (bannerPermissions.canUpdate) {
                const control = document.createElement('div');
                control.className = 'form-check form-switch d-flex align-items-center gap-2 mb-0';
                const toggle = document.createElement('input');
                toggle.type = 'checkbox';
                toggle.className = 'form-check-input m-0';
                toggle.role = 'switch';
                toggle.checked = banner.status === 'active';
                toggle.setAttribute('aria-label', `Set banner ${banner.id} status`);
                const label = document.createElement('span');
                label.textContent = banner.status.charAt(0).toUpperCase() + banner.status.slice(1);

                toggle.addEventListener('change', async () => {
                    const oldStatus = banner.status;
                    const newStatus = toggle.checked ? 'active' : 'inactive';
                    toggle.disabled = true;
                    try {
                        const response = await fetch(`${bannersApiUrl}/${banner.id}/status`, {
                            method: 'PATCH',
                            headers: {
                                'Accept': 'application/json',
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                            },
                            credentials: 'same-origin',
                            body: JSON.stringify({ status: newStatus })
                        });
                        const result = await readBannerResponse(response);
                        banner.status = newStatus;
                        label.textContent = newStatus.charAt(0).toUpperCase() + newStatus.slice(1);
                        showBannerMessage(result.message, 'success');
                    } catch (error) {
                        toggle.checked = oldStatus === 'active';
                        showBannerMessage(error.message, 'danger');
                    } finally {
                        toggle.disabled = false;
                    }
                });

                control.append(toggle, label);
                statusCell.appendChild(control);
            } else {
                const badge = document.createElement('span');
                badge.className = `badge bg-${banner.status === 'active' ? 'success' : 'secondary'}`;
                badge.textContent = banner.status.charAt(0).toUpperCase() + banner.status.slice(1);
                statusCell.appendChild(badge);
            }
            row.appendChild(statusCell);

            appendCell(row, banner.created_at || '');
            bannersTableBody.appendChild(row);
        });
    }

    async function loadBanners() {
        try {
            const response = await fetch(bannersManageApiUrl, {
                headers: { 'Accept': 'application/json' },
                credentials: 'same-origin'
            });
            const result = await readBannerResponse(response);
            bannerPermissions.canCreate = result.can_create === true;
            bannerPermissions.canUpdate = result.can_update === true;
            bannerCreateSection.classList.toggle('d-none', !bannerPermissions.canCreate);
            bannerListSection.className = bannerPermissions.canCreate ? 'col-lg-8' : 'col-lg-12';
            renderBanners(result.data);
        } catch (error) {
            bannersTableBody.replaceChildren();
            const row = document.createElement('tr');
            const cell = appendCell(row, error.message);
            cell.colSpan = 3;
            cell.className = 'text-center text-danger';
            bannersTableBody.appendChild(row);
        }
    }

    bannerForm.addEventListener('submit', async event => {
        event.preventDefault();
        const submitButton = document.getElementById('bannerSubmitButton');
        submitButton.disabled = true;
        try {
            const response = await fetch(bannersApiUrl, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                },
                credentials: 'same-origin',
                body: new FormData(bannerForm)
            });
            const result = await readBannerResponse(response);
            bannerForm.reset();
            document.getElementById('bannerPreviewContainer').classList.add('d-none');
            showBannerMessage(result.message, 'success');
            await loadBanners();
        } catch (error) {
            showBannerMessage(error.message, 'danger');
        } finally {
            submitButton.disabled = false;
        }
    });

    document.getElementById('bannerImage').addEventListener('change', event => {
        const file = event.currentTarget.files[0];
        const previewContainer = document.getElementById('bannerPreviewContainer');
        if (!file) {
            previewContainer.classList.add('d-none');
            return;
        }
        document.getElementById('bannerPreview').src = URL.createObjectURL(file);
        previewContainer.classList.remove('d-none');
    });

    loadBanners();
</script>
@endsection

@extends('partials.layouts.master')

@section('title', 'Products | ' . Auth::user()->full_name)

@section('title-sub', 'Admin')
@section('pagetitle', 'Products')
@section('css')
<link rel="stylesheet" href="assets/libs/choices.js/public/assets/styles/choices.min.css">
<style>
#productsTable tbody td:last-child,
#productsTable thead th:last-child {
    text-align: center;
}
</style>
@endsection

@section('content')
<div id="layout-wrapper">
    <div class="container-fluid mt-4">

        <!-- Products Table -->
        <div class="col-12">
            <div class="card">
                <div class="card-header d-flex justify-content-between">
                    <h5 class="mb-0 fw-bold">Manage Products</h5>
                    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#productModal"
                        id="add_product">
                        <i class="bi bi-plus-circle"></i> Add Product
                    </button>
                </div>
                <div class="card-body p-0">
                    <div class="table-box table-responsive">
                        <table id="productsTable" class="table text-nowrap align-middle">
                            <thead>
                                <tr>
                                    <th scope="col">S.No</th>
                                    <th scope="col">Category</th>
                                    <th scope="col">Product Name</th>
                                    <th scope="col">Sub-category</th>
                                    <th scope="col">Description</th>
                                    <th scope="col">Unit</th>
                                    <th scope="col">Image</th>
                                    <th scope="col">Created At</th>
                                    <th scope="col">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <!-- Rows will be injected via AJAX -->
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

    </div><!-- End container-fluid -->
</div><!-- End layout-wrapper -->

<!-- Add Product Modal -->
<div class="modal fade" id="productModal" tabindex="-1" aria-labelledby="productModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form id="productForm" class="needs-validation" method="post" enctype="multipart/form-data" novalidate>
            <div class="modal-content shadow-lg border-0">
                <div class="modal-header">
                    <h5 class="modal-title" id="productModalLabel">Create Product</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"
                        aria-label="Close"></button>
                </div>
                <div class="modal-body row g-3">

                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Category</label>
                        <select name="category" id="category" class="form-select" required>
                            <option value="">Select Category</option>
                            <option value="fuel">Fuel</option>
                            <option value="lubricants">Lubricant</option>
                        </select>
                        <div class="invalid-feedback">Please select category</div>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-semibold" for="sub_category">Sub-category (optional)</label>
                        <select name="sub_category" id="sub_category" class="form-select">
                            <option value="">Select sub-category</option>
                            <option value="Petrol Engine Oil">Petrol Engine Oil</option>
                            <option value="Motor Cycle Oil">Motor Cycle Oil</option>
                            <option value="Diesel Engine Oil">Diesel Engine Oil</option>
                            <option value="Diesel Engine Oil SAE 50">Diesel Engine Oil SAE 50</option>
                            <option value="Gear Oil">Gear Oil</option>

                        </select>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-semibold" for="name">Name</label>
                        <input type="text" name="name" id="name" class="form-control" required>
                        <div class="invalid-feedback">Please enter product name</div>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Description</label>
                        <input type="text" name="description" id="description" class="form-control" >
                        <div class="invalid-feedback">Please enter description</div>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Unit</label>
                        <input type="text" name="unit" id="unit" class="form-control"
                            placeholder="e.g. litre, kg, bottle" required>
                        <div class="invalid-feedback">Please enter unit</div>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-semibold" for="image">Product image (optional)</label>
                        <input type="file" name="image" id="image" class="form-control"
                            accept="image/jpeg,image/png,image/webp">
                        <div class="form-text">JPG, PNG, or WEBP; maximum 5 MB. Leave blank to keep the current image.</div>
                        <img id="productImagePreview" class="img-thumbnail mt-2 d-none"
                            alt="Product image preview" style="max-height: 120px;">
                    </div>

                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button id="saveProductButton" type="submit" class="btn btn-primary">Save Product</button>
                </div>
            </div>
        </form>
    </div>
</div>
</main>
@endsection

@section('js')
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css">
<script src="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js"></script>


<script>
let userPermissions;
const productsApiUrl = "{{ url('/api/products') }}";
const createProductUrl = "{{ url('/api/createproducts') }}";
const updateProductUrl = "{{ url('/api/updateproducts') }}";
const productImageBaseUrl = @json(url('/'));

$(document).ready(function() {
    $.get(`/api/getpermissionbyuserid/{{Auth::user()->id}}/{{Auth::user()->role}}`, function(permissions) {
        userPermissions = permissions;
        console.log("Loaded permissions:", userPermissions);

        // ✅ Hide Add button if no create permission
        if (!hasPermission('product_setup', 'create')) {
            $('#add_product').hide();
        }

        // ✅ Load table data after permissions
        loadProducts();

    });

    // ✅ Toast notification function (Fixed)
    function showToast(message, type = 'success') {
        toastr.options = {
            "closeButton": true,
            "progressBar": true,
            "positionClass": "toast-top-right",
            "timeOut": "3000"
        };

        if (type === 'success') toastr.success(message);
        else if (type === 'error') toastr.error(message);
        else if (type === 'warning') toastr.warning(message);
        else toastr.info(message);
    }

    function escapeHtml(value) {
        return String(value == null ? '' : value).replace(/[&<>"']/g, function(character) {
            return {
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#039;'
            }[character];
        });
    }

    function resetProductForm() {
        const form = $('#productForm')[0];
        form.reset();
        delete form.dataset.productId;
        $('#productForm').removeClass('was-validated');
        $('#productModalLabel').text('Create Product');
        $('#saveProductButton').text('Save Product');
        $('#productImagePreview').attr('src', '').addClass('d-none');
    }

    function productImageUrl(filename) {
        const path = String(filename).split('/').map(encodeURIComponent).join('/');
        return `${productImageBaseUrl.replace(/\/$/, '')}/${path}`;
    }

    function getErrorMessage(xhr) {
        const response = xhr.responseJSON;
        if (response && response.errors) {
            const errors = Object.values(response.errors).flat();
            if (errors.length) {
                return errors[0];
            }
        }
        return response && response.message
            ? response.message
            : (xhr.responseText || 'Request failed.');
    }

    $('#add_product').on('click', resetProductForm);

    function loadProducts() {
        $.ajax({
            url: productsApiUrl,
            method: "GET",
            success: function(response) {

                if ($.fn.DataTable.isDataTable('#productsTable')) {
                    $('#productsTable').DataTable().destroy();
                }
                $('#productsTable tbody').empty();

                response.forEach((product, index) => {

                    // ✅ Permission-based buttons
                    let editBtn = hasPermission('product_setup', 'update') ?
                        `<button type="button" class="btn btn-light-primary btn-sm editProduct" data-id="${product.id}">
                            <i class="bi bi-pencil-square"></i>
                       </button>` :
                        '';

                    let deleteBtn = hasPermission('product_setup', 'delete') ?
                        `<button type="button" class="btn btn-light-danger btn-sm deleteProduct" data-id="${product.id}">
                            <i class="ri-delete-bin-line"></i>
                       </button>` :
                        '';
                    const imageCell = product.image
                        ? `<img src="${productImageUrl(product.image)}" alt="Product image" class="img-thumbnail" style="width: 48px; height: 48px; object-fit: cover;">`
                        : '<span class="text-muted">N/A</span>';

                    $('#productsTable tbody').append(`
                    <tr>
                        <td>${index + 1}</td>
                        <td>${escapeHtml(product.category)}</td>
                        <td>${escapeHtml(product.name)}</td>
                        <td>${escapeHtml(product.sub_category || 'N/A')}</td>
                        <td>${escapeHtml(product.description || 'N/A')}</td>
                        <td>${escapeHtml(product.unit)}</td>
                        <td>${imageCell}</td>
                        <td>${escapeHtml(product.created_at)}</td>
                        <td class="text-center">
                            <div class="d-flex justify-content-center gap-1">
                                ${editBtn}
                                ${deleteBtn}
                            </div>
                        </td>
                    </tr>
                `);
                });


                // ✅ Initialize DataTable again
                $('#productsTable').DataTable({
                    responsive: true,
                    dom: 'rtip',
                    lengthChange: false,
                    ordering: false
                });
            },
            error: function() {
                $('#productsTable tbody').html(
                    '<tr><td colspan="9" class="text-center">Failed to load products</td></tr>');
            }
        });
    }


    $('#productForm').submit(function(e) {
        e.preventDefault();
        if (!this.checkValidity()) {
            e.stopPropagation();
            $(this).addClass('was-validated');
            return;
        }

        const form = this;
        const productId = form.dataset.productId;
        const formData = new FormData(form);

        $.ajax({
            url: productId ? `${updateProductUrl}/${encodeURIComponent(productId)}` : createProductUrl,
            method: "POST",
            data: formData,
            contentType: false,
            processData: false,
            success: function() {
                $('#productModal').modal('hide');
                resetProductForm();
                loadProducts();
                showToast(productId ? 'Product updated successfully!' : 'Product created successfully!', 'success');
            },
            error: function(xhr) {
                showToast(getErrorMessage(xhr), 'error');
            }
        });
    });

    $('#image').on('change', function() {
        const file = this.files && this.files[0];
        if (!file) {
            return;
        }

        $('#productImagePreview')
            .attr('src', URL.createObjectURL(file))
            .removeClass('d-none');
    });

    $(document).on('click', '.editProduct', function() {
        const productId = $(this).data('id');
        $.ajax({
            url: `${productsApiUrl}/${encodeURIComponent(productId)}`,
            method: 'GET',
            success: function(product) {
                resetProductForm();
                const form = $('#productForm')[0];
                form.dataset.productId = product.id;
                $('#category').val(product.category);
                $('#sub_category').val(product.sub_category || '');
                $('#name').val(product.name);
                $('#description').val(product.description || '');
                $('#unit').val(product.unit);
                $('#productModalLabel').text('Edit Product');
                $('#saveProductButton').text('Update Product');
                if (product.image) {
                    $('#productImagePreview')
                        .attr('src', productImageUrl(product.image))
                        .removeClass('d-none');
                }
                $('#productModal').modal('show');
            },
            error: function(xhr) {
                showToast(getErrorMessage(xhr), 'error');
            }
        });
    });

    // Delete product
    $(document).on('click', '.deleteProduct', function() {
        let productId = $(this).data('id');

        if (confirm("Are you sure you want to delete this product?")) {
            $.ajax({
                url: `${productsApiUrl}/${encodeURIComponent(productId)}`,
                method: "DELETE",
                success: function() {
                    loadProducts();
                    // ✅ Toast instead of alert
                    showToast("Product deleted successfully!", "success");
                },
                error: function() {
                    showToast("Failed to delete product.", "error");
                }
            });
        }
    });
});

function hasPermission(moduleName, action) {
    const module = userPermissions.find(p => p.name === moduleName);
    if (!module) return false;
    return module[action] == 1;
}
</script>

@endsection
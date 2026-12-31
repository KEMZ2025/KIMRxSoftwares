<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>KIM Rx</title>
    <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font-family: Arial, sans-serif; display: flex; background: #f5f7fb; }

        .content { flex: 1; width: 100%; max-width: 100%; padding: 20px; }
        .topbar {
            background: white;
            padding: 15px;
            border-radius: 14px;
            margin-bottom: 20px;
            box-shadow: 0 12px 30px rgba(15, 23, 42, 0.06);
        }
        .panel {
            background: white;
            padding: 20px;
            border-radius: 16px;
            box-shadow: 0 14px 34px rgba(15, 23, 42, 0.06);
            max-width: 100%;
        }

        .form-row { display: grid; grid-template-columns: repeat(3, minmax(220px, 1fr)); gap: 16px; margin-bottom: 16px; }
        .form-group { display: flex; flex-direction: column; }
        .form-group label { margin-bottom: 8px; font-weight: bold; }
        .form-group input,.form-group select,.form-group textarea { padding: 10px; border: 1px solid #ddd; border-radius: 8px; }
        @if($retailOnly) .retail-only-wholesale { display: none !important; } @endif
        .full { grid-column: 1 / -1; }

        .alert-danger { background: #fdecea; color: #b42318; padding: 12px; border-radius: 8px; margin-bottom: 15px; }
        .supplier-search-wrap { position: relative; }
        .supplier-search { margin-bottom: 8px; }

        .items-table-wrap {
            overflow-x: auto;
            margin-top: 10px;
            max-width: 100%;
            border: 1px solid #e5e7eb;
            border-radius: 14px;
            background: #fff;
        }
        table { width: 100%; border-collapse: collapse; min-width: 1100px; }
        table th, table td { border: 1px solid #ddd; padding: 6px; text-align: left; vertical-align: top; }
        table th { background: #f8f8f8; font-size: 11.5px; white-space: nowrap; }

        .mini-input,.mini-select { width: 100%; padding: 6px 7px; border: 1px solid #ccc; border-radius: 6px; font-size: 12.5px; }
        .stock-box { background: #f1f3f6; border-radius: 6px; padding: 6px 5px; min-width: 60px; text-align: center; font-size: 11.5px; line-height: 1.25; }
        .price-note { font-size: 12px; color: #666; margin-top: 4px; }
        .price-warning { font-size: 12px; color: #b42318; margin-top: 6px; display: none; }
        .free-item-toggle { display:flex; align-items:center; gap:6px; margin-top:6px; font-size:12px; font-weight:600; color:#166534; }
        .free-item-toggle input { width:auto; margin:0; }
        .expiry-warning { font-size: 12px; color: #9a6700; margin-top: 6px; display: none; }
        .expiry-warning.expiry-error { color: #b42318; }
        .product-tools { display: flex; flex-direction: column; gap: 4px; margin-top: 6px; }
        .product-edit-link { color: #3949ab; text-decoration: none; font-size: 12px; }
        .product-edit-link:hover { text-decoration: underline; }
        .locked-price { background: #f7f8fb; color: #555; }
        .row-has-price-conflict td { background: #fff8f6; }
        .row-has-expiry-error td { background: #fff7f5; }
        .input-error { border-color: #b42318 !important; box-shadow: 0 0 0 1px rgba(180,35,24,0.08); }
        .expiry-date-parts {
            display: grid;
            grid-template-columns: 38px auto 38px auto 58px 34px;
            align-items: center;
            gap: 4px;
            min-width: 178px;
        }
        .expiry-date-part {
            width: 100%;
            min-width: 0;
            padding-left: 4px;
            padding-right: 4px;
            text-align: center;
        }
        .expiry-date-separator {
            color: #64748b;
            font-weight: 700;
        }
        .expiry-calendar-input {
            width: 34px;
            min-width: 34px;
            height: 34px;
            padding: 2px;
            color: transparent;
            cursor: pointer;
            overflow: hidden;
        }
        .expiry-calendar-input::-webkit-datetime-edit {
            display: none;
        }
        .expiry-calendar-input::-webkit-calendar-picker-indicator {
            cursor: pointer;
            margin: 0;
            opacity: 1;
        }
        .alert-info { background: #eef4ff; color: #1d4ed8; padding: 12px; border-radius: 8px; margin-bottom: 15px; }
        .alert-warning { background: #fff4db; color: #9a6700; padding: 12px; border-radius: 8px; margin-bottom: 15px; }

        .btn {
            padding: 8px 12px;
            border-radius: 6px;
            color: white;
            text-decoration: none;
            border: none;
            cursor: pointer;
            display: inline-block;
        }

        .btn-save { background: green; }
        .btn-add { background: #1f7a4f; }
        .btn-delete { background: red; }

        .btn-row { margin-top: 12px; display: flex; gap: 10px; flex-wrap: wrap; }
        .total-box { margin-top: 16px; font-size: 16px; font-weight: bold; line-height: 1.8; }
        .muted { color: #666; font-size: 13px; }

        .purchase-items-table .col-product { width: 156px; }
        .purchase-items-table .col-batch { width: 90px; }
        .purchase-items-table .col-expiry { width: 90px; }
        .purchase-items-table .col-stock { width: 64px; }
        .purchase-items-table .col-price { width: 88px; }
        .purchase-items-table .col-qty { width: 74px; }
        .purchase-items-table .col-total { width: 96px; }
        .purchase-items-table .col-action { width: 68px; }

        .purchase-items-table .btn-delete {
            padding: 6px 7px;
            font-size: 11.5px;
            white-space: nowrap;
        }

        .section-heading-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
            margin-top: 18px;
        }
        .section-heading-row h3 {
            margin: 0;
        }
        .label-action-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            margin-bottom: 8px;
        }
        .label-action-row label {
            margin: 0;
        }
        .quick-link-button {
            border: none;
            background: transparent;
            color: #1f7a4f;
            font-weight: 700;
            cursor: pointer;
            padding: 0;
            font-size: 12px;
        }
        .quick-modal-backdrop {
            position: fixed;
            inset: 0;
            z-index: 2200;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 18px;
            background: rgba(15, 23, 42, 0.52);
        }
        .quick-modal-backdrop[hidden] {
            display: none !important;
        }
        .quick-modal {
            width: min(680px, 100%);
            max-height: calc(100vh - 36px);
            overflow-y: auto;
            background: #fff;
            border-radius: 14px;
            box-shadow: 0 30px 70px rgba(15, 23, 42, 0.28);
            padding: 18px;
        }
        .quick-modal-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 14px;
        }
        .quick-modal-header h3 {
            margin: 0;
        }
        .quick-modal-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 12px;
        }
        .quick-modal-grid .full {
            grid-column: 1 / -1;
        }
        .quick-modal-actions {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            flex-wrap: wrap;
            margin-top: 16px;
        }
        .quick-status {
            display: none;
            margin-top: 12px;
            padding: 10px 12px;
            border-radius: 8px;
            font-size: 13px;
            line-height: 1.35;
        }
        .quick-status.error {
            display: block;
            background: #fdecea;
            color: #b42318;
        }
        .quick-status.success {
            display: block;
            background: #e7f6ec;
            color: #1f7a4f;
        }
        .btn-light { background: #64748b; }
        .btn-secondary { background: #3949ab; }

        @media (max-width: 700px) {
            .quick-modal-grid { grid-template-columns: 1fr; }
        }
        @media (max-width: 900px) {
            body { flex-direction: column; }
            .form-row { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
        @include('layouts.sidebar')

    <div class="content" id="mainContent">
        <div class="topbar">
            <h3>Welcome, {{ $user->name }}</h3>
            <p>Client: {{ $clientName }} | Branch: {{ $branchName }}</p>
        </div>

        <div class="panel">
            <h2>Add Purchase</h2>
            <p class="muted">Record a new purchase invoice. You can save partial deliveries directly here.</p>

            <div class="alert-info">
                Each line can now be entered by unit cost or by line total. Tracked-expiry products must have an expiry date, and if the current cost is above {{ $retailOnly ? 'retail' : 'wholesale or retail' }}, that row will be highlighted until you correct the selling price.
            </div>

            @if ($errors->any())
                <div class="alert-danger">
                    <ul style="margin:0; padding-left:18px;">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form method="POST" action="{{ route('purchases.store') }}" id="purchase-form" autocomplete="off">
                @csrf
                @include('partials.inventory-submission')
                @if(session('invoice_review'))
                    <label>
                        <input type="checkbox" style="width:auto" name="confirm_existing_invoice" value="{{ session('invoice_review') }}">
                        I checked the existing invoice and this is a separate purchase.
                    </label>
                @endif

                <div class="form-row">
                    <div class="form-group">
                        <label for="invoice_number">Invoice Number</label>
                        <input type="text" name="invoice_number" id="invoice_number" value="{{ old('invoice_number') }}" placeholder="Enter supplier invoice number" required>
                    </div>

                    <div class="form-group">
                        <label for="purchase_date">Purchase Date</label>
                        <input type="date" name="purchase_date" id="purchase_date" value="{{ old('purchase_date', now()->toDateString()) }}" required>
                    </div>

                    <div class="form-group supplier-search-wrap">
                        <div class="label-action-row">
                            <label for="supplier_id">Supplier</label>
                            <button type="button" class="quick-link-button" onclick="openQuickSupplierModal()">+ Quick Add Supplier</button>
                        </div>

                        @if($enableSupplierSearch ?? false)
                            <input type="text" id="supplier_search" class="supplier-search" placeholder="Search supplier..." oninput="filterSuppliers()">
                        @endif

                        <select name="supplier_id" id="supplier_id" required>
                            <option value="">Select Supplier</option>
                            @foreach($suppliers as $supplier)
                                <option value="{{ $supplier->id }}" {{ old('supplier_id') == $supplier->id ? 'selected' : '' }}>
                                    {{ $supplier->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="payment_type">Payment Type</label>
                        <select name="payment_type" id="payment_type" onchange="calculateTotals()">
                            <option value="cash" {{ old('payment_type') == 'cash' ? 'selected' : '' }}>Cash</option>
                            <option value="credit" {{ old('payment_type', 'credit') == 'credit' ? 'selected' : '' }}>Credit</option>
                            <option value="mixed" {{ old('payment_type') == 'mixed' ? 'selected' : '' }}>Mixed</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="amount_paid">Amount Paid</label>
                        <input type="number" step="0.01" name="amount_paid" id="amount_paid" value="{{ old('amount_paid', 0) }}" oninput="calculateTotals()">
                    </div>

                    <div class="form-group">
                        <label for="due_date">Expected Payment Date</label>
                        <input type="date" name="due_date" id="due_date" value="{{ old('due_date') }}">
                    </div>

                    <div class="form-group full">
                        <label for="notes">Notes</label>
                        <textarea name="notes" id="notes" placeholder="Example: remaining items expected next week, supplier granted credit, damaged box replaced, short-expiry accepted, transport issue, etc.">{{ old('notes') }}</textarea>
                    </div>
                </div>

                <div class="section-heading-row">
                    <h3>Purchase Items</h3>
                    <button type="button" class="btn btn-secondary" onclick="openQuickProductModal()">Quick Add Product</button>
                </div>

                <div class="items-table-wrap">
                    <table class="purchase-items-table">
                        <colgroup>
                            <col class="col-product">
                            <col class="col-batch">
                            <col class="col-expiry">
                            <col class="col-stock">
                            <col class="col-stock">
                            <col class="col-price">
                            <col class="col-price">
                            <col class="col-qty">
                            <col class="col-qty">
                            <col class="col-stock">
                            <col class="col-price">
                            <col class="col-total">
                            <col class="col-action">
                        </colgroup>
                        <thead>
                            <tr>
                                <th>Product *</th>
                                <th>Batch No *</th>
                                <th>Expiry Date</th>
                                <th>Old Stock</th>
                                <th>Last Purchase Price</th>
                                <th>Retail *</th>
                                <th class="retail-only-wholesale">Wholesale *</th>
                                <th>Ordered Qty *</th>
                                <th>Received Now *</th>
                                <th>Remaining</th>
                                <th>Unit Cost *</th>
                                <th>Line Total</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody id="purchase-items-body">
                            <tr class="purchase-row">
                                <td>
                                    <select name="product_id[]" class="mini-select product-select" onchange="fillProductData(this)" required>
                                        <option value="">Select Product</option>
                                        @foreach($products as $product)
                                            <option value="{{ $product->id }}">{{ $product->name }}</option>
                                        @endforeach
                                    </select>
                                    <div class="product-tools">
                                        <a href="#" class="product-edit-link" target="_blank" rel="noopener" style="display:none;">Open product prices in new tab</a>
                                    </div>
                                </td>
                                <td><input type="text" name="batch_number[]" class="mini-input" required></td>
                                <td>
                                    <div class="expiry-date-parts">
                                        <input type="text" class="mini-input expiry-date-part expiry-day" placeholder="DD" maxlength="2" inputmode="numeric" autocomplete="off" oninput="syncExpiryParts(this)" onblur="syncExpiryPartsToHidden(this.closest('.purchase-row'), true); calculateTotals();">
                                        <span class="expiry-date-separator">/</span>
                                        <input type="text" class="mini-input expiry-date-part expiry-month" placeholder="MM" maxlength="2" inputmode="numeric" autocomplete="off" oninput="syncExpiryParts(this)" onblur="syncExpiryPartsToHidden(this.closest('.purchase-row'), true); calculateTotals();">
                                        <span class="expiry-date-separator">/</span>
                                        <input type="text" class="mini-input expiry-date-part expiry-year" placeholder="YYYY" maxlength="4" inputmode="numeric" autocomplete="off" oninput="syncExpiryParts(this)" onblur="syncExpiryPartsToHidden(this.closest('.purchase-row'), true); calculateTotals();">
                                        <input type="date" class="mini-input expiry-calendar-input" onchange="copyExpiryCalendar(this)" title="Pick expiry date from calendar" aria-label="Pick expiry date from calendar">
                                        <input type="hidden" name="expiry_date[]" class="expiry-date">
                                    </div>
                                    <div class="expiry-warning"></div>
                                </td>
                                <td><div class="stock-box old-stock">0.00</div></td>
                                <td><div class="stock-box last-purchase-price">0.00</div></td>
                                <td>
                                    <input type="number" step="0.01" min="0" name="retail_price[]" class="mini-input retail-price locked-price" value="0.00" oninput="calculateTotals()" readonly required>
                                </td>
                                <td class="retail-only-wholesale">
                                    <input type="number" step="0.01" min="0" name="wholesale_price[]" class="mini-input wholesale-price locked-price" value="0.00" oninput="calculateTotals()" readonly required>
                                </td>
                                <td><input type="number" step="0.01" name="ordered_quantity[]" class="mini-input ordered-quantity" value="0" oninput="calculateTotals()" required></td>
                                <td><input type="number" step="0.01" name="received_now_quantity[]" class="mini-input received-now-quantity" value="0" oninput="calculateTotals()" required></td>
                                <td><div class="stock-box remaining-quantity">0.00</div></td>
                                <td>
                                    <input type="hidden" name="cost_entry_mode[]" class="cost-entry-mode" value="unit_cost">
                                    <input type="number" step="0.01" name="unit_cost[]" class="mini-input unit-cost" value="" oninput="updateFromUnitCost(this)" required>
                                    <div class="price-note">Enter unit cost or use line total.</div>
                                    <label class="free-item-toggle"><input type="checkbox" class="free-item-checkbox" onchange="toggleFreeItem(this)"> Free item</label>
                                    <div class="price-warning"></div>
                                </td>
                                <td><input type="number" step="0.01" min="0" name="line_total[]" class="mini-input line-total" value="0" oninput="updateFromLineTotal(this)"></td>
                                <td><button type="button" class="btn btn-delete" onclick="removeRow(this)">Delete</button></td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="btn-row">
                    @if($allowAddOneLine ?? true)
                        <button type="button" class="btn btn-add" onclick="addLine()">Add 1 Line</button>
                    @endif

                    @if($allowAddFiveLines ?? true)
                        <button type="button" class="btn btn-add" onclick="addFiveLines()">Add 5 Lines</button>
                    @endif
                </div>

                <div class="total-box">
                    Grand Total: <span id="grand-total-text">0</span><br>
                    Balance Due: <span id="balance-due-text">0.00</span><br>
                    Payment Status: <span id="payment-status-text">pending</span>
                </div>

                <div id="pricing-guard" class="alert-warning" style="display:none;"></div>

                <div style="margin-top:18px;">
                    <button type="submit" class="btn btn-save" id="save-purchase-button">Save Purchase</button>
                </div>
            </form>
        </div>
    </div>


    <div class="quick-modal-backdrop" id="quick-product-modal" hidden>
        <div class="quick-modal" role="dialog" aria-modal="true" aria-labelledby="quick-product-title">
            <div class="quick-modal-header">
                <h3 id="quick-product-title">Quick Add Product</h3>
                <button type="button" class="btn btn-light" onclick="closeQuickModal('quick-product-modal')">Close</button>
            </div>

            <div class="quick-modal-grid">
                <div class="form-group">
                    <label for="quick_product_name">Product Name *</label>
                    <input type="text" id="quick_product_name" placeholder="Example: Paracetamol Tablets" required>
                </div>
                <div class="form-group">
                    <label for="quick_product_strength">Strength</label>
                    <input type="text" id="quick_product_strength" placeholder="Example: 500mg">
                </div>                <div class="form-group">
                    <div class="label-action-row">
                        <label for="quick_product_category_id">Category</label>
                        <button type="button" class="quick-link-button" onclick="openQuickCategoryModal()">+ Quick Add Category</button>
                    </div>
                    <select id="quick_product_category_id">
                        <option value="">Use Uncategorized</option>
                        @foreach(($quickCategories ?? collect()) as $category)
                            <option value="{{ $category->id }}">{{ $category->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group">
                    <div class="label-action-row">
                        <label for="quick_product_unit_id">Unit</label>
                        <button type="button" class="quick-link-button" onclick="openQuickUnitModal()">+ Quick Add Unit</button>
                    </div>
                    <select id="quick_product_unit_id">
                        <option value="">Use Unit</option>
                        @foreach(($quickUnits ?? collect()) as $unit)
                            <option value="{{ $unit->id }}">{{ $unit->name }}</option>
                        @endforeach
                    </select>
                </div>


                <div class="form-group">
                    <label for="quick_product_retail_price">Retail Price *</label>
                    <input type="number" step="0.01" min="0" id="quick_product_retail_price" value="0" required>
                </div>
                <div class="form-group retail-only-wholesale">
                    <label for="quick_product_wholesale_price">Wholesale Price *</label>
                    <input type="number" step="0.01" min="0" id="quick_product_wholesale_price" value="0" required>
                </div>
                <div class="form-group">
                    <label for="quick_product_barcode">Barcode</label>
                    <input type="text" id="quick_product_barcode">
                </div>
                <div class="form-group">
                    <label for="quick_product_expiry_alert_days">Expiry Alert Days</label>
                    <input type="number" min="1" max="3650" id="quick_product_expiry_alert_days" value="90">
                </div>
                <div class="form-group">
                    <label>
                        <input type="checkbox" id="quick_product_track_expiry" checked>
                        Track expiry for this medicine
                    </label>
                </div>
                <div class="form-group full">
                    <label for="quick_product_description">Notes</label>
                    <textarea id="quick_product_description" rows="2" placeholder="Optional product notes"></textarea>
                </div>
            </div>

            <div class="quick-status" id="quick-product-status"></div>

            <div class="quick-modal-actions">
                <button type="button" class="btn btn-light" onclick="closeQuickModal('quick-product-modal')">Cancel</button>
                <button type="button" class="btn btn-save" id="quick-product-save-button" onclick="saveQuickProduct()">Save Product</button>
            </div>
        </div>
    </div>
    <div class="quick-modal-backdrop" id="quick-category-modal" hidden>
        <div class="quick-modal" role="dialog" aria-modal="true" aria-labelledby="quick-category-title">
            <div class="quick-modal-header">
                <h3 id="quick-category-title">Quick Add Category</h3>
                <button type="button" class="btn btn-light" onclick="closeQuickModal('quick-category-modal')">Close</button>
            </div>

            <div class="quick-modal-grid">
                <div class="form-group">
                    <label for="quick_category_name">Category Name *</label>
                    <input type="text" id="quick_category_name" placeholder="Example: Tablets" required>
                </div>
                <div class="form-group full">
                    <label for="quick_category_description">Description</label>
                    <textarea id="quick_category_description" rows="2" placeholder="Optional category notes"></textarea>
                </div>
            </div>

            <div class="quick-status" id="quick-category-status"></div>

            <div class="quick-modal-actions">
                <button type="button" class="btn btn-light" onclick="closeQuickModal('quick-category-modal')">Cancel</button>
                <button type="button" class="btn btn-save" id="quick-category-save-button" onclick="saveQuickCategory()">Save Category</button>
            </div>
        </div>
    </div>
    <div class="quick-modal-backdrop" id="quick-unit-modal" hidden>
        <div class="quick-modal" role="dialog" aria-modal="true" aria-labelledby="quick-unit-title">
            <div class="quick-modal-header">
                <h3 id="quick-unit-title">Quick Add Unit</h3>
                <button type="button" class="btn btn-light" onclick="closeQuickModal('quick-unit-modal')">Close</button>
            </div>

            <div class="quick-modal-grid">
                <div class="form-group">
                    <label for="quick_unit_name">Unit Name *</label>
                    <input type="text" id="quick_unit_name" placeholder="Example: Bottle" required>
                </div>
                <div class="form-group full">
                    <label for="quick_unit_description">Description</label>
                    <textarea id="quick_unit_description" rows="2" placeholder="Optional unit notes"></textarea>
                </div>
            </div>

            <div class="quick-status" id="quick-unit-status"></div>

            <div class="quick-modal-actions">
                <button type="button" class="btn btn-light" onclick="closeQuickModal('quick-unit-modal')">Cancel</button>
                <button type="button" class="btn btn-save" id="quick-unit-save-button" onclick="saveQuickUnit()">Save Unit</button>
            </div>
        </div>
    </div>
    <div class="quick-modal-backdrop" id="quick-supplier-modal" hidden>
        <div class="quick-modal" role="dialog" aria-modal="true" aria-labelledby="quick-supplier-title">
            <div class="quick-modal-header">
                <h3 id="quick-supplier-title">Quick Add Supplier</h3>
                <button type="button" class="btn btn-light" onclick="closeQuickModal('quick-supplier-modal')">Close</button>
            </div>

            <div class="quick-modal-grid">
                <div class="form-group">
                    <label for="quick_supplier_name">Supplier Name *</label>
                    <input type="text" id="quick_supplier_name" required>
                </div>
                <div class="form-group">
                    <label for="quick_supplier_contact">Contact Person</label>
                    <input type="text" id="quick_supplier_contact">
                </div>
                <div class="form-group">
                    <label for="quick_supplier_phone">Phone</label>
                    <input type="text" id="quick_supplier_phone">
                </div>
                <div class="form-group">
                    <label for="quick_supplier_email">Email</label>
                    <input type="email" id="quick_supplier_email">
                </div>
                <div class="form-group full">
                    <label for="quick_supplier_address">Address</label>
                    <textarea id="quick_supplier_address" rows="2"></textarea>
                </div>
            </div>

            <div class="quick-status" id="quick-supplier-status"></div>

            <div class="quick-modal-actions">
                <button type="button" class="btn btn-light" onclick="closeQuickModal('quick-supplier-modal')">Cancel</button>
                <button type="button" class="btn btn-save" id="quick-supplier-save-button" onclick="saveQuickSupplier()">Save Supplier</button>
            </div>
        </div>
    </div>
    <template id="purchase-row-template">
        <tr class="purchase-row">
            <td>
                <select name="product_id[]" class="mini-select product-select" onchange="fillProductData(this)" required>
                    <option value="">Select Product</option>
                    @foreach($products as $product)
                        <option value="{{ $product->id }}">{{ $product->name }}</option>
                    @endforeach
                </select>
                <div class="product-tools">
                    <a href="#" class="product-edit-link" target="_blank" rel="noopener" style="display:none;">Open product prices in new tab</a>
                </div>
            </td>
            <td><input type="text" name="batch_number[]" class="mini-input" required></td>
            <td>
                <div class="expiry-date-parts">
                                        <input type="text" class="mini-input expiry-date-part expiry-day" placeholder="DD" maxlength="2" inputmode="numeric" autocomplete="off" oninput="syncExpiryParts(this)" onblur="syncExpiryPartsToHidden(this.closest('.purchase-row'), true); calculateTotals();">
                                        <span class="expiry-date-separator">/</span>
                                        <input type="text" class="mini-input expiry-date-part expiry-month" placeholder="MM" maxlength="2" inputmode="numeric" autocomplete="off" oninput="syncExpiryParts(this)" onblur="syncExpiryPartsToHidden(this.closest('.purchase-row'), true); calculateTotals();">
                                        <span class="expiry-date-separator">/</span>
                                        <input type="text" class="mini-input expiry-date-part expiry-year" placeholder="YYYY" maxlength="4" inputmode="numeric" autocomplete="off" oninput="syncExpiryParts(this)" onblur="syncExpiryPartsToHidden(this.closest('.purchase-row'), true); calculateTotals();">
                                        <input type="date" class="mini-input expiry-calendar-input" onchange="copyExpiryCalendar(this)" title="Pick expiry date from calendar" aria-label="Pick expiry date from calendar">
                                        <input type="hidden" name="expiry_date[]" class="expiry-date">
                                    </div>
                <div class="expiry-warning"></div>
            </td>
            <td><div class="stock-box old-stock">0.00</div></td>
            <td><div class="stock-box last-purchase-price">0.00</div></td>
            <td>
                <input type="number" step="0.01" min="0" name="retail_price[]" class="mini-input retail-price locked-price" value="0.00" oninput="calculateTotals()" readonly required>
            </td>
            <td class="retail-only-wholesale">
                <input type="number" step="0.01" min="0" name="wholesale_price[]" class="mini-input wholesale-price locked-price" value="0.00" oninput="calculateTotals()" readonly required>
            </td>
            <td><input type="number" step="0.01" name="ordered_quantity[]" class="mini-input ordered-quantity" value="0" oninput="calculateTotals()" required></td>
            <td><input type="number" step="0.01" name="received_now_quantity[]" class="mini-input received-now-quantity" value="0" oninput="calculateTotals()" required></td>
            <td><div class="stock-box remaining-quantity">0.00</div></td>
            <td>
                <input type="hidden" name="cost_entry_mode[]" class="cost-entry-mode" value="unit_cost">
                <input type="number" step="0.01" name="unit_cost[]" class="mini-input unit-cost" value="" oninput="updateFromUnitCost(this)" required>
                <div class="price-note">Enter unit cost or use line total.</div>
                <label class="free-item-toggle"><input type="checkbox" class="free-item-checkbox" onchange="toggleFreeItem(this)"> Free item</label>
                <div class="price-warning"></div>
            </td>
            <td><input type="number" step="0.01" min="0" name="line_total[]" class="mini-input line-total" value="0" oninput="updateFromLineTotal(this)"></td>
            <td><button type="button" class="btn btn-delete" onclick="removeRow(this)">Delete</button></td>
        </tr>
    </template>

    <script>
        const retailOnly = @json($retailOnly);
        const recoveredPurchaseFields = {
            product_id: @json(old('product_id', [])),
            batch_number: @json(old('batch_number', [])),
            expiry_date: @json(old('expiry_date', [])),
            retail_price: @json(old('retail_price', [])),
            wholesale_price: @json(old('wholesale_price', [])),
            ordered_quantity: @json(old('ordered_quantity', [])),
            received_now_quantity: @json(old('received_now_quantity', [])),
            unit_cost: @json(old('unit_cost', [])),
            line_total: @json(old('line_total', [])),
            cost_entry_mode: @json(old('cost_entry_mode', [])),
        };
        const recoveredPurchaseRowCount = recoveredPurchaseFields.product_id.length;
        const purchaseQuickAddRoutes = {
            product: "{{ route('purchases.quick-product') }}",
            category: "{{ route('purchases.quick-category') }}",
            unit: "{{ route('purchases.quick-unit') }}",
            supplier: "{{ route('purchases.quick-supplier') }}",
            productData: "{{ route('products.purchase-data', ['product' => '__PRODUCT_ID__']) }}",
        };
        const quickModalStatusIds = {
            'quick-product-modal': 'quick-product-status',
            'quick-supplier-modal': 'quick-supplier-status',
            'quick-category-modal': 'quick-category-status',
            'quick-unit-modal': 'quick-unit-status',
        };
        let quickProductTargetRow = null;

        document.addEventListener('focusin', function (event) {
            const row = event.target.closest?.('.purchase-row');
            if (row) {
                quickProductTargetRow = row;
            }
        });

        function quickCsrfToken() {
            return document.querySelector('input[name="_token"]')?.value || '';
        }

        function quickErrorText(payload) {
            if (payload?.errors) {
                return Object.values(payload.errors).flat().join(' ');
            }

            return payload?.message || 'The item could not be saved. Please check the details and try again.';
        }

        function showQuickStatus(id, message, type = 'error') {
            const box = document.getElementById(id);
            if (!box) return;
            box.className = `quick-status ${type}`;
            box.textContent = message;
        }

        function clearQuickStatus(id) {
            const box = document.getElementById(id);
            if (!box) return;
            box.className = 'quick-status';
            box.textContent = '';
        }

        function openQuickModal(id) {
            const modal = document.getElementById(id);
            if (!modal) return;
            modal.hidden = false;
            clearQuickStatus(quickModalStatusIds[id] || 'quick-product-status');
            window.setTimeout(() => modal.querySelector('input, textarea, select')?.focus(), 40);
        }

        function closeQuickModal(id) {
            const modal = document.getElementById(id);
            if (!modal) return;
            modal.hidden = true;
        }

        function openQuickProductModal() {
            quickProductTargetRow = quickProductTargetRow || Array.from(document.querySelectorAll('.purchase-row'))
                .find(row => !row.querySelector('.product-select')?.value)
                || document.querySelector('.purchase-row');
            openQuickModal('quick-product-modal');
        }

        function openQuickSupplierModal() {
            openQuickModal('quick-supplier-modal');
        }
        function openQuickCategoryModal() {
            openQuickModal('quick-category-modal');
        }

        function openQuickUnitModal() {
            openQuickModal('quick-unit-modal');
        }

        async function postQuickJson(url, payload) {
            const response = await fetch(url, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': quickCsrfToken(),
                },
                body: JSON.stringify(payload),
            });

            const data = await response.json().catch(() => ({}));

            if (!response.ok) {
                if (data.catalogue_review && !payload.catalogue_review &&
                    window.confirm(data.message + '\n\nOnly continue if you checked the packaging and existing products. Save as entered?')) {
                    return postQuickJson(url, {...payload, catalogue_review: data.catalogue_review});
                }
                throw data;
            }

            return data;
        }

        function appendProductOption(product) {
            document.querySelectorAll('.product-select').forEach(select => {
                let option = select.querySelector(`option[value="${product.id}"]`);
                if (!option) {
                    option = document.createElement('option');
                    option.value = product.id;
                    option.textContent = product.name;
                    select.appendChild(option);
                }
            });
        }
        function appendSelectOption(select, item) {
            if (!select || !item) return;

            let option = select.querySelector(`option[value="${item.id}"]`);
            if (!option) {
                option = document.createElement('option');
                option.value = item.id;
                option.textContent = item.name;
                select.appendChild(option);
            }

            select.value = String(item.id);
        }

        function appendCategoryOption(category) {
            appendSelectOption(document.getElementById('quick_product_category_id'), category);
        }

        function appendUnitOption(unit) {
            appendSelectOption(document.getElementById('quick_product_unit_id'), unit);
        }

        function appendSupplierOption(supplier) {
            const select = document.getElementById('supplier_id');
            if (!select) return;

            let option = select.querySelector(`option[value="${supplier.id}"]`);
            if (!option) {
                option = document.createElement('option');
                option.value = supplier.id;
                option.textContent = supplier.name;
                select.appendChild(option);
            }

            select.value = String(supplier.id);

            const search = document.getElementById('supplier_search');
            if (search) {
                search.value = supplier.name;
                filterSuppliers();
            }
        }

        async function saveQuickCategory() {
            const button = document.getElementById('quick-category-save-button');
            button.disabled = true;

            const payload = {
                name: document.getElementById('quick_category_name').value.trim(),
                description: document.getElementById('quick_category_description').value.trim(),
            };

            try {
                const data = await postQuickJson(purchaseQuickAddRoutes.category, payload);
                appendCategoryOption(data.category);
                showQuickStatus('quick-category-status', data.message || 'Category added.', 'success');
                document.getElementById('quick_category_name').value = '';
                document.getElementById('quick_category_description').value = '';
                window.setTimeout(() => closeQuickModal('quick-category-modal'), 500);
            } catch (error) {
                showQuickStatus('quick-category-status', quickErrorText(error), 'error');
            } finally {
                button.disabled = false;
            }
        }

        async function saveQuickUnit() {
            const button = document.getElementById('quick-unit-save-button');
            button.disabled = true;

            const payload = {
                name: document.getElementById('quick_unit_name').value.trim(),
                description: document.getElementById('quick_unit_description').value.trim(),
            };

            try {
                const data = await postQuickJson(purchaseQuickAddRoutes.unit, payload);
                appendUnitOption(data.unit);
                showQuickStatus('quick-unit-status', data.message || 'Unit added.', 'success');
                document.getElementById('quick_unit_name').value = '';
                document.getElementById('quick_unit_description').value = '';
                window.setTimeout(() => closeQuickModal('quick-unit-modal'), 500);
            } catch (error) {
                showQuickStatus('quick-unit-status', quickErrorText(error), 'error');
            } finally {
                button.disabled = false;
            }
        }
        async function saveQuickProduct() {
            const button = document.getElementById('quick-product-save-button');
            button.disabled = true;

            const payload = {
                name: document.getElementById('quick_product_name').value.trim(),
                strength: document.getElementById('quick_product_strength').value.trim(),
                barcode: document.getElementById('quick_product_barcode').value.trim(),
                category_id: document.getElementById('quick_product_category_id')?.value || '',
                unit_id: document.getElementById('quick_product_unit_id')?.value || '',
                retail_price: document.getElementById('quick_product_retail_price').value || 0,
                wholesale_price: document.getElementById('quick_product_wholesale_price').value || 0,
                track_expiry: document.getElementById('quick_product_track_expiry').checked ? 1 : 0,
                expiry_alert_days: document.getElementById('quick_product_expiry_alert_days').value || 90,
                description: document.getElementById('quick_product_description').value.trim(),
            };

            try {
                const data = await postQuickJson(purchaseQuickAddRoutes.product, payload);
                const product = data.product;
                appendProductOption(product);

                const row = quickProductTargetRow || document.querySelector('.purchase-row');
                const select = row?.querySelector('.product-select');

                if (select) {
                    select.value = String(product.id);
                    await fillProductData(select);

                    row.querySelector('.unit-cost')?.focus();
                }

                showQuickStatus('quick-product-status', data.message || 'Product added.', 'success');
                window.setTimeout(() => closeQuickModal('quick-product-modal'), 500);
            } catch (error) {
                showQuickStatus('quick-product-status', quickErrorText(error), 'error');
            } finally {
                button.disabled = false;
            }
        }

        async function saveQuickSupplier() {
            const button = document.getElementById('quick-supplier-save-button');
            button.disabled = true;

            const payload = {
                name: document.getElementById('quick_supplier_name').value.trim(),
                contact_person: document.getElementById('quick_supplier_contact').value.trim(),
                phone: document.getElementById('quick_supplier_phone').value.trim(),
                email: document.getElementById('quick_supplier_email').value.trim(),
                address: document.getElementById('quick_supplier_address').value.trim(),
            };

            try {
                const data = await postQuickJson(purchaseQuickAddRoutes.supplier, payload);
                appendSupplierOption(data.supplier);
                showQuickStatus('quick-supplier-status', data.message || 'Supplier added.', 'success');
                window.setTimeout(() => closeQuickModal('quick-supplier-modal'), 500);
            } catch (error) {
                showQuickStatus('quick-supplier-status', quickErrorText(error), 'error');
            } finally {
                button.disabled = false;
            }
        }
        function formatMoney(value) {
            return (parseFloat(value) || 0).toFixed(2);
        }

        function formatEntryValue(value) {
            const numericValue = parseFloat(value) || 0;
            return numericValue.toFixed(2)
                .replace(/\.00$/, '')
                .replace(/(\.\d*[1-9])0$/, '$1');
        }

        function getProductEditUrl(productId, data = null) {
            if (data && data.edit_url) {
                return data.edit_url;
            }

            return productId ? `/products/${productId}/edit` : '#';
        }

        function toggleProductEditLink(row, productId, data = null) {
            const link = row.querySelector('.product-edit-link');

            if (!link) {
                return;
            }

            if (productId) {
                link.href = getProductEditUrl(productId, data);
                link.style.display = 'inline';
            } else {
                link.href = '#';
                link.style.display = 'none';
            }
        }

        function setCostEntryMode(row, mode) {
            const modeInput = row.querySelector('.cost-entry-mode');
            if (modeInput) {
                modeInput.value = ['line_total', 'free_item'].includes(mode) ? mode : 'unit_cost';
            }
        }

        function toggleFreeItem(input) {
            const row = input.closest('.purchase-row');
            const unitCostInput = row.querySelector('.unit-cost');
            const lineTotalInput = row.querySelector('.line-total');

            if (input.checked) {
                setCostEntryMode(row, 'free_item');
                unitCostInput.value = '0';
                lineTotalInput.value = '0';
                unitCostInput.readOnly = true;
                lineTotalInput.readOnly = true;
            } else {
                setCostEntryMode(row, 'unit_cost');
                unitCostInput.value = '';
                lineTotalInput.value = '0';
                unitCostInput.readOnly = false;
                lineTotalInput.readOnly = false;
            }

            calculateTotals();
        }

        function setPriceInputEditable(input, editable) {
            if (!input) {
                return;
            }

            input.readOnly = !editable;
            input.classList.toggle('locked-price', !editable);
        }

        function syncSellingPriceLockState(row, options = {}) {
            const retailInput = row.querySelector('.retail-price');
            const wholesaleInput = row.querySelector('.wholesale-price');
            const unitCost = parseFloat(row.querySelector('.unit-cost').value) || 0;
            const productSelected = !!row.querySelector('.product-select').value;
            const retailPrice = parseFloat(retailInput.value) || 0;
            const wholesalePrice = parseFloat(wholesaleInput.value) || 0;

            if (!productSelected || unitCost <= 0) {
                setPriceInputEditable(retailInput, false);
                setPriceInputEditable(wholesaleInput, false);
                return;
            }

            const forceUnlockAll = options.forceUnlockAll === true;
            const retailNeedsEdit = forceUnlockAll || retailPrice + 0.0001 < unitCost;
            const wholesaleNeedsEdit = !retailOnly && (forceUnlockAll || wholesalePrice + 0.0001 < unitCost);

            setPriceInputEditable(retailInput, retailNeedsEdit);
            setPriceInputEditable(wholesaleInput, wholesaleNeedsEdit);
        }

        function todayDateString() {
            const today = new Date();
            const year = today.getFullYear();
            const month = String(today.getMonth() + 1).padStart(2, '0');
            const day = String(today.getDate()).padStart(2, '0');

            return `${year}-${month}-${day}`;
        }

        function parseDateAtMidnight(value) {
            return new Date(`${value}T00:00:00`);
        }
        window.purchaseSubmitAttempted = false;

        function setExpiryPartValues(row, day = '', month = '', year = '') {
            const dayInput = row ? row.querySelector('.expiry-day') : null;
            const monthInput = row ? row.querySelector('.expiry-month') : null;
            const yearInput = row ? row.querySelector('.expiry-year') : null;

            if (dayInput) {
                dayInput.value = day;
            }

            if (monthInput) {
                monthInput.value = month;
            }

            if (yearInput) {
                yearInput.value = year;
            }
        }

        function setExpiryPartError(row, enabled) {
            row?.querySelectorAll('.expiry-date-part').forEach(input => {
                input.classList.toggle('input-error', enabled);
            });
        }

        function syncExpiryParts(input) {
            const row = input.closest('.purchase-row');
            const max = Number(input.getAttribute('maxlength') || 0);
            input.value = input.value.replace(/\D/g, '').slice(0, max);

            const hidden = row?.querySelector('.expiry-date');
            if (hidden) {
                hidden.value = '';
            }

            clearExpiryState(row);
            syncExpiryPartsToHidden(row, false);

            if (input.value.length >= max) {
                const parts = Array.from(row.querySelectorAll('.expiry-date-part'));
                const next = parts[parts.indexOf(input) + 1];
                if (next) {
                    next.focus();
                }
            }
        }

        function parseExpiryParts(row) {
            const dayValue = row?.querySelector('.expiry-day')?.value || '';
            const monthValue = row?.querySelector('.expiry-month')?.value || '';
            const yearValue = row?.querySelector('.expiry-year')?.value || '';

            if (!dayValue && !monthValue && !yearValue) {
                return { status: 'empty' };
            }

            if (dayValue.length !== 2 || monthValue.length !== 2 || yearValue.length !== 4) {
                return { status: 'partial' };
            }

            const day = Number(dayValue);
            const month = Number(monthValue);
            const year = Number(yearValue);
            const date = new Date(Date.UTC(year, month - 1, day));

            if (
                !year ||
                month < 1 ||
                month > 12 ||
                day < 1 ||
                day > 31 ||
                date.getUTCFullYear() !== year ||
                date.getUTCMonth() !== month - 1 ||
                date.getUTCDate() !== day
            ) {
                return { status: 'invalid' };
            }

            return {
                status: 'complete',
                day: String(day).padStart(2, '0'),
                month: String(month).padStart(2, '0'),
                year: String(year).padStart(4, '0'),
                value: `${String(year).padStart(4, '0')}-${String(month).padStart(2, '0')}-${String(day).padStart(2, '0')}`,
            };
        }

        function showExpiryEntryError(row, message) {
            const warningBox = row?.querySelector('.expiry-warning');

            row?.classList.add('row-has-expiry-error');
            setExpiryPartError(row, true);

            if (warningBox) {
                warningBox.classList.add('expiry-error');
                warningBox.textContent = message;
                warningBox.style.display = 'block';
            }
        }

        function syncExpiryPartsToHidden(row, showErrors = false) {
            const hidden = row?.querySelector('.expiry-date');

            if (!row || !hidden) {
                return { blocked: false };
            }

            const parsed = parseExpiryParts(row);
            if (parsed.status === 'complete') {
                setExpiryPartValues(row, parsed.day, parsed.month, parsed.year);
                hidden.value = parsed.value;
                return { blocked: false };
            }

            hidden.value = '';
            if (parsed.status === 'empty') {
                return { blocked: false };
            }

            if (showErrors) {
                showExpiryEntryError(row, parsed.status === 'partial'
                    ? 'Complete the expiry date as DD / MM / YYYY.'
                    : 'Use a real expiry date like 30 / 08 / 2026.');

                return { blocked: true };
            }

            return { blocked: false };
        }

        function syncAllExpiryPartsToHidden(showErrors = false) {
            let blocked = false;

            document.querySelectorAll('.purchase-row').forEach(row => {
                const state = syncExpiryPartsToHidden(row, showErrors);
                if (state.blocked) {
                    blocked = true;
                }
            });

            return !blocked;
        }

        function copyExpiryCalendar(input) {
            const row = input.closest('.purchase-row');
            const hidden = row?.querySelector('.expiry-date');
            const parts = (input.value || '').split('-');

            if (hidden) {
                hidden.value = input.value || '';
            }

            if (parts.length === 3) {
                setExpiryPartValues(row, parts[2], parts[1], parts[0]);
            } else {
                setExpiryPartValues(row);
            }

            clearExpiryState(row);
            calculateTotals();
        }

        function clearExpiryState(row) {
            const expiryInput = row.querySelector('.expiry-date');
            const warningBox = row.querySelector('.expiry-warning');

            row.classList.remove('row-has-expiry-error');
            expiryInput?.classList.remove('input-error');
            setExpiryPartError(row, false);

            if (warningBox) {
                warningBox.style.display = 'none';
                warningBox.textContent = '';
                warningBox.classList.remove('expiry-error');
            }
        }

        function validateRowExpiry(row) {
            const expiryInput = row.querySelector('.expiry-date');
            const warningBox = row.querySelector('.expiry-warning');
            const trackExpiry = row.dataset.trackExpiry === '1';
            const alertDays = parseInt(row.dataset.expiryAlertDays || '0', 10) || 0;

            clearExpiryState(row);

            if (!expiryInput) {
                return { blocked: false, warning: false };
            }

            const partState = syncExpiryPartsToHidden(row, window.purchaseSubmitAttempted === true);
            if (partState.blocked) {
                return { blocked: true, warning: false };
            }

            const today = todayDateString();

            if (!expiryInput.value) {
                if (trackExpiry) {
                    if (window.purchaseSubmitAttempted !== true) {
                        return { blocked: false, warning: false };
                    }

                    row.classList.add('row-has-expiry-error');
                    setExpiryPartError(row, true);
                    warningBox.classList.add('expiry-error');
                    warningBox.textContent = 'This product tracks expiry, so an expiry date is required before the invoice can be saved.';
                    warningBox.style.display = 'block';

                    return { blocked: true, warning: false };
                }

                return { blocked: false, warning: false };
            }

            const expiryDate = parseDateAtMidnight(expiryInput.value);
            const todayDate = parseDateAtMidnight(today);

            if (expiryDate < todayDate) {
                row.classList.add('row-has-expiry-error');
                expiryInput.classList.add('input-error');
                setExpiryPartError(row, true);
                warningBox.classList.add('expiry-error');
                warningBox.textContent = 'This expiry date is already past. The invoice cannot be saved until it is corrected.';
                warningBox.style.display = 'block';

                return { blocked: true, warning: false };
            }

            if (trackExpiry && alertDays > 0) {
                const millisecondsPerDay = 1000 * 60 * 60 * 24;
                const daysUntilExpiry = Math.ceil((expiryDate - todayDate) / millisecondsPerDay);

                if (daysUntilExpiry <= alertDays) {
                    warningBox.textContent = `This batch expires in ${daysUntilExpiry} day(s), inside the product alert window of ${alertDays} day(s).`;
                    warningBox.style.display = 'block';

                    return { blocked: false, warning: true };
                }
            }

            return { blocked: false, warning: false };
        }

        function resetRow(row) {
            row.querySelector('.retail-price').value = '0.00';
            row.querySelector('.wholesale-price').value = '0.00';
            row.querySelector('.unit-cost').value = '';
            row.querySelector('.old-stock').textContent = '0.00';
            row.querySelector('.last-purchase-price').textContent = '0.00';
            row.querySelector('.remaining-quantity').textContent = '0.00';
            row.querySelector('.line-total').value = '0';
            const freeItemCheckbox = row.querySelector('.free-item-checkbox');
            if (freeItemCheckbox) {
                freeItemCheckbox.checked = false;
            }
            row.querySelector('.unit-cost').readOnly = false;
            row.querySelector('.line-total').readOnly = false;
            setCostEntryMode(row, 'unit_cost');
            row.querySelector('.price-warning').style.display = 'none';
            row.querySelector('.price-warning').textContent = '';
            row.classList.remove('row-has-price-conflict');
            row.querySelector('.retail-price').classList.remove('input-error');
            row.querySelector('.wholesale-price').classList.remove('input-error');
            row.dataset.trackExpiry = '0';
            row.dataset.expiryAlertDays = '0';
            toggleProductEditLink(row, null);
            const expiryHiddenInput = row.querySelector('.expiry-date');
            const expiryCalendarInput = row.querySelector('.expiry-calendar-input');

            if (expiryHiddenInput) {
                expiryHiddenInput.value = '';
            }

            if (expiryCalendarInput) {
                expiryCalendarInput.value = '';
            }

            setExpiryPartValues(row);
            clearExpiryState(row);
            syncSellingPriceLockState(row);
        }

        function filterSuppliers() {
            const search = document.getElementById('supplier_search');
            const select = document.getElementById('supplier_id');

            if (!search || !select) return;

            const value = search.value.toLowerCase();
            Array.from(select.options).forEach((option, index) => {
                if (index === 0) {
                    option.hidden = false;
                    return;
                }

                option.hidden = !option.text.toLowerCase().includes(value);
            });
        }

        function addLine() {
            const template = document.getElementById('purchase-row-template');
            const clone = template.content.cloneNode(true);
            document.getElementById('purchase-items-body').appendChild(clone);
            calculateTotals();
        }

        function addFiveLines() {
            for (let i = 0; i < 5; i++) {
                addLine();
            }
        }

        function removeRow(button) {
            const tbody = document.getElementById('purchase-items-body');
            const rows = tbody.querySelectorAll('.purchase-row');
            if (rows.length > 1) {
                button.closest('.purchase-row').remove();
                calculateTotals();
            }
        }

        async function fillProductData(selectElement) {
            const productId = selectElement.value;
            const row = selectElement.closest('.purchase-row');

            if (!productId) {
                resetRow(row);
                calculateTotals();
                return;
            }

            try {
                const purchaseDataUrl = purchaseQuickAddRoutes.productData.replace('__PRODUCT_ID__', encodeURIComponent(productId));
                const response = await fetch(purchaseDataUrl);
                const data = await response.json();

                row.querySelector('.retail-price').value = Number(data.retail_price ?? 0).toFixed(2);
                row.querySelector('.wholesale-price').value = Number(data.wholesale_price ?? 0).toFixed(2);
                row.querySelector('.unit-cost').value = '';
                row.querySelector('.old-stock').textContent = Number(data.old_stock ?? 0).toFixed(2);
                row.querySelector('.last-purchase-price').textContent = data.last_purchase_price === null
                    ? '-'
                    : Number(data.last_purchase_price).toFixed(2);
                row.dataset.trackExpiry = data.track_expiry ? '1' : '0';
                row.dataset.expiryAlertDays = Number(data.expiry_alert_days ?? 0).toString();
                setCostEntryMode(row, 'unit_cost');
                toggleProductEditLink(row, productId, data);
                syncSellingPriceLockState(row);

                calculateTotals();
            } catch (error) {
                console.error('Failed to load product purchase data', error);
            }
        }

        function updateFromUnitCost(input) {
            const row = input.closest('.purchase-row');
            const freeItemCheckbox = row.querySelector('.free-item-checkbox');
            if (freeItemCheckbox) freeItemCheckbox.checked = false;
            setCostEntryMode(row, 'unit_cost');
            calculateTotals();
        }

        function updateFromLineTotal(input) {
            const row = input.closest('.purchase-row');
            const freeItemCheckbox = row.querySelector('.free-item-checkbox');
            if (freeItemCheckbox) freeItemCheckbox.checked = false;
            setCostEntryMode(row, 'line_total');
            calculateTotals();
        }

        function calculateRow(row) {
            const orderedQty = parseFloat(row.querySelector('.ordered-quantity').value) || 0;
            const unitCostInput = row.querySelector('.unit-cost');
            const lineTotalInput = row.querySelector('.line-total');
            const requestedMode = row.querySelector('.cost-entry-mode')?.value;
            const mode = ['line_total', 'free_item'].includes(requestedMode) ? requestedMode : 'unit_cost';

            let cost = parseFloat(unitCostInput.value) || 0;
            let lineTotal = parseFloat(lineTotalInput.value) || 0;

            if (mode === 'free_item') {
                cost = 0;
                lineTotal = 0;
                unitCostInput.value = '0';
                lineTotalInput.value = '0';
            } else if (mode === 'line_total') {
                if (orderedQty > 0) {
                    cost = lineTotal / orderedQty;
                    unitCostInput.value = lineTotal > 0 ? formatEntryValue(cost) : '';
                } else {
                    unitCostInput.value = '';
                    cost = 0;
                }
            } else {
                lineTotal = orderedQty * cost;
                lineTotalInput.value = formatEntryValue(lineTotal);
            }

            const effectiveLineTotal = orderedQty > 0 ? lineTotal : 0;

            return { orderedQty, cost, lineTotal: effectiveLineTotal };
        }

        function validateRowPricing(row) {
            const productName = row.querySelector('.product-select option:checked')?.text?.trim() || 'Selected product';
            const unitCost = parseFloat(row.querySelector('.unit-cost').value) || 0;
            const costMode = row.querySelector('.cost-entry-mode')?.value || 'unit_cost';
            const retailPrice = parseFloat(row.querySelector('.retail-price').value) || 0;
            const wholesalePrice = parseFloat(row.querySelector('.wholesale-price').value) || 0;
            const unitCostInput = row.querySelector('.unit-cost');
            const retailInput = row.querySelector('.retail-price');
            const wholesaleInput = row.querySelector('.wholesale-price');
            const warningBox = row.querySelector('.price-warning');

            unitCostInput.classList.remove('input-error');
            retailInput.classList.remove('input-error');
            wholesaleInput.classList.remove('input-error');
            row.classList.remove('row-has-price-conflict');
            warningBox.style.display = 'none';
            warningBox.textContent = '';

            if (!row.querySelector('.product-select').value || costMode === 'free_item') {
                return [];
            }

            if (unitCost <= 0) {
                unitCostInput.classList.add('input-error');
                row.classList.add('row-has-price-conflict');
                warningBox.style.display = 'block';
                warningBox.textContent = `${productName}: enter a unit cost above zero, or tick Free item if the supplier charged nothing.`;
                syncSellingPriceLockState(row);

                return ['Missing purchase cost.'];
            }

            const warnings = [];

            if (!retailOnly && wholesalePrice + 0.0001 < unitCost) {
                warnings.push(`${productName}: wholesale price is below the current unit cost.`);
                wholesaleInput.classList.add('input-error');
            }

            if (retailPrice + 0.0001 < unitCost) {
                warnings.push(`${productName}: retail price is below the current unit cost.`);
                retailInput.classList.add('input-error');
            }

            if (warnings.length > 0) {
                row.classList.add('row-has-price-conflict');
                warningBox.style.display = 'block';
                warningBox.textContent = `${warnings.join(' ')} Raise the highlighted selling price field(s) to at least ${formatMoney(unitCost)} before saving.`;
            }

            syncSellingPriceLockState(row);

            return warnings;
        }

        function updatePricingGuard(conflictCount, expiryBlockedCount, expiryWarningCount) {
            const guard = document.getElementById('pricing-guard');
            const saveButton = document.getElementById('save-purchase-button');

            if (expiryBlockedCount > 0) {
                guard.style.display = 'block';
                guard.textContent = `${expiryBlockedCount} purchase row(s) have expiry dates that are already past. Fix those expiry dates before saving this invoice.`;
                saveButton.disabled = true;
                saveButton.style.opacity = '0.65';
                saveButton.style.cursor = 'not-allowed';
                return;
            }

            if (conflictCount > 0) {
                guard.style.display = 'block';
                guard.textContent = `${conflictCount} purchase row(s) have a missing cost or a selling price below cost. Fix the highlighted fields, or tick Free item where the supplier charged nothing.`;
                saveButton.disabled = true;
                saveButton.style.opacity = '0.65';
                saveButton.style.cursor = 'not-allowed';
                return;
            }

            if (expiryWarningCount > 0) {
                guard.style.display = 'block';
                guard.textContent = `${expiryWarningCount} purchase row(s) are inside the product expiry alert window. You can still save after reviewing them.`;
                saveButton.disabled = false;
                saveButton.style.opacity = '1';
                saveButton.style.cursor = 'pointer';
                return;
            }

            guard.style.display = 'none';
            guard.textContent = '';
            saveButton.disabled = false;
            saveButton.style.opacity = '1';
            saveButton.style.cursor = 'pointer';
        }

        function calculateTotals() {
            const rows = document.querySelectorAll('.purchase-row');
            let grandTotal = 0;
            let priceConflictCount = 0;
            let expiryBlockedCount = 0;
            let expiryWarningCount = 0;

            rows.forEach(row => {
                const orderedQtyInput = row.querySelector('.ordered-quantity');
                const receivedNowInput = row.querySelector('.received-now-quantity');
                const rowValues = calculateRow(row);
                const orderedQty = rowValues.orderedQty;
                let receivedNowQty = parseFloat(receivedNowInput.value) || 0;

                if (receivedNowQty > orderedQty) {
                    receivedNowQty = orderedQty;
                    receivedNowInput.value = orderedQty > 0
                        ? orderedQty.toFixed(2).replace(/\.00$/, '')
                        : '0';
                }

                const remainingQty = Math.max(0, orderedQty - receivedNowQty);

                row.querySelector('.remaining-quantity').textContent = remainingQty.toFixed(2);

                grandTotal += rowValues.lineTotal;

                if (validateRowPricing(row).length > 0) {
                    priceConflictCount++;
                }

                const expiryState = validateRowExpiry(row);
                if (expiryState.blocked) {
                    expiryBlockedCount++;
                } else if (expiryState.warning) {
                    expiryWarningCount++;
                }
            });

            const amountPaid = parseFloat(document.getElementById('amount_paid').value) || 0;
            const balanceDue = Math.max(0, grandTotal - amountPaid);

            let paymentStatus = 'pending';
            if (amountPaid <= 0) {
                paymentStatus = 'pending';
            } else if (amountPaid >= grandTotal && grandTotal > 0) {
                paymentStatus = 'paid';
            } else {
                paymentStatus = 'partial';
            }

            document.getElementById('grand-total-text').textContent = grandTotal.toFixed(2);
            document.getElementById('balance-due-text').textContent = balanceDue.toFixed(2);
            document.getElementById('payment-status-text').textContent = paymentStatus;
            updatePricingGuard(priceConflictCount, expiryBlockedCount, expiryWarningCount);

            const dueDateInput = document.getElementById('due_date');
            if (balanceDue <= 0) {
                dueDateInput.value = '';
            }

            return priceConflictCount === 0 && expiryBlockedCount === 0;
        }

        document.getElementById('purchase-form').addEventListener('submit', function (event) {
            window.purchaseSubmitAttempted = true;

            if (!syncAllExpiryPartsToHidden(true) || !calculateTotals()) {
                event.preventDefault();
                window.scrollTo({ top: 0, behavior: 'smooth' });
            }
        });

        async function restorePurchaseRows() {
            const targetRowCount = recoveredPurchaseRowCount > 0
                ? recoveredPurchaseRowCount
                : {{ max(($defaultLineCount ?? 1), 1) }};

            while (document.querySelectorAll('.purchase-row').length < targetRowCount) {
                addLine();
            }

            if (recoveredPurchaseRowCount === 0) {
                calculateTotals();
                return;
            }

            const rows = Array.from(document.querySelectorAll('.purchase-row'));
            for (let index = 0; index < recoveredPurchaseRowCount; index++) {
                const row = rows[index];
                const productSelect = row.querySelector('.product-select');
                productSelect.value = recoveredPurchaseFields.product_id[index] ?? '';

                if (productSelect.value) {
                    await fillProductData(productSelect);
                }

                row.querySelector('input[name="batch_number[]"]').value = recoveredPurchaseFields.batch_number[index] ?? '';
                row.querySelector('.retail-price').value = recoveredPurchaseFields.retail_price[index] ?? '0';
                row.querySelector('.wholesale-price').value = recoveredPurchaseFields.wholesale_price[index] ?? '0';
                row.querySelector('.ordered-quantity').value = recoveredPurchaseFields.ordered_quantity[index] ?? '0';
                row.querySelector('.received-now-quantity').value = recoveredPurchaseFields.received_now_quantity[index] ?? '0';

                const expiry = recoveredPurchaseFields.expiry_date[index] ?? '';
                row.querySelector('.expiry-date').value = expiry;
                row.querySelector('.expiry-calendar-input').value = expiry;
                const expiryParts = expiry.split('-');
                setExpiryPartValues(row, expiryParts[2] ?? '', expiryParts[1] ?? '', expiryParts[0] ?? '');

                const mode = recoveredPurchaseFields.cost_entry_mode[index] ?? 'unit_cost';
                row.querySelector('.unit-cost').value = recoveredPurchaseFields.unit_cost[index] ?? '';
                row.querySelector('.line-total').value = recoveredPurchaseFields.line_total[index] ?? '0';
                row.querySelector('.free-item-checkbox').checked = mode === 'free_item';
                setCostEntryMode(row, mode);
                row.querySelector('.unit-cost').readOnly = mode === 'free_item';
                row.querySelector('.line-total').readOnly = mode === 'free_item';
            }

            calculateTotals();
        }

        document.addEventListener('DOMContentLoaded', restorePurchaseRows);

        calculateTotals();
    </script>
    @if(\App\Support\EnhancedPharmacyExperience::enabledFor($clientName ?? null))
        @include('purchases._typed-product-selector', ['disablePurchaseTabDraft' => true])
    @endif
    <script>
        (function () {
            try {
                for (let index = window.sessionStorage.length - 1; index >= 0; index--) {
                    const key = window.sessionStorage.key(index);
                    if (key?.startsWith('kimrx-tab-draft:v1:') && key.endsWith(':vip-purchase-entry:purchases/create')) {
                        window.sessionStorage.removeItem(key);
                    }
                }
            } catch (error) {
                // The new purchase form remains usable when browser storage is unavailable.
            }
        })();

        window.addEventListener('pageshow', function (event) {
            if (event.persisted && !@json($errors->any())) {
                window.location.reload();
            }
        });
    </script>
</body>
</html>

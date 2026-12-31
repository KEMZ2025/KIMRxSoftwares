<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Category;
use App\Models\Unit;
use App\Models\ProductBatch;
use App\Models\SaleItem;
use App\Support\ClientFeatureAccess;
use App\Support\VipCategories;
use App\Support\VipCatalogue;
use Illuminate\Validation\Rule;
use App\Support\Printing\CsvDownload;
use App\Support\Printing\DocumentBranding;
use App\Support\Printing\PdfDownload;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ProductController extends Controller
{
    public function index(Request $request)
    {
        $user = Auth::user();

        $clientName = $user->client?->name ?? 'No Client';
        $branchName = $user->branch?->name ?? 'No Branch';

        $productQuery = Product::with(['category:id,name', 'unit:id,name,short_name'])
            ->select([
                'id',
                'client_id',
                'category_id',
                'unit_id',
                'name',
                'strength',
                'barcode',
                'retail_price',
                'wholesale_price',
                'is_active',
            ])
            ->where('client_id', $user->client_id);

        $exportFormat = strtolower(trim((string) $request->get('format', '')));
        if (in_array($exportFormat, ['csv', 'pdf'], true)) {
            return $this->downloadProductList($productQuery, $user, $exportFormat);
        }

        $products = $productQuery
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = trim($request->search);

                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('strength', 'like', "%{$search}%")
                        ->orWhere('barcode', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");
                });
            })
            ->orderByRaw('LOWER(TRIM(name)) ASC')
            ->orderBy('id')
            ->paginate(10);

        return view('products.index', compact(
            'products',
            'user',
            'clientName',
            'branchName'
        ));
    }

    public function create()
    {
        $user = Auth::user();

        $clientName = $user->client?->name ?? 'No Client';
        $branchName = $user->branch?->name ?? 'No Branch';

        $categories = Category::where('client_id', $user->client_id)
            ->when(VipCategories::applies($user->client_id), fn ($q) => $q->where('is_active', true))->get();
        $units = Unit::where('client_id', $user->client_id)->get();
        $showDispensingPriceGuide = $this->showDispensingPriceGuide($user);

        return view('products.create', compact(
            'categories',
            'units',
            'showDispensingPriceGuide',
            'user',
            'clientName',
            'branchName'
        ));
    }

    public function store(Request $request)
    {
        $user = Auth::user();
        $retailOnly = $user->branch?->effectiveBusinessMode() === 'retail_only';

        $rules = [
            'name' => 'required|string|max:255',
            'category_id' => $this->categoryRules($user->client_id),
            'unit_id' => 'required',
            'retail_price' => 'required|numeric',
            'expiry_alert_days' => 'nullable|integer|min:1|max:3650',
            'guide_quantity' => 'sometimes|array',
            'guide_quantity.*' => 'nullable|numeric|min:0.01|max:999999.99',
            'guide_label' => 'sometimes|array',
            'guide_label.*' => 'nullable|string|max:80',
            'guide_amount' => 'sometimes|array',
            'guide_amount.*' => 'nullable|numeric|min:0|max:999999999.99',
        ];
        if (!$retailOnly) {
            $rules['wholesale_price'] = 'required|numeric';
        }
        $request->validate($rules);

        $trackExpiry = $request->has('track_expiry');
        $expiryAlertDays = $trackExpiry
            ? (int) ($request->input('expiry_alert_days') ?: 30)
            : null;

        $payload = [
            'client_id' => $user->client_id,
            'branch_id' => $user->branch_id,
            'category_id' => $request->category_id,
            'unit_id' => $request->unit_id,
            'name' => $request->name,
            'strength' => $request->strength,
            'barcode' => $request->barcode,
            'description' => $request->description,
            'purchase_price' => 0,
            'retail_price' => $request->retail_price,
            'wholesale_price' => $retailOnly ? 0 : $request->wholesale_price,
            'track_batch' => $request->has('track_batch'),
            'track_expiry' => $trackExpiry,
            'expiry_alert_days' => $expiryAlertDays,
            'is_active' => $request->has('is_active'),
        ];

        if ($request->hasAny(['guide_quantity', 'guide_label', 'guide_amount'])) {
            $payload['dispensing_price_guide'] = $this->normalizedDispensingPriceGuide($request);
        }

        if (VipCategories::applies($user->client_id)) {
            VipCatalogue::save($payload, null, $request);
        } else {
            Product::create($payload);
        }

        return redirect()->route('products.index')->with('success', 'Product created successfully');
    }

    public function edit(Request $request, Product $product)
    {
        $user = Auth::user();

        if ($product->client_id != $user->client_id) {
            abort(403);
        }

        $clientName = $user->client?->name ?? 'No Client';
        $branchName = $user->branch?->name ?? 'No Branch';

        $categories = Category::where('client_id', $user->client_id)
            ->when(VipCategories::applies($user->client_id), fn ($q) => $q->where('is_active', true))->get();
        $units = Unit::where('client_id', $user->client_id)->get();
        $showDispensingPriceGuide = $this->showDispensingPriceGuide($user);
        $latestPurchasePrice = $this->latestPurchasePriceForProduct($product, $user);
        $returnQuery = $this->productListReturnQuery($request);

        return view('products.edit', compact(
            'product',
            'latestPurchasePrice',
            'returnQuery',
            'categories',
            'units',
            'showDispensingPriceGuide',
            'user',
            'clientName',
            'branchName'
        ));
    }

    public function update(Request $request, Product $product)
    {
        $user = Auth::user();

        if ($product->client_id != $user->client_id) {
            abort(403);
        }
        $retailOnly = $user->branch?->effectiveBusinessMode() === 'retail_only';

        $rules = [
            'name' => 'required|string|max:255',
            'category_id' => $this->categoryRules($user->client_id),
            'unit_id' => 'required',
            'retail_price' => 'required|numeric',
            'expiry_alert_days' => 'nullable|integer|min:1|max:3650',
            'guide_quantity' => 'sometimes|array',
            'guide_quantity.*' => 'nullable|numeric|min:0.01|max:999999.99',
            'guide_label' => 'sometimes|array',
            'guide_label.*' => 'nullable|string|max:80',
            'guide_amount' => 'sometimes|array',
            'guide_amount.*' => 'nullable|numeric|min:0|max:999999999.99',
        ];
        if (!$retailOnly) {
            $rules['wholesale_price'] = 'required|numeric';
        }
        $request->validate($rules);

        $latestPurchasePrice = $this->latestPurchasePriceForProduct($product, $user);
        $priceErrors = [];

        if (!$retailOnly && $latestPurchasePrice > 0 && (float) $request->wholesale_price < $latestPurchasePrice) {
            $priceErrors['wholesale_price'] = 'Wholesale price for ' . $product->name . ' cannot be below the latest purchase price of ' . number_format($latestPurchasePrice, 2) . '.';
        }

        if ($latestPurchasePrice > 0 && (float) $request->retail_price < $latestPurchasePrice) {
            $priceErrors['retail_price'] = 'Retail price for ' . $product->name . ' cannot be below the latest purchase price of ' . number_format($latestPurchasePrice, 2) . '.';
        }

        if (!empty($priceErrors)) {
            return back()->withErrors($priceErrors)->withInput();
        }
        $trackExpiry = $request->has('track_expiry');
        $expiryAlertDays = $trackExpiry
            ? (int) ($request->input('expiry_alert_days') ?: 30)
            : null;

        $payload = [
            'category_id' => $request->category_id,
            'unit_id' => $request->unit_id,
            'name' => $request->name,
            'strength' => $request->strength,
            'barcode' => $request->barcode,
            'description' => $request->description,
            'retail_price' => $request->retail_price,
            'track_batch' => $request->has('track_batch'),
            'track_expiry' => $trackExpiry,
            'expiry_alert_days' => $expiryAlertDays,
            'is_active' => $request->has('is_active'),
        ];
        if (!$retailOnly) {
            $payload['wholesale_price'] = $request->wholesale_price;
        }

        if ($request->hasAny(['guide_quantity', 'guide_label', 'guide_amount'])) {
            $payload['dispensing_price_guide'] = $this->normalizedDispensingPriceGuide($request);
        }

        if (VipCategories::applies($user->client_id)) {
            VipCatalogue::save($payload, $product, $request);
        } else {
            $product->update($payload);
        }

        return redirect()->route('products.index', $this->productListReturnQuery($request))->with('success', 'Product updated successfully');
    }

    private function categoryRules($clientId): array
    {
        if (!VipCategories::applies($clientId)) {
            return ['required'];
        }

        return ['required', 'integer', Rule::exists('categories', 'id')
            ->where('client_id', $clientId)->where('is_active', true)];
    }

    private function productListReturnQuery(Request $request): array
    {
        $query = [];
        $page = filter_var($request->query('page'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($page !== false && $page !== null) {
            $query['page'] = $page;
        }
        $search = $request->query('search');
        if (is_string($search) && trim($search) !== '') {
            $query['search'] = $search;
        }
        return $query;
    }

    public function destroy(Product $product)
    {
        $user = Auth::user();

        if ($product->client_id != $user->client_id) {
            abort(403);
        }

        $product->update([
            'is_active' => false,
        ]);

        return redirect()->route('products.index')->with('success', 'Product deleted');
    }

    public function sources(Product $product)
    {
        $user = Auth::user();

        if ($product->client_id != $user->client_id) {
            abort(403);
        }

        $clientName = $user->client?->name ?? 'No Client';
        $branchName = $user->branch?->name ?? 'No Branch';

        $batches = ProductBatch::with([
            'supplier',
            'product:id,retail_price,wholesale_price',
        ])
            ->where('client_id', $user->client_id)
            ->where('branch_id', $user->branch_id)
            ->where('product_id', $product->id)
            ->latest()
            ->get();

        $batches->each(function (ProductBatch $batch) {
            $batch->setAttribute('display_retail_price', $this->displaySellingPrice($batch, 'retail_price'));
            $batch->setAttribute('display_wholesale_price', $this->displaySellingPrice($batch, 'wholesale_price'));
        });

        $salesHistory = SaleItem::with(['sale.customer', 'sale.servedByUser', 'batch'])
            ->whereHas('sale', function ($q) use ($user) {
                $q->where('client_id', $user->client_id);
            })
            ->where('product_id', $product->id)
            ->latest()
            ->get();

        return view('products.sources', compact(
            'product',
            'batches',
            'salesHistory',
            'user',
            'clientName',
            'branchName'
        ));
    }

    private function downloadProductList($query, $user, string $format)
    {
        $products = $query
            ->orderBy('name')
            ->orderBy('id')
            ->get();
        $timestamp = now()->format('Ymd-His');

        if ($format === 'pdf') {
            $this->ensureProductPdfMemoryLimit();

            return PdfDownload::make(
                'product-list-' . $timestamp . '.pdf',
                'prints.products.list',
                [
                    'branding' => DocumentBranding::forUser($user),
                    'products' => $products,
                    'generatedAt' => now(),
                ],
                'a4',
                'landscape'
            );
        }

        $rows = $products
            ->values()
            ->map(fn (Product $product, int $index) => [
                $index + 1,
                $this->csvText($product->name),
                $this->csvText($product->strength),
                $this->csvText($product->category?->name),
                $this->csvText($product->unit?->short_name ?: $product->unit?->name),
                $this->csvText($product->barcode),
                $product->is_active ? 'Active' : 'Inactive',
            ])
            ->all();

        return CsvDownload::make(
            'product-list-' . $timestamp . '.csv',
            ['No.', 'Product Name', 'Strength', 'Category', 'Unit', 'Barcode', 'Status'],
            $rows
        );
    }

    private function ensureProductPdfMemoryLimit(): void
    {
        $configuredLimit = trim((string) ini_get('memory_limit'));
        if ($configuredLimit === '-1') {
            return;
        }

        $multiplier = match (strtolower(substr($configuredLimit, -1))) {
            'g' => 1024 * 1024 * 1024,
            'm' => 1024 * 1024,
            'k' => 1024,
            default => 1,
        };
        $configuredBytes = (int) $configuredLimit * $multiplier;

        if ($configuredBytes < 256 * 1024 * 1024) {
            ini_set('memory_limit', '256M');
        }
    }

    private function csvText(?string $value): string
    {
        $value = trim((string) $value);

        return preg_match('/^[=+\-@]/', $value) === 1 ? "'" . $value : $value;
    }

    private function latestPurchasePriceForProduct(Product $product, $user): ?float
    {
        $latestPurchasePrice = ProductBatch::where('client_id', $user->client_id)
            ->where('branch_id', $user->branch_id)
            ->where('product_id', $product->id)
            ->latest('created_at')
            ->value('purchase_price');

        return $latestPurchasePrice === null
            ? null
            : (float) $latestPurchasePrice;
    }

    private function displaySellingPrice(ProductBatch $batch, string $column): float
    {
        $batchPrice = (float) ($batch->{$column} ?? 0);
        $productPrice = (float) ($batch->product?->{$column} ?? 0);

        if ($batchPrice <= 0) {
            return $productPrice > 0 ? $productPrice : $batchPrice;
        }

        $batchHasCopiedPrices = abs((float) $batch->retail_price - (float) $batch->wholesale_price) < 0.0001;
        $productRetailPrice = (float) ($batch->product?->retail_price ?? 0);
        $productWholesalePrice = (float) ($batch->product?->wholesale_price ?? 0);
        $productHasSplitPrices = $productRetailPrice > 0
            && $productWholesalePrice > 0
            && abs($productRetailPrice - $productWholesalePrice) >= 0.0001;

        return $batchHasCopiedPrices && $productHasSplitPrices
            ? $productPrice
            : $batchPrice;
    }
    private function showDispensingPriceGuide($user): bool
    {
        return ClientFeatureAccess::dispensingPriceGuideEnabled($user->clientSettingsModel());
    }

    private function normalizedDispensingPriceGuide(Request $request): array
    {
        $quantities = $request->input('guide_quantity', []);
        $labels = $request->input('guide_label', []);
        $amounts = $request->input('guide_amount', []);

        $rowCount = max(count($quantities), count($labels), count($amounts));
        $guide = [];

        for ($index = 0; $index < $rowCount; $index++) {
            $quantity = (float) ($quantities[$index] ?? 0);
            $label = trim((string) ($labels[$index] ?? ''));
            $amount = (float) ($amounts[$index] ?? 0);

            if ($quantity <= 0 && $label === '' && $amount <= 0) {
                continue;
            }

            if ($quantity <= 0 || $label === '') {
                continue;
            }

            $guide[] = [
                'quantity' => $quantity,
                'label' => $label,
                'amount' => round($amount, 2),
            ];
        }

        return $guide;
    }
}

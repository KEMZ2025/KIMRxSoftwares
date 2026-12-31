<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use App\Support\VipCatalogue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class VipCatalogueTest extends TestCase
{
    use RefreshDatabase;

    private int $client;
    private array $data;

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = DB::table('clients')->insertGetId(['name' => 'VIP PHARMACY', 'business_mode' => 'both', 'is_active' => true]);
        DB::table('branches')->insert(['id' => 4, 'client_id' => $this->client, 'name' => 'Main Branch', 'code' => 'V4', 'is_active' => true]);
        $this->actingAs(User::factory()->create(['client_id' => $this->client, 'branch_id' => 4, 'is_active' => true]));
        $base = ['client_id' => $this->client, 'is_active' => true];
        $this->data = [
            'category_id' => DB::table('categories')->insertGetId($base + ['name' => 'General']),
            'unit_id' => DB::table('units')->insertGetId($base + ['name' => 'Tablet']),
            'name' => 'Test 200mg', 'strength' => '200mg', 'is_active' => 1,
            'retail_price' => 300, 'wholesale_price' => 250,
        ];
    }

    public function test_duplicate_normalisation_and_different_pack(): void
    {
        $this->post(route('products.store'), $this->data)->assertSessionHasNoErrors();
        $this->postJson(route('purchases.quick-product'), ['name' => 'TEST-200 mg'] + $this->data)
            ->assertJsonValidationErrors('name');
        $this->postJson(route('purchases.quick-product'), ['name' => 'Test 200mg 30s', 'barcode' => 'B123'] + $this->data)
            ->assertCreated();
        $this->post(route('products.store'), ['name' => 'Another', 'barcode' => 'b123'] + $this->data)
            ->assertSessionHasErrors('barcode');
        $this->assertDatabaseCount('products', 2);
    }

    public function test_review_is_bound_to_details_and_price_edits_still_work(): void
    {
        $data = ['name' => 'Test Syrup 100mg'] + $this->data;
        $this->post(route('products.store'), $data)->assertSessionHasErrors('catalogue_review');
        $this->assertDatabaseCount('products', 0);
        $review = session('vip_catalogue_review');
        $this->get(route('products.create'))->assertOk()->assertSee('I checked the packaging');
        $data['catalogue_review'] = $review;
        $this->post(route('products.store'), ['name' => 'Test Syrup 50mg'] + $data)->assertSessionHasErrors('catalogue_review');
        $this->post(route('products.store'), $data)->assertSessionHasNoErrors();
        $product = Product::sole();
        unset($data['catalogue_review']);
        $this->put(route('products.update', $product), ['retail_price' => 500] + $data)->assertSessionHasNoErrors();
        $this->assertEquals(500, $product->fresh()->retail_price);
    }

    public function test_quick_review_rolls_back_defaults_and_allows_verified_retry(): void
    {
        $data = ['strength' => '100mg'] + $this->data;
        unset($data['category_id'], $data['unit_id']);
        $url = route('purchases.quick-product');
        $response = $this->postJson($url, $data)->assertStatus(422)->assertJsonStructure(['catalogue_review']);
        $this->assertDatabaseCount('categories', 1);
        $this->assertDatabaseCount('units', 1);
        $this->postJson($url, $data + ['catalogue_review' => $response->json('catalogue_review')])->assertCreated();
        $this->assertDatabaseCount('products', 1);
    }

    public function test_unit_aliases_and_non_vip_scope(): void
    {
        $this->post(route('units.store'), ['name' => 'Tablets'])->assertSessionHasErrors('name');
        $this->postJson(route('purchases.quick-unit'), ['name' => 'Tabs'])->assertJsonPath('unit.name', 'Tablet');
        $this->assertDatabaseCount('units', 1);
        DB::table('clients')->where('id', $this->client)->update(['name' => 'Other Pharmacy']);
        $this->post(route('units.store'), ['name' => 'Tablets'])->assertSessionHasNoErrors();
        $this->postJson(route('purchases.quick-product'), ['name' => 'Test syrup'] + $this->data)->assertCreated();
        $this->assertDatabaseCount('units', 2);
    }

    public function test_screening_keeps_strength_and_form_separate(): void
    {
        $this->assertCount(2, VipCatalogue::warnings('Azithro 200mg/5ml', '500mg', 'Tablet'));
        $this->assertCount(1, VipCatalogue::warnings('Example Tablets', null, 'Cream'));
        $this->assertSame([], VipCatalogue::warnings('Test 200 mg', '200mg', 'Tabs'));
        $this->assertNotSame(VipCatalogue::unitKey('Sundries'), VipCatalogue::unitKey('Capsule'));
    }

    public function test_csv_checks_repeated_rows_barcode_reassignment_and_form_conflicts(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $service = app(\App\Support\DataImports\DataImportService::class);
        $this->post(route('products.store'), ['barcode' => 'TEST-001'] + $this->data)->assertSessionHasNoErrors();
        $csv = implode("\n", [
            'name,strength,barcode,category_name,unit_name,purchase_price,retail_price,wholesale_price,description,track_batch,track_expiry,expiry_alert_days,is_active',
            'Pack A,200mg,PACK,General,Tablets,0,300,250,,yes,yes,90,yes',
            'Pack A,200mg,PACK,General,Tablet,0,300,250,,yes,yes,90,yes',
            'Different,200mg,TEST-001,General,Tablet,0,300,250,,yes,yes,90,yes',
            'Sample Syrup,200mg,OTHER,General,Tablet,0,300,250,,yes,yes,90,yes',
        ]);
        $file = \Illuminate\Http\UploadedFile::fake()->createWithContent('products.csv', $csv);
        $result = $service->storePreview(auth()->user(), 'products', $file, session()->driver());
        $this->assertSame(3, $result['summary']['invalid_rows']);
        $this->assertDatabaseCount('products', 1);
        $file = \Illuminate\Http\UploadedFile::fake()->createWithContent('products.csv', implode("\n", array_slice(explode("\n", $csv), 0, 2)));
        $service->storePreview(auth()->user(), 'products', $file, session()->driver());
        $service->importCurrent(auth()->user(), session()->driver());
        $this->assertDatabaseHas('products', ['name' => 'Pack A', 'unit_id' => $this->data['unit_id']]);
        $this->assertDatabaseCount('units', 1);
    }
}

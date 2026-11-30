<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\StockBatch;
use App\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StokAmanTest extends TestCase
{
    use RefreshDatabase;

    public function test_health_endpoint_returns_200(): void
    {
        $this->getJson('/health')
            ->assertStatus(200)
            ->assertJson(['status' => 'healthy']);
    }

    public function test_product_sku_must_be_unique(): void
    {
        $category = Category::create(['name' => 'Elektronik']);
        Product::create(['category_id' => $category->id, 'sku' => 'SKU-001', 'name' => 'Kabel HDMI', 'min_stock' => 5]);

        $this->postJson('/api/products', [
            'category_id' => $category->id,
            'sku'         => 'SKU-001',
            'name'        => 'Kabel LAN',
            'min_stock'   => 5,
        ])->assertStatus(422)->assertJsonValidationErrors(['sku']);
    }

    public function test_stock_cannot_be_set_manually_via_product_endpoint(): void
    {
        $category = Category::create(['name' => 'ATK']);

        $response = $this->postJson('/api/products', [
            'category_id'   => $category->id,
            'sku'           => 'SKU-002',
            'name'          => 'Kertas A4',
            'min_stock'     => 10,
            'current_stock' => 999,
        ])->assertStatus(201);

        $this->assertEquals(0, $response->json('data.current_stock'));
    }

    public function test_stock_out_fails_when_insufficient_stock(): void
    {
        $category = Category::create(['name' => 'Minuman']);
        $supplier = Supplier::create(['name' => 'PT Sumber Segar']);
        $product  = Product::create(['category_id' => $category->id, 'sku' => 'SKU-003', 'name' => 'Air Mineral', 'min_stock' => 5]);

        $this->postJson('/api/transactions/in', [
            'product_id'  => $product->id,
            'supplier_id' => $supplier->id,
            'qty'         => 10,
        ])->assertStatus(201);

        $this->postJson('/api/transactions/out', [
            'product_id' => $product->id,
            'qty'        => 15,
        ])->assertStatus(422);
    }

    public function test_stock_out_deducts_batches_using_fifo_order(): void
    {
        $category = Category::create(['name' => 'Sembako']);
        $supplier = Supplier::create(['name' => 'UD Makmur']);
        $product  = Product::create(['category_id' => $category->id, 'sku' => 'SKU-004', 'name' => 'Beras 5kg', 'min_stock' => 5]);

        $this->postJson('/api/transactions/in', [
            'product_id'  => $product->id,
            'supplier_id' => $supplier->id,
            'qty'         => 10,
            'received_at' => '2026-11-01 08:00:00',
        ]);

        $this->postJson('/api/transactions/in', [
            'product_id'  => $product->id,
            'supplier_id' => $supplier->id,
            'qty'         => 10,
            'received_at' => '2026-11-05 08:00:00',
        ]);

        $this->postJson('/api/transactions/out', [
            'product_id' => $product->id,
            'qty'        => 12,
        ])->assertStatus(200);

        $batches = StockBatch::where('product_id', $product->id)->orderBy('received_at', 'desc')->get();

        $this->assertEquals(0, $batches[0]->remaining_qty);
        $this->assertEquals(8, $batches[1]->remaining_qty);
    }

    public function test_low_stock_alert_triggers_only_when_stock_strictly_below_min_stock(): void
    {
        $category = Category::create(['name' => 'Sembako']);
        $supplier = Supplier::create(['name' => 'UD Sumber Rezeki']);

        $product = Product::create([
            'category_id' => $category->id,
            'sku'         => 'SMB-LIMIT-01',
            'name'        => 'Gula Pasir 1kg',
            'min_stock'   => 10,
        ]);

        // Stok masuk tepat 10 (sama dengan min_stock) -> harusnya BELUM low stock
        $this->postJson('/api/transactions/in', [
            'product_id'  => $product->id,
            'supplier_id' => $supplier->id,
            'qty'         => 10,
        ])->assertStatus(201);

        $this->getJson('/api/products/low-stock')
            ->assertStatus(200)
            ->assertJsonCount(0, 'data');

        // Keluar 1 unit -> stok menjadi 9 (< min_stock 10) -> harusnya MASUK daftar low stock
        $this->postJson('/api/transactions/out', [
            'product_id' => $product->id,
            'qty'        => 1,
        ])->assertStatus(200);

        $this->getJson('/api/products/low-stock')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.sku', 'SMB-LIMIT-01')
            ->assertJsonPath('data.0.is_low_stock', true);
    }

    public function test_fifo_deducts_across_three_batches_chronologically(): void
    {
        $category = Category::create(['name' => 'Minuman']);
        $supplier = Supplier::create(['name' => 'PT Tirta Jaya']);

        $product = Product::create([
            'category_id' => $category->id,
            'sku'         => 'MNM-FIFO-01',
            'name'        => 'Kopi Botol 250ml',
            'min_stock'   => 5,
        ]);

        // Batch 1 (paling lama): 5 unit
        $this->postJson('/api/transactions/in', [
            'product_id'  => $product->id,
            'supplier_id' => $supplier->id,
            'qty'         => 5,
            'received_at' => '2026-11-01 08:00:00',
        ])->assertStatus(201);

        // Batch 2 (tengah): 7 unit
        $this->postJson('/api/transactions/in', [
            'product_id'  => $product->id,
            'supplier_id' => $supplier->id,
            'qty'         => 7,
            'received_at' => '2026-11-03 08:00:00',
        ])->assertStatus(201);

        // Batch 3 (paling baru): 10 unit
        $this->postJson('/api/transactions/in', [
            'product_id'  => $product->id,
            'supplier_id' => $supplier->id,
            'qty'         => 10,
            'received_at' => '2026-11-05 08:00:00',
        ])->assertStatus(201);

        // Keluar 14 unit -> Batch 1 (5) habis, Batch 2 (7) habis, Batch 3 berkurang 2 (sisa 8)
        $this->postJson('/api/transactions/out', [
            'product_id' => $product->id,
            'qty'        => 14,
        ])->assertStatus(200);

        $batches = StockBatch::where('product_id', $product->id)
            ->orderBy('received_at', 'asc')
            ->get();

        $this->assertEquals(0, $batches[0]->remaining_qty);
        $this->assertEquals(0, $batches[1]->remaining_qty);
        $this->assertEquals(8, $batches[2]->remaining_qty);
    }

    public function test_stock_card_calculates_running_balance_accurately(): void
    {
        $category = Category::create(['name' => 'ATK']);
        $supplier = Supplier::create(['name' => 'CV Pena Nusantara']);

        $product = Product::create([
            'category_id' => $category->id,
            'sku'         => 'ATK-CARD-01',
            'name'        => 'Spidol Whiteboard',
            'min_stock'   => 3,
        ]);

        // Masuk 20 -> saldo 20
        $this->postJson('/api/transactions/in', [
            'product_id'  => $product->id,
            'supplier_id' => $supplier->id,
            'qty'         => 20,
            'received_at' => '2026-11-10 09:00:00',
            'note'        => 'Pembelian awal',
        ])->assertStatus(201);

        // Keluar 6 -> saldo 14
        $this->postJson('/api/transactions/out', [
            'product_id' => $product->id,
            'qty'        => 6,
            'note'       => 'Pemakaian divisi gudang',
        ])->assertStatus(200);

        $response = $this->getJson("/api/products/{$product->id}/stock-card")
            ->assertStatus(200)
            ->assertJsonPath('current_stock', 14)
            ->assertJsonCount(2, 'history');

        $this->assertEquals('IN', $response->json('history.0.type'));
        $this->assertEquals(20, $response->json('history.0.balance'));
        $this->assertEquals('OUT', $response->json('history.1.type'));
        $this->assertEquals(14, $response->json('history.1.balance'));
    }

    public function test_supplier_crud_and_product_deletion_workflow(): void
    {
        // Create Supplier
        $supplierRes = $this->postJson('/api/suppliers', [
            'name'    => 'PT Logistik Andal',
            'phone'   => '081299998888',
            'address' => 'Surabaya',
        ])->assertStatus(201);

        $supplierId = $supplierRes->json('data.id');

        // Update Supplier
        $this->putJson("/api/suppliers/{$supplierId}", [
            'name' => 'PT Logistik Andal Nusantara',
        ])->assertStatus(200)
          ->assertJsonPath('data.name', 'PT Logistik Andal Nusantara');

        // Create & Delete Product
        $category = Category::create(['name' => 'Elektronik']);
        $productRes = $this->postJson('/api/products', [
            'category_id' => $category->id,
            'sku'         => 'ELK-DEL-01',
            'name'        => 'Scanner Barcode',
            'min_stock'   => 2,
        ])->assertStatus(201);

        $productId = $productRes->json('data.id');

        $this->deleteJson("/api/products/{$productId}")
            ->assertStatus(200)
            ->assertJson(['message' => 'Produk berhasil dihapus']);
    }

    public function test_web_dashboard_page_renders_successfully(): void
    {
        $this->get('/')->assertStatus(200);
    }
}

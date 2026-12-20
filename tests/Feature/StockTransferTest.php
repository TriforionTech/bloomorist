<?php

namespace Tests\Feature;

use App\Models\ChartOfAccount;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockTransferTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Buat akun yang dibutuhkan
        ChartOfAccount::create([
            'kode_akun' => '1104',
            'nama_akun' => 'Persediaan Barang',
            'saldo_normal' => 'Debit',
            'kategori' => 'Aset',
        ]);
        ChartOfAccount::create([
            'kode_akun' => '4104',
            'nama_akun' => 'Pendapatan lain-lain',
            'saldo_normal' => 'Kredit',
            'kategori' => 'Pendapatan Lain-Lain',
        ]);
        ChartOfAccount::create([
            'kode_akun' => '6108',
            'nama_akun' => 'Beban Lain-Lain',
            'saldo_normal' => 'Debit',
            'kategori' => 'Beban',
        ]);

        \App\Models\AccountingPeriod::create([
            'label' => 'Periode Test',
            'start_date' => now()->startOfMonth(),
            'end_date' => now()->endOfMonth(),
            'status' => 'open',
        ]);
    }

    public function test_stock_transfer_creates_journal_and_adjusts_stock_with_gain()
    {
        $user = User::create([
            'name' => 'Admin',
            'email' => 'admin@example.com',
            'password' => bcrypt('password'),
        ]);

        $sourceProduct = Product::create([
            'sku' => 'SKU-001',
            'nama' => 'Mawar Merah',
            'kategori' => 'bunga',
            'harga_beli' => 10000,
            'harga_jual' => 15000,
            'harga_vendor' => 12000,
            'harga_dekor' => 11000,
            'stok' => 50,
            'is_active' => true,
        ]);

        $targetProduct = Product::create([
            'sku' => 'SKU-002',
            'nama' => 'Mawar Pilihan',
            'kategori' => 'bunga',
            'harga_beli' => 12000,
            'harga_jual' => 20000,
            'harga_vendor' => 15000,
            'harga_dekor' => 13000,
            'stok' => 10,
            'is_active' => true,
        ]);

        $this->actingAs($user);

        // Simulate Livewire form submission
        \Livewire\Livewire::test(\App\Filament\Resources\StockTransfers\Pages\ManageStockTransfers::class)
            ->callAction('create', data: [
                'tanggal' => now()->toDateString(),
                'source_product_id' => $sourceProduct->id,
                'target_product_id' => $targetProduct->id,
                'quantity' => 10,
                'keterangan' => 'Test Gain',
            ])
            ->assertHasNoActionErrors();

        // Check stock
        $this->assertEquals(40, $sourceProduct->fresh()->stok);
        $this->assertEquals(20, $targetProduct->fresh()->stok);

        // Check journal
        $this->assertDatabaseHas('bl_general_journals_t', [
            'source_type' => 'STOCK_TRANSFER',
        ]);

        // Source = 10 * 10000 = 100000
        // Target = 10 * 12000 = 120000
        // Gain = 20000
        $this->assertDatabaseHas('bl_journal_items_t', [
            'kode_coa' => '1104',
            'debit' => 120000,
            'kredit' => 0,
        ]);
        $this->assertDatabaseHas('bl_journal_items_t', [
            'kode_coa' => '1104',
            'debit' => 0,
            'kredit' => 100000,
        ]);
        $this->assertDatabaseHas('bl_journal_items_t', [
            'kode_coa' => '4104',
            'debit' => 0,
            'kredit' => 20000, // Gain
        ]);
    }

    public function test_stock_transfer_creates_journal_and_adjusts_stock_with_loss()
    {
        $user = User::create([
            'name' => 'Admin2',
            'email' => 'admin2@example.com',
            'password' => bcrypt('password'),
        ]);

        $sourceProduct = Product::create([
            'sku' => 'SKU-003',
            'nama' => 'Bunga A',
            'kategori' => 'bunga',
            'harga_beli' => 15000,
            'harga_jual' => 25000,
            'harga_vendor' => 20000,
            'harga_dekor' => 18000,
            'stok' => 50,
            'is_active' => true,
        ]);

        $targetProduct = Product::create([
            'sku' => 'SKU-004',
            'nama' => 'Bunga B',
            'kategori' => 'bunga',
            'harga_beli' => 10000,
            'harga_jual' => 15000,
            'harga_vendor' => 12000,
            'harga_dekor' => 11000,
            'stok' => 10,
            'is_active' => true,
        ]);

        $this->actingAs($user);

        // Simulate Livewire form submission
        \Livewire\Livewire::test(\App\Filament\Resources\StockTransfers\Pages\ManageStockTransfers::class)
            ->callAction('create', data: [
                'tanggal' => now()->toDateString(),
                'source_product_id' => $sourceProduct->id,
                'target_product_id' => $targetProduct->id,
                'quantity' => 5,
                'keterangan' => 'Test Loss',
            ])
            ->assertHasNoActionErrors();

        // Check stock
        $this->assertEquals(45, $sourceProduct->fresh()->stok);
        $this->assertEquals(15, $targetProduct->fresh()->stok);

        // Source = 5 * 15000 = 75000
        // Target = 5 * 10000 = 50000
        // Loss = 25000
        $this->assertDatabaseHas('bl_journal_items_t', [
            'kode_coa' => '1104',
            'debit' => 50000,
            'kredit' => 0,
        ]);
        $this->assertDatabaseHas('bl_journal_items_t', [
            'kode_coa' => '1104',
            'debit' => 0,
            'kredit' => 75000,
        ]);
        $this->assertDatabaseHas('bl_journal_items_t', [
            'kode_coa' => '6108',
            'debit' => 25000, // Loss
            'kredit' => 0,
        ]);
    }

    public function test_stock_transfer_overview_widget_renders_successfully()
    {
        $user = User::create([
            'name' => 'Admin Test Widget',
            'email' => 'admin_widget@example.com',
            'password' => bcrypt('password'),
        ]);

        $this->actingAs($user);

        \Livewire\Livewire::test(\App\Filament\Resources\StockTransfers\Widgets\StockTransferOverview::class)
            ->assertStatus(200)
            ->assertSee('Nilai Hasil Transfer')
            ->assertSee('Nilai Barang Asal')
            ->assertSee('Total Qty Ditransfer')
            ->assertSee('Selisih Nilai (Varians)');

        \Livewire\Livewire::test(\App\Filament\Resources\StockTransfers\Pages\ManageStockTransfers::class)
            ->assertSuccessful()
            ->assertSee('Nilai Hasil Transfer');
    }

    public function test_business_flow_mawar_pj_to_pd_logs_movements_and_records_gain(): void
    {
        $user = User::create([
            'name' => 'Admin Flow Gain',
            'email' => 'admin_flow_gain@example.com',
            'password' => bcrypt('password'),
            'is_super_admin' => true,
        ]);

        $pj = Product::create([
            'sku' => 'FLW-MPJ-001',
            'nama' => 'Mawar Merah PJ',
            'kategori' => 'bunga',
            'harga_beli' => 50000,
            'harga_jual' => 75000,
            'harga_vendor' => 65000,
            'harga_dekor' => 60000,
            'stok' => 100,
            'is_active' => true,
        ]);

        $pd = Product::create([
            'sku' => 'FLW-MPD-001',
            'nama' => 'Mawar Merah PD',
            'kategori' => 'bunga',
            'harga_beli' => 60000,
            'harga_jual' => 90000,
            'harga_vendor' => 80000,
            'harga_dekor' => 75000,
            'stok' => 50,
            'is_active' => true,
        ]);

        $this->actingAs($user);

        \Livewire\Livewire::test(\App\Filament\Resources\StockTransfers\Pages\ManageStockTransfers::class)
            ->callAction('create', data: [
                'tanggal' => now()->toDateString(),
                'source_product_id' => $pj->id,
                'target_product_id' => $pd->id,
                'quantity' => 20,
                'keterangan' => 'Upgrade PJ ke PD',
            ])
            ->assertHasNoActionErrors();

        $this->assertEquals(80, $pj->fresh()->stok);
        $this->assertEquals(70, $pd->fresh()->stok);

        $transfer = \App\Models\StockTransfer::firstOrFail();
        $this->assertEquals(50000.0, $transfer->source_unit_cost);
        $this->assertEquals(60000.0, $transfer->target_unit_cost);
        $this->assertEquals(200000.0, $transfer->variance_value);

        $journal = \App\Models\GeneralJournal::where('source_type', 'STOCK_TRANSFER')
            ->where('reference_id', $transfer->id)
            ->firstOrFail();

        $this->assertDatabaseHas('bl_stock_movements_t', [
            'product_id' => $pj->id,
            'type' => 'out',
            'quantity' => 20,
            'reference_id' => $journal->no_bukti,
        ]);
        $this->assertDatabaseHas('bl_stock_movements_t', [
            'product_id' => $pd->id,
            'type' => 'in',
            'quantity' => 20,
            'reference_id' => $journal->no_bukti,
        ]);

        // Dr 1104 = 1.200.000, Cr 1104 = 1.000.000, Cr 4104 = 200.000 (Keuntungan)
        $this->assertDatabaseHas('bl_journal_items_t', ['journal_id' => $journal->id, 'kode_coa' => '1104', 'debit' => 1200000, 'kredit' => 0]);
        $this->assertDatabaseHas('bl_journal_items_t', ['journal_id' => $journal->id, 'kode_coa' => '1104', 'debit' => 0, 'kredit' => 1000000]);
        $this->assertDatabaseHas('bl_journal_items_t', ['journal_id' => $journal->id, 'kode_coa' => '4104', 'debit' => 0, 'kredit' => 200000]);
    }

    public function test_business_flow_mawar_pd_to_pj_logs_movements_and_records_loss(): void
    {
        $user = User::create([
            'name' => 'Admin Flow Loss',
            'email' => 'admin_flow_loss@example.com',
            'password' => bcrypt('password'),
            'is_super_admin' => true,
        ]);

        $pd = Product::create([
            'sku' => 'FLW-MPD-002',
            'nama' => 'Mawar Merah PD',
            'kategori' => 'bunga',
            'harga_beli' => 60000,
            'harga_jual' => 90000,
            'stok' => 50,
            'is_active' => true,
        ]);

        $pj = Product::create([
            'sku' => 'FLW-MPJ-002',
            'nama' => 'Mawar Merah PJ',
            'kategori' => 'bunga',
            'harga_beli' => 50000,
            'harga_jual' => 75000,
            'stok' => 100,
            'is_active' => true,
        ]);

        $this->actingAs($user);

        $transfer = app(\App\Services\StockTransferService::class)->execute([
            'tanggal' => now()->toDateString(),
            'source_product_id' => $pd->id,
            'target_product_id' => $pj->id,
            'quantity' => 20,
            'keterangan' => 'Downgrade PD ke PJ',
        ], $user->id);

        $this->assertEquals(30, $pd->fresh()->stok);
        $this->assertEquals(120, $pj->fresh()->stok);
        $this->assertEquals(-200000.0, $transfer->variance_value);

        $journal = \App\Models\GeneralJournal::where('source_type', 'STOCK_TRANSFER')
            ->where('reference_id', $transfer->id)
            ->firstOrFail();

        $this->assertDatabaseHas('bl_stock_movements_t', ['product_id' => $pd->id, 'type' => 'out', 'quantity' => 20, 'reference_id' => $journal->no_bukti]);
        $this->assertDatabaseHas('bl_stock_movements_t', ['product_id' => $pj->id, 'type' => 'in', 'quantity' => 20, 'reference_id' => $journal->no_bukti]);
        $this->assertDatabaseHas('bl_journal_items_t', ['journal_id' => $journal->id, 'kode_coa' => '1104', 'debit' => 1000000, 'kredit' => 0]);
        $this->assertDatabaseHas('bl_journal_items_t', ['journal_id' => $journal->id, 'kode_coa' => '1104', 'debit' => 0, 'kredit' => 1200000]);
        $this->assertDatabaseHas('bl_journal_items_t', ['journal_id' => $journal->id, 'kode_coa' => '6108', 'debit' => 200000, 'kredit' => 0]);
    }

    public function test_stock_transfer_equal_cost_creates_no_gain_or_loss_line(): void
    {
        $user = User::create([
            'name' => 'Admin Equal Cost',
            'email' => 'admin_equal@example.com',
            'password' => bcrypt('password'),
        ]);

        $source = Product::create(['sku' => 'FLW-EQ-1', 'nama' => 'Bunga Sama A', 'kategori' => 'bunga', 'harga_beli' => 50000, 'harga_jual' => 75000, 'stok' => 30, 'is_active' => true]);
        $target = Product::create(['sku' => 'FLW-EQ-2', 'nama' => 'Bunga Sama B', 'kategori' => 'bunga', 'harga_beli' => 50000, 'harga_jual' => 75000, 'stok' => 10, 'is_active' => true]);

        $transfer = app(\App\Services\StockTransferService::class)->execute([
            'tanggal' => now()->toDateString(),
            'source_product_id' => $source->id,
            'target_product_id' => $target->id,
            'quantity' => 5,
        ], $user->id);

        $this->assertEquals(25, $source->fresh()->stok);
        $this->assertEquals(15, $target->fresh()->stok);
        $this->assertEquals(0.0, $transfer->variance_value);

        $journal = \App\Models\GeneralJournal::where('source_type', 'STOCK_TRANSFER')->where('reference_id', $transfer->id)->firstOrFail();
        $this->assertDatabaseMissing('bl_journal_items_t', ['journal_id' => $journal->id, 'kode_coa' => '4104']);
        $this->assertDatabaseMissing('bl_journal_items_t', ['journal_id' => $journal->id, 'kode_coa' => '6108']);
        $this->assertSame(2, \App\Models\StockMovement::where('reference_id', $journal->no_bukti)->count());
    }

    public function test_stock_transfer_insufficient_stock_rolls_back_atomically(): void
    {
        $user = User::create([
            'name' => 'Admin Insufficient',
            'email' => 'admin_ins@example.com',
            'password' => bcrypt('password'),
        ]);

        $source = Product::create(['sku' => 'FLW-INS-1', 'nama' => 'Stok Kurang A', 'kategori' => 'bunga', 'harga_beli' => 50000, 'harga_jual' => 75000, 'stok' => 5, 'is_active' => true]);
        $target = Product::create(['sku' => 'FLW-INS-2', 'nama' => 'Stok Kurang B', 'kategori' => 'bunga', 'harga_beli' => 60000, 'harga_jual' => 90000, 'stok' => 10, 'is_active' => true]);

        try {
            app(\App\Services\StockTransferService::class)->execute([
                'tanggal' => now()->toDateString(),
                'source_product_id' => $source->id,
                'target_product_id' => $target->id,
                'quantity' => 20,
            ], $user->id);
            $this->fail('Expected RuntimeException for insufficient stock.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('tidak mencukupi', $e->getMessage());
        }

        $this->assertEquals(5, $source->fresh()->stok);
        $this->assertEquals(10, $target->fresh()->stok);
        $this->assertSame(0, \App\Models\StockTransfer::count());
        $this->assertSame(0, \App\Models\StockMovement::count());
        $this->assertSame(0, \App\Models\GeneralJournal::count());
    }

    public function test_stock_transfer_in_closed_period_leaves_no_orphan_record(): void
    {
        $user = User::create([
            'name' => 'Admin Closed',
            'email' => 'admin_closed@example.com',
            'password' => bcrypt('password'),
        ]);

        \App\Models\AccountingPeriod::query()->update(['status' => 'closed']);

        $source = Product::create(['sku' => 'FLW-CLS-1', 'nama' => 'Closed A', 'kategori' => 'bunga', 'harga_beli' => 50000, 'harga_jual' => 75000, 'stok' => 50, 'is_active' => true]);
        $target = Product::create(['sku' => 'FLW-CLS-2', 'nama' => 'Closed B', 'kategori' => 'bunga', 'harga_beli' => 60000, 'harga_jual' => 90000, 'stok' => 10, 'is_active' => true]);

        $this->actingAs($user);

        \Livewire\Livewire::test(\App\Filament\Resources\StockTransfers\Pages\ManageStockTransfers::class)
            ->callAction('create', data: [
                'tanggal' => now()->toDateString(),
                'source_product_id' => $source->id,
                'target_product_id' => $target->id,
                'quantity' => 5,
            ]);

        $this->assertSame(0, \App\Models\StockTransfer::count());
        $this->assertEquals(50, $source->fresh()->stok);
        $this->assertEquals(10, $target->fresh()->stok);
        $this->assertSame(0, \App\Models\StockMovement::count());
        $this->assertSame(0, \App\Models\GeneralJournal::count());
    }

    public function test_products_table_adjust_stock_action_can_transfer_between_products(): void
    {
        $user = User::create([
            'name' => 'Admin Adjust Transfer',
            'email' => 'admin_adj_trf@example.com',
            'password' => bcrypt('password'),
            'is_super_admin' => true,
        ]);

        $pj = Product::create(['sku' => 'FLW-ADJ-1', 'nama' => 'Mawar PJ Adjust', 'kategori' => 'bunga', 'harga_beli' => 50000, 'harga_jual' => 75000, 'stok' => 100, 'is_active' => true]);
        $pd = Product::create(['sku' => 'FLW-ADJ-2', 'nama' => 'Mawar PD Adjust', 'kategori' => 'bunga', 'harga_beli' => 60000, 'harga_jual' => 90000, 'stok' => 50, 'is_active' => true]);

        $this->actingAs($user);

        \Livewire\Livewire::test(\App\Filament\Resources\Products\Pages\ListProducts::class)
            ->callTableAction('adjustStock', $pj, data: [
                'type' => 'transfer',
                'target_product_id' => $pd->id,
                'quantity' => 20,
                'notes' => 'Transfer dari Adjust Stock',
            ])
            ->assertHasNoTableActionErrors();

        $this->assertEquals(80, $pj->fresh()->stok);
        $this->assertEquals(70, $pd->fresh()->stok);
        $this->assertSame(1, \App\Models\StockTransfer::count());
        $this->assertSame(2, \App\Models\StockMovement::count());
        $this->assertDatabaseHas('bl_journal_items_t', ['kode_coa' => '4104', 'kredit' => 200000]);
    }

    public function test_create_stock_transfer_journal_is_idempotent(): void
    {
        $user = User::create([
            'name' => 'Admin Idem',
            'email' => 'admin_idem@example.com',
            'password' => bcrypt('password'),
        ]);

        $source = Product::create(['sku' => 'FLW-IDM-1', 'nama' => 'Idem A', 'kategori' => 'bunga', 'harga_beli' => 50000, 'harga_jual' => 75000, 'stok' => 50, 'is_active' => true]);
        $target = Product::create(['sku' => 'FLW-IDM-2', 'nama' => 'Idem B', 'kategori' => 'bunga', 'harga_beli' => 60000, 'harga_jual' => 90000, 'stok' => 10, 'is_active' => true]);

        $transfer = app(\App\Services\StockTransferService::class)->execute([
            'tanggal' => now()->toDateString(),
            'source_product_id' => $source->id,
            'target_product_id' => $target->id,
            'quantity' => 10,
        ], $user->id);

        $firstJournal = \App\Models\GeneralJournal::where('source_type', 'STOCK_TRANSFER')->where('reference_id', $transfer->id)->firstOrFail();
        $secondJournal = app(\App\Services\AccountingService::class)->createStockTransferJournal($transfer, $user->id);

        $this->assertSame($firstJournal->id, $secondJournal->id);
        $this->assertEquals(40, $source->fresh()->stok);
        $this->assertEquals(20, $target->fresh()->stok);
        $this->assertSame(1, \App\Models\GeneralJournal::where('source_type', 'STOCK_TRANSFER')->count());
        $this->assertSame(2, \App\Models\StockMovement::count());
    }
}

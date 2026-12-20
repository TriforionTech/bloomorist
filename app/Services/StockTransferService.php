<?php

namespace App\Services;

use App\Exceptions\AccountingPeriodClosedException;
use App\Models\AccountingPeriod;
use App\Models\Product;
use App\Models\StockTransfer;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class StockTransferService
{
    /**
     * Eksekusi transfer stok antar produk secara atomik (validasi, snapshot biaya, jurnal, pergerakan stok).
     *
     * @param  array{
     *     tanggal?: string|null,
     *     source_product_id: int|string,
     *     target_product_id: int|string,
     *     quantity: int|string,
     *     keterangan?: string|null,
     * }  $data
     */
    public function execute(array $data, ?int $userId = null): StockTransfer
    {
        return DB::transaction(function () use ($data, $userId): StockTransfer {
            $tanggal = Carbon::parse($data['tanggal'] ?? now()->toDateString());
            $sourceId = (int) $data['source_product_id'];
            $targetId = (int) $data['target_product_id'];
            $quantity = (int) $data['quantity'];

            if ($quantity <= 0) {
                throw new \RuntimeException('Jumlah transfer harus lebih besar dari 0.');
            }

            if ($sourceId === $targetId) {
                throw new \RuntimeException('Produk asal dan produk tujuan tidak boleh sama.');
            }

            $period = AccountingPeriod::where('start_date', '<=', $tanggal->toDateString())
                ->where('end_date', '>=', $tanggal->toDateString())
                ->first();

            if ($period && $period->isClosed()) {
                throw new AccountingPeriodClosedException(
                    "Periode akuntansi '{$period->label}' sudah ditutup (Tutup Buku). Transfer stok tidak dapat disimpan."
                );
            }

            $locked = Product::query()
                ->whereKey([min($sourceId, $targetId), max($sourceId, $targetId)])
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $sourceProduct = $locked->get($sourceId);
            $targetProduct = $locked->get($targetId);

            if (! $sourceProduct || ! $targetProduct) {
                throw new \RuntimeException('Produk asal atau produk tujuan tidak ditemukan.');
            }

            if ($sourceProduct->stok < $quantity) {
                throw new \RuntimeException(
                    "Stok {$sourceProduct->nama} tidak mencukupi. Stok saat ini: {$sourceProduct->stok}, dibutuhkan: {$quantity}."
                );
            }

            $sourceUnitCost = (float) $sourceProduct->harga_beli;
            $targetUnitCost = (float) $targetProduct->harga_beli;
            $varianceValue = ($targetUnitCost - $sourceUnitCost) * $quantity;

            $transfer = StockTransfer::create([
                'tanggal' => $tanggal->toDateString(),
                'source_product_id' => $sourceProduct->id,
                'target_product_id' => $targetProduct->id,
                'quantity' => $quantity,
                'source_unit_cost' => $sourceUnitCost,
                'target_unit_cost' => $targetUnitCost,
                'variance_value' => $varianceValue,
                'keterangan' => $data['keterangan'] ?? null,
            ]);

            app(AccountingService::class)->createStockTransferJournal($transfer, $userId);

            return $transfer->fresh(['sourceProduct', 'targetProduct']);
        });
    }
}

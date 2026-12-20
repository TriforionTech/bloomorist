<?php

namespace App\Filament\Resources\StockTransfers\Schemas;

use App\Models\AccountingPeriod;
use App\Models\Product;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class StockTransferForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Informasi Transfer')
                    ->columnSpanFull()
                    ->columns(2)
                    ->schema([
                        DatePicker::make('tanggal')
                            ->label('Tanggal Transfer')
                            ->default(now())
                            ->required()
                            ->native(false)
                            ->live()
                            ->rules([
                                function () {
                                    return function (string $attribute, $value, \Closure $fail) {
                                        if (! $value) {
                                            return;
                                        }
                                        $period = AccountingPeriod::where('start_date', '<=', $value)
                                            ->where('end_date', '>=', $value)
                                            ->first();
                                        if ($period && $period->isClosed()) {
                                            $fail("Periode akuntansi '{$period->label}' sudah ditutup (Tutup Buku). Transaksi transfer stok tidak dapat dicatat pada tanggal ini.");
                                        }
                                    };
                                },
                            ])
                            ->helperText(function ($state) {
                                if (! $state) {
                                    return null;
                                }
                                $period = AccountingPeriod::where('start_date', '<=', $state)
                                    ->where('end_date', '>=', $state)
                                    ->first();
                                if ($period && $period->isClosed()) {
                                    return "⚠️ PERINGATAN: Periode '{$period->label}' telah ditutup. Tidak dapat melakukan transfer pada tanggal ini.";
                                }

                                return null;
                            }),

                        TextInput::make('quantity')
                            ->label('Jumlah Transfer')
                            ->numeric()
                            ->integer()
                            ->required()
                            ->minValue(1)
                            ->live(onBlur: true)
                            ->maxValue(function (Get $get) {
                                if (! $get('source_product_id')) {
                                    return null;
                                }
                                $product = Product::find($get('source_product_id'));

                                return $product ? $product->stok : null;
                            }),

                        Select::make('source_product_id')
                            ->label('Produk Asal (Sumber)')
                            ->relationship(
                                name: 'sourceProduct',
                                titleAttribute: 'nama',
                                modifyQueryUsing: fn (Builder $query, string $operation) => $operation === 'create'
                                    ? $query->where('is_active', true)
                                    : $query,
                            )
                            ->searchable()
                            ->preload()
                            ->live()
                            ->required()
                            ->helperText(function (Get $get) {
                                if (! $get('source_product_id')) {
                                    return null;
                                }
                                $product = Product::find($get('source_product_id'));

                                return $product ? "Sisa Stok: {$product->stok} (Harga Beli: Rp ".number_format($product->harga_beli, 0, ',', '.').')' : null;
                            }),

                        Select::make('target_product_id')
                            ->label('Produk Tujuan')
                            ->relationship(
                                name: 'targetProduct',
                                titleAttribute: 'nama',
                                modifyQueryUsing: fn (Builder $query, string $operation) => $operation === 'create'
                                    ? $query->where('is_active', true)
                                    : $query,
                            )
                            ->searchable()
                            ->preload()
                            ->live()
                            ->required()
                            ->different('source_product_id')
                            ->helperText(function (Get $get) {
                                if (! $get('target_product_id')) {
                                    return null;
                                }
                                $target = Product::find($get('target_product_id'));
                                if (! $target) {
                                    return null;
                                }

                                $text = "Sisa Stok: {$target->stok} (Harga Beli: Rp ".number_format($target->harga_beli, 0, ',', '.').')';

                                if ($get('source_product_id') && (int) ($get('quantity') ?? 0) > 0) {
                                    $source = Product::find($get('source_product_id'));
                                    if ($source) {
                                        $qty = (int) $get('quantity');
                                        $variance = ((float) $target->harga_beli - (float) $source->harga_beli) * $qty;
                                        $formatted = number_format(abs($variance), 0, ',', '.');
                                        $text .= match (true) {
                                            $variance > 0 => " | Estimasi Keuntungan: +Rp {$formatted}",
                                            $variance < 0 => " | Estimasi Kerugian: -Rp {$formatted}",
                                            default => ' | Selisih Biaya: Rp 0 (Seimbang)',
                                        };
                                    }
                                }

                                return $text;
                            }),

                        Textarea::make('keterangan')
                            ->label('Keterangan / Alasan Transfer')
                            ->nullable()
                            ->rows(3)
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}

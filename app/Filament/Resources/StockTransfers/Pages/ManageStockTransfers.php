<?php

namespace App\Filament\Resources\StockTransfers\Pages;

use App\Exceptions\AccountingPeriodClosedException;
use App\Filament\Resources\StockTransfers\StockTransferResource;
use App\Models\StockTransfer;
use App\Services\StockTransferService;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;

class ManageStockTransfers extends ManageRecords
{
    protected static string $resource = StockTransferResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->modalWidth('2xl')
                ->using(function (array $data, CreateAction $action): StockTransfer {
                    try {
                        return app(StockTransferService::class)->execute($data);
                    } catch (AccountingPeriodClosedException $e) {
                        Notification::make()
                            ->title('Periode Akuntansi Sudah Ditutup')
                            ->body($e->getMessage())
                            ->danger()
                            ->persistent()
                            ->send();

                        $action->halt();
                    } catch (\RuntimeException $e) {
                        Notification::make()
                            ->title('Transfer Stok Gagal')
                            ->body($e->getMessage())
                            ->danger()
                            ->persistent()
                            ->send();

                        $action->halt();
                    }
                }),
        ];
    }

    protected function getHeaderWidgets(): array
    {
        return [
            \App\Filament\Resources\StockTransfers\Widgets\StockTransferOverview::class,
        ];
    }
}

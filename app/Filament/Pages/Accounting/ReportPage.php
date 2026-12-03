<?php

namespace App\Filament\Pages\Accounting;

use App\Models\User;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Throwable;
use UnitEnum;

/** Dasar laporan akuntansi: rentang tanggal, tampilan, dan unduh CSV (dibuka dengan Excel; pemisah titik koma). */
abstract class ReportPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentChartBar;

    protected static string|UnitEnum|null $navigationGroup = 'Akuntansi';

    protected string $view = 'filament.pages.report';

    public ?string $from = null;

    public ?string $to = null;

    /** Hanya "per tanggal" (neraca) tanpa tanggal awal. */
    protected bool $asOfOnly = false;

    protected bool $noRange = false;

    public static function canAccess(): bool
    {
        return auth()->user() instanceof User && auth()->user()->can('akuntansi.lihat');
    }

    public function mount(): void
    {
        $this->from = today()->startOfMonth()->toDateString();
        $this->to = today()->toDateString();
    }

    protected function date(?string $value, CarbonImmutable $fallback): CarbonImmutable
    {
        try {
            return $value ? CarbonImmutable::parse($value) : $fallback;
        } catch (Throwable) {
            return $fallback;
        }
    }

    protected function fromDate(): CarbonImmutable
    {
        return $this->date($this->from, CarbonImmutable::today()->startOfMonth());
    }

    protected function toDate(): CarbonImmutable
    {
        return $this->date($this->to, CarbonImmutable::today());
    }

    abstract protected function body(): string;

    /** @return array<string, mixed> */
    abstract protected function data(): array;

    /** @return list<list<string|float|int>> */
    abstract protected function csvRows(): array;

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        return $this->data() + ['body' => $this->body(), 'asOfOnly' => $this->asOfOnly, 'noRange' => $this->noRange, 'hasAccountFilter' => false];
    }

    protected function getHeaderActions(): array
    {
        return [Action::make('csv')->label('Unduh CSV')->icon('heroicon-o-arrow-down-tray')->color('gray')->action(function () {
            $rows = $this->csvRows();

            return response()->streamDownload(function () use ($rows) {
                $out = fopen('php://output', 'w') ?: throw new \RuntimeException('Tidak bisa menulis unduhan.');
                fwrite($out, "\xEF\xBB\xBF");
                foreach ($rows as $row) {
                    fputcsv($out, $row, ';');
                }
                fclose($out);
            }, str($this->getTitle() instanceof Htmlable ? $this->getTitle()->toHtml() : $this->getTitle())->slug().'-'.$this->toDate()->toDateString().'.csv');
        })];
    }
}

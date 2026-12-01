<?php

namespace App\Filament\Resources\ServiceReportResource\Pages;

use App\Filament\Resources\ServiceReportResource;
use App\Models\ServiceReport;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;

class CreateServiceReport extends CreateRecord
{
    protected static string $resource = ServiceReportResource::class;

    private ?int $assignTo = null;

    /** `assign_to` bukan kolom; penugasan dikerjakan setelah laporan tersimpan supaya ikut tercatat dan teknisi diberi tahu. */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $this->assignTo = isset($data['assign_to']) ? (int) $data['assign_to'] : null;
        unset($data['assign_to']);

        return $data;
    }

    protected function afterCreate(): void
    {
        $report = $this->record;
        $technician = $this->assignTo ? User::where('role', User::ROLE_TECHNICIAN)->where('is_active', true)->find($this->assignTo) : null;
        $by = auth()->user();

        if ($report instanceof ServiceReport && $technician && $by instanceof User) {
            $report->assignTo($technician, $by);
        }
    }
}

<?php

namespace App\Filament\Resources\ServiceReportResource\Pages;

use App\Domain\FieldService\Models\ServiceReport;
use App\Filament\Resources\ServiceReportResource;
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
        $technician = $this->assignTo ? User::technicians()->find($this->assignTo) : null;
        $by = auth()->user();

        if ($report instanceof ServiceReport && $technician && $by instanceof User) {
            $report->assignTo($technician, $by);
        }
    }
}

<?php

namespace App\Domain\Site\Http\Controllers;

use App\Admin\Table;
use App\Domain\Site\Http\Requests\CertificateRequest;
use App\Domain\Site\Models\Certificate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CertificateController extends ContentController
{
    protected string $model = Certificate::class;

    protected string $slug = 'certificates';

    protected string $label = 'Legalitas';

    protected bool $hasFile = true;

    protected function table(Request $request): Table
    {
        return Table::make(Certificate::query(), $request)->search(['title', 'number', 'issuer'])->defaultSort('sort')
            ->map(fn (Certificate $c) => [
                ...$this->links($c), 'title' => $c->tr('title'), 'number' => $c->number, 'issuer' => $c->issuer,
                'valid_until' => $c->valid_until?->toDateString(), 'expired' => (bool) $c->valid_until?->isPast(), 'is_published' => $c->is_published,
            ]);
    }

    protected function record(Model $model): array
    {
        /** @var Certificate $model */
        return [
            'title' => $this->loc($model, 'title'), 'number' => $model->number ?? '', 'issuer' => $model->issuer ?? '',
            'valid_until' => $model->valid_until?->toDateString() ?? '', 'is_published' => $model->is_published,
        ];
    }

    public function store(CertificateRequest $request): RedirectResponse
    {
        return $this->save(new Certificate, $request->validated(), $request);
    }

    public function update(CertificateRequest $request, string $id): RedirectResponse
    {
        return $this->save($this->find($id), $request->validated(), $request);
    }
}

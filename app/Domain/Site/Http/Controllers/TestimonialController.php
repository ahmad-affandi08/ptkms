<?php

namespace App\Domain\Site\Http\Controllers;

use App\Admin\Table;
use App\Domain\Site\Http\Requests\TestimonialRequest;
use App\Domain\Site\Models\Testimonial;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class TestimonialController extends ContentController
{
    protected string $model = Testimonial::class;

    protected string $slug = 'testimonials';

    protected string $label = 'Testimoni';

    protected function table(Request $request): Table
    {
        return Table::make(Testimonial::query(), $request)->search(['name', 'institution', 'quote'])->defaultSort('sort')
            ->map(fn (Testimonial $t) => [
                ...$this->links($t), 'name' => $t->name, 'institution' => $t->institution, 'quote' => $t->tr('quote'), 'is_published' => $t->is_published,
            ]);
    }

    protected function record(Model $model): array
    {
        /** @var Testimonial $model */
        return [
            'name' => $model->name, 'position' => $model->position ?? '', 'institution' => $model->institution ?? '', 'customer_id' => (string) ($model->customer_id ?? ''),
            'quote' => $this->loc($model, 'quote'), 'is_published' => $model->is_published,
        ];
    }

    protected function options(): array
    {
        return ['customers' => $this->customerOptions()];
    }

    public function store(TestimonialRequest $request): RedirectResponse
    {
        return $this->save(new Testimonial, $request->validated(), $request);
    }

    public function update(TestimonialRequest $request, string $id): RedirectResponse
    {
        return $this->save($this->find($id), $request->validated(), $request);
    }
}

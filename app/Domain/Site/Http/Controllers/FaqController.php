<?php

namespace App\Domain\Site\Http\Controllers;

use App\Admin\Table;
use App\Domain\Site\Http\Requests\FaqRequest;
use App\Domain\Site\Models\Faq;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class FaqController extends ContentController
{
    protected string $model = Faq::class;

    protected string $slug = 'faqs';

    protected string $label = 'FAQ';

    protected function table(Request $request): Table
    {
        return Table::make(Faq::query(), $request)->search(['question', 'answer'])->defaultSort('sort')
            ->map(fn (Faq $faq) => [...$this->links($faq), 'question' => $faq->tr('question'), 'is_published' => $faq->is_published]);
    }

    protected function record(Model $model): array
    {
        return ['question' => $this->loc($model, 'question'), 'answer' => $this->loc($model, 'answer'), 'is_published' => $model->getAttribute('is_published')];
    }

    public function store(FaqRequest $request): RedirectResponse
    {
        return $this->save(new Faq, $request->validated(), $request);
    }

    public function update(FaqRequest $request, string $id): RedirectResponse
    {
        return $this->save($this->find($id), $request->validated(), $request);
    }
}

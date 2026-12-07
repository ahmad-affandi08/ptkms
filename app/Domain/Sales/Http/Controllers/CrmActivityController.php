<?php

namespace App\Domain\Sales\Http\Controllers;

use App\Admin\Table;
use App\Domain\Sales\Http\Requests\CrmActivityRequest;
use App\Domain\Sales\Models\CrmActivity;
use App\Domain\Sales\Models\Customer;
use App\Support\Biz;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CrmActivityController extends SalesController
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('admin/sales/crm-activities/index', [
            'table' => Table::make(CrmActivity::visibleTo($user)->with(['customer', 'user']), $request)
                ->search(['summary', 'customer.name'])
                ->sortable(['happened_at', 'next_follow_up', 'id'])
                ->defaultSort('id', 'desc')
                ->filter('type', fn ($q, $v) => $q->where('type', $v))
                ->filter('due', fn ($q) => $q->due(7))
                ->map(fn (CrmActivity $a) => [
                    'id' => $a->id, 'happened_at' => $a->happened_at->toDateTimeString(), 'customer' => $a->customer->name, 'type' => $a->type, 'summary' => $a->summary,
                    'next_follow_up' => $a->next_follow_up?->toDateString(), 'follow_up_done' => $a->follow_up_done,
                    'overdue' => ! $a->follow_up_done && $a->next_follow_up?->lte(Biz::today()), 'user' => $a->user?->name,
                    'done_url' => $a->next_follow_up && ! $a->follow_up_done && ($a->user_id === $user->id || $user->can('penjualan.lihat-semua')) ? route('admin.sales.crm-activities.done', $a) : null,
                ]),
            'filterOptions' => ['type' => CrmActivity::TYPES, 'due' => ['1' => 'Perlu tindak lanjut (7 hari)']],
            'urls' => ['create' => $user->can('pelanggan.kelola') ? route('admin.sales.crm-activities.create') : null],
        ]);
    }

    public function create(Request $request): Response
    {
        $user = $request->user();
        $this->abortUnless($user->can('pelanggan.kelola'));

        return Inertia::render('admin/sales/crm-activities/form', [
            'defaults' => ['customer_id' => $request->integer('customer_id') ?: '', 'type' => 'call', 'happened_at' => now()->format('Y-m-d H:i:00')],
            'options' => ['customers' => Customer::visibleTo($user)->orderBy('name')->pluck('name', 'id')->all(), 'types' => CrmActivity::TYPES],
            'urls' => ['submit' => route('admin.sales.crm-activities.store'), 'index' => route('admin.sales.crm-activities.index')],
        ]);
    }

    public function store(CrmActivityRequest $request): RedirectResponse
    {
        CrmActivity::create([...$request->validated(), 'user_id' => $request->user()->id]);

        return redirect()->route('admin.sales.crm-activities.index')->with('success', 'Aktivitas dicatat.');
    }

    public function done(Request $request, string $activity): RedirectResponse
    {
        $user = $request->user();
        $activity = CrmActivity::visibleTo($user)->findOrFail($activity);
        $this->abortUnless($activity->next_follow_up && ($activity->user_id === $user->id || $user->can('penjualan.lihat-semua')));
        $activity->update(['follow_up_done' => true]);

        return back()->with('success', 'Tindak lanjut selesai.');
    }
}

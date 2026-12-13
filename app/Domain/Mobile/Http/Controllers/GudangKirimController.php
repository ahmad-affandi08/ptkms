<?php

namespace App\Domain\Mobile\Http\Controllers;

use App\Domain\Sales\Http\Controllers\DeliveryOrderController;
use App\Domain\Sales\Models\DeliveryOrder;
use App\Domain\Sales\Models\DeliveryOrderLine;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Pengiriman di ponsel: surat jalan yang menunggu dikirim, rinciannya, dan aksi kirim (DeliveryOrder::ship lewat DeliveryOrderController). */
class GudangKirimController extends GudangBase
{
    private const WAITING_LIMIT = 50;

    private const DONE_LIMIT = 30;

    public function index(Request $request): Response
    {
        $user = $this->user($request);
        $tab = $request->query('tab') === 'terkirim' ? 'terkirim' : 'menunggu';

        $query = DeliveryOrder::visibleTo($user)->with(['order.customer', 'warehouse'])->withCount('lines');
        $deliveries = $tab === 'terkirim'
            ? $query->where('status', 'shipped')->orderByDesc('delivery_date')->orderByDesc('id')->limit(self::DONE_LIMIT)->get()
            : $query->where('status', 'draft')->orderBy('delivery_date')->orderBy('id')->limit(self::WAITING_LIMIT)->get();

        return Inertia::render('admin/m/gudang/kirim/index', [
            'tab' => $tab,
            'deliveries' => $deliveries->map(fn (DeliveryOrder $d) => [
                'id' => $d->id, 'number' => $d->number, 'order' => $d->order->number, 'customer' => $d->order->customer->name, 'delivery_date' => $d->delivery_date->toDateString(),
                'warehouse' => $d->warehouse->name, 'lines_count' => $d->lines_count, 'status' => $d->status, 'url' => route('admin.mobile.gudang.kirim.show', $d->id),
            ])->values()->all(),
            'limits' => ['menunggu' => self::WAITING_LIMIT, 'terkirim' => self::DONE_LIMIT],
            'urls' => ['index' => route('admin.mobile.gudang.kirim.index'), 'home' => route('admin.mobile.gudang.index')],
        ]);
    }

    public function show(Request $request, int $delivery): Response
    {
        $user = $this->user($request);
        $d = DeliveryOrder::visibleTo($user)->with(['order.customer', 'warehouse', 'lines.orderLine', 'lines.batch'])->findOrFail($delivery);
        $customer = $d->order->customer;
        $address = trim(collect([$customer->address, $customer->city])->filter()->implode(', '));

        return Inertia::render('admin/m/gudang/kirim/show', [
            'delivery' => [
                'id' => $d->id, 'number' => $d->number, 'status' => $d->status, 'status_label' => DeliveryOrder::STATUSES[$d->status] ?? $d->status, 'delivery_date' => $d->delivery_date->toDateString(),
                'warehouse' => $d->warehouse->name, 'order' => $d->order->number, 'carrier' => $d->carrier, 'vehicle_no' => $d->vehicle_no, 'driver' => $d->driver, 'received_by' => $d->received_by, 'notes' => $d->notes,
                'customer' => [
                    'name' => $customer->name, 'address' => $address !== '' ? $address : null, 'phone' => $customer->phone,
                    'phone_href' => $customer->phone ? 'tel:'.preg_replace('/[^\d+]/', '', $customer->phone) : null,
                    'maps_url' => 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($address !== '' ? $address : $customer->name),
                ],
                'lines' => $d->lines->map(fn (DeliveryOrderLine $l) => [
                    'id' => $l->id, 'description' => $l->orderLine->description, 'qty' => $l->qty, 'unit' => $l->orderLine->unit,
                    'batch' => $l->batch ? $l->batch->batch_no.($l->batch->expiry_date ? ' (exp '.$l->batch->expiry_date->format('d M Y').')' : '') : null, 'serials' => $l->serials ?? [],
                ])->values()->all(),
            ],
            'can_ship' => $d->status === 'draft' && $user->can('pengiriman.kelola'),
            'urls' => [
                'index' => route('admin.mobile.gudang.kirim.index'),
                'ship' => route('admin.mobile.gudang.kirim.ship', $d->id),
                'pdf' => route('documents.pdf', ['type' => 'delivery', 'id' => $d->id]),
                'bast' => route('documents.pdf', ['type' => 'bast', 'id' => $d->id]),
                'desktop' => route('admin.sales.delivery-orders.show', $d->id),
            ],
        ]);
    }

    /** Stok keluar, serial terjual, dan jurnal HPP terjadi di DeliveryOrder::ship; izin dan status dicek ulang oleh controller desktop. */
    public function ship(Request $request, int $delivery): RedirectResponse
    {
        return app(DeliveryOrderController::class)->ship($request, (string) $delivery);
    }
}

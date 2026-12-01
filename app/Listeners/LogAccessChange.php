<?php

namespace App\Listeners;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Spatie\Permission\Events\PermissionAttachedEvent;
use Spatie\Permission\Events\PermissionDetachedEvent;
use Spatie\Permission\Events\RoleAttachedEvent;
use Spatie\Permission\Events\RoleDetachedEvent;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/** Mencatat siapa memberi atau mencabut peran pada pengguna dan hak akses pada peran. */
class LogAccessChange
{
    public function handle(RoleAttachedEvent|RoleDetachedEvent|PermissionAttachedEvent|PermissionDetachedEvent $event): void
    {
        $isRole = $event instanceof RoleAttachedEvent || $event instanceof RoleDetachedEvent;
        $given = $event instanceof RoleAttachedEvent || $event instanceof PermissionAttachedEvent;
        $items = $isRole ? $event->rolesOrIds : $event->permissionsOrIds;
        $names = $this->names($isRole ? Role::class : Permission::class, $items);

        if ($names->isEmpty()) {
            return;
        }

        $what = $isRole ? 'Peran' : 'Hak akses';
        activity('akses')->performedOn($event->model)->event($given ? 'attached' : 'detached')
            ->withProperties([$isRole ? 'roles' : 'permissions' => $names->all()])
            ->log($what.($given ? ' diberikan: ' : ' dicabut: ').$names->implode(', '));
    }

    /**
     * @param  class-string<Role|Permission>  $model
     * @return Collection<int, string>
     */
    private function names(string $model, mixed $items): Collection
    {
        $named = collect(is_iterable($items) ? $items : [$items])->map(fn ($item) => $item instanceof Model ? (string) $item->getAttribute('name') : (string) $item);
        $ids = $named->filter(fn (string $value) => ctype_digit($value));

        return $named->diff($ids)->merge($model::whereKey($ids->all())->pluck('name'))->sort()->values();
    }
}

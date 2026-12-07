<?php

namespace Tests\Feature;

use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\FinanceVoucher;
use App\Domain\Accounting\Models\Journal;
use App\Domain\Accounting\Support\Chart;
use App\Domain\FieldService\Models\ServiceReport;
use App\Domain\Inventory\Models\Item;
use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Inventory\Models\StockReceipt;
use App\Domain\Inventory\Models\Warehouse;
use App\Domain\Inventory\Support\Stock;
use App\Models\User;
use App\Support\Access;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MorphAliasMigrationTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function migration(): Migration
    {
        $path = database_path('migrations/2026_12_06_090000_use_morph_aliases.php');

        // Migrator sudah memuat berkas ini sekali (anonymous class); minta instance yang sama, jangan include ulang.
        return (fn () => $this->resolvePath($path))->call(app('migrator'));
    }

    private function receipt(): StockReceipt
    {
        $warehouse = Warehouse::create(['code' => 'GD1', 'name' => 'Gudang Utama', 'is_default' => true]);

        return StockReceipt::create(['number' => 'SR-T1', 'warehouse_id' => $warehouse->id, 'received_on' => today()]);
    }

    public function test_legacy_class_names_in_every_polymorphic_column_become_aliases(): void
    {
        $user = User::factory()->withRole(Access::KEUANGAN)->create();
        $role = Role::findByName(Access::KEUANGAN);
        $voucher = FinanceVoucher::factory()->create();
        $receipt = $this->receipt();

        $journal = Journal::create(['number' => 'JV-T1', 'date' => today(), 'description' => 'uji', 'kind' => 'manual', 'source_type' => 'x', 'source_id' => $voucher->id]);
        $movement = Stock::move(Item::create(['sku' => 'T-1', 'name' => 'Tip', 'unit' => 'unit', 'sell_price' => 1]), $receipt->warehouse_id, 1, 'receipt', null, $receipt);

        $report = ServiceReport::factory()->create();
        Storage::fake(config('media-library.disk_name', 'public'));
        $photo = UploadedFile::fake()->image('a.jpg');
        $media = $report->addMedia($photo->getRealPath())->usingFileName('foto.jpg')->preservingOriginal()->toMediaCollection('before');

        $user->givePermissionTo('konten.kelola');
        $activity = Activity::create(['log_name' => 'uji', 'description' => 'uji', 'subject_type' => 'x', 'subject_id' => 1, 'causer_type' => 'x', 'causer_id' => $user->id]);
        $roleLog = Activity::create(['log_name' => 'uji', 'description' => 'peran', 'subject_type' => 'x', 'subject_id' => $role->id]);
        DB::table('notifications')->insert(['id' => '00000000-0000-0000-0000-000000000001', 'type' => 'x', 'notifiable_type' => 'x', 'notifiable_id' => $user->id, 'data' => '{}']);

        // Jadikan semuanya berformat lama (sebelum refactor).
        DB::table('journals')->where('id', $journal->id)->update(['source_type' => 'App\\Models\\FinanceVoucher']);
        DB::table('stock_movements')->where('id', $movement->id)->update(['source_type' => 'App\\Models\\StockReceipt']);
        DB::table('activity_log')->where('id', $activity->id)->update(['subject_type' => 'App\\Models\\Invoice', 'causer_type' => 'App\\Models\\User']);
        DB::table('activity_log')->where('id', $roleLog->id)->update(['subject_type' => 'Spatie\\Permission\\Models\\Role']);
        DB::table('media')->where('id', $media->id)->update(['model_type' => 'App\\Models\\ServiceReport']);
        DB::table('model_has_roles')->where('model_id', $user->id)->update(['model_type' => 'App\\Models\\User']);
        DB::table('model_has_permissions')->where('model_id', $user->id)->update(['model_type' => 'App\\Models\\User']);
        DB::table('notifications')->update(['notifiable_type' => 'App\\Models\\User']);
        // Baris beralias yang sempat ditulis kode baru untuk pasangan yang sama: baris lama dibuang, bukan bentrok.
        DB::table('model_has_roles')->insert(['role_id' => $role->id, 'model_type' => 'user', 'model_id' => $user->id]);

        $migration = $this->migration();
        $migration->up();
        $migration->up(); // idempoten

        $this->assertSame('finance_voucher', DB::table('journals')->where('id', $journal->id)->value('source_type'));
        $this->assertSame('stock_receipt', DB::table('stock_movements')->where('id', $movement->id)->value('source_type'));
        $this->assertSame(['invoice', 'user'], [DB::table('activity_log')->where('id', $activity->id)->value('subject_type'), DB::table('activity_log')->where('id', $activity->id)->value('causer_type')]);
        $this->assertSame('role', DB::table('activity_log')->where('id', $roleLog->id)->value('subject_type'));
        $this->assertSame('service_report', DB::table('media')->where('id', $media->id)->value('model_type'));
        $this->assertSame(['user'], DB::table('model_has_roles')->where('model_id', $user->id)->pluck('model_type')->all());
        $this->assertSame(['user'], DB::table('model_has_permissions')->where('model_id', $user->id)->pluck('model_type')->all());
        $this->assertSame('user', DB::table('notifications')->value('notifiable_type'));

        $this->assertTrue($user->fresh()->hasRole(Access::KEUANGAN), 'peran pengguna tetap terbaca setelah dialiaskan');
        $this->assertTrue($user->fresh()->can('konten.kelola'));

        $migration->down();
        $this->assertSame('App\\Models\\FinanceVoucher', DB::table('journals')->where('id', $journal->id)->value('source_type'));
        $this->assertSame('Spatie\\Permission\\Models\\Role', DB::table('activity_log')->where('id', $roleLog->id)->value('subject_type'));
        $this->assertSame('App\\Models\\User', DB::table('notifications')->value('notifiable_type'));
    }

    public function test_main_polymorphic_relations_load_the_right_model(): void
    {
        $actor = User::factory()->withRole(Access::ADMIN_SISTEM)->create();
        $this->actingAs($actor);

        $voucher = FinanceVoucher::factory()->create();
        Chart::ensure();
        [$debit, $credit] = Account::where('is_active', true)->limit(2)->get()->all();
        $journal = Journal::record(today(), 'uji', [['account' => $debit, 'debit' => 100], ['account' => $credit, 'credit' => 100]], ['source' => $voucher]);
        $this->assertSame('finance_voucher', $journal->getRawOriginal('source_type'));
        $this->assertTrue(Journal::find($journal->id)->source->is($voucher));

        $receipt = $this->receipt();
        $movement = Stock::move(Item::create(['sku' => 'T-2', 'name' => 'Tip', 'unit' => 'unit', 'sell_price' => 1]), $receipt->warehouse_id, 2, 'receipt', $actor, $receipt);
        $this->assertSame('stock_receipt', $movement->getRawOriginal('source_type'));
        $this->assertTrue(StockMovement::find($movement->id)->source->is($receipt));

        $target = User::factory()->create(['name' => 'Lama']);
        $target->update(['name' => 'Baru']);
        $log = Activity::where('subject_type', 'user')->where('subject_id', $target->id)->where('event', 'updated')->firstOrFail();
        $this->assertTrue($log->subject->is($target));
        $this->assertTrue($log->causer->is($actor));

        Storage::fake(config('media-library.disk_name', 'public'));
        $report = ServiceReport::factory()->create();
        $photo = UploadedFile::fake()->image('b.jpg');
        $media = $report->addMedia($photo->getRealPath())->usingFileName('foto.jpg')->preservingOriginal()->toMediaCollection('before');
        $this->assertSame('service_report', $media->getRawOriginal('model_type'));
        $this->assertTrue(Media::find($media->id)->model->is($report));
    }
}

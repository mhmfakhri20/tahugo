<?php

use App\Models\Attendance;
use App\Models\CashEntry;
use App\Models\Location;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\Shift;
use App\Models\StockRequest;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Storage;

test('DemoSeeder builds 14 days of data through the services and the ledger stays consistent', function () {
    Storage::fake('local');
    atWib('14:00', '2026-11-18');

    // `migrate:fresh --seed` runs the demo too when SEED_DEMO_DATA is on (off by default in tests).
    config(['tahugo.seed_demo' => true]);
    $this->seed(DatabaseSeeder::class);

    // Each outlet has one day off in the period.
    expect(Shift::where('status', 'closed')->count())->toBe(DemoSeeder::DAYS * 2 - 2)
        // Today the outlet demo starts at "Absen masuk": no attendance, no shift, no sales yet.
        ->and(Shift::where('status', 'open')->count())->toBe(0)
        ->and(Attendance::whereDate('server_time', '2026-11-18')->count())->toBe(0)
        ->and(Sale::whereDate('created_at', '2026-11-18')->exists())->toBeFalse()
        ->and(Sale::count())->toBeGreaterThan(200)
        ->and(Sale::where('status', 'void')->exists())->toBeTrue()
        ->and(Attendance::count())->toBe((DemoSeeder::DAYS * 2 - 2) * 2)
        ->and(CashEntry::where('status', 'approved')->whereNotNull('shift_id')->exists())->toBeTrue()
        ->and(CashEntry::where('status', 'rejected')->exists())->toBeTrue()
        ->and(CashEntry::where('status', 'pending')->exists())->toBeTrue()
        ->and(Purchase::count())->toBeGreaterThan(0)
        ->and(StockRequest::where('status', 'received')->count())->toBeGreaterThan(0)
        ->and(Sale::min('created_at'))->toStartWith('2026-11-04')
        // Open queues so each role has something to see.
        ->and(StockRequest::where('status', 'pending')->count())->toBe(2)
        ->and(StockRequest::where('status', 'approved')->count())->toBe(1)
        ->and(StockRequest::where('status', 'shipped')->count())->toBe(1);

    // Variety for the presentation (D-6).
    expect(Attendance::where('flags->late', true)->exists())->toBeTrue()
        ->and(Attendance::where('flags->early_leave', true)->exists())->toBeTrue()
        ->and(Purchase::distinct()->count('supplier'))->toBeGreaterThanOrEqual(2)
        ->and(CashEntry::where('fund_source', 'business')->whereNull('shift_id')->whereNull('source_type')->exists())->toBeTrue();

    // Two staff per outlet take turns.
    Location::query()->outlets()->each(function (Location $outlet) {
        expect(Attendance::where('location_id', $outlet->id)->distinct()->count('user_id'))->toBe(2);
    });

    // The stronger outlet sells more.
    $fji = Location::where('code', 'FJI')->value('id');
    $bkk = Location::where('code', 'BKK')->value('id');
    expect(Sale::where('location_id', $fji)->count())->toBeGreaterThan(Sale::where('location_id', $bkk)->count());

    // Placeholder photos are real images, not 1×1 pixels.
    $photo = Attendance::query()->whereNotNull('photo_path')->value('photo_path');
    expect(getimagesizefromstring(Storage::disk('local')->get($photo))[0])->toBe(320);

    $this->artisan('stock:verify')->assertSuccessful();

    // Running it again does not duplicate the data.
    $count = Sale::count();
    $this->seed(DemoSeeder::class);
    expect(Sale::count())->toBe($count);
});

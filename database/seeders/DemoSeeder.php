<?php

namespace Database\Seeders;

use App\Enums\PaymentMethod;
use App\Enums\ProductType;
use App\Enums\SalesChannel;
use App\Exceptions\InsufficientStockException;
use App\Models\CashEntry;
use App\Models\ExpenseCategory;
use App\Models\Item;
use App\Models\Location;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Shift;
use App\Models\User;
use App\Services\AttendanceService;
use App\Services\CashService;
use App\Services\PurchaseService;
use App\Services\SaleService;
use App\Services\ShiftService;
use App\Services\StockAdjustmentService;
use App\Services\StockRequestService;
use App\Services\StockService;
use App\Support\Qty;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;

/**
 * DEMO data (PRD §12): 14 days of realistic activity for 2 outlets, for the dashboard & reports.
 * Not part of DatabaseSeeder and never runs in production:
 *
 *     php artisan db:seed --class=DemoSeeder
 *
 * Everything goes through the existing services (attendance, shifts, sales, cash, stock requests,
 * purchases) with a simulated clock, so the stock ledger and cash stay consistent (BR-3).
 * All names, prices and amounts are PLACEHOLDERS.
 */
class DemoSeeder extends Seeder
{
    public const DAYS = 14;

    /** Outlet stock levels to restock up to (placeholder). */
    private const OUTLET_TARGET = [
        'Tahu mentah' => 600, 'Bumbu tabur' => 3000, 'Saus' => 80, 'Minyak goreng' => 6,
        'Kemasan kecil' => 80, 'Kemasan besar' => 60, 'Plastik' => 150,
    ];

    /** Restock when an outlet falls below this share of the target. */
    private const RESTOCK_RATIO = 0.35;

    /** Average sales per day before the weekday / outlet / trend factors. */
    private const BASE_SALES_PER_DAY = 22;

    /** Busier on weekends, quieter at the start of the week (Carbon dayOfWeek: 0 = Sunday). */
    private const WEEKDAY_FACTOR = [0 => 1.3, 1 => 0.8, 2 => 0.85, 3 => 0.9, 4 => 0.95, 5 => 1.1, 6 => 1.35];

    /** Fajar Indah is the stronger outlet, so "Kinerja outlet" shows a clear difference. */
    private const OUTLET_FACTOR = ['FJI' => 1.25, 'BKK' => 0.85];

    /** Daily growth over the demo period, so trends point upward. */
    private const DAILY_GROWTH = 0.015;

    /** Rush hours: [from hour, to hour, weight %]. */
    private const SALE_WINDOWS = [[9, 11, 15], [11, 14, 35], [14, 16, 15], [16, 19, 30], [19, 21, 5]];

    /** Channel mix per outlet (weights): Batas Kota sells more through delivery platforms. */
    private const CHANNEL_MIX = [
        'FJI' => ['offline' => 65, 'gofood' => 15, 'grabfood' => 13, 'shopeefood' => 7],
        'BKK' => ['offline' => 45, 'gofood' => 25, 'grabfood' => 20, 'shopeefood' => 10],
    ];

    /** Share (%) of offline sales paid with QRIS. */
    private const QRIS_SHARE = ['FJI' => 30, 'BKK' => 20];

    /** Product mix (weights): packages sell better on weekends. */
    private const PRODUCT_MIX = [
        'weekday' => ['Tahu Go Reguler' => 50, 'Paket isi 5' => 30, 'Paket isi 10' => 20],
        'weekend' => ['Tahu Go Reguler' => 35, 'Paket isi 5' => 35, 'Paket isi 10' => 30],
    ];

    /** Each outlet is closed one day in the period (days ago; not today or yesterday). */
    private const DAY_OFF = ['FJI' => 9, 'BKK' => 5];

    /** Counted cash − expected cash at closing; mostly exact. */
    private const CASH_DIFFERENCES = [0, 0, 0, 0, 0, 0, -2_000, -5_000, 1_000, 2_000, -10_000, -15_000, -25_000];

    private const VOID_REASONS = ['Salah input produk (demo)', 'Pelanggan batal (demo)', 'Salah pilih kanal (demo)'];

    /** category => [descriptions, min amount, max amount] */
    private const EXPENSES = [
        'Bahan dadakan' => [['Beli cabai rawit (demo)', 'Beli bawang goreng (demo)', 'Beli daun jeruk (demo)', 'Beli tisu (demo)'], 8_000, 40_000],
        'Gas/LPG' => [['Isi ulang LPG 3 kg (demo)'], 22_000, 25_000],
        'Kebersihan' => [['Sabun cuci piring (demo)', 'Kantong sampah (demo)', 'Lap & spons (demo)'], 5_000, 20_000],
        'Parkir/retribusi' => [['Retribusi pasar (demo)', 'Parkir motor (demo)'], 2_000, 5_000],
        'Transport' => [['Ongkos ojek ambil bahan (demo)', 'Bensin motor antar pesanan (demo)'], 10_000, 20_000],
    ];

    private const REJECT_REASONS = [
        'Nota tidak sesuai nominal (demo)',
        'Foto nota buram, tidak terbaca (demo)',
        'Bukan kebutuhan outlet (demo)',
    ];

    /** item => [min qty, max qty, reason] */
    private const WASTE = [
        'Tahu mentah' => [2, 6, 'Tahu basi (demo)'],
        'Saus' => [1, 2, 'Saus bocor (demo)'],
        'Kemasan kecil' => [1, 3, 'Kemasan sobek (demo)'],
        'Plastik' => [2, 5, 'Plastik rusak (demo)'],
    ];

    /** Warehouse supplier per item category. */
    private const SUPPLIERS = [
        'tahu' => 'Pabrik Tahu Pak Darto (demo)',
        'bumbu' => 'Toko Bumbu Sari Rasa (demo)',
        'packaging' => 'Grosir Kemasan Jaya (demo)',
        'lainnya' => 'Agen Minyak Barokah (demo)',
    ];

    private User $owner;

    private User $admin;

    /** @var Collection<int, Product> */
    private Collection $products;

    /** @var Collection<string, Item> */
    private Collection $items;

    private Location $warehouse;

    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->error('DemoSeeder tidak boleh dijalankan di production.');

            return;
        }

        if (! User::query()->where('username', 'owner')->exists()) {
            // Base data only: DatabaseSeeder must not start a second (nested) demo run.
            config(['tahugo.seed_demo' => false]);
            $this->call(DatabaseSeeder::class);
        }

        if (Sale::query()->exists()) {
            $this->command?->warn('Sudah ada data penjualan. Jalankan `php artisan migrate:fresh --seed` dulu bila ingin data demo baru.');

            return;
        }

        mt_srand(2026);
        $realNow = CarbonImmutable::now();

        try {
            $this->prepare();
            $this->simulate($realNow);
            $this->businessExpenses($realNow);
            $this->verifyExpenses($realNow);
            $this->openQueues($realNow);
        } finally {
            Date::setTestNow();
        }

        $this->command?->info('Data demo '.self::DAYS.' hari selesai dibuat.');
    }

    private function prepare(): void
    {
        $this->owner = User::query()->where('username', 'owner')->firstOrFail();
        $this->admin = User::query()->where('username', 'gudang')->firstOrFail();
        $this->warehouse = app(StockRequestService::class)->defaultWarehouse();
        $this->items = Item::query()->get()->keyBy('name');

        $this->products = Product::query()->active()->with(['prices', 'recipes'])->get()
            ->filter(fn (Product $p) => $p->recipes->isNotEmpty() && ($p->priceFor(SalesChannel::Offline) ?? 0) > 0)
            ->values();

        if ($this->products->isEmpty()) {
            throw new \RuntimeException('Tidak ada produk dengan harga & resep. Jalankan DatabaseSeeder (PosPlaceholderSeeder) dulu.');
        }

        // Placeholder coordinates / hours / target ONLY where still empty ([TBD] §15-2, §15-9).
        $placeholder = [
            'FJI' => ['latitude' => -7.5560000, 'longitude' => 110.8310000, 'monthly_target' => 15_000_000],
            'BKK' => ['latitude' => -7.5980000, 'longitude' => 110.9520000, 'monthly_target' => 10_000_000],
        ];

        foreach (Location::query()->outlets()->active()->get() as $outlet) {
            $data = $placeholder[$outlet->code] ?? ['latitude' => -7.57, 'longitude' => 110.85, 'monthly_target' => null];
            $outlet->update(array_filter([
                'latitude' => $outlet->latitude ?? $data['latitude'],
                'longitude' => $outlet->longitude ?? $data['longitude'],
                'open_time' => $outlet->open_time ?? '08:00',
                'close_time' => $outlet->close_time ?? '21:00',
                'monthly_target' => $outlet->monthly_target ?? $data['monthly_target'],
            ], fn ($value) => $value !== null));
        }
    }

    private function simulate(CarbonImmutable $realNow): void
    {
        $outlets = Location::query()->outlets()->active()->orderBy('id')->get()
            ->map(fn (Location $outlet) => [
                'outlet' => $outlet->fresh(),
                'staff' => User::query()->active()->with('location')->where('location_id', $outlet->id)->orderBy('id')->get(),
            ])
            ->filter(fn (array $row) => $row['staff']->isNotEmpty())
            ->values();

        for ($daysAgo = self::DAYS; $daysAgo >= 0; $daysAgo--) {
            $day = $realNow->startOfDay()->subDays($daysAgo);

            foreach ($outlets as $row) {
                // Staff take turns day by day; today it is the first one (e.g. outlet_fji).
                $staff = $row['staff'][$daysAgo % $row['staff']->count()];

                if ($daysAgo === 0) {
                    $this->prepareToday($row['outlet'], $staff, $realNow);
                } elseif ((self::DAY_OFF[$row['outlet']->code] ?? null) !== $daysAgo) {
                    $this->simulateDay($row['outlet'], $staff, $day, self::DAYS - $daysAgo);
                }
            }
        }
    }

    /**
     * Today the staff has not clocked in nor opened a shift yet: the outlet demo starts at
     * "Absen masuk" (selfie + GPS) → "Buka shift". Only the stock is topped up beforehand.
     */
    private function prepareToday(Location $outlet, User $staff, CarbonImmutable $realNow): void
    {
        $this->restockIfLow($outlet, $staff, max($realNow->startOfDay(), $realNow->subHour()), force: true);
    }

    /**
     * One business day: varying crowd (weekday × outlet × growth), rush hours, late arrivals,
     * early leaves, expenses, waste and a closing with a cash difference.
     */
    private function simulateDay(Location $outlet, User $staff, CarbonImmutable $day, int $dayIndex): void
    {
        $attendance = app(AttendanceService::class);
        $shifts = app(ShiftService::class);
        $cash = app(CashService::class);
        $isWeekend = $day->isWeekend();

        // ~20% late (after the 08:00 standard opening; at least once per outlet), otherwise just before opening.
        $clockIn = mt_rand(1, 100) <= 20 || $dayIndex === 2
            ? $day->setTime(8, 5)->addMinutes(mt_rand(0, 30))
            : $day->setTime(7, 40)->addMinutes(mt_rand(0, 18));
        $this->at($clockIn);
        $attendance->clockIn($staff, $this->photo('selfie', $staff->initials()), (float) $outlet->latitude, (float) $outlet->longitude, mt_rand(5, 25));

        $this->restockIfLow($outlet, $staff, $clockIn->addMinutes(2));

        $this->at($clockIn->addMinutes(8));
        $shift = $shifts->open($staff, 100_000);

        // ~10% leave early (before the 21:00 standard closing); at least once per outlet.
        $close = mt_rand(1, 100) <= 10 || $dayIndex === 4
            ? $day->setTime(20, 10)->addMinutes(mt_rand(0, 30))
            : $day->setTime(21, 0)->addMinutes(mt_rand(0, 25));

        $times = collect(range(1, $this->dailySalesCount($outlet, $day, $dayIndex)))
            ->map(fn () => $this->saleTime($day))
            ->filter(fn (CarbonImmutable $time) => $time->lessThan($close->subMinutes(10)))
            ->sort()
            ->values();

        foreach ($times as $time) {
            $this->at($time);
            $sale = $this->sell($outlet, $staff, $time, $isWeekend);

            if ($sale && mt_rand(1, 100) <= 3) {
                $this->at($time->addMinutes(2));
                app(SaleService::class)->void($sale, $staff, self::VOID_REASONS[array_rand(self::VOID_REASONS)]);
            }
        }

        // Expenses (a bit more on weekends) & occasional other income.
        $categories = ExpenseCategory::query()->pluck('id', 'name');

        foreach (range(1, mt_rand(0, $isWeekend ? 4 : 3)) as $i) {
            $name = array_rand(self::EXPENSES);
            [$descriptions, $min, $max] = self::EXPENSES[$name];
            $this->at($day->setTime(10, 0)->addMinutes(mt_rand(0, 9 * 60)));
            $cash->recordExpense($staff, [
                'category_id' => $categories->get($name) ?? $categories->first(),
                'amount' => (int) round(mt_rand($min, $max) / 500) * 500,
                'description' => $descriptions[array_rand($descriptions)],
                'fund_source' => mt_rand(1, 100) <= 80 ? 'outlet_cash' : 'personal',
            ], $this->photo('receipt', 'NOTA'));
        }

        if (mt_rand(1, 7) === 1) {
            $this->at($day->setTime(13, 15));
            $cash->recordIncome($staff, 50_000, 'Tambahan uang kembalian dari pemilik (demo)');
        }

        // Waste on about a third of the days, before closing.
        if (mt_rand(1, 3) === 1) {
            $name = array_rand(self::WASTE);
            [$min, $max, $reason] = self::WASTE[$name];
            $item = $this->items->get($name);
            $qty = mt_rand($min, $max);
            $this->at($close->subMinutes(20));

            if ($item && Qty::cmp(app(StockService::class)->balance($outlet, $item), $qty) >= 0) {
                app(StockAdjustmentService::class)->waste($outlet, $item, $qty, $reason, $staff);
            }
        }

        // Close: counted cash = expected ± a difference.
        $this->at($close);
        $expected = $shifts->expectedCash($shift->fresh());
        $difference = self::CASH_DIFFERENCES[array_rand(self::CASH_DIFFERENCES)];
        $shifts->close($shift->fresh(), $staff, max(0, $expected + $difference), $this->photo('outlet', $outlet->code));

        $this->at($close->addMinutes(4));
        $attendance->clockOut($staff, $this->photo('selfie', $staff->initials()), (float) $outlet->latitude, (float) $outlet->longitude, mt_rand(5, 25));
    }

    /**
     * Number of sales: base × weekday factor × outlet factor × growth × noise (±15%).
     */
    private function dailySalesCount(Location $outlet, CarbonImmutable $day, int $dayIndex): int
    {
        $count = self::BASE_SALES_PER_DAY
            * self::WEEKDAY_FACTOR[$day->dayOfWeek]
            * (self::OUTLET_FACTOR[$outlet->code] ?? 1.0)
            * (1 + self::DAILY_GROWTH * $dayIndex)
            * (mt_rand(85, 115) / 100);

        return max(8, (int) round($count));
    }

    /**
     * A sale moment inside one of the weighted rush-hour windows.
     */
    private function saleTime(CarbonImmutable $day): CarbonImmutable
    {
        $windows = collect(self::SALE_WINDOWS)->mapWithKeys(fn (array $window, int $index) => [$index => $window[2]])->all();
        [$from, $to] = self::SALE_WINDOWS[(int) $this->pick($windows)];

        return $day->setTime($from, 0)->addMinutes(mt_rand(0, ($to - $from) * 60 - 1));
    }

    /**
     * Weighted random choice.
     *
     * @param  array<int|string, int>  $weights
     */
    private function pick(array $weights): int|string
    {
        $roll = mt_rand(1, array_sum($weights));

        foreach ($weights as $key => $weight) {
            $roll -= $weight;

            if ($roll <= 0) {
                return $key;
            }
        }

        return array_key_last($weights);
    }

    private function sell(Location $outlet, User $staff, CarbonImmutable $time, bool $isWeekend = false, bool $retry = true): ?Sale
    {
        $channel = SalesChannel::from((string) $this->pick(self::CHANNEL_MIX[$outlet->code] ?? self::CHANNEL_MIX['FJI']));

        // 1 product most of the time, sometimes 2 different ones.
        $mix = self::PRODUCT_MIX[$isWeekend ? 'weekend' : 'weekday'];
        $weights = $this->products->mapWithKeys(fn (Product $p) => [$p->id => $mix[$p->name] ?? 20])->all();
        $productIds = collect([$this->pick($weights)]);

        if (mt_rand(1, 100) <= 25 && count($weights) > 1) {
            $productIds->push($this->pick(array_diff_key($weights, [$productIds->first() => 0])));
        }

        $lines = $productIds
            ->map(fn (int|string $id) => $this->products->firstWhere('id', $id))
            ->map(fn (Product $p) => [
                'product_id' => $p->id,
                'qty' => $p->type === ProductType::Single ? mt_rand(2, 6) : mt_rand(1, 2),
                'price' => $p->priceFor($channel) ?? 0,
            ])
            ->filter(fn (array $line) => $line['price'] > 0)
            ->values();

        if ($lines->isEmpty()) {
            return null;
        }

        $total = $lines->sum(fn (array $line) => $line['price'] * $line['qty']);
        $qrisShare = self::QRIS_SHARE[$outlet->code] ?? 25;
        $method = $channel === SalesChannel::Offline ? (mt_rand(1, 100) <= $qrisShare ? PaymentMethod::Qris : PaymentMethod::Cash) : null;
        $cash = $method === PaymentMethod::Cash ? (mt_rand(0, 1) ? $total : (int) ceil($total / 10_000) * 10_000) : null;

        try {
            return app(SaleService::class)->checkout(
                $staff,
                $channel,
                $lines->map(fn (array $line) => ['product_id' => $line['product_id'], 'qty' => $line['qty']])->all(),
                $method,
                $cash,
                $channel === SalesChannel::Offline ? null : strtoupper(substr($channel->value, 0, 2)).'-'.mt_rand(100000, 999999),
            );
        } catch (InsufficientStockException) {
            if (! $retry) {
                return null;
            }

            $this->restockIfLow($outlet, $staff, $time, force: true);
            $this->at($time->addMinute());

            return $this->sell($outlet, $staff, $time->addMinute(), $isWeekend, retry: false);
        }
    }

    /**
     * Request → approve → (purchase if needed) → ship → receive, through the services (INV-4..8).
     */
    private function restockIfLow(Location $outlet, User $staff, CarbonImmutable $time, bool $force = false): void
    {
        $stock = app(StockService::class);
        $requests = app(StockRequestService::class);
        $balances = $stock->balancesFor($outlet);

        $needs = collect(self::OUTLET_TARGET)
            ->filter(fn ($target, $name) => $this->items->has($name))
            ->mapWithKeys(fn ($target, $name) => [$this->items[$name]->id => [
                'target' => $target,
                'balance' => (float) ($balances[$this->items[$name]->id] ?? 0),
            ]]);

        $low = $needs->contains(fn (array $row) => $row['balance'] < $row['target'] * self::RESTOCK_RATIO);

        if (! $low && ! $force) {
            return;
        }

        $quantities = $needs
            ->map(fn (array $row) => (int) max(0, $row['target'] - $row['balance']))
            ->filter(fn (int $qty) => $qty > 0)
            ->all();

        if ($quantities === []) {
            return;
        }

        $this->at($time);
        $request = $requests->create($outlet, $quantities, 'Stok menipis (demo)', $staff);

        $this->at($time->addMinutes(1));
        $request = $requests->approve($request, [], $this->owner);

        $this->at($time->addMinutes(2));
        $this->purchaseIfNeeded($quantities, $time->addMinutes(2));

        $this->at($time->addMinutes(3));
        $request = $requests->ship($request->fresh('items'), [], null, $this->admin);

        $this->at($time->addMinutes(4));
        $received = [];
        $note = null;

        if (mt_rand(1, 100) <= 15) {
            $line = $request->items->first();
            $received[$line->id] = max(0, (float) $line->qty_shipped - 1);
            $note = 'Satu kurang saat diterima (demo)';
        }

        $requests->receive($request->fresh('items'), $received, $note, $staff);
    }

    /**
     * @param  array<int, int>  $quantities  item_id => qty needed from the warehouse
     */
    private function purchaseIfNeeded(array $quantities, CarbonImmutable $time): void
    {
        $balances = app(StockService::class)->balancesFor($this->warehouse);
        $bySupplier = [];

        foreach ($quantities as $itemId => $qty) {
            $missing = $qty - (float) ($balances[$itemId] ?? 0);

            if ($missing > 0) {
                $item = $this->items->firstWhere('id', $itemId);
                $supplier = self::SUPPLIERS[$item->category->value] ?? 'Pemasok langganan (demo)';
                $bySupplier[$supplier][] = [
                    'item_id' => $itemId,
                    'qty' => (int) ceil($missing * 3),
                    'unit_price' => $this->fluctuatingPrice($item->name),
                ];
            }
        }

        // One purchase per supplier, most with a receipt photo.
        foreach ($bySupplier as $supplier => $lines) {
            $this->at($time);
            app(PurchaseService::class)->record(
                $this->warehouse,
                ['supplier' => $supplier, 'purchase_date' => $time->toDateString()],
                $lines,
                mt_rand(1, 100) <= 70 ? $this->photo('receipt', 'NOTA') : null,
                $this->admin,
            );
        }
    }

    /**
     * Placeholder purchase price ±8%, rounded (Rp5 below Rp1.000, Rp100 above).
     */
    private function fluctuatingPrice(string $name): int
    {
        $price = $this->placeholderPrice($name) * mt_rand(92, 108) / 100;
        $step = $price < 1_000 ? 5 : 100;

        return max($step, (int) round($price / $step) * $step);
    }

    /**
     * CASH-6: owner-level expenses inside the period (rent, electricity, internet, weekly wages),
     * so the profit & loss report is complete.
     */
    private function businessExpenses(CarbonImmutable $realNow): void
    {
        $cash = app(CashService::class);
        $categories = ExpenseCategory::query()->pluck('id', 'name');
        $start = $realNow->startOfDay()->subDays(self::DAYS);

        foreach (Location::query()->outlets()->active()->orderBy('id')->get() as $index => $outlet) {
            $staffCount = max(1, User::query()->active()->where('location_id', $outlet->id)->count());

            $this->at($start->setTime(9, 0)->addMinutes($index * 5));
            $cash->recordBusinessExpense($this->owner, [
                'location_id' => $outlet->id,
                'amount' => $index === 0 ? 1_500_000 : 1_000_000,
                'description' => 'Sewa tempat bulan ini (demo)',
            ], $this->photo('receipt', 'NOTA'));

            $this->at($start->addDays(3)->setTime(10, 0)->addMinutes($index * 5));
            $cash->recordBusinessExpense($this->owner, [
                'location_id' => $outlet->id,
                'category_id' => $categories->get('Listrik'),
                'amount' => mt_rand(180, 260) * 1_000,
                'description' => 'Token listrik outlet (demo)',
            ]);

            $this->at($start->addDays(7)->setTime(19, 0)->addMinutes($index * 5));
            $cash->recordBusinessExpense($this->owner, [
                'location_id' => $outlet->id,
                'amount' => $staffCount * 350_000,
                'description' => 'Gaji mingguan penjaga (demo)',
            ]);
        }

        $this->at($start->addDays(5)->setTime(11, 0));
        $cash->recordBusinessExpense($this->owner, [
            'category_id' => $categories->get('Lain-lain'),
            'amount' => 150_000,
            'description' => 'Paket internet & pulsa (demo)',
        ]);
    }

    /**
     * The owner verifies most expenses older than yesterday: ~85% approved, the rest rejected.
     */
    private function verifyExpenses(CarbonImmutable $realNow): void
    {
        $cash = app(CashService::class);

        CashEntry::query()
            ->where('status', 'pending')
            ->whereNotNull('shift_id')
            ->where('created_at', '<', $realNow->subDay()->startOfDay())
            ->orderBy('id')
            ->get()
            ->each(function (CashEntry $entry) use ($cash, $realNow) {
                $this->at(min($entry->created_at->addHours(14), $realNow));

                mt_rand(1, 100) <= 85
                    ? $cash->approve($entry, $this->owner)
                    : $cash->reject($entry, $this->owner, self::REJECT_REASONS[array_rand(self::REJECT_REASONS)]);
            });
    }

    private function placeholderPrice(string $name): int
    {
        return match ($name) {
            'Tahu mentah' => 450,
            'Bumbu tabur' => 60,
            'Saus' => 900,
            'Minyak goreng' => 18_000,
            'Kemasan kecil' => 300,
            'Kemasan besar' => 500,
            'Plastik' => 100,
            default => 1_000,
        };
    }

    private function at(\DateTimeInterface $time): void
    {
        Date::setTestNow($time);
    }

    /**
     * Leave work in the queues so every role sees something to do in the demo:
     * a pending request per outlet (owner › Verifikasi), one approved request to ship
     * (warehouse › Pengiriman) and one shipment waiting to be received (outlet › Stok).
     */
    private function openQueues(CarbonImmutable $realNow): void
    {
        $requests = app(StockRequestService::class);
        $outlets = Location::query()->outlets()->active()->orderBy('id')->get();
        $time = $realNow->subMinutes(30);
        $tahu = $this->items->get('Tahu mentah');
        $saus = $this->items->get('Saus');

        if ($tahu === null || $saus === null) {
            return;
        }

        foreach ($outlets as $index => $outlet) {
            $staff = User::query()->active()->where('location_id', $outlet->id)->orderBy('id')->first();

            if ($staff === null) {
                continue;
            }

            $this->at($time->addMinutes($index));
            $requests->create($outlet, [$tahu->id => 200, $saus->id => 30], 'Persiapan akhir pekan (demo)', $staff);
        }

        if ($first = $outlets->first()) {
            $this->at($time->addMinutes(5));
            $requests->create($first, [$tahu->id => 150], 'Dipesan langsung oleh pemilik (demo)', $this->owner, preApproved: true);
        }

        if ($last = $outlets->count() > 1 ? $outlets->last() : null) {
            $this->at($time->addMinutes(6));
            $request = $requests->create($last, [$saus->id => 20], 'Kiriman saus (demo)', $this->owner, preApproved: true);
            $this->purchaseIfNeeded([$saus->id => 20], $time->addMinutes(7));
            $this->at($time->addMinutes(8));
            $requests->ship($request->fresh('items'), [], null, $this->admin);
        }
    }

    /** @var array<string, string> generated placeholder images, keyed by kind|label */
    private array $photos = [];

    /**
     * Placeholder "camera" photo for the demo (PNG made with GD): a face with initials for
     * attendance selfies, a receipt for expenses, a cart for the closing photo.
     */
    private function photo(string $kind, string $label): UploadedFile
    {
        $key = $kind.'|'.$label;

        $this->photos[$key] ??= $this->drawPhoto($kind, $label);

        return UploadedFile::fake()->createWithContent($kind.'.png', $this->photos[$key]);
    }

    private function drawPhoto(string $kind, string $label): string
    {
        [$width, $height] = $kind === 'receipt' ? [240, 320] : [320, 320];
        $image = imagecreatetruecolor($width, $height);
        $color = fn (string $hex) => imagecolorallocate($image, ...sscanf($hex, '#%02x%02x%02x'));

        $canvas = $color('#FFF9E9');
        $soft = $color('#FFE9A6');
        $primary = $color('#F4C542');
        $brown = $color('#8B633E');
        $text = $color('#38332B');
        $muted = $color('#8B8173');
        $white = $color('#FFFFFF');

        imagefill($image, 0, 0, $canvas);

        $centered = function (int $font, int $y, string $string, int $ink) use ($image, $width): void {
            imagestring($image, $font, (int) (($width - imagefontwidth($font) * strlen($string)) / 2), $y, $string, $ink);
        };

        if ($kind === 'selfie') {
            imagefilledrectangle($image, 0, 0, $width, $height, $soft);
            imagefilledellipse($image, 160, 300, 260, 180, $brown);          // shoulders
            imagefilledellipse($image, 160, 140, 150, 170, $primary);        // face
            imagefilledellipse($image, 132, 125, 14, 14, $text);             // eyes
            imagefilledellipse($image, 188, 125, 14, 14, $text);
            imagearc($image, 160, 160, 60, 40, 20, 160, $text);              // smile
            $centered(5, 20, 'SELFIE DEMO', $brown);
            $centered(5, 290, $label, $white);
        } elseif ($kind === 'receipt') {
            imagefilledrectangle($image, 20, 16, $width - 20, $height - 16, $white);
            $centered(5, 32, 'TOKO DEMO', $text);
            $centered(2, 52, 'nota pembelian', $muted);
            foreach ([90, 115, 140, 165] as $y) {
                imagefilledrectangle($image, 40, $y, 150, $y + 6, $muted);
                imagefilledrectangle($image, 170, $y, 200, $y + 6, $muted);
            }
            imageline($image, 40, 200, $width - 40, 200, $muted);
            imagestring($image, 5, 40, 215, 'TOTAL', $text);
            imagefilledrectangle($image, 150, 218, 200, 228, $text);
            $centered(3, 270, 'LUNAS', $brown);
        } else {
            imagefilledrectangle($image, 0, 200, $width, $height, $soft);    // floor
            imagefilledrectangle($image, 70, 110, 250, 220, $primary);       // cart
            imagefilledrectangle($image, 60, 95, 260, 112, $brown);          // roof
            imagefilledellipse($image, 105, 235, 40, 40, $text);             // wheels
            imagefilledellipse($image, 215, 235, 40, 40, $text);
            $centered(5, 150, 'TAHU GO', $text);
            $centered(5, 30, 'KONDISI OUTLET', $brown);
            $centered(4, 285, $label, $brown);
        }

        ob_start();
        imagepng($image);
        $png = (string) ob_get_clean();

        return $png;
    }
}

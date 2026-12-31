<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Location;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Development-only accounts (PRD §12). Password "password" — NEVER run in production.
 */
class DevUserSeeder extends Seeder
{
    public function run(): void
    {
        // Development data only: never in production (NFR-4).
        if (app()->isProduction()) {
            return;
        }

        $outlets = Location::whereIn('code', ['FJI', 'BKK'])->pluck('id', 'code');

        $users = [
            ['username' => 'owner', 'name' => 'Pemilik', 'role' => Role::Owner, 'location_id' => null],
            ['username' => 'outlet_fji', 'name' => 'Penjaga Fajar Indah', 'role' => Role::OutletStaff, 'location_id' => $outlets['FJI']],
            ['username' => 'outlet_bkk', 'name' => 'Penjaga Batas Kota', 'role' => Role::OutletStaff, 'location_id' => $outlets['BKK']],
            // Second staff per outlet: the demo alternates shifts between the two (D-6).
            ['username' => 'outlet_fji2', 'name' => 'Penjaga 2 Fajar Indah', 'role' => Role::OutletStaff, 'location_id' => $outlets['FJI']],
            ['username' => 'outlet_bkk2', 'name' => 'Penjaga 2 Batas Kota', 'role' => Role::OutletStaff, 'location_id' => $outlets['BKK']],
            ['username' => 'gudang', 'name' => 'Admin Gudang', 'role' => Role::WarehouseAdmin, 'location_id' => null],
        ];

        foreach ($users as $user) {
            User::updateOrCreate(
                ['username' => $user['username']],
                $user + ['password' => 'password', 'is_active' => true],
            );
        }
    }
}

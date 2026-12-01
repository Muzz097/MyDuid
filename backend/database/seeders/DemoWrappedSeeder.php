<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Data demo untuk menguji Monthly Wrapped. HANYA untuk lokal.
 * Jalankan: php artisan db:seed --class=DemoWrappedSeeder
 */
class DemoWrappedSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command->error('Dilarang dijalankan di production.');

            return;
        }

        $user = User::where('email', env('DEMO_EMAIL', 'test@example.com'))->first();
        if (! $user) {
            $this->command->error('User tidak ditemukan. Set DEMO_EMAIL di .env atau daftar dulu.');

            return;
        }

        $wallet = $user->wallets()->where('is_active', true)->first()
            ?? $user->wallets()->create([
                'name' => 'Demo Kas', 'type' => 'cash', 'opening_balance' => 3000000,
                'icon_type' => 'preset', 'icon_key' => 'cash',
            ]);

        $cat = fn (string $name, string $type, string $icon) => $user->categories()
            ->firstOrCreate(['name' => $name, 'type' => $type], ['icon_key' => $icon]);

        $makan = $cat('Makanan', 'expense', 'food');
        $transport = $cat('Transport', 'expense', 'transport');
        $belanja = $cat('Belanja', 'expense', 'shopping');
        $hiburan = $cat('Hiburan', 'expense', 'entertainment');
        $gaji = $cat('Gaji', 'income', 'salary');

        $add = fn ($c, string $type, int $amount, string $date) => $user->transactions()->create([
            'wallet_id' => $wallet->id, 'category_id' => $c->id, 'type' => $type,
            'amount' => $amount, 'transaction_date' => $date,
        ]);

        // Hindari duplikasi bila dijalankan dua kali
        $user->transactions()
            ->whereBetween('transaction_date', ['2026-10-01', '2026-10-31'])->forceDelete();
        $user->transactions()
            ->whereBetween('transaction_date', ['2026-09-01', '2026-09-30'])->forceDelete();

        // ===== September (pembanding) =====
        $add($gaji, 'income', 5000000, '2026-09-01');
        foreach ([3, 7, 10, 14, 17, 21, 24, 28] as $d) {
            $add($makan, 'expense', 45000, sprintf('2026-09-%02d', $d));
        }
        $add($belanja, 'expense', 600000, '2026-09-12');
        $add($transport, 'expense', 120000, '2026-09-15');
        $add($hiburan, 'expense', 150000, '2026-09-20');

        // ===== Oktober (bulan yang di-Wrapped) =====
        $add($gaji, 'income', 5000000, '2026-10-01');

        // Makanan: sering & kecil (jadi kategori paling sering)
        foreach ([2, 3, 5, 6, 8, 9, 10, 12, 13, 15, 16, 19, 20, 22, 23, 26, 27, 29, 30] as $d) {
            $add($makan, 'expense', 38000, sprintf('2026-10-%02d', $d));
        }
        // Transport
        foreach ([2, 6, 9, 13, 16, 20, 23, 27] as $d) {
            $add($transport, 'expense', 22000, sprintf('2026-10-%02d', $d));
        }
        // Belanja: nominal terbesar, satu hari sangat besar (Sabtu 17 Okt)
        $add($belanja, 'expense', 850000, '2026-10-17');
        $add($belanja, 'expense', 250000, '2026-10-24');
        // Hiburan akhir pekan
        $add($hiburan, 'expense', 90000, '2026-10-10');
        $add($hiburan, 'expense', 90000, '2026-10-24');

        $this->command->info('Data demo Oktober & September 2026 dibuat untuk '.$user->email);
    }
}

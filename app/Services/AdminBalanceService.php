<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AdminBalanceService
{
    private const MAX_CENTS = 999999999999999;

    public function apply(
        int $santriId,
        string $direction,
        int $amountCents,
        string $description,
        bool $allowInactive = false
    ): array {
        $santri = DB::table('santri')
            ->where('id', $santriId)
            ->lockForUpdate()
            ->first();

        abort_if($santri === null, 404, 'Santri tidak ditemukan.');

        if ($santri->status !== 'aktif' && ! $allowInactive) {
            throw ValidationException::withMessages([
                'santri_id' => 'Transaksi tidak dapat dilakukan untuk santri nonaktif.',
            ]);
        }

        $saldo = DB::table('saldo')
            ->where('santri_id', $santriId)
            ->lockForUpdate()
            ->first();

        if ($saldo === null) {
            if ($direction === 'keluar') {
                throw ValidationException::withMessages([
                    'nominal' => 'Saldo santri tidak mencukupi.',
                ]);
            }

            $now = now();
            $saldoId = DB::table('saldo')->insertGetId([
                'santri_id' => $santriId,
                'saldo_aktif' => '0.00',
                'terakhir_update' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $saldo = (object) ['id' => $saldoId, 'saldo_aktif' => '0.00'];
        }

        $beforeCents = self::toCents((string) $saldo->saldo_aktif);

        if ($direction === 'keluar' && $amountCents > $beforeCents) {
            throw ValidationException::withMessages([
                'nominal' => 'Saldo santri tidak mencukupi.',
            ]);
        }

        $afterCents = $direction === 'masuk'
            ? $beforeCents + $amountCents
            : $beforeCents - $amountCents;

        if ($afterCents > self::MAX_CENTS) {
            throw ValidationException::withMessages([
                'nominal' => 'Saldo setelah transaksi melebihi batas maksimum.',
            ]);
        }

        $now = now();
        DB::table('saldo')
            ->where('id', $saldo->id)
            ->update([
                'saldo_aktif' => self::fromCents($afterCents),
                'terakhir_update' => $now,
                'updated_at' => $now,
            ]);

        DB::table('detail_saldo')->insert([
            'saldo_id' => $saldo->id,
            'jenis' => $direction,
            'nominal' => self::fromCents($amountCents),
            'saldo_sebelum' => self::fromCents($beforeCents),
            'saldo_sesudah' => self::fromCents($afterCents),
            'keterangan' => $description,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return [
            'saldo_id' => $saldo->id,
            'saldo_sebelum' => self::fromCents($beforeCents),
            'saldo_sesudah' => self::fromCents($afterCents),
        ];
    }

    public static function toCents(string $amount): int
    {
        if (! preg_match('/^(\d+)(?:\.(\d{1,2}))?$/', $amount, $matches)) {
            throw ValidationException::withMessages([
                'nominal' => 'Nominal harus berupa angka dengan maksimal dua angka desimal.',
            ]);
        }

        $fraction = str_pad($matches[2] ?? '', 2, '0');

        return ((int) $matches[1] * 100) + (int) $fraction;
    }

    public static function fromCents(int $amount): string
    {
        return intdiv($amount, 100).'.'.str_pad((string) ($amount % 100), 2, '0', STR_PAD_LEFT);
    }
}

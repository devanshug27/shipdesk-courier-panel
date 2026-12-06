<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\DB;

final class Wallet
{
    public static function balance(): float
    {
        $v = DB::val('SELECT balance_after FROM wallet_txns ORDER BY id DESC LIMIT 1');
        return $v === null ? 0.0 : (float) $v;
    }

    public static function credit(float $amount, string $remark, ?string $refType = null, ?int $refId = null): int
    {
        return self::post('credit', $amount, $remark, $refType, $refId);
    }

    /** Debits the wallet; throws InsufficientBalance unless $allowNegative (used for RTO charges). */
    public static function debit(float $amount, string $remark, ?string $refType = null, ?int $refId = null, bool $allowNegative = false): int
    {
        return DB::tx(function () use ($amount, $remark, $refType, $refId, $allowNegative) {
            if (!$allowNegative && self::balance() + 0.0001 < $amount) {
                throw new InsufficientBalance(sprintf(
                    'Insufficient wallet balance. Required %s, available %s. Please add a recharge entry first.',
                    money($amount),
                    money(self::balance())
                ));
            }
            return self::post('debit', $amount, $remark, $refType, $refId);
        });
    }

    private static function post(string $type, float $amount, string $remark, ?string $refType, ?int $refId): int
    {
        if ($amount <= 0) {
            throw new \InvalidArgumentException('Amount must be greater than zero.');
        }
        return DB::tx(function () use ($type, $amount, $remark, $refType, $refId) {
            $bal = self::balance();
            $new = $type === 'credit' ? $bal + $amount : $bal - $amount;
            return DB::insert('wallet_txns', [
                'type' => $type,
                'amount' => round($amount, 2),
                'balance_after' => round($new, 2),
                'ref_type' => $refType,
                'ref_id' => $refId,
                'remark' => mb_substr($remark, 0, 255),
                'created_by' => Auth::id(),
                'created_at' => now(),
            ]);
        });
    }
}

<?php
namespace addon\baijia_tools\app\service\core;

final class NativeSavings
{
    /** Use the checkout snapshot only. A missing comparison price is different from zero savings. */
    public static function fen(array $payload, int $paid): ?int
    {
        if ($paid <= 0) return null;
        $saved = (int)($payload['saved_fen'] ?? 0);
        if ($saved > 0) return $saved;

        $original = (int)($payload['orig_fen'] ?? 0);
        // Before #48 movie checkout stored the per-seat price and pipe-separated seat IDs.
        $market = (int)($payload['show']['market_fen'] ?? 0);
        $ids = $payload['params']['seatId'] ?? '';
        if (!$original && $market > 0 && is_string($ids) && $ids !== '') {
            $original = $market * count(explode('|', $ids));
        }
        // These are alternative records of the same dining discount, never additive.
        $supplier = (int)($payload['supplier_fen'] ?? 0);
        $discount = (int)($payload['discount_fen'] ?? 0);
        if (!$original && !$supplier && !isset($payload['discount_fen']) && !isset($payload['saved_fen'])) return null;
        return max(0, $original - $paid, $supplier - $paid, $discount);
    }
}

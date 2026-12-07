<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Coupon;
use App\Models\Package;
use App\Models\Service;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\Money;

/**
 * The single source of truth for prices. Clients only send identifiers.
 *
 * Algorithm: unit price per vehicle type (explicit price row, else base × type multiplier) →
 * subtotal → coupon discount (on subtotal, distributed pro-rata across lines) → GST per line on the
 * discounted amount → total.
 */
class PricingService
{
    /**
     * @param  int[]  $serviceIds
     * @param  int[]  $packageIds
     * @return array{items:array, subtotal:float, discount_amount:float, tax_amount:float, total_amount:float,
     *               duration_minutes:int, category_ids:int[], coupon:?Coupon, coupon_message:?string}
     */
    public function quote(Vehicle $vehicle, array $serviceIds, array $packageIds, ?string $couponCode = null, ?User $user = null, bool $strictCoupon = true): array
    {
        $serviceIds = array_values(array_unique(array_map('intval', $serviceIds)));
        $packageIds = array_values(array_unique(array_map('intval', $packageIds)));

        if (! $serviceIds && ! $packageIds) {
            throw new BusinessRuleException('Select at least one service or package.');
        }

        $typeId = $vehicle->vehicle_type_id;
        $multiplier = (float) ($vehicle->vehicleType?->price_multiplier ?? 1);
        $items = [];
        $categoryIds = [];

        $services = Service::with(['prices' => fn ($q) => $q->where('vehicle_type_id', $typeId)])
            ->whereIn('id', $serviceIds)->where('is_active', true)->get();
        if ($services->count() !== count($serviceIds)) {
            throw new BusinessRuleException('One or more selected services are unavailable.');
        }
        foreach ($services as $s) {
            $row = $s->prices->first();
            $items[] = [
                'item_type' => 'service', 'service_id' => $s->id, 'package_id' => null, 'name' => $s->name,
                'quantity' => 1,
                'duration_minutes' => (int) ($row?->duration_minutes ?: $s->duration_minutes),
                'unit_price' => Money::round($row ? (float) $row->price : (float) $s->base_price * $multiplier),
                'tax_rate' => (float) $s->tax_rate,
            ];
            $categoryIds[] = $s->service_category_id;
        }

        $packages = Package::with(['prices' => fn ($q) => $q->where('vehicle_type_id', $typeId), 'services:id,service_category_id'])
            ->whereIn('id', $packageIds)->where('is_active', true)->get();
        if ($packages->count() !== count($packageIds)) {
            throw new BusinessRuleException('One or more selected packages are unavailable.');
        }
        foreach ($packages as $p) {
            $row = $p->prices->first();
            $items[] = [
                'item_type' => 'package', 'service_id' => null, 'package_id' => $p->id, 'name' => $p->name,
                'quantity' => 1, 'duration_minutes' => (int) $p->duration_minutes,
                'unit_price' => Money::round($row ? (float) $row->price : (float) $p->base_price * $multiplier),
                'tax_rate' => (float) $p->tax_rate,
            ];
            array_push($categoryIds, ...$p->services->pluck('service_category_id')->all());
        }

        $subtotal = Money::round(array_sum(array_map(fn ($i) => $i['unit_price'] * $i['quantity'], $items)));

        [$coupon, $discount, $couponMessage] = $this->resolveCoupon($couponCode, $subtotal, $user, $strictCoupon);

        // Distribute discount pro-rata; the last line absorbs rounding.
        $remaining = $discount;
        $taxTotal = 0.0;
        foreach ($items as $idx => &$item) {
            $gross = $item['unit_price'] * $item['quantity'];
            $lineDiscount = $idx === array_key_last($items)
                ? $remaining
                : ($subtotal > 0 ? Money::round($discount * $gross / $subtotal) : 0.0);
            $remaining = Money::round($remaining - $lineDiscount);
            $taxable = max(0, $gross - $lineDiscount);
            $item['discount_amount'] = Money::round($lineDiscount);
            $item['tax_amount'] = Money::round($taxable * $item['tax_rate'] / 100);
            $item['line_total'] = Money::round($taxable + $item['tax_amount']);
            $taxTotal += $item['tax_amount'];
        }
        unset($item);

        $taxTotal = Money::round($taxTotal);

        return [
            'items' => $items,
            'subtotal' => $subtotal,
            'discount_amount' => $discount,
            'tax_amount' => $taxTotal,
            'total_amount' => Money::round($subtotal - $discount + $taxTotal),
            'duration_minutes' => (int) array_sum(array_column($items, 'duration_minutes')),
            'category_ids' => array_values(array_unique($categoryIds)),
            'coupon' => $coupon,
            'coupon_message' => $couponMessage,
        ];
    }

    /** @return array{0:?Coupon,1:float,2:?string} */
    public function resolveCoupon(?string $code, float $subtotal, ?User $user, bool $strict = true): array
    {
        if (! $code) {
            return [null, 0.0, null];
        }

        $coupon = Coupon::currentlyValid()->where('code', strtoupper(trim($code)))->first();
        $error = match (true) {
            ! $coupon => 'This coupon is invalid or has expired.',
            $subtotal < (float) $coupon->min_order_amount => 'This coupon needs a minimum order of ₹'.number_format((float) $coupon->min_order_amount, 2).'.',
            $user && $coupon->per_user_limit && $coupon->redemptions()->where('user_id', $user->id)->count() >= $coupon->per_user_limit => 'You have already used this coupon the maximum number of times.',
            default => null,
        };
        if ($error) {
            if ($strict) {
                throw new BusinessRuleException($error, 422, 'invalid_coupon');
            }

            return [null, 0.0, $error];
        }

        $discount = $coupon->discount_type === 'percent'
            ? $subtotal * (float) $coupon->discount_value / 100
            : (float) $coupon->discount_value;
        if ($coupon->max_discount) {
            $discount = min($discount, (float) $coupon->max_discount);
        }

        return [$coupon, Money::round(min($discount, $subtotal)), 'Coupon applied.'];
    }
}

<?php
declare(strict_types=1);

namespace Theobroma\OneC\Orders;

use Theobroma\OneC\Products\ProductIdentifiers;

/** Export-only composition of the existing fixed Classic set; never changes stock or order items. */
final class ClassicSetExpander
{
    private const PRODUCT_ID = 484;
    private const BAG_SKU = 'theobroma-gift-bag-ribbon';
    private const BAG_NAME = 'Бумажный пакет 38*20*10 с лентой';

    /** Agreed unit prices in RUB for a 2200 RUB set, also used as weights for adjusted totals. */
    private const COMPONENTS = [
        'theobroma-100-70' => 690,
        'theobroma-100-cow' => 610,
        'theobroma-30-raspberry' => 220,
        'theobroma-30-strawberry' => 230,
        'theobroma-30-59-cherry-almond' => 230,
        self::BAG_SKU => 220,
    ];

    /** @return list<OrderLineData>|null Null means an ordinary product. */
    public function expand(\WC_Order_Item_Product $item): ?array
    {
        if ((int) $item->get_product_id() !== self::PRODUCT_ID) {
            return null;
        }
        $quantity = (int) $item->get_quantity();
        $subtotal = $this->cents((string) $item->get_subtotal());
        $total = $this->cents((string) $item->get_total());
        if ($quantity < 1 || $subtotal < 0 || $total < 0 || $total > $subtotal) {
            throw new \RuntimeException('Invalid Classic set quantity or amounts');
        }
        $weights = array_values(self::COMPONENTS);
        $unitAmounts = $this->allocate(intdiv($subtotal, $quantity), $weights);
        $extraCents = $this->allocate($subtotal % $quantity, $weights);
        $parts = [];
        foreach (array_keys(self::COMPONENTS) as $index => $sku) {
            $productId = wc_get_product_id_by_sku($sku);
            $product = $productId > 0 ? wc_get_product($productId) : false;
            if (!$product instanceof \WC_Product) {
                throw new \RuntimeException('Classic set component not found: ' . $sku);
            }
            // A manually edited subtotal may not divide by set quantity. Split only those
            // component rows whose unit prices differ by one cent, keeping price*qty exact.
            foreach ([$quantity - $extraCents[$index], $extraCents[$index]] as $extra => $count) {
                if ($count > 0) {
                    $unit = $unitAmounts[$index] + $extra;
                    $parts[] = ['product' => $product, 'quantity' => $count, 'unit' => $unit, 'subtotal' => $unit * $count];
                }
            }
        }
        // Allocate discount from allocated subtotals so no component can receive a negative discount.
        $discounts = $this->allocate($subtotal - $total, array_column($parts, 'subtotal'));
        $lines = [];
        foreach ($parts as $index => $part) {
            $product = $part['product'];
            $accountingName = (string) $product->get_meta('_theobroma_1c_name', true);
            if ($product->get_sku() === self::BAG_SKU && trim($accountingName) === '') {
                $accountingName = self::BAG_NAME;
            }
            $lines[] = new OrderLineData(
                new ProductIdentifiers(
                    (string) $product->get_sku(),
                    (string) $product->get_meta('_theobroma_1c_guid', true),
                    (string) $product->get_meta('_theobroma_1c_article', true),
                    (string) $product->get_meta('_theobroma_client_article', true),
                    (string) $product->get_meta('_theobroma_ozon_product_id', true),
                    (string) $product->get_meta('_theobroma_ozon_sku', true),
                    (string) $product->get_meta('_theobroma_ean', true)
                ),
                (string) $product->get_name(),
                (string) $part['quantity'],
                $this->money($part['unit']),
                $this->money($part['subtotal'] - $discounts[$index]),
                $this->money($discounts[$index]),
                $accountingName
            );
        }
        return $lines;
    }

    /** @param list<int> $weights @return list<int> */
    private function allocate(int $amount, array $weights): array
    {
        $sum = array_sum($weights);
        $result = array_fill(0, count($weights), 0);
        if ($amount === 0) {
            return $result;
        }
        if ($sum <= 0) {
            throw new \RuntimeException('Cannot allocate Classic set amount');
        }
        $remainders = [];
        foreach ($weights as $index => $weight) {
            $result[$index] = intdiv($amount * $weight, $sum);
            $remainders[$index] = ($amount * $weight) % $sum;
        }
        $indices = array_keys($weights);
        usort($indices, static fn(int $a, int $b): int => ($remainders[$b] <=> $remainders[$a]) ?: ($a <=> $b));
        $left = $amount - array_sum($result);
        for ($i = 0; $i < $left; $i++) {
            $result[$indices[$i]]++;
        }
        return $result;
    }

    private function cents(string $amount): int
    {
        return (int) round((float) $amount * 100);
    }

    private function money(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}

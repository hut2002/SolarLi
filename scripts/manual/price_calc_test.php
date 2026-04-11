<?php
declare(strict_types=1);

function calculateAllegroPrice(
    float $supplierBaseNet,
    float $supplierDiscountPct,
    float $marginPct,
    float $allegroFeePct,
    float $vatPct
): array {
    $costNet = $supplierBaseNet * (1 - $supplierDiscountPct / 100);
    $afterMarginNet = $costNet * (1 + $marginPct / 100);
    $afterFeeNet = $afterMarginNet * (1 + $allegroFeePct / 100);
    $finalGross = $afterFeeNet * (1 + $vatPct / 100);

    return [
        'supplier_base_net' => round($supplierBaseNet, 2),
        'cost_net_after_discount' => round($costNet, 2),
        'net_after_margin' => round($afterMarginNet, 2),
        'net_after_allegro_fee' => round($afterFeeNet, 2),
        'final_gross' => round($finalGross, 2),
    ];
}

$result = calculateAllegroPrice(
    245.00, // cena bazowa netto dostawcy
    10.0,   // rabat
    20.0,   // marza
    8.0,    // prowizja Allegro
    23.0    // VAT
);

foreach ($result as $k => $v) {
    echo $k . ': ' . number_format($v, 2, '.', '') . PHP_EOL;
}

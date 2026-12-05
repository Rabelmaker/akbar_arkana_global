<?php

use App\Domains\Operations\SalePromotions;

it('allocates large legacy voucher amounts without floating point or integer overflow', function () {
    $lines = [['product_id' => 1, 'total_minor' => 450000000001], ['product_id' => 2, 'total_minor' => 450000000002]];
    (new SalePromotions)->stamp($lines, ['discount_minor' => 550000000003, 'snapshot' => ['product_scope' => 'all']]);
    expect($lines[0]['discount_minor'])->toBe(275000000001)->and($lines[1]['discount_minor'])->toBe(275000000002);
});
it('keeps selected legacy voucher discounts on eligible products with exact remainder', function () {
    $lines = [['product_id' => 1, 'total_minor' => 10001], ['product_id' => 2, 'total_minor' => 99999], ['product_id' => 1, 'total_minor' => 20002]];
    (new SalePromotions)->stamp($lines, ['discount_minor' => 10000, 'snapshot' => ['product_scope' => 'selected', 'product_ids' => [1]]]);
    expect($lines[0]['discount_minor'])->toBe(3333)->and($lines[1]['discount_minor'])->toBe(0)->and($lines[2]['discount_minor'])->toBe(6667);
});

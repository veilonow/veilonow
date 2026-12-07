<?php
declare(strict_types=1);

// Edit prices and plans here. type "time" = unlimited data for N days;
// type "data" = a data allowance valid for N days. Prices are in EUR.
const GB = 1073741824;

function plans(): array
{
    return [
        'm1'   => ['type' => 'time', 'name' => '1 Month',   'days' => 30,  'bytes' => 0,         'price' => 4.99,  'note' => 'Unlimited data'],
        'm3'   => ['type' => 'time', 'name' => '3 Months',  'days' => 90,  'bytes' => 0,         'price' => 12.99, 'note' => 'Unlimited data · save 13%', 'popular' => true],
        'y1'   => ['type' => 'time', 'name' => '1 Year',    'days' => 365, 'bytes' => 0,         'price' => 39.99, 'note' => 'Unlimited data · save 33%'],
        'd50'  => ['type' => 'data', 'name' => '50 GB',     'days' => 30,  'bytes' => 50 * GB,   'price' => 3.99,  'note' => 'Valid 30 days'],
        'd200' => ['type' => 'data', 'name' => '200 GB',    'days' => 30,  'bytes' => 200 * GB,  'price' => 7.99,  'note' => 'Valid 30 days'],
        'd1t'  => ['type' => 'data', 'name' => '1 TB',      'days' => 30,  'bytes' => 1024 * GB, 'price' => 14.99, 'note' => 'Valid 30 days'],
    ];
}

function trial_plan(): array
{
    return ['type' => 'trial', 'name' => 'Free trial', 'days' => 1, 'bytes' => 1 * GB, 'price' => 0.0, 'note' => '1 day · 1 GB'];
}

function plan(string $id): ?array
{
    return plans()[$id] ?? null;
}

function plan_currency(): string
{
    return 'EUR';
}

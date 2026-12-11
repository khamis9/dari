<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

/**
 * A lease with its rents and generated schedule (rentals tests): $rents is the rent of each lease year in cents.
 *
 * @param  array<string, mixed>  $attributes  property_id and tenant_id at least
 * @param  list<int>  $rents
 */
function makeLease(array $attributes, array $rents = [240000]): App\Models\Lease
{
    $lease = App\Models\Lease::create($attributes + [
        'starts_on' => '2026-01-01',
        'ends_on' => '2026-12-31',
        'renews_on' => $attributes['ends_on'] ?? '2026-12-31',
        'frequency_months' => 1,
    ]);

    $lease->saveRents(array_combine(range(1, count($rents)), $rents));
    $lease->generateInstallments();

    return $lease->fresh();
}

/** A rent payment against one installment, as the admin records it. */
function payRent(App\Models\RentInstallment $installment, int $cents, string $date = '2026-01-05'): App\Models\RentPayment
{
    return App\Models\RentPayment::create([
        'lease_id' => $installment->lease_id,
        'rent_installment_id' => $installment->id,
        'amount_cents' => $cents,
        'payment_date' => $date,
        'method' => 'cash',
    ]);
}

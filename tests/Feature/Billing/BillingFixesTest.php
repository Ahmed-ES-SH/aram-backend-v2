<?php

use App\Models\Currency;
use App\Models\Invoice;
use App\Models\Organization;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WithdrawRequest;

/*
 * Regression tests for the Billing bugs fixed in Phase 8 and in docs/INTEGRATION_BUGS_PLAN.md.
 */

it('answers 422, not 500, when a wallet query has only half an account', function () {
    actingAsAccount(User::factory()->create())->getJson('/api/wallet?user_id=1')->assertStatus(422);
    actingAsAccount(User::factory()->create())->getJson('/api/user-transactions?type=user')->assertStatus(422);
});

it('answers 422, not 500, when releasing more than the pending balance', function () {
    $user = User::factory()->create();
    Wallet::create(['user_id' => $user->id, 'account_type' => 'user', 'pending_balance' => 5]);

    actingAsAccount(User::factory()->create(['role' => 'admin']))
        ->postJson('/api/wallet/release-pending', ['user_id' => $user->id, 'type' => 'user', 'amount' => 10])
        ->assertStatus(422);
});

it('answers 404, not 500, for a currency that does not exist', function () {
    actingAsAccount(User::factory()->create(['role' => 'admin']))->getJson('/api/dashboard/currencies/999')->assertNotFound();
});

it('refuses to rename a currency code to one that is already taken', function () {
    Currency::create(['name' => 'US Dollar', 'code' => 'USD', 'symbol' => '$', 'exchange_rate' => 1]);
    $euro = Currency::create(['name' => 'Euro', 'code' => 'EUR', 'symbol' => '€', 'exchange_rate' => 0.9]);
    $admin = actingAsAccount(User::factory()->create(['role' => 'admin']));

    $admin->postJson("/api/dashboard/update-currency/{$euro->id}", ['code' => 'USD'])->assertStatus(422);
    $admin->postJson("/api/dashboard/update-currency/{$euro->id}", ['code' => 'EUR', 'name' => 'Euro'])->assertOk();
});

it('keeps one default currency (BILL-3)', function () {
    $dollar = Currency::create(['name' => 'US Dollar', 'code' => 'USD', 'symbol' => '$', 'exchange_rate' => 1, 'is_default' => true]);
    $admin = actingAsAccount(User::factory()->create(['role' => 'admin']));

    $admin->postJson('/api/dashboard/currencies', ['name' => 'Rial', 'code' => 'OMR', 'symbol' => 'ر.ع', 'exchange_rate' => 0.38, 'is_default' => true])
        ->assertCreated()
        ->assertJsonPath('data.is_default', true);

    expect($dollar->refresh()->is_default)->toBeFalse();
});

it('leaves the default currency alone when another field of a currency changes (BILL-3)', function () {
    $dollar = Currency::create(['name' => 'US Dollar', 'code' => 'USD', 'symbol' => '$', 'exchange_rate' => 1, 'is_default' => true]);
    $euro = Currency::create(['name' => 'Euro', 'code' => 'EUR', 'symbol' => '€', 'exchange_rate' => 0.9]);

    actingAsAccount(User::factory()->create(['role' => 'admin']))
        ->putJson("/api/dashboard/currencies/{$euro->id}", ['name' => 'Euros', 'is_default' => false])->assertOk();

    expect($dollar->refresh()->is_default)->toBeTrue();
});

it('answers 422, not 500, for a null default flag (BILL-3)', function () {
    actingAsAccount(User::factory()->create(['role' => 'admin']))
        ->postJson('/api/dashboard/currencies', ['name' => 'Rial', 'code' => 'OMR', 'symbol' => 'R', 'exchange_rate' => 0.38, 'is_default' => null])
        ->assertStatus(422);
});

it('answers 422, not 500, for a rejection note that is not text (BILL-2)', function () {
    $request = WithdrawRequest::create(['user_id' => 1, 'account_type' => 'user', 'amount' => 10, 'bank_number' => 'X', 'status' => 'pending']);

    actingAsAccount(User::factory()->create(['role' => 'admin']))
        ->postJson("/api/dashboard/withdraw-requests/{$request->id}/reject", ['note' => ['a']])->assertStatus(422);

    expect($request->refresh()->status)->toBe('pending');
});

it('filters withdraw requests by one account, not by an id two accounts share (BILL-5)', function () {
    foreach (['user', 'organization'] as $type) {
        WithdrawRequest::create(['user_id' => 7, 'account_type' => $type, 'amount' => 10, 'bank_number' => 'X', 'status' => 'pending']);
    }
    $admin = actingAsAccount(User::factory()->create(['role' => 'admin']));

    $admin->getJson('/api/dashboard/withdraw-requests?user_id=7&account_type=organization')
        ->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.account_type', 'organization');
    $admin->getJson('/api/dashboard/withdraw-requests?user_id=7')->assertStatus(422);
    $admin->getJson('/api/dashboard/withdraw-requests?status=lost')->assertStatus(422);
});

it('answers in the language of the request (BILL-8)', function () {
    actingAsAccount(User::factory()->create())
        ->postJson('/api/withdraw-requests', ['amount' => 30, 'bank_number' => 'OM00TEST', 'method' => 'bank'], ['Accept-Language' => 'ar'])
        ->assertStatus(422)
        ->assertJsonPath('message', 'الرصيد غير كاف');
});

it('answers 404 for the wallet of an account that does not exist, and creates none (BILL-105)', function () {
    actingAsAccount(User::factory()->create(['role' => 'admin']))->getJson('/api/wallet?type=user&user_id=999')->assertNotFound();

    expect(Wallet::count())->toBe(0);
});

it('shows the account why its withdrawal was rejected (BILL-106)', function (?string $note, string $shown) {
    $account = User::factory()->create();
    Wallet::create(['user_id' => $account->id, 'account_type' => 'user', 'available_balance' => 50, 'pending_balance' => 0]);
    actingAsAccount($account)->postJson('/api/withdraw-requests', ['amount' => 10, 'bank_number' => 'OM1', 'method' => 'bank'])->assertOk();

    actingAsAccount(User::factory()->create(['role' => 'admin']))
        ->postJson('/api/dashboard/withdraw-requests/'.WithdrawRequest::sole()->id.'/reject', ['note' => $note])->assertOk();

    actingAsAccount($account)->getJson('/api/transactions')->assertJsonPath('data.0.status', 'failed')->assertJsonPath('data.0.note', $shown);
})->with([
    'with a note' => ['Wrong IBAN', 'Wrong IBAN'],
    'without one' => [null, 'Withdrawal request'],
]);

it('answers 422 for a deposit that a wallet cannot hold (BILL-107)', function (float $balance, float $amount, int $status) {
    $account = User::factory()->create();
    Wallet::create(['user_id' => $account->id, 'account_type' => 'user', 'available_balance' => $balance, 'pending_balance' => 0]);

    actingAsAccount(User::factory()->create(['role' => 'admin']))
        ->postJson("/api/dashboard/wallets/user/{$account->id}/deposit", ['amount' => $amount])->assertStatus($status);

    expect((float) Wallet::sole()->available_balance)->toBe($status === 200 ? $balance + $amount : $balance);
})->with([
    'up to the most' => [99999990, 9.99, 200],
    'one baisa over in total' => [99999990, 10, 422],
    'over on its own' => [0, 100000000, 422],
]);

it('lists the payments an admin has to settle, with their payer (BILL-104)', function () {
    $payer = Organization::factory()->create();
    foreach (['paid', 'refund_due', 'refund_due'] as $number => $status) {
        Invoice::forceCreate([
            'invoice_number' => "inv-{$number}", 'total_invoice' => 5, 'invoice_type' => $number === 2 ? 'book' : 'cards',
            'owner_id' => $payer->id, 'owner_type' => 'organization', 'status' => $status,
        ]);
    }
    $admin = actingAsAccount(User::factory()->create(['role' => 'admin']));

    $admin->getJson('/api/dashboard/invoices?status=refund_due&invoice_type=cards')->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.invoice_number', 'inv-1')
        ->assertJsonPath('data.0.owner', ['id' => $payer->id, 'account_type' => 'organization', 'name' => $payer->title, 'email' => $payer->email]);
    $admin->getJson('/api/dashboard/invoices')->assertJsonPath('pagination.total', 3)->assertJsonPath('data.0.invoice_number', 'inv-2');
    $admin->getJson('/api/dashboard/invoices?status=canceled')->assertOk()->assertExactJsonStructure(['data', 'pagination', 'message'])->assertJsonPath('data', []);
    $admin->getJson('/api/dashboard/invoices?status=lost')->assertStatus(422);
});

it('adds the missing transaction of a paid card invoice once (BILL-103)', function () {
    $buyer = User::factory()->create();
    foreach (['cards' => 'paid', 'book' => 'paid', 'service' => 'pending'] as $type => $status) {
        Invoice::forceCreate([
            'invoice_number' => "inv-{$type}", 'total_invoice' => 12, 'invoice_type' => $type, 'owner_id' => $buyer->id,
            'owner_type' => 'user', 'status' => $status, 'payment_date' => '2026-05-01 10:00:00',
        ]);
    }

    $this->artisan('transactions:backfill-cards --dry-run')->expectsOutputToContain('1 transactions would be added')->assertSuccessful();
    expect(Transaction::count())->toBe(0);

    $this->artisan('transactions:backfill-cards')->assertSuccessful();
    $this->artisan('transactions:backfill-cards')->expectsOutputToContain('0 transactions added')->assertSuccessful();

    expect(Transaction::sole()->created_at->toDateTimeString())->toBe('2026-05-01 10:00:00');
});

it('lists deals that look paid twice and changes nothing (BILL-101)', function () {
    foreach ([[1, 40], [1, 40], [1, 55], [2, 40]] as $number => [$owner, $total]) {
        Invoice::forceCreate([
            'invoice_number' => "deal-{$number}", 'total_invoice' => $total, 'invoice_type' => 'deal_service',
            'owner_id' => $owner, 'owner_type' => 'user', 'status' => 'paid',
        ]);
    }

    $this->artisan('invoices:report-double-deals')
        ->expectsOutputToContain('deal-0, deal-1')
        ->doesntExpectOutputToContain('deal-2')
        ->doesntExpectOutputToContain('deal-3')
        ->assertSuccessful();

    expect(Invoice::where('status', 'paid')->count())->toBe(4);
});

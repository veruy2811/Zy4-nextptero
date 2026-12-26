<?php

namespace Tests\Feature;

use App\Models\TopUpRequest;
use App\Models\User;
use App\Services\TopUpReviewService;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class WalletServiceTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $email): User
    {
        return User::create(['name' => 'Test User', 'email' => $email, 'password' => 'password']);
    }

    public function test_credit_is_recorded_once_for_same_idempotency_key(): void
    {
        $user = $this->makeUser('wallet@example.test');
        $service = app(WalletService::class);

        $first = $service->credit($user, 50000, 'test-credit-1', 'Test credit');
        $second = $service->credit($user, 50000, 'test-credit-1', 'Retry');

        $this->assertSame($first->id, $second->id);
        $this->assertDatabaseHas('wallets', ['user_id' => $user->id, 'balance' => 50000]);
        $this->assertDatabaseCount('wallet_transactions', 1);
    }

    public function test_idempotency_key_cannot_be_reused_for_a_different_amount_or_operation(): void
    {
        $user = $this->makeUser('wallet-collision@example.test');
        $service = app(WalletService::class);
        $service->credit($user, 50000, 'shared-key', 'Original credit');

        try {
            $service->debit($user, 50000, 'shared-key', 'Different operation');
            $this->fail('Expected an idempotency payload conflict.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('transaction', $exception->errors());
        }

        try {
            $service->credit($user, 75000, 'shared-key', 'Different amount');
            $this->fail('Expected an idempotency amount conflict.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('transaction', $exception->errors());
        }

        $this->assertDatabaseHas('wallets', ['user_id' => $user->id, 'balance' => 50000]);
        $this->assertDatabaseCount('wallet_transactions', 1);
    }

    public function test_wallet_rejects_debit_that_would_make_balance_negative(): void
    {
        $user = $this->makeUser('negative@example.test');

        try {
            app(WalletService::class)->debit($user, 1000, 'test-debit-1', 'Insufficient debit');
            $this->fail('Expected insufficient balance validation.');
        } catch (ValidationException) {
            $this->assertDatabaseMissing('wallets', ['user_id' => $user->id]);
            $this->assertDatabaseCount('wallet_transactions', 0);
        }
    }

    public function test_approving_qris_topup_credits_wallet_once(): void
    {
        $user = $this->makeUser('topup-user@example.test');
        $admin = $this->makeUser('admin@example.test');
        $request = TopUpRequest::create([
            'user_id' => $user->id,
            'amount' => 75000,
            'status' => 'pending',
            'proof_path' => 'topups/test-proof.png',
        ]);

        $service = app(TopUpReviewService::class);
        $service->approve($request, $admin);
        $service->approve($request, $admin);

        $this->assertDatabaseHas('wallets', ['user_id' => $user->id, 'balance' => 75000]);
        $this->assertDatabaseCount('wallet_transactions', 1);
        $this->assertDatabaseHas('topup_requests', ['id' => $request->id, 'status' => 'approved', 'reviewed_by' => $admin->id]);
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Ledger;

use App\Domain\Ledger\Exceptions\IdempotencyKeyMisuseException;
use App\Domain\Ledger\Exceptions\UnbalancedTransactionException;
use App\Domain\Ledger\Models\Account;
use App\Domain\Ledger\Models\AccountBalance;
use App\Domain\Ledger\Models\Posting;
use App\Domain\Ledger\Services\LedgerPoster;
use App\Domain\Ledger\ValueObjects\PostingDraft;
use App\Domain\Ledger\ValueObjects\TransactionDraft;
use App\Support\Ulid;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class LedgerPosterTest extends TestCase
{
    use RefreshDatabase;

    public function test_balanced_posting_records_transaction_postings_and_updates_balances(): void
    {
        $nipClearing = Account::where('code', 'nip_clearing')->firstOrFail();
        $suspense = Account::where('code', 'suspense')->firstOrFail();
        $feeIncome = Account::where('code', 'fee_income')->firstOrFail();

        $draft = new TransactionDraft(
            reference: Ulid::generate(),
            type: 'payment',
            currency: 'NGN',
            grossAmountMinor: 1_000_000,
            netAmountMinor: 985_000,
            feeAmountMinor: 15_000,
            rail: 'nip',
        );

        $postings = [
            PostingDraft::debit($nipClearing->id, 1_000_000, 'NGN'),
            PostingDraft::credit($suspense->id, 985_000, 'NGN'),
            PostingDraft::credit($feeIncome->id, 15_000, 'NGN'),
        ];

        $result = (new LedgerPoster())->post($draft, $postings);

        $this->assertFalse($result->wasIdempotentReplay);
        $this->assertSame($draft->reference, $result->reference);
        $this->assertSame(3, Posting::where('transaction_id', $result->transactionId)->count());

        $this->assertSame(1_000_000, (int) AccountBalance::find($nipClearing->id)->balance_minor);
        $this->assertSame(985_000, (int) AccountBalance::find($suspense->id)->balance_minor);
        $this->assertSame(15_000, (int) AccountBalance::find($feeIncome->id)->balance_minor);
    }

    public function test_unbalanced_posting_throws(): void
    {
        $nipClearing = Account::where('code', 'nip_clearing')->firstOrFail();
        $suspense = Account::where('code', 'suspense')->firstOrFail();

        $draft = new TransactionDraft(
            reference: Ulid::generate(),
            type: 'payment',
            currency: 'NGN',
            grossAmountMinor: 1000,
            netAmountMinor: 1000,
            rail: 'nip',
        );

        $postings = [
            PostingDraft::debit($nipClearing->id, 1000, 'NGN'),
            PostingDraft::credit($suspense->id, 999, 'NGN'),
        ];

        $this->expectException(UnbalancedTransactionException::class);
        (new LedgerPoster())->post($draft, $postings);
    }

    public function test_idempotent_replay_returns_original_result_without_double_posting(): void
    {
        $nipClearing = Account::where('code', 'nip_clearing')->firstOrFail();
        $suspense = Account::where('code', 'suspense')->firstOrFail();

        $draft = new TransactionDraft(
            reference: Ulid::generate(),
            type: 'payment',
            currency: 'NGN',
            grossAmountMinor: 50_000,
            netAmountMinor: 50_000,
            rail: 'nip',
            merchantId: 1,
            idempotencyKey: 'test-idem-123',
            requestHash: str_repeat('a', 64),
        );

        $postings = [
            PostingDraft::debit($nipClearing->id, 50_000, 'NGN'),
            PostingDraft::credit($suspense->id, 50_000, 'NGN'),
        ];

        $poster = new LedgerPoster();
        $first = $poster->post($draft, $postings);
        $second = $poster->post($draft, $postings);

        $this->assertFalse($first->wasIdempotentReplay);
        $this->assertTrue($second->wasIdempotentReplay);
        $this->assertSame($first->transactionId, $second->transactionId);
        $this->assertSame(50_000, (int) AccountBalance::find($nipClearing->id)->balance_minor);
        $this->assertSame(2, Posting::count());
    }

    public function test_idempotency_misuse_with_different_hash_throws(): void
    {
        $nipClearing = Account::where('code', 'nip_clearing')->firstOrFail();
        $suspense = Account::where('code', 'suspense')->firstOrFail();

        $sharedKey = 'test-idem-collide';
        $draft1 = new TransactionDraft(
            reference: Ulid::generate(),
            type: 'payment',
            currency: 'NGN',
            grossAmountMinor: 1000,
            netAmountMinor: 1000,
            rail: 'nip',
            merchantId: 1,
            idempotencyKey: $sharedKey,
            requestHash: str_repeat('a', 64),
        );
        $draft2 = new TransactionDraft(
            reference: Ulid::generate(),
            type: 'payment',
            currency: 'NGN',
            grossAmountMinor: 2000,
            netAmountMinor: 2000,
            rail: 'nip',
            merchantId: 1,
            idempotencyKey: $sharedKey,
            requestHash: str_repeat('b', 64),
        );

        $postings1 = [
            PostingDraft::debit($nipClearing->id, 1000, 'NGN'),
            PostingDraft::credit($suspense->id, 1000, 'NGN'),
        ];
        $postings2 = [
            PostingDraft::debit($nipClearing->id, 2000, 'NGN'),
            PostingDraft::credit($suspense->id, 2000, 'NGN'),
        ];

        $poster = new LedgerPoster();
        $poster->post($draft1, $postings1);

        $this->expectException(IdempotencyKeyMisuseException::class);
        $poster->post($draft2, $postings2);
    }
}

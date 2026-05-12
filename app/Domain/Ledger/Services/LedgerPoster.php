<?php

declare(strict_types=1);

namespace App\Domain\Ledger\Services;

use App\Domain\Ledger\Exceptions\IdempotencyKeyMisuseException;
use App\Domain\Ledger\Exceptions\UnbalancedTransactionException;
use App\Domain\Ledger\Models\Account;
use App\Domain\Ledger\ValueObjects\PostingDraft;
use App\Domain\Ledger\ValueObjects\PostingResult;
use App\Domain\Ledger\ValueObjects\TransactionDraft;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class LedgerPoster
{
    /**
     * @param  PostingDraft[]  $postings
     */
    public function post(TransactionDraft $tx, array $postings): PostingResult
    {
        $this->assertBalanced($postings);
        $this->assertSingleCurrency($tx, $postings);

        return DB::transaction(function () use ($tx, $postings) {
            if ($tx->idempotencyKey !== null && $tx->merchantId !== null) {
                $existing = DB::table('idempotency_keys')
                    ->where('merchant_id', $tx->merchantId)
                    ->where('key_value', $tx->idempotencyKey)
                    ->lockForUpdate()
                    ->first();

                if ($existing !== null) {
                    if ($tx->requestHash !== null && $existing->request_hash !== $tx->requestHash) {
                        throw new IdempotencyKeyMisuseException($tx->idempotencyKey);
                    }

                    return new PostingResult(
                        transactionId: (int) $existing->transaction_id,
                        reference: $tx->reference,
                        wasIdempotentReplay: true,
                    );
                }
            }

            $accountIds = collect($postings)
                ->pluck('accountId')
                ->unique()
                ->sort()
                ->values()
                ->all();

            DB::table('account_balances')
                ->whereIn('account_id', $accountIds)
                ->orderBy('account_id')
                ->lockForUpdate()
                ->get();

            $now = Carbon::now()->format('Y-m-d H:i:s.u');

            $txId = DB::table('transactions')->insertGetId([
                'reference' => $tx->reference,
                'type' => $tx->type,
                'status' => 'posted',
                'merchant_id' => $tx->merchantId,
                'rail' => $tx->rail,
                'gross_amount_minor' => $tx->grossAmountMinor,
                'fee_amount_minor' => $tx->feeAmountMinor,
                'net_amount_minor' => $tx->netAmountMinor,
                'currency' => $tx->currency,
                'idempotency_key' => $tx->idempotencyKey,
                'external_reference' => $tx->externalReference,
                'narration' => $tx->narration,
                'settings_snapshot' => $tx->settingsSnapshot !== null ? json_encode($tx->settingsSnapshot) : null,
                'metadata' => $tx->metadata !== null ? json_encode($tx->metadata) : null,
                'posted_at' => $now,
            ]);

            $accounts = Account::whereIn('id', $accountIds)->get()->keyBy('id');

            foreach ($postings as $i => $p) {
                DB::table('postings')->insert([
                    'transaction_id' => $txId,
                    'account_id' => $p->accountId,
                    'side' => $p->side,
                    'amount_minor' => $p->amountMinor,
                    'currency' => $p->currency,
                    'sequence' => $i,
                ]);
            }

            foreach ($postings as $p) {
                $account = $accounts->get($p->accountId);
                if ($account === null) {
                    throw new InvalidArgumentException("Account id {$p->accountId} not found");
                }
                $delta = $this->signedDelta($account->normal_side, $p->side, $p->amountMinor);

                DB::table('account_balances')
                    ->where('account_id', $p->accountId)
                    ->update([
                        'balance_minor' => DB::raw('balance_minor + '.$delta),
                        'version' => DB::raw('version + 1'),
                    ]);
            }

            if ($tx->idempotencyKey !== null && $tx->merchantId !== null) {
                DB::table('idempotency_keys')->insert([
                    'merchant_id' => $tx->merchantId,
                    'key_value' => $tx->idempotencyKey,
                    'request_hash' => $tx->requestHash ?? '',
                    'transaction_id' => $txId,
                    'response_snapshot' => json_encode(['transaction_ref' => $tx->reference]),
                    'expires_at' => Carbon::now()->addDays(30)->format('Y-m-d H:i:s.u'),
                ]);
            }

            return new PostingResult(
                transactionId: $txId,
                reference: $tx->reference,
                wasIdempotentReplay: false,
            );
        }, attempts: 3);
    }

    /**
     * @param  PostingDraft[]  $postings
     */
    private function assertBalanced(array $postings): void
    {
        $debits = 0;
        $credits = 0;
        foreach ($postings as $p) {
            if ($p->side === 'debit') {
                $debits += $p->amountMinor;
            } else {
                $credits += $p->amountMinor;
            }
        }

        if ($debits !== $credits) {
            throw new UnbalancedTransactionException($debits, $credits);
        }
    }

    /**
     * @param  PostingDraft[]  $postings
     */
    private function assertSingleCurrency(TransactionDraft $tx, array $postings): void
    {
        foreach ($postings as $p) {
            if ($p->currency !== $tx->currency) {
                throw new InvalidArgumentException(
                    "Posting currency {$p->currency} does not match transaction currency {$tx->currency}"
                );
            }
        }
    }

    private function signedDelta(string $normalSide, string $postingSide, int $amount): int
    {
        return $normalSide === $postingSide ? $amount : -$amount;
    }
}

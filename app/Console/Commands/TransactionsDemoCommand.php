<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Ledger\Models\Transaction;
use App\Domain\Merchants\Models\Merchant;
use App\Support\Ulid;
use Illuminate\Console\Command;

final class TransactionsDemoCommand extends Command
{
    protected $signature = 'transactions:demo
        {--merchant= : Merchant ID to attach transactions to (default: first merchant)}
        {--count=20 : How many transactions to generate}
        {--force : Allow running in production}';

    protected $description = 'Seed demo transactions so the dashboard UI has data to show. Dev/demo only.';

    public function handle(): int
    {
        if (app()->environment('production') && ! $this->option('force')) {
            $this->error('Refusing to run in production without --force.');

            return self::FAILURE;
        }

        $merchantId = $this->option('merchant');
        $merchant = $merchantId !== null
            ? Merchant::find((int) $merchantId)
            : Merchant::orderBy('id')->first();

        if ($merchant === null) {
            $this->error('No merchant found. Sign up first, then re-run with --merchant=<id>.');

            return self::FAILURE;
        }

        $count = max(1, (int) $this->option('count'));
        $rails = ['card', 'nip', 'ussd', 'qr'];
        $statuses = ['posted', 'posted', 'posted', 'posted', 'pending', 'failed'];
        $customers = [
            ['email' => 'jane.okafor@buyer.ng',      'name' => 'Jane Okafor',      'phone' => '+2348031112222'],
            ['email' => 'tunde.adebayo@merchant.ng', 'name' => 'Tunde Adebayo',    'phone' => '+2348145556666'],
            ['email' => 'amaka@startup.ng',          'name' => 'Amaka Nnadi',      'phone' => '+2348092223333'],
            ['email' => 'emeka.obi@student.edu.ng',  'name' => 'Emeka Obi',        'phone' => '+2347018889990'],
            ['email' => 'yusuf.ibrahim@trader.ng',   'name' => 'Yusuf Ibrahim',    'phone' => '+2348067778888'],
            ['email' => 'chidinma@boutique.ng',      'name' => 'Chidinma Eze',     'phone' => '+2348164445555'],
            ['email' => 'segun@agency.ng',           'name' => 'Segun Lawal',      'phone' => '+2348033334444'],
            ['email' => 'funke@shopify.ng',          'name' => 'Funke Adeyemi',    'phone' => '+2349012223333'],
        ];
        $narrations = [
            'Order #%d',
            'Invoice INV-%04d',
            'Top-up (wallet)',
            'Subscription renewal',
            'Workshop ticket',
            'Marketplace payout',
            'Ride fare',
            'Consultation fee',
        ];

        $this->info("Seeding {$count} demo transactions for merchant #{$merchant->id} ({$merchant->business_name})...");

        $created = 0;
        for ($i = 0; $i < $count; $i++) {
            $rail = $rails[array_rand($rails)];
            $status = $statuses[array_rand($statuses)];
            $customer = $customers[array_rand($customers)];
            $gross = random_int(5, 2000) * 10000; // between ₦500 and ₦200,000 in kobo
            $feeBps = match ($rail) {
                'card' => 150,  // 1.5%
                'nip'  => 50,   // 0.5% (flat-ish)
                'ussd' => 100,
                'qr'   => 100,
                default => 100,
            };
            $fee = (int) max(2500, ($gross * $feeBps) / 10000); // min ₦25
            $net = $gross - $fee;
            $createdAt = now()->subMinutes(random_int(0, 60 * 24 * 45))->startOfSecond();
            $postedAt = $status === 'posted' ? $createdAt->copy()->addSeconds(random_int(1, 60)) : null;

            $narrationTemplate = $narrations[array_rand($narrations)];
            $narration = str_contains($narrationTemplate, '%')
                ? sprintf($narrationTemplate, random_int(1000, 99999))
                : $narrationTemplate;

            Transaction::create([
                'reference' => Ulid::generate(),
                'type' => 'payment',
                'status' => $status,
                'merchant_id' => $merchant->id,
                'rail' => $rail,
                'gross_amount_minor' => $gross,
                'fee_amount_minor' => $fee,
                'net_amount_minor' => $net,
                'currency' => 'NGN',
                'customer_email' => $customer['email'],
                'customer_name' => $customer['name'],
                'customer_phone' => $customer['phone'],
                'narration' => $narration,
                'metadata' => [
                    'source' => 'transactions:demo',
                    'order_id' => (string) random_int(1000, 99999),
                ],
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
                'posted_at' => $postedAt,
            ]);

            $created++;
        }

        $this->info("Done. Created {$created} demo transactions.");

        return self::SUCCESS;
    }
}

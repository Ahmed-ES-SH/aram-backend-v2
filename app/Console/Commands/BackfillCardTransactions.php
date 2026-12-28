<?php

namespace App\Console\Commands;

use App\Models\Invoice;
use App\Models\Transaction;
use Illuminate\Console\Command;

/**
 * Adds the wallet transaction that card purchases paid before BILL-103 was fixed never got.
 * Safe to run again: an invoice that already has its transaction is left out.
 */
class BackfillCardTransactions extends Command
{
    protected $signature = 'transactions:backfill-cards {--dry-run : List the invoices without adding anything}';

    protected $description = 'Add the missing transaction of each paid card invoice';

    public function handle(): int
    {
        $recorded = Transaction::where('source_type', 'invoices')->select('source_id');
        $invoices = Invoice::where('invoice_type', 'cards')
            ->where('status', 'paid')
            ->whereNotIn('id', $recorded)
            ->get();

        $this->table(
            ['Invoice', 'Account', 'Amount'],
            $invoices->map(fn (Invoice $invoice) => [$invoice->invoice_number, "{$invoice->owner_type} {$invoice->owner_id}", $invoice->total_invoice]),
        );

        if ($this->option('dry-run')) {
            $this->info("{$invoices->count()} transactions would be added.");

            return self::SUCCESS;
        }

        $invoices->each(fn (Invoice $invoice) => Transaction::recordCardPurchase($invoice));
        $this->info("{$invoices->count()} transactions added.");

        return self::SUCCESS;
    }
}

<?php

namespace App\Console\Commands;

use App\Models\Invoice;
use Illuminate\Console\Command;

/**
 * Lists deals that were probably paid twice before BILL-101 was fixed. An invoice does not name
 * its order, so equal payments of one account can also be two real orders: an admin decides.
 */
class ReportDoubleDealPayments extends Command
{
    protected $signature = 'invoices:report-double-deals';

    protected $description = 'List paid deal invoices of one account with the same amount; changes nothing';

    public function handle(): int
    {
        $repeated = Invoice::where('invoice_type', 'deal_service')
            ->where('status', 'paid')
            ->get()
            ->groupBy(fn (Invoice $invoice) => "{$invoice->owner_type} {$invoice->owner_id}, {$invoice->total_invoice}")
            ->filter(fn ($invoices) => $invoices->count() > 1);

        if ($repeated->isEmpty()) {
            $this->info('No deal looks paid twice.');

            return self::SUCCESS;
        }

        $this->table(['Account and amount', 'Invoices'], $repeated->map(
            fn ($invoices, string $payment) => [$payment, $invoices->pluck('invoice_number')->join(', ')]
        )->values()->all());

        return self::SUCCESS;
    }
}

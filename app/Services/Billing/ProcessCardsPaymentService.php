<?php

namespace App\Services\Billing;

use App\Models\Invoice;
use App\Models\ProvisionalData;
use App\Models\Transaction;
use App\Services\Cards\OwnedCardIssuer;
use App\Support\Http\ApiResponse;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ProcessCardsPaymentService
{
    use ApiResponse;

    public function __construct(private readonly OwnedCardIssuer $cardIssuer) {}

    public function processCardsPayment($data)
    {
        try {
            $provisionalData = ProvisionalData::where('uniqueId', $data['provisionalData_id'])->firstOrFail();

            $metadata = json_decode($provisionalData->metadata, true);

            $invoice = Invoice::where('invoice_number', $data['invoice_number'])->firstOrFail();

            if ($invoice->status == 'paid') {
                return $this->errorResponse('This Invoice is already Finshied .');
            }

            $cards = $metadata['items'] ?? [];

            DB::beginTransaction();

            foreach ($cards as $card) {
                $cardId = $card['id'] ?? null;
                $quantity = isset($card['quantity']) ? intval($card['quantity']) : 1;
                $durationRaw = $card['duration'] ?? null;

                if ($durationRaw && preg_match('/(\d+)/', $durationRaw, $matches)) {
                    $months = intval($matches[1]);
                } else {
                    $months = 12;
                }

                for ($i = 0; $i < max(1, $quantity); $i++) {

                    $issueDate = Carbon::now();
                    $expiryDate = (clone $issueDate)->addMonths($months);

                    $this->cardIssuer->issue([
                        'owner_id' => $invoice->owner_id,
                        'issue_date' => $issueDate,
                        'expiry_date' => $expiryDate,
                        'owner_type' => $invoice->owner_type,
                        'status' => 'active',
                        'card_id' => $cardId,
                    ]);
                }
            }

            $invoice->update(['status' => 'paid', 'payment_date' => now()]);

            Transaction::recordCardPurchase($invoice);

            $provisionalData->delete();

            DB::commit();

            return response()->json([
                'status' => 'success',
                'message' => 'Cards created and invoice updated successfully.',
                'invoice_id' => $invoice->id,
            ], 200);
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('ERROR in processCardsPayment', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return $this->errorResponse($e->getMessage(), 500);
        }
    }
}

<?php

namespace App\Http\Requests\Billing;

use App\Models\ServiceOrder;
use App\Support\Auth\AccountAccess;
use App\Support\Helpers\UploadRules;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The client names what to buy; prices are read from the database by the checkout service.
 */
class CreateCheckoutRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        // Multipart forms (service orders with files) send this as a JSON string.
        if (is_string($this->service_metadata)) {
            $this->merge(['service_metadata' => json_decode($this->service_metadata, true)]);
        }
    }

    public function authorize(): bool
    {
        $account = $this->user();

        return match ($this->input('data_type')) {
            // Appointments belong to a user account.
            'book' => AccountAccess::type($account) === 'user',
            'deal_service' => $this->ownsDealOrder($account),
            default => true,
        };
    }

    public function rules(): array
    {
        return [
            'data_type' => 'required|in:cards,book,service,deal_service',
            'items' => 'required_if:data_type,cards|array|min:1|max:20',
            'items.*.id' => 'required|integer|distinct',
            'items.*.quantity' => 'required|integer|min:1|max:20',
            'organization_id' => 'required_if:data_type,book|integer|exists:organizations,id',
            // A clock time in Oman, without a zone. CartBuilder refuses a time that has passed.
            'start_time' => 'required_if:data_type,book|date_format:Y-m-d H:i,Y-m-d H:i:s',
            'notes' => 'nullable|string|max:1000',
            'service_id' => 'required_if:data_type,service|integer|exists:service_pages,id',
            'service_metadata' => 'nullable|array',
            'files' => 'nullable|array|max:'.UploadRules::MAX_ORDER_FILES,
            'files.*' => UploadRules::document(),
            'order_id' => 'required_if:data_type,deal_service|integer|exists:service_orders,id',
            'ref_code' => 'nullable|string|exists:promoters,referral_code',
            'country' => 'nullable|string|max:100',
            'device_type' => 'nullable|string|max:50',
        ];
    }

    private function ownsDealOrder(mixed $account): bool
    {
        $order = ServiceOrder::find($this->input('order_id'));

        // A missing order is left to the exists rule, which answers 422.
        return $order === null || AccountAccess::owns($account, $order->user_type, (int) $order->user_id);
    }
}

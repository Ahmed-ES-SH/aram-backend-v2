<?php

namespace App\Http\Requests\Services\Concerns;

use App\Models\ServiceOrder;
use App\Models\ServiceTracking;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Validator;

/**
 * A tracking shows its files to its account, and takes over the files of its order. So the
 * account must exist, and the order must be that account's order for that service.
 */
trait ChecksTrackingOwner
{
    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $saved = $this->route('serviceTracking');
            $tracking = ($saved ? clone $saved : new ServiceTracking)
                ->fill($this->only(['user_id', 'user_type', 'service_id', 'service_order_id']));

            // A saved tracking that breaks these rules can still have its other fields changed.
            if ($tracking->isDirty()) {
                $this->checkOwner($validator, $tracking);
            }
        }];
    }

    private function checkOwner(Validator $validator, ServiceTracking $tracking): void
    {
        $accounts = $tracking->user_type === 'organization' ? 'organizations' : 'users';

        if (! DB::table($accounts)->where('id', $tracking->user_id)->exists()) {
            $validator->errors()->add('user_id', __('validation.exists', ['attribute' => 'user id']));
        }

        $order = ServiceOrder::find($tracking->service_order_id);

        if ($order && ($order->user_type !== $tracking->user_type || $order->user_id != $tracking->user_id)) {
            $validator->errors()->add('service_order_id', __('services.order_of_other_account'));
        }

        if ($order && $order->service_page_id != $tracking->service_id) {
            $validator->errors()->add('service_order_id', __('services.order_of_other_service'));
        }
    }
}

<?php

namespace App\Services\Billing\Checkout;

use App\Models\Appointment;
use App\Models\Card;
use App\Models\Organization;
use App\Models\Promoter;
use App\Models\ServiceOrder;
use App\Models\ServicePage;
use App\Models\User;
use App\Services\Organizations\AppointmentService;
use App\Support\Auth\AccountAccess;
use App\Support\Billing\Money;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Prices a checkout from the database. Only IDs and quantities come from the client.
 */
class CartBuilder
{
    public function __construct(private readonly AppointmentService $appointments) {}

    public function build(array $input, User|Organization $payer): CheckoutCart
    {
        $currency = config('services.stripe.currency');

        $cart = match ($input['data_type']) {
            'cards' => $this->cards($input['items'], $currency),
            'book' => $this->booking($input, $payer, $currency),
            'service' => $this->service($input, $payer, $currency),
            'deal_service' => $this->dealService((int) $input['order_id'], $currency),
        };

        return $this->withReferralDiscount($cart, $input['ref_code'] ?? null, $payer);
    }

    private function cards(array $requested, string $currency): CheckoutCart
    {
        $cards = Card::whereIn('id', array_column($requested, 'id'))->where('active', true)->get()->keyBy('id');
        $lines = [];
        $items = [];

        foreach ($requested as $row) {
            $card = $cards->get($row['id']) ?? throw ValidationException::withMessages(['items' => 'One of the cards is not available.']);
            $quantity = (int) $row['quantity'];
            $lines[] = new CartLine($card->title, Money::toMinor($card->price, $currency), $quantity);
            $items[] = ['id' => $card->id, 'title' => $card->title, 'price' => $card->price, 'quantity' => $quantity, 'duration' => $card->duration];
        }

        return new CheckoutCart('cards', $currency, $lines, $items);
    }

    private function booking(array $input, User|Organization $payer, string $currency): CheckoutCart
    {
        $organization = Organization::findOrFail($input['organization_id']);

        if (! $organization->booking_status || ! $organization->confirmation_price) {
            throw ValidationException::withMessages(['organization_id' => 'This organization does not take paid bookings.']);
        }

        // Refuse a time that can't be booked before the buyer pays for it.
        $start = Carbon::parse($input['start_time']);
        $refusal = $this->appointments->whyNotOffered($organization, $start)
            ?? $this->appointments->whyUnbookable($organization, $start, $start->copy()->addMinutes(Appointment::DEFAULT_MINUTES));
        if ($refusal !== null) {
            throw ValidationException::withMessages(['start_time' => $refusal['en']]);
        }

        $items = [
            'orgId' => $organization->id,
            'userId' => $payer->id,
            'formatDate' => $input['start_time'],
            'price' => $organization->confirmation_price,
            'notes' => $input['notes'] ?? null,
            'is_paid' => true,
        ];
        $line = new CartLine($organization->title, Money::toMinor($organization->confirmation_price, $currency), 1);

        return new CheckoutCart('book', $currency, [$line], $items);
    }

    private function service(array $input, User|Organization $payer, string $currency): CheckoutCart
    {
        $service = ServicePage::findOrFail($input['service_id']);

        // 'after_deal' services are priced per order and paid through deal_service.
        if ($service->status !== 'active' || $service->payment_type !== 'direct') {
            throw ValidationException::withMessages(['service_id' => 'This service cannot be bought directly.']);
        }
        $items = ['service_id' => $service->id, 'slug' => $service->slug, 'price' => $service->price];
        $newOrder = [
            'service_page_id' => $service->id,
            'user_id' => $payer->id,
            'user_type' => AccountAccess::type($payer),
            'metadata' => $input['service_metadata'] ?? null,
            'status' => 'pending',
            'payment_status' => 'pending',
        ];
        $line = new CartLine($service->slug, Money::toMinor($service->price, $currency), 1);

        return new CheckoutCart('service', $currency, [$line], $items, newServiceOrder: $newOrder);
    }

    private function dealService(int $orderId, string $currency): CheckoutCart
    {
        $order = ServiceOrder::findOrFail($orderId);
        $service = ServicePage::findOrFail($order->service_page_id);

        if (! $order->is_deal || $order->payment_status !== 'pending' || $order->price_after_deal === null) {
            throw ValidationException::withMessages(['order_id' => 'This order has nothing to pay.']);
        }

        $items = ['id' => $order->service_page_id, 'price' => $order->price_after_deal];
        $line = new CartLine($service->slug, Money::toMinor($order->price_after_deal, $currency), 1);

        return new CheckoutCart('deal_service', $currency, [$line], $items, existingOrderId: $order->id);
    }

    /**
     * The promoter's discount, unless the payer is that promoter: a promoter gets no discount
     * and no commission from their own code. Without the discount the cart keeps no code, so
     * no purchase is credited either.
     */
    private function withReferralDiscount(CheckoutCart $cart, ?string $refCode, User|Organization $payer): CheckoutCart
    {
        $promoter = $refCode ? Promoter::where('referral_code', $refCode)->where('status', 'active')->first() : null;

        if (! $promoter || $promoter->isAccount($payer)) {
            return $cart;
        }

        // discount_percentage has two decimals, so read it as basis points to stay in integers.
        $basisPoints = Money::toMinor($promoter->discount_percentage, 'usd');
        $discount = Money::roundDown(intdiv($cart->subtotalMinor() * $basisPoints, 10000), $cart->currency);

        return $cart->withDiscount($discount, $refCode);
    }
}

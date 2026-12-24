<?php

namespace App\Http\Controllers\Services;

use App\Http\Controllers\Controller;
use App\Http\Requests\Billing\CreateServiceOrderInvoiceRequest;
use App\Http\Requests\Services\StoreServiceOrderRequest;
use App\Http\Resources\Services\ServiceOrderResource;
use App\Models\Organization;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Services\Messaging\NotificationService;
use App\Services\Services\OrderAlreadyInvoicedException;
use App\Services\Services\StoreServiceOrderService;
use App\Support\Auth\AccountAccess;
use App\Support\Http\ApiResponse;
use App\Support\Http\PerPage;
use Exception;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class ServiceOrderController extends Controller
{
    use ApiResponse;

    protected $notificationService;

    protected $storeServiceOrderService;

    public function __construct(NotificationService $notificationService, StoreServiceOrderService $storeServiceOrderService)
    {
        $this->notificationService = $notificationService;
        $this->storeServiceOrderService = $storeServiceOrderService;
    }

    /**
     * List service orders with their service, invoice and owner.
     *
     * Admin only. Filters come from the query string; `per_page` defaults to 15, at most 100. Answers 404 when there are none.
     */
    public function index(Request $request)
    {
        try {
            $filters = $request->all();

            $orders = ServiceOrder::filter($filters)
                ->with([
                    'service',
                    'service.firstImage',
                    'invoice',
                    'owner' => fn (MorphTo $morphTo) => $this->constrainOwner($morphTo),
                ])
                ->withCount('tracking')
                ->paginate(PerPage::from($request));

            if ($orders->total() === 0) {
                return $this->noContentResponse();
            }

            $orders->getCollection()->transform(function ($order) {
                return $this->normalizeOrder($order);
            });

            return $this->paginationResponse($orders, 200);
        } catch (Exception $e) {
            return $this->errorResponse($e->getMessage(), 500);
        }
    }

    /**
     * List the values the admin order filters accept.
     *
     * Admin only.
     */
    public function getFilterOptions(): JsonResponse
    {
        return $this->successResponse([
            'statuses' => ['pending', 'confirmed', 'in_progress', 'on_hold', 'completed', 'canceled', 'refunded'],
            'payment_statuses' => ['pending', 'paid', 'failed'],
            'subscription_statuses' => ['active', 'expired'],
            'user_types' => ['user', 'organization'],
        ], 200);
    }

    /**
     * Place a service order for the signed-in account.
     *
     * The order belongs to the caller whatever owner the body names.
     */
    public function StoreServiceOrder(StoreServiceOrderRequest $request)
    {
        try {
            $account = $request->user();
            // The order service reads the owner from the request, so pin it to the caller.
            $request->merge(['user_id' => $account->id, 'account_type' => AccountAccess::type($account)]);
            $order = $this->storeServiceOrderService->store($request);

            if (! $order) {
                return $this->errorResponse('Order creation failed', 422);
            }

            $order->load('tracking', 'tracking.files', 'service:id,slug');

            return $this->successResponse($order, 201);
        } catch (Throwable  $e) {
            return $this->errorResponse($e->getMessage(), 500);
        }
    }

    /**
     * Create the invoice for a service order.
     *
     * Admin only. The invoice is billed to the account that placed the order. Answers 409 when the
     * order already has an invoice.
     */
    public function createServiceOrderInvoice(CreateServiceOrderInvoiceRequest $request)
    {
        try {
            return $this->successResponse($this->storeServiceOrderService->createInvoice($request->validated()), 201);
        } catch (OrderAlreadyInvoicedException $e) {
            return $this->errorResponse($e->getMessage(), 409);
        }
    }

    /**
     * List the signed-in account's service orders, newest first.
     *
     * 15 per page; answers 404 when there are none.
     */
    public function userServiceOrders(Request $request)
    {
        try {
            $user = $request->user();

            $orders = ServiceOrder::where('user_id', $user->id)
                ->where('user_type', $user->account_type)
                ->with([
                    'service',
                    'service.galleryImages',
                    'invoice',
                ])
                ->withCount('tracking')
                ->orderBy('created_at', 'desc')
                ->paginate(15);

            if ($orders->isEmpty()) {
                return $this->noContentResponse();
            }

            // 🔥 Normalize before response
            $orders->getCollection()->transform(function ($order) {
                return $this->normalizeOrder($order);
            });

            return $this->paginationResponse($orders, 200);
        } catch (Exception $e) {
            return $this->errorResponse($e->getMessage(), 500);
        }
    }

    /**
     * Change a service order's status.
     *
     * Admin only.
     */
    public function updateStatus(ServiceOrder $serviceOrder, Request $request)
    {
        $request->validate([
            'status' => 'required|string|in:pending,confirmed,in_progress,on_hold,completed,canceled,refunded',
        ]);

        try {
            $serviceOrder->update([
                'status' => $request->status,
            ]);

            return $this->successResponse(
                new ServiceOrderResource($serviceOrder),
                200
            );
        } catch (Exception $e) {
            return $this->errorResponse($e->getMessage(), 500);
        }
    }

    /**
     * Show one service order with its service, invoice, tracking and owner.
     *
     * For the account that placed it, or an admin.
     */
    public function show(ServiceOrder $serviceOrder, Request $request): JsonResponse
    {
        if (! AccountAccess::canManage($request->user(), (string) $serviceOrder->user_type, $serviceOrder->user_id)) {
            return $this->errorResponse('You can only view your own orders.', 403);
        }

        $serviceOrder->load([
            'service',
            'service.firstImage',
            'service.galleryImages',
            'invoice',
            'tracking',
            'tracking.files',
            'owner' => fn (MorphTo $morphTo) => $this->constrainOwner($morphTo),
        ]);

        $serviceOrder->user_type === 'user'
            ? $serviceOrder->load('user:id,name,email,image')
            : $serviceOrder->load('organization:id,title as name,email,logo as image');

        $this->normalizeOrder($serviceOrder);

        return $this->successResponse(new ServiceOrderResource($serviceOrder), 200);
    }

    /**
     * Select the same public fields for a user or an organization owner.
     */
    private function constrainOwner(MorphTo $morphTo): void
    {
        $morphTo->constrain([
            User::class => fn ($query) => $query->select('id', 'name', 'email', 'image', 'account_type'),
            Organization::class => fn ($query) => $query->select('id', 'email', 'title as name', 'logo as image', 'account_type'),
        ]);
    }

    private function normalizeOrder(ServiceOrder $order): ServiceOrder
    {
        $metadata = $order->metadata;

        if ($this->isJson($metadata)) {
            $metadata = json_decode($metadata, true);
        }

        if (
            is_array($metadata) &&
            isset($metadata['items']['metadata']) &&
            $this->isJson($metadata['items']['metadata'])
        ) {
            $metadata['items']['metadata'] = json_decode(
                $metadata['items']['metadata'],
                true
            );
        }

        $order->metadata = $metadata;

        return $order;
    }

    private function isJson($value): bool
    {
        if (! is_string($value)) {
            return false;
        }

        json_decode($value, true);

        return json_last_error() === JSON_ERROR_NONE;
    }
}

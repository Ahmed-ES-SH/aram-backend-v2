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
use App\Services\Services\StoreServiceOrderService;
use App\Support\Auth\AccountAccess;
use App\Support\Http\ApiResponse;
use Exception;
use Illuminate\Database\Eloquent\Relations\MorphTo;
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

    public function index(Request $request)
    {
        try {
            $filters = $request->all();

            $orders = ServiceOrder::filter($filters)
                ->with([
                    'service',
                    'service.firstImage',
                    'invoice',
                    'owner' => function (MorphTo $morphTo) {
                        $morphTo->constrain([
                            User::class => function ($query) {
                                $query->select('id', 'name', 'email', 'image', 'account_type');
                            },
                            Organization::class => function ($query) {
                                $query->select(
                                    'id',
                                    'email',
                                    'title as name',
                                    'logo as image',
                                    'account_type'
                                );
                            },
                        ]);
                    },
                ])
                ->withCount('tracking')
                ->paginate($request->get('per_page', 15));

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

    public function getDealOrders(Request $request)
    {
        try {
            $filters = $request->all();
            $query = ServiceOrder::where('is_deal', true);

            $orders = $query->with([
                'service',
                'service.firstImage',
                'invoice',
            ])
                ->withCount('tracking')
                ->filter($filters)
                ->paginate($request->get('per_page', 15));

            if ($orders->total() === 0) {
                return $this->noContentResponse();
            }

            $orders->getCollection()->transform(function ($order) {
                return $this->normalizeOrder($order);
            });

            return $this->paginationResponse($orders, 200);
        } catch (Throwable $e) {
            return $this->errorResponse($e->getMessage(), 500);
        }
    }

    public function getFilterOptions(): \Illuminate\Http\JsonResponse
    {
        return $this->successResponse([
            'statuses' => ['pending', 'confirmed', 'in_progress', 'on_hold', 'completed', 'canceled', 'refunded'],
            'payment_statuses' => ['pending', 'paid', 'failed'],
            'subscription_statuses' => ['active', 'expired'],
            'user_types' => ['user', 'organization'],
        ], 200);
    }

    public function adminShow(ServiceOrder $serviceOrder)
    {
        try {

            $serviceOrder->load([
                'service',
                'service.firstImage',
                'tracking',
                'tracking.files',
                'invoice',
                'owner' => function (MorphTo $morphTo) {
                    $morphTo->constrain([
                        User::class => function ($query) {
                            $query->select('id', 'name', 'email', 'image', 'account_type');
                        },
                        Organization::class => function ($query) {
                            $query->select(
                                'id',
                                'email',
                                'title as name',
                                'logo as image',
                                'account_type'
                            );
                        },
                    ]);
                },
            ]);

            if ($serviceOrder->user_type === 'user') {
                $serviceOrder->load('user:id,name,email,image');
            } else {
                $serviceOrder->load('organization:id,title as name,email,logo as image');
            }

            $this->normalizeOrder($serviceOrder);

            return $this->successResponse(
                new ServiceOrderResource($serviceOrder),
                200
            );
        } catch (Exception $e) {
            return $this->errorResponse($e->getMessage(), 500);
        }
    }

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

    public function createServiceOrderInvoice(CreateServiceOrderInvoiceRequest $request)
    {
        try {
            $invoice = $this->storeServiceOrderService->createInvoice($request);

            if (! $invoice) {
                return $this->errorResponse('Invoice creation failed', 422);
            }

            return $this->successResponse($invoice, 201);
        } catch (Throwable  $e) {
            return $this->errorResponse($e->getMessage(), 500);
        }
    }

    public function checkExpiredSubscriptions()
    {
        try {
            // Trigger the command to handle expiration
            \Illuminate\Support\Facades\Artisan::call('subscriptions:check-expired');

            return $this->successResponse('Expired subscriptions check initiated successfully', 200);
        } catch (Exception $e) {
            return $this->errorResponse($e->getMessage(), 500);
        }
    }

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

    public function updateStatus(ServiceOrder $serviceOrder, Request $request)
    {
        try {

            $request->validate([
                'status' => 'required|string|in:pending,confirmed,in_progress,on_hold,completed,canceled,refunded',
            ]);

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

    public function showOrder(ServiceOrder $serviceOrder, Request $request)
    {
        if (! AccountAccess::owns($request->user(), (string) $serviceOrder->user_type, $serviceOrder->user_id)) {
            return $this->errorResponse('You can only view your own orders.', 403);
        }

        $serviceOrder->load([
            'service',
            'service.galleryImages',
            'invoice',
            'tracking',
            'tracking.files',
        ]);

        $this->normalizeOrder($serviceOrder);

        return $this->successResponse(
            new ServiceOrderResource($serviceOrder),
            200
        );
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

<?php

namespace App\Services\Services;

use App\Models\Invoice;
use App\Models\ServiceOrder;
use App\Models\ServiceTracking;
use App\Models\ServiceTrackingFile;
use App\Models\User;
use App\Services\Messaging\NotificationService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class StoreServiceOrderService
{
    protected $notificationService;

    private const UPLOAD_PATH = 'uploads/service-tracking';

    public function __construct(NotificationService $notificationService)
    {
        $this->notificationService = $notificationService;
    }

    /**
     * Place an order that an admin prices later, with its tracking and files.
     *
     * @param  array<string, mixed>  $data  validated StoreServiceOrderRequest data, with the owner's user_id and account_type
     */
    public function store(array $data): ServiceOrder
    {
        $order = null;

        // A referral is recorded at checkout, from the order's ref_code, when the order is paid.
        $files = $data['files'] ?? [];

        DB::transaction(function () use (&$order, $files, $data) {

            $order = ServiceOrder::create([
                'service_page_id' => $data['service_id'],
                'user_id' => $data['user_id'],
                'user_type' => $data['account_type'],
                // The answers come wrapped as {slug, metadata}, or on their own.
                'metadata' => $data['metadata']['metadata'] ?? $data['metadata'],
                'status' => 'pending',
                'payment_status' => 'pending',
                'invoice_id' => null,
                'is_deal' => 1,
            ]);

            // Create service tracking
            $serviceTracking = ServiceTracking::create([
                'service_id' => $data['service_id'],
                'user_id' => $data['user_id'],
                'user_type' => $data['account_type'],
                'service_order_id' => $order->id,
                'invoice_id' => null,
                'status' => ServiceTracking::STATUS_PENDING,
                'current_phase' => ServiceTracking::PHASE_INITIATION,
                'metadata' => ['initial_setup' => true],
            ]);

            $storagePath = public_path(self::UPLOAD_PATH);

            if (! file_exists($storagePath)) {
                mkdir($storagePath, 0777, true);
            }

            foreach ($files as $file) {

                $filename = $this->generateUniqueFilename($file);
                $fullPath = 'uploads/service-tracking/'.$filename;

                $file->move($storagePath, $filename);
                $absolutePath = $storagePath.'/'.$filename;
                $mimeType = mime_content_type($absolutePath);
                $isImage = Str::startsWith($mimeType, 'image/');

                ServiceTrackingFile::create([
                    'service_tracking_id' => $serviceTracking->id,
                    'file_type' => $isImage ? 'design_file' : 'attachment',
                    'path' => config('app.backend_url').'/'.$fullPath,
                    'original_name' => $file->getClientOriginalName(),
                    'mime_type' => $mimeType,
                    'size' => filesize($absolutePath),
                    'uploaded_by' => $data['user_id'],
                    'uploaded_by_type' => $data['account_type'],
                ]);
            }

            $order->update([
                'payment_status' => 'pending',
            ]);

            // Prepare notification data for afterCommit
            $allAdminIds = User::admins()->pluck('id')->toArray();
            $sender = User::admins()->where('id', 1)->first();

            $notificationData = [
                'user_ids' => $allAdminIds,
                'sender_type' => 'user',
                'content' => 'تم ارسال طلب خدمة جديدة حيث تم طلب الخدمه : '.$order->service->slug,
            ];

            $this->notificationService->sendMultipleNotifications($notificationData, $sender);
        });

        return $order;
    }

    /**
     * Price an after-deal order: create its invoice, billed to the account that placed the order.
     *
     * @param  array<string, mixed>  $data  validated CreateServiceOrderInvoiceRequest data
     *
     * @throws OrderAlreadyInvoicedException
     */
    public function createInvoice(array $data): Invoice
    {
        return DB::transaction(function () use ($data) {
            // Locked, so two admins pricing the order at once cannot both create an invoice.
            $order = ServiceOrder::whereKey($data['order_id'])->lockForUpdate()->firstOrFail();

            if ($order->invoice_id) {
                throw new OrderAlreadyInvoicedException('This order already has an invoice.');
            }

            $invoice = Invoice::create([
                'invoice_number' => uniqid('invoice_'),
                'total_invoice' => $data['total_invoice'],
                'invoice_type' => $data['invoice_type'],
                'before_discount' => $data['before_discount'] ?? null,
                'discount' => $data['discount'] ?? null,
                'ref_code' => $data['ref_code'] ?? null,
                'tax_amount' => $data['tax_amount'] ?? null,
                'owner_id' => $order->user_id,
                'owner_type' => $order->user_type,
                'status' => 'pending',
                'currency' => strtoupper(config('services.stripe.currency')),
                'payment_method' => 'stripe',
            ]);

            $order->update([
                'invoice_id' => $invoice->id,
                'price_after_deal' => $data['total_invoice'],
                'deal_status' => 'pending',
            ]);

            return $invoice;
        });
    }

    private function generateUniqueFilename(UploadedFile $file): string
    {
        $originalName = \App\Support\Helpers\UploadExtension::safeBaseName($file);
        $extension = \App\Support\Helpers\UploadExtension::for($file);

        return $originalName.'_'.uniqid().'.'.$extension;
    }
}

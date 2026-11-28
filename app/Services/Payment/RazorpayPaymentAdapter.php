<?php

namespace App\Services\Payment;

use App\Models\Plan;
use App\Models\Setting;
use App\Models\Subscription;
use App\Models\Tenant;
use Illuminate\Support\Str;

class RazorpayPaymentAdapter implements SaaSPaymentGatewayInterface
{
    protected string $keyId;

    protected string $keySecret;

    protected string $webhookSecret;

    public function __construct()
    {
        $this->keyId = (string) Setting::getGlobal('razorpay_key_id', '');
        $this->keySecret = (string) Setting::getGlobal('razorpay_key_secret', '');
        $this->webhookSecret = (string) Setting::getGlobal('razorpay_webhook_secret', '');
    }

    public function getName(): string
    {
        return 'razorpay';
    }

    public function createCheckoutSession(Tenant $tenant, Plan $plan, string $billingCycle, array $options = []): array
    {
        $amount = $billingCycle === 'yearly' ? (float) $plan->price_yearly : (float) $plan->price_monthly;
        if (isset($options['discount_amount']) && $options['discount_amount'] > 0) {
            $amount = max(0, $amount - (float) $options['discount_amount']);
        }

        // Razorpay expects amount in paise (multiply by 100)
        $amountInPaise = (int) round($amount * 100);
        if (!$this->configured() || $amountInPaise <= 0) throw new \RuntimeException('Razorpay checkout is unavailable.');
        $receipt = 'GDH-'.Str::random(24);
        $response = \Illuminate\Support\Facades\Http::timeout(15)->withBasicAuth($this->keyId, $this->keySecret)->post('https://api.razorpay.com/v1/orders', [
            'amount' => $amountInPaise, 'currency' => 'INR', 'receipt' => $receipt,
            'notes' => ['tenant_id' => (string) $tenant->id, 'plan_id' => (string) $plan->id, 'billing_cycle' => $billingCycle],
        ]);
        $orderId = $response->json('id');
        if (!$response->successful() || !is_string($orderId) || !preg_match('/^order_[A-Za-z0-9]+$/D', $orderId)) throw new \RuntimeException('Unable to create Razorpay order.');

        return [
            'gateway' => 'razorpay',
            'key_id' => $this->keyId,
            'order_id' => $orderId,
            'receipt' => $receipt,
            'amount' => $amount,
            'amount_paise' => $amountInPaise,
            'currency' => 'INR',
            'name' => Setting::getGlobal('app_name', config('app.name', 'GymDeskHub')),
            'description' => "Subscription to {$plan->name} ({$billingCycle})",
            'prefill' => [
                'name' => $tenant->users()->first()?->name ?? $tenant->name,
                'email' => $tenant->email,
                'contact' => $tenant->phone ?? '',
            ],
            'theme' => [
                'color' => '#f59e0b',
            ],
        ];
    }

    public function verifyWebhook(array $payload, array $headers): array
    {
        // Webhook activation is disabled until raw-body signature verification is wired.
        return ['valid' => false, 'status' => 'FAILED'];
    }

    public function configured(): bool
    {
        $mode = Setting::getGlobal('razorpay_mode', 'sandbox');
        return (bool) Setting::getGlobal('razorpay_enabled', false)
            && str_starts_with($this->keyId, $mode === 'live' ? 'rzp_live_' : 'rzp_test_')
            && !str_contains($this->keyId, 'samplekey')
            && $this->keySecret !== '' && $this->keySecret !== 'sample_secret_key';
    }

    public function verifyOrderPayment(string $paymentId, string $orderId, string $signature, int $amountPaise): bool
    {
        if (!$this->configured() || !preg_match('/^pay_[A-Za-z0-9]+$/D', $paymentId) || !preg_match('/^order_[A-Za-z0-9]+$/D', $orderId)) return false;
        if (!hash_equals(hash_hmac('sha256', $orderId.'|'.$paymentId, $this->keySecret), $signature)) return false;
        $result = $this->verifyPayment($paymentId);
        $raw = $result['raw'] ?? [];
        return ($result['valid'] ?? false) && ($raw['order_id'] ?? null) === $orderId
            && ($raw['currency'] ?? null) === 'INR' && (int) ($raw['amount'] ?? -1) === $amountPaise
            && (int) ($raw['amount_refunded'] ?? 0) === 0;
    }

    public function cancelSubscription(Subscription $subscription): bool
    {
        return true;
    }

    /**
     * Verify a Razorpay Payment ID directly with Razorpay API.
     *
     * @param string $paymentId
     * @return array
     */
    public function verifyPayment(string $paymentId): array
    {
        $cleanId = trim($paymentId);
        if (!preg_match('/^pay_[A-Za-z0-9]+$/D', $cleanId)) return ['valid' => false, 'message' => 'Invalid payment reference.'];

        $keyId = $this->keyId;
        $keySecret = $this->keySecret;

        if (!$this->configured()) {
            return [
                'valid' => false,
                'message' => 'Razorpay API credentials are not configured in settings.',
            ];
        }

        try {
            $response = \Illuminate\Support\Facades\Http::timeout(10)
                ->withBasicAuth($keyId, $keySecret)
                ->get("https://api.razorpay.com/v1/payments/{$cleanId}");

            if (! $response->successful()) {
                $err = $response->json();
                $description = $err['error']['description'] ?? 'Invalid Payment ID or payment not found on Razorpay.';

                return [
                    'valid' => false,
                    'message' => $description,
                ];
            }

            $data = $response->json();
            $status = $data['status'] ?? '';

            if ($status !== 'captured') {
                return [
                    'valid' => false,
                    'message' => "Payment status is '{$status}', not captured.",
                ];
            }

            return [
                'valid' => true,
                'payment_id' => $cleanId,
                'amount' => isset($data['amount']) ? ((float) $data['amount'] / 100) : 0,
                'currency' => $data['currency'] ?? 'INR',
                'raw' => $data,
            ];
        } catch (\Throwable $e) {
            return [
                'valid' => false,
                'message' => 'Unable to verify payment with Razorpay.',
            ];
        }
    }
}

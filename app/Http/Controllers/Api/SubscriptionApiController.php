<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\CheckoutRequest;
use App\Http\Requests\Api\VerifyRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Activation;
use App\Models\License;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Transaction;
use App\Services\LicenseService;
use App\Services\Payments\PaymentManager;
use App\Services\Payments\PaymentService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class SubscriptionApiController extends Controller
{
    public function __construct(
        private readonly LicenseService $licenses,
        private readonly PaymentService $payments,
        private readonly PaymentManager $gateways,
    ) {}

    public function plans(Request $request): Response
    {
        $product = trim((string) $request->query('product_id', ''));

        $plans = Plan::with('product')
            ->where('status', 'active')
            ->when($product !== '', function ($query) use ($product) {
                $query->whereHas('product', function ($q) use ($product) {
                    $q->where('product_identifier', $product)->orWhere('slug', $product);
                });
            })
            ->orderBy('sort_order')
            ->orderBy('price')
            ->get()
            ->map(fn (Plan $plan) => [
                'name' => $plan->name,
                'slug' => $plan->slug,
                'product' => $plan->product->name,
                'product_identifier' => $plan->product->product_identifier,
                'price' => (float) $plan->price,
                'currency' => $plan->currency,
                'billing_interval' => $plan->billing_interval,
                'duration_days' => $plan->duration_days,
                'max_activations' => $plan->max_activations,
                'trial_days' => $plan->trial_days,
                'features' => $plan->features ?? [],
                'price_label' => $plan->price > 0
                    ? strtoupper($plan->currency).' '.number_format((float) $plan->price, 2)
                    : 'Free',
                'billing_label' => $plan->billingLabel(),
                'duration_label' => $plan->durationLabel(),
            ]);

        return ApiResponse::success([
            'plans' => $plans,
            'gateways' => $this->gateways->available(),
        ]);
    }

    public function checkout(CheckoutRequest $request): Response
    {
        $context = $this->licenses->checkoutContext($request->validated());

        if (! $context['ok']) {
            $request->attributes->set('api_status', $context['code']);
            $request->attributes->set('api_message', $context['message']);

            return ApiResponse::error($context['code'], $context['message'], $context['status']);
        }

        /** @var License $license */
        $license = $context['license'];
        $plan = Plan::where('slug', $request->string('plan_slug'))
            ->where('product_id', $license->product_id)
            ->where('status', 'active')
            ->first();

        if (! $plan) {
            return ApiResponse::error('invalid_plan', 'The selected plan does not exist.', 404);
        }

        try {
            $checkout = $this->payments->checkout($license, $plan, (string) $request->input('gateway'));
        } catch (\RuntimeException $e) {
            return ApiResponse::error('checkout_failed', $e->getMessage(), 422);
        }

        $request->attributes->set('api_license_id', $license->id);
        $request->attributes->set('api_status', 'checkout_created');
        $request->attributes->set('api_identifier', $license->maskedKey());

        return ApiResponse::success($checkout, 200, 'Checkout created.');
    }

    public function status(VerifyRequest $request): Response
    {
        /*
         * Billing history must remain available for expired licences so the
         * customer can renew. checkoutContext accepts an expired licence with
         * a valid site token but still rejects revoked and suspended ones.
         */
        $context = $this->licenses->checkoutContext($request->validated());

        if (! $context['ok']) {
            $request->attributes->set('api_status', $context['code']);
            $request->attributes->set('api_message', $context['message']);

            return ApiResponse::error($context['code'], $context['message'], $context['status']);
        }

        /** @var License $license */
        $license = $context['license'];
        /** @var Activation $activation */
        $activation = $context['activation'];
        $payload = $this->licenses->licensePayload($license, $activation);

        $subscription = Subscription::with('plan')
            ->where('license_id', $license->id)
            ->latest('id')
            ->first();

        $transactions = Transaction::where('license_id', $license->id)
            ->latest('id')
            ->limit(10)
            ->get()
            ->map(fn (Transaction $transaction) => [
                'reference' => $transaction->transaction_reference,
                'amount' => (float) $transaction->amount,
                'currency' => $transaction->currency,
                'status' => $transaction->status,
                'method' => $transaction->payment_method,
                'paid_at' => $transaction->paid_at?->toIso8601String(),
                'created_at' => $transaction->created_at?->toIso8601String(),
            ]);

        $plans = Plan::where('product_id', $license->product_id)
            ->where('status', 'active')
            ->orderBy('sort_order')
            ->get()
            ->map(fn (Plan $plan) => [
                'name' => $plan->name,
                'slug' => $plan->slug,
                'price' => (float) $plan->price,
                'currency' => $plan->currency,
                'billing_label' => $plan->billingLabel(),
                'duration_label' => $plan->durationLabel(),
                'max_activations' => $plan->max_activations,
                'features' => $plan->features ?? [],
                'is_current' => (int) $license->plan_id === (int) $plan->id,
            ]);

        return ApiResponse::success([
            'license' => $payload['license'],
            'site' => $payload['site'],
            'subscription' => $subscription ? [
                'id' => $subscription->id,
                'status' => $subscription->status,
                'plan' => $subscription->plan->name,
                'amount' => (float) $subscription->amount,
                'currency' => $subscription->currency,
                'billing_interval' => $subscription->billing_interval,
                'starts_at' => $subscription->starts_at?->toIso8601String(),
                'ends_at' => $subscription->ends_at?->toIso8601String(),
                'next_billing_at' => $subscription->next_billing_at?->toIso8601String(),
                'cancelled_at' => $subscription->cancelled_at?->toIso8601String(),
                'gateway' => $subscription->gateway,
            ] : null,
            'transactions' => $transactions,
            'plans' => $plans,
            'gateways' => $this->gateways->available(),
        ]);
    }
}

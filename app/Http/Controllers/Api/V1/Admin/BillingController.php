<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Services\AuditLogger;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class BillingController extends Controller
{
    public function __construct(private readonly PaymentService $payments) {}

    public function payments(Request $request): JsonResponse
    {
        $query = Payment::query()
            ->with(['user:id,name,email', 'course:id,title', 'subscription.plan:id,name', 'coupon:id,code'])
            ->when($request->string('status')->toString() !== '', fn ($q) => $q->where('status', $request->string('status')->toString()))
            ->when($request->string('search')->toString() !== '', function ($q) use ($request) {
                $s = $request->string('search')->toString();
                $q->where('invoice_number', 'like', "%{$s}%")
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$s}%")->orWhere('email', 'like', "%{$s}%"));
            })
            ->latest();

        return response()->json($query->paginate($request->integer('per_page', 15)));
    }

    public function storePayment(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'course_id' => ['required', 'integer', 'exists:courses,id'],
            'batch_id' => ['nullable', 'integer', 'exists:batches,id'],
            'coupon_code' => ['nullable', 'string'],
            'payment_method' => ['required', Rule::in(['card', 'upi', 'bank_transfer', 'stripe', 'razorpay', 'manual'])],
            'status' => ['nullable', Rule::in(['pending', 'paid'])],
        ]);

        $payment = $this->payments->createCourseCheckout(
            (int) $validated['user_id'],
            (int) $validated['course_id'],
            $validated['coupon_code'] ?? null,
            $validated['payment_method'],
            $validated['batch_id'] ?? null,
            $validated['status'] ?? 'paid',
            $request->user()->id,
        );

        return response()->json(['message' => 'Payment recorded.', 'data' => $payment], 201);
    }

    public function refundPayment(Request $request, int $id): JsonResponse
    {
        $payment = Payment::query()->findOrFail($id);
        $payment->update([
            'status' => 'refunded',
            'refunded_at' => now(),
        ]);

        AuditLogger::log('payment.refunded', "Refunded invoice {$payment->invoice_number}", $payment, null, null, $request->user()->id, $request);

        return response()->json(['message' => 'Payment marked as refunded.', 'data' => $payment->fresh()]);
    }

    public function subscriptionPlans(): JsonResponse
    {
        return response()->json(['data' => SubscriptionPlan::query()->withCount('subscriptions')->orderBy('price')->get()]);
    }

    public function storePlan(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string'],
            'price' => ['required', 'numeric', 'min:0'],
            'billing_cycle' => ['required', Rule::in(['monthly', 'quarterly', 'yearly', 'lifetime'])],
            'features_json' => ['nullable', 'array'],
            'trial_days' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
            'is_popular' => ['nullable', 'boolean'],
        ]);

        $plan = SubscriptionPlan::query()->create([
            ...$validated,
            'slug' => Str::slug($validated['name']).'-'.Str::lower(Str::random(4)),
            'is_active' => $validated['is_active'] ?? true,
        ]);

        return response()->json(['message' => 'Plan created.', 'data' => $plan], 201);
    }

    public function subscriptions(Request $request): JsonResponse
    {
        $query = Subscription::query()
            ->with(['user:id,name,email', 'plan:id,name,price,billing_cycle'])
            ->when($request->string('status')->toString() !== '', fn ($q) => $q->where('status', $request->string('status')->toString()))
            ->latest();

        return response()->json($query->paginate($request->integer('per_page', 15)));
    }

    public function cancelSubscription(Request $request, int $id): JsonResponse
    {
        $sub = Subscription::query()->findOrFail($id);
        $sub->update(['status' => 'cancelled', 'cancelled_at' => now(), 'auto_renew' => false]);

        return response()->json(['message' => 'Subscription cancelled.', 'data' => $sub->fresh()]);
    }

    public function coupons(Request $request): JsonResponse
    {
        $query = Coupon::query()
            ->with('course:id,title')
            ->when($request->string('search')->toString() !== '', fn ($q) => $q->where('code', 'like', '%'.$request->string('search')->toString().'%'))
            ->latest();

        return response()->json($query->paginate($request->integer('per_page', 20)));
    }

    public function storeCoupon(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:48', 'unique:coupons,code'],
            'description' => ['nullable', 'string', 'max:255'],
            'discount_type' => ['required', Rule::in(['percentage', 'fixed'])],
            'discount_value' => ['required', 'numeric', 'min:0.01'],
            'min_purchase_amount' => ['nullable', 'numeric', 'min:0'],
            'max_discount_amount' => ['nullable', 'numeric', 'min:0'],
            'usage_limit' => ['nullable', 'integer', 'min:1'],
            'course_id' => ['nullable', 'integer', 'exists:courses,id'],
            'starts_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $coupon = Coupon::query()->create([
            ...$validated,
            'code' => Str::upper(trim($validated['code'])),
            'min_purchase_amount' => $validated['min_purchase_amount'] ?? 0,
            'is_active' => $validated['is_active'] ?? true,
        ]);

        AuditLogger::log('coupon.created', "Created coupon {$coupon->code}", $coupon, null, $coupon->toArray(), $request->user()->id, $request);

        return response()->json(['message' => 'Coupon created.', 'data' => $coupon], 201);
    }

    public function toggleCoupon(int $id): JsonResponse
    {
        $coupon = Coupon::query()->findOrFail($id);
        $coupon->update(['is_active' => ! $coupon->is_active]);

        return response()->json(['message' => 'Coupon status updated.', 'data' => $coupon->fresh()]);
    }

    public function destroyCoupon(int $id): JsonResponse
    {
        Coupon::query()->findOrFail($id)->delete();

        return response()->json(['message' => 'Coupon deleted.']);
    }
}

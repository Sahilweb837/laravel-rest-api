<?php

namespace App\Services;

use App\Models\Coupon;
use App\Models\Course;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PaymentService
{
    public function __construct(private readonly EnrollmentService $enrollments) {}

    public function createCourseCheckout(
        int $userId,
        int $courseId,
        ?string $couponCode,
        string $paymentMethod,
        ?int $batchId = null,
        string $status = 'paid',
        ?int $actorId = null,
    ): Payment {
        return DB::transaction(function () use ($userId, $courseId, $couponCode, $paymentMethod, $batchId, $status, $actorId) {
            $course = Course::query()->findOrFail($courseId);
            $subtotal = (float) ($course->discount_price ?? $course->price);
            [$coupon, $discount] = $this->resolveCoupon($couponCode, $subtotal, $courseId);
            $total = max(0, round($subtotal - $discount, 2));

            $payment = Payment::query()->create([
                'user_id' => $userId,
                'course_id' => $courseId,
                'coupon_id' => $coupon?->id,
                'invoice_number' => 'INV-'.now()->format('Ymd').'-'.Str::upper(Str::random(6)),
                'transaction_reference' => 'TXN-'.Str::upper(Str::random(10)),
                'payment_method' => $paymentMethod,
                'subtotal_amount' => $subtotal,
                'discount_amount' => $discount,
                'tax_amount' => 0,
                'total_amount' => $total,
                'currency' => 'USD',
                'status' => $status,
                'paid_at' => $status === 'paid' ? now() : null,
                'metadata_json' => ['batch_id' => $batchId],
            ]);

            if ($coupon) {
                $coupon->increment('used_count');
            }

            if ($status === 'paid') {
                $this->enrollments->enrollStudent($userId, $courseId, $batchId, $actorId ?? $userId);
            }

            AuditLogger::log('payment.created', "Created payment {$payment->invoice_number}", $payment, null, $payment->toArray(), $actorId ?? $userId);

            return $payment->fresh(['user', 'course', 'coupon']);
        });
    }

    public function createSubscriptionCheckout(
        int $userId,
        int $planId,
        ?string $couponCode,
        string $paymentMethod,
        ?int $actorId = null,
    ): Payment {
        return DB::transaction(function () use ($userId, $planId, $couponCode, $paymentMethod, $actorId) {
            $plan = SubscriptionPlan::query()->findOrFail($planId);
            $subtotal = (float) $plan->price;
            [$coupon, $discount] = $this->resolveCoupon($couponCode, $subtotal, null);
            $total = max(0, round($subtotal - $discount, 2));

            $endsAt = match ($plan->billing_cycle) {
                'yearly' => now()->addYear(),
                'quarterly' => now()->addMonths(3),
                'lifetime' => null,
                default => now()->addMonth(),
            };

            $subscription = Subscription::query()->create([
                'user_id' => $userId,
                'plan_id' => $planId,
                'status' => 'active',
                'starts_at' => now(),
                'ends_at' => $endsAt,
                'auto_renew' => $plan->billing_cycle !== 'lifetime',
            ]);

            $payment = Payment::query()->create([
                'user_id' => $userId,
                'subscription_id' => $subscription->id,
                'coupon_id' => $coupon?->id,
                'invoice_number' => 'INV-'.now()->format('Ymd').'-'.Str::upper(Str::random(6)),
                'transaction_reference' => 'TXN-'.Str::upper(Str::random(10)),
                'payment_method' => $paymentMethod,
                'subtotal_amount' => $subtotal,
                'discount_amount' => $discount,
                'tax_amount' => 0,
                'total_amount' => $total,
                'currency' => 'USD',
                'status' => 'paid',
                'paid_at' => now(),
            ]);

            if ($coupon) {
                $coupon->increment('used_count');
            }

            AuditLogger::log('subscription.purchased', "Purchased subscription plan '{$plan->name}'", $subscription, null, $payment->toArray(), $actorId ?? $userId);

            return $payment->fresh(['user', 'subscription.plan', 'coupon']);
        });
    }

    public function resolveCoupon(?string $code, float $subtotal, ?int $courseId): array
    {
        if (! $code) {
            return [null, 0.0];
        }

        $coupon = Coupon::query()->where('code', Str::upper(trim($code)))->lockForUpdate()->first();
        if (! $coupon || ! $coupon->is_active) {
            throw ValidationException::withMessages(['coupon_code' => ['Coupon code is invalid or inactive.']]);
        }

        if ($coupon->starts_at && now()->lt($coupon->starts_at)) {
            throw ValidationException::withMessages(['coupon_code' => ['Coupon is not active yet.']]);
        }

        if ($coupon->expires_at && now()->gt($coupon->expires_at)) {
            throw ValidationException::withMessages(['coupon_code' => ['Coupon has expired.']]);
        }

        if ($coupon->usage_limit !== null && $coupon->used_count >= $coupon->usage_limit) {
            throw ValidationException::withMessages(['coupon_code' => ['Coupon usage limit has been reached.']]);
        }

        if ($coupon->course_id && $courseId && (int) $coupon->course_id !== $courseId) {
            throw ValidationException::withMessages(['coupon_code' => ['Coupon is not valid for this course.']]);
        }

        if ($subtotal < (float) $coupon->min_purchase_amount) {
            throw ValidationException::withMessages(['coupon_code' => ['Order subtotal does not meet minimum purchase amount.']]);
        }

        $discount = $coupon->discount_type === 'percentage'
            ? round($subtotal * ((float) $coupon->discount_value / 100), 2)
            : (float) $coupon->discount_value;

        if ($coupon->max_discount_amount !== null) {
            $discount = min($discount, (float) $coupon->max_discount_amount);
        }

        return [$coupon, min($subtotal, max(0.0, $discount))];
    }
}

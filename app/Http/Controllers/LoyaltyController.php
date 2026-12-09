<?php

namespace App\Http\Controllers;

use App\Mail\LoyaltyCustomerEmailOtp;
use App\Mail\LoyaltyCustomerDeviceRegistrationOtp;
use App\Mail\LoyaltyCustomerPasswordResetOtp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class LoyaltyController extends Controller
{
    private const CUSTOMER_EMAIL_OTP_TTL_MINUTES = 10;

    public function customerPage(Request $request): View
    {
        $this->authorizeLoyaltyPermission($request, 'read', 'loyalty_customers');

        return view('loyalty-customers');
    }

    public function couponAssignmentPage(Request $request): View
    {
        $this->authorizeLoyaltyPermission($request, 'read', 'loyalty_coupon_assignments');

        return view('loyalty-coupon-assignments');
    }

    public function customerCouponReportOptions(Request $request): JsonResponse
    {
        $this->authorizeLoyaltyPermission($request, 'read', 'loyalty_coupon_assignments');

        $customers = DB::table('loyalty_customers')
            ->select(['id', 'name', 'phone', 'status'])
            ->orderBy('name')
            ->get();

        return response()->json(['data' => $customers]);
    }

    public function customerCouponReportData(Request $request): JsonResponse
    {
        $this->authorizeLoyaltyPermission($request, 'read', 'loyalty_coupon_assignments');

        $validated = $request->validate([
            'report_type' => ['required', 'in:assigned,used'],
            'customer_id' => ['nullable', 'integer', 'exists:loyalty_customers,id'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);

        if (
            !empty($validated['from'])
            && !empty($validated['to'])
            && $validated['to'] < $validated['from']
        ) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'to' => ['The to date must be on or after the from date.'],
            ]);
        }

        if ($validated['report_type'] === 'assigned') {
            $today = now()->toDateString();
            $coupons = DB::table('loyalty_customer_coupons as customer_coupon')
                ->join('loyalty_customers as customer', 'customer.id', '=', 'customer_coupon.customer_id')
                ->join('coupons', 'coupons.id', '=', 'customer_coupon.coupon_id')
                ->when($validated['customer_id'] ?? null, function ($query, $customerId) {
                    $query->where('customer_coupon.customer_id', $customerId);
                })
                ->when($validated['from'] ?? null, function ($query, $from) {
                    $query->whereDate('customer_coupon.assigned_at', '>=', $from);
                })
                ->when($validated['to'] ?? null, function ($query, $to) {
                    $query->whereDate('customer_coupon.assigned_at', '<=', $to);
                })
                ->select([
                    'customer_coupon.customer_id',
                    'customer.name as customer_name',
                    'coupons.id as coupon_id',
                    'coupons.name',
                    'coupons.coupon_for',
                    'coupons.coupon_type',
                    'coupons.value',
                    'coupons.status',
                    'coupons.valid_from',
                    'coupons.valid_to',
                    'customer_coupon.is_used',
                    'customer_coupon.assigned_at',
                ])
                ->selectSub(function ($query) {
                    $query->from('loyalty_coupon_usage_logs')
                        ->selectRaw('MAX(used_at)')
                        ->whereColumn('coupon_id', 'customer_coupon.coupon_id')
                        ->whereColumn('customer_id', 'customer_coupon.customer_id');
                }, 'last_used_at')
                ->orderByDesc('customer_coupon.assigned_at')
                ->orderByDesc('customer_coupon.id')
                ->get()
                ->map(function ($coupon) use ($today) {
                    $coupon->is_used = (string) ($coupon->is_used ?? '0') === '1';
                    $coupon->usable = !$coupon->is_used
                        && $coupon->status === 'active'
                        && $coupon->valid_from <= $today
                        && $coupon->valid_to >= $today;

                    return $coupon;
                });
        } else {
            $coupons = DB::table('loyalty_coupon_usage_logs as usage')
                ->join('loyalty_customers as customer', 'customer.id', '=', 'usage.customer_id')
                ->join('coupons', 'coupons.id', '=', 'usage.coupon_id')
                ->leftJoin('stations', 'stations.id', '=', 'usage.station_id')
                ->when($validated['customer_id'] ?? null, function ($query, $customerId) {
                    $query->where('usage.customer_id', $customerId);
                })
                ->when($validated['from'] ?? null, function ($query, $from) {
                    $query->whereDate('usage.used_at', '>=', $from);
                })
                ->when($validated['to'] ?? null, function ($query, $to) {
                    $query->whereDate('usage.used_at', '<=', $to);
                })
                ->select([
                    'usage.id as usage_id',
                    'usage.customer_id',
                    'customer.name as customer_name',
                    'coupons.id as coupon_id',
                    'coupons.name as coupon_name',
                    'coupons.coupon_type',
                    'coupons.value as coupon_value',
                    'usage.station_id',
                    'stations.name as station_name',
                    'stations.location as station_address',
                    'stations.city as station_city',
                    'usage.original_amount',
                    'usage.discount_amount',
                    'usage.paid_amount',
                    'usage.used_at',
                ])
                ->orderByDesc('usage.used_at')
                ->orderByDesc('usage.id')
                ->get();
        }

        return response()->json([
            'data' => $coupons,
        ]);
    }

    public function fuelUsedReportData(Request $request): JsonResponse
    {
        $this->authorizeLoyaltyPermission($request, 'read', 'loyalty_coupon_assignments');

        $validated = $request->validate([
            'report_type' => ['required', 'in:assigned,used'],
            'customer_id' => ['nullable', 'integer', 'exists:loyalty_customers,id'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);

        if (
            !empty($validated['from'])
            && !empty($validated['to'])
            && $validated['to'] < $validated['from']
        ) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'to' => ['The to date must be on or after the from date.'],
            ]);
        }

        if ($validated['report_type'] === 'assigned') {
            $fuelData = DB::table('fuel_discount_assignments as assignment')
                ->join('loyalty_customers as customer', 'customer.id', '=', 'assignment.customer_id')
                ->join('fuel_discount as discount', 'discount.id', '=', 'assignment.fuel_discount_id')
                ->when($validated['customer_id'] ?? null, function ($query, $customerId) {
                    $query->where('assignment.customer_id', $customerId);
                })
                ->when($validated['from'] ?? null, function ($query, $from) {
                    $query->whereDate('assignment.created_at', '>=', $from);
                })
                ->when($validated['to'] ?? null, function ($query, $to) {
                    $query->whereDate('assignment.created_at', '<=', $to);
                })
                ->select([
                    'assignment.customer_id',
                    'customer.name as customer_name',
                    'assignment.fuel_discount_id',
                    'discount.discountqty',
                    'discount.discount_rate_per_liter',
                    'discount.status as discount_status',
                    'assignment.qty_assigned',
                    'assignment.qty_used',
                    'assignment.created_at as assigned_at',
                ])
                ->orderByDesc('assignment.created_at')
                ->orderByDesc('assignment.id')
                ->get();
        } else {
            $fuelData = DB::table('fuel_used as usage')
                ->join('loyalty_customers as customer', 'customer.id', '=', 'usage.customer_id')
                ->leftJoin('products as product', 'product.id', '=', 'usage.product_id')
                ->when($validated['customer_id'] ?? null, function ($query, $customerId) {
                    $query->where('usage.customer_id', $customerId);
                })
                ->when($validated['from'] ?? null, function ($query, $from) {
                    $query->whereDate('usage.created_at', '>=', $from);
                })
                ->when($validated['to'] ?? null, function ($query, $to) {
                    $query->whereDate('usage.created_at', '<=', $to);
                })
                ->select([
                    'usage.id as usage_id',
                    'usage.customer_id',
                    'customer.name as customer_name',
                    'usage.product_id',
                    'product.name as product_name',
                    'usage.liters_consumed',
                    'usage.created_at as used_at',
                ])
                ->orderByDesc('usage.created_at')
                ->orderByDesc('usage.id')
                ->get();
        }

        return response()->json(['data' => $fuelData]);
    }

    public function couponAssignmentOptions(Request $request): JsonResponse
    {
        $this->authorizeLoyaltyPermission($request, 'read', 'loyalty_coupon_assignments');

        $today = now()->toDateString();
        $customers = DB::table('loyalty_customers')
            ->where('status', 'active')
            ->select(['id', 'name'])
            ->orderBy('name')
            ->get();
        $coupons = DB::table('coupons')
            ->where('coupon_for', 'specific')
            ->where('status', 'active')
            ->whereDate('valid_to', '>=', $today)
            ->select(['id', 'name', 'coupon_type', 'value', 'valid_from', 'valid_to'])
            ->orderBy('name')
            ->get();

        return response()->json([
            'data' => [
                'customers' => $customers,
                'coupons' => $coupons,
            ],
            'can_assign' => $this->hasLoyaltyPermission(
                $request,
                'update',
                'loyalty_coupon_assignments'
            ),
        ]);
    }

    public function activeStationsForCustomers(): JsonResponse
    {
        $stations = DB::table('stations')
            ->where('status', 1)
            ->select([
                'id',
                'name',
                'phone',
                'location',
                'city',
                'lat',
                'lng',
            ])
            ->orderBy('name')
            ->get()
            ->map(function ($station) {
                $station->address = $station->location;
                $station->coordinates = [
                    'latitude' => $station->lat,
                    'longitude' => $station->lng,
                ];

                return $station;
            });

        return response()->json([
            'success' => true,
            'data' => $stations,
        ]);
    }

    public function coupons(Request $request): JsonResponse
    {
        $this->authorizeLoyaltyPermission($request, 'read');

        $coupons = DB::table('coupons as c')
            ->leftJoin('users as creator', 'creator.id', '=', 'c.created_by')
            ->select('c.*', 'creator.full_name as creator_name')
            ->orderByDesc('c.id')
            ->get();

        return response()->json([
            'data' => $coupons,
            'can_create' => $this->hasLoyaltyPermission($request, 'create'),
            'can_update' => $this->hasLoyaltyPermission($request, 'update'),
        ]);
    }

    public function storeCoupon(Request $request): JsonResponse
    {
        $this->authorizeLoyaltyPermission($request, 'create');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string'],
            'coupon_for' => ['required', 'in:welcome,all,specific,referall'],
            'coupon_type' => ['required', 'in:percent,flat'],
            'value' => ['required', 'numeric', 'gt:0'],
            'status' => ['required', 'in:active,inactive'],
            'valid_from' => ['required', 'date'],
            'valid_to' => ['required', 'date', 'after_or_equal:valid_from'],
        ]);

        if ($validated['coupon_type'] === 'percent' && (float) $validated['value'] > 100) {
            return response()->json([
                'message' => 'Validation failed.',
                'errors' => ['value' => ['Percentage discount cannot exceed 100%.']],
            ], 422);
        }

        $couponId = DB::table('coupons')->insertGetId([
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'coupon_for' => $validated['coupon_for'],
            'coupon_type' => $validated['coupon_type'],
            'value' => $validated['value'],
            'status' => $validated['status'],
            'valid_from' => $validated['valid_from'],
            'valid_to' => $validated['valid_to'],
            'created_by' => $request->user()->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'message' => 'Coupon created successfully.',
            'id' => $couponId,
        ], 201);
    }

    public function verifyCustomerEmail(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:191'],
            'otp' => ['required', 'string', 'regex:/^\d{4}$/'],
        ]);
        $email = strtolower(trim($validated['email']));
        $now = now();
        $expiredBefore = $now->copy()->subMinutes(self::CUSTOMER_EMAIL_OTP_TTL_MINUTES);

        return DB::transaction(function () use ($email, $validated, $now, $expiredBefore) {
            $customer = DB::table('loyalty_customers')
                ->where('email', $email)
                ->lockForUpdate()
                ->first(['id', 'is_verified']);

            if ($customer && (bool) $customer->is_verified) {
                return response()->json([
                    'success' => true,
                    'message' => 'Email is already verified.',
                    'is_verified' => true,
                ]);
            }

            DB::table('loyalty_customer_email_otps')
                ->where('email', $email)
                ->where('purpose', 'email_verification')
                ->where('is_used', false)
                ->where('is_expired', false)
                ->where('created_at', '<', $expiredBefore)
                ->update([
                    'is_expired' => true,
                    'updated_at' => $now,
                ]);

            $otpRecord = DB::table('loyalty_customer_email_otps')
                ->where('email', $email)
                ->where('purpose', 'email_verification')
                ->where('otp', $validated['otp'])
                ->where('is_used', false)
                ->where('is_expired', false)
                ->where('created_at', '>=', $expiredBefore)
                ->lockForUpdate()
                ->first(['id', 'registration_data']);

            if (!$otpRecord) {
                return response()->json([
                    'success' => false,
                    'message' => 'The email or OTP is invalid or expired.',
                ], 422);
            }

            if ($customer) {
                DB::table('loyalty_customers')
                    ->where('id', $customer->id)
                    ->update([
                        'is_verified' => true,
                        'updated_at' => $now,
                    ]);
            } else {
                $registrationData = json_decode($otpRecord->registration_data ?? '', true);
                if (!is_array($registrationData)) {
                    return response()->json([
                        'success' => false,
                        'message' => 'The email or OTP is invalid or expired.',
                    ], 422);
                }

                $this->createCustomerRecord($registrationData, true, true);
            }

            DB::table('loyalty_customer_email_otps')
                ->where('id', $otpRecord->id)
                ->update([
                    'is_used' => true,
                    'registration_data' => null,
                    'updated_at' => $now,
                ]);

            return response()->json([
                'success' => true,
                'message' => 'Email verified and customer created successfully.',
                'is_verified' => true,
            ]);
        });
    }

    public function resendCustomerEmailOtp(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:191'],
        ]);

        $mailDeliveryError = $this->mailDeliveryError();
        if ($mailDeliveryError) {
            return $mailDeliveryError;
        }

        $this->sendCustomerEmailOtp(strtolower(trim($validated['email'])));

        return response()->json([
            'success' => true,
            'message' => 'If an unverified account exists for this email, a new OTP has been sent.',
        ]);
    }

    public function requestCustomerPasswordReset(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:191'],
            'phone' => ['required', 'string', 'max:30'],
        ]);
        $email = strtolower(trim($validated['email']));
        $phone = trim($validated['phone']);

        $mailDeliveryError = $this->mailDeliveryError();
        if ($mailDeliveryError) {
            return $mailDeliveryError;
        }

        $this->sendCustomerPasswordResetOtp($email, $phone);

        return response()->json([
            'success' => true,
            'message' => 'If an active verified customer matches these details, a password reset OTP has been sent.',
        ]);
    }

    public function resetCustomerPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:191'],
            'phone' => ['required', 'string', 'max:30'],
            'otp' => ['required', 'string', 'regex:/^\d{4}$/'],
            'password' => ['required', 'string', 'min:6', 'confirmed'],
        ]);
        $email = strtolower(trim($validated['email']));
        $phone = trim($validated['phone']);
        $now = now();
        $expiredBefore = $now->copy()->subMinutes(self::CUSTOMER_EMAIL_OTP_TTL_MINUTES);

        return DB::transaction(function () use ($validated, $email, $phone, $now, $expiredBefore) {
            $customer = DB::table('loyalty_customers')
                ->where('email', $email)
                ->where('phone', $phone)
                ->where('status', 'active')
                ->where('is_verified', true)
                ->lockForUpdate()
                ->first(['id']);

            if (!$customer) {
                return response()->json([
                    'success' => false,
                    'message' => 'The customer details or OTP are invalid or expired.',
                ], 422);
            }

            DB::table('loyalty_customer_email_otps')
                ->where('email', $email)
                ->where('purpose', 'password_reset')
                ->where('is_used', false)
                ->where('is_expired', false)
                ->where('created_at', '<', $expiredBefore)
                ->update([
                    'is_expired' => true,
                    'updated_at' => $now,
                ]);

            $otpRecord = DB::table('loyalty_customer_email_otps')
                ->where('email', $email)
                ->where('purpose', 'password_reset')
                ->where('otp', $validated['otp'])
                ->where('is_used', false)
                ->where('is_expired', false)
                ->where('created_at', '>=', $expiredBefore)
                ->lockForUpdate()
                ->first(['id']);

            if (!$otpRecord) {
                return response()->json([
                    'success' => false,
                    'message' => 'The customer details or OTP are invalid or expired.',
                ], 422);
            }

            DB::table('loyalty_customers')
                ->where('id', $customer->id)
                ->update([
                    'password' => Hash::make($validated['password']),
                    'updated_at' => $now,
                ]);

            DB::table('loyalty_customer_email_otps')
                ->where('id', $otpRecord->id)
                ->update([
                    'is_used' => true,
                    'updated_at' => $now,
                ]);
            DB::table('loyalty_customer_email_otps')
                ->where('email', $email)
                ->where('purpose', 'password_reset')
                ->where('is_used', false)
                ->where('is_expired', false)
                ->update([
                    'is_expired' => true,
                    'updated_at' => $now,
                ]);

            return response()->json([
                'success' => true,
                'message' => 'Password reset successfully.',
            ]);
        });
    }

    public function requestCustomerDeviceRegistrationOtp(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:191'],
            'phone' => ['required', 'string', 'max:30'],
        ]);
        $email = strtolower(trim($validated['email']));
        $phone = trim($validated['phone']);

        $mailDeliveryError = $this->mailDeliveryError();
        if ($mailDeliveryError) {
            return $mailDeliveryError;
        }

        $this->sendCustomerDeviceRegistrationOtp($email, $phone);

        return response()->json([
            'success' => true,
            'message' => 'If an active verified customer matches these details, a device registration OTP has been sent.',
        ]);
    }

    public function registerCustomerDevice(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'device_id' => ['required', 'string', 'max:191'],
            'otp' => ['required', 'string', 'regex:/^\d{4}$/'],
        ]);
        $deviceId = trim($validated['device_id']);
        $now = now();
        $expiredBefore = $now->copy()->subMinutes(self::CUSTOMER_EMAIL_OTP_TTL_MINUTES);

        return DB::transaction(function () use ($validated, $deviceId, $now, $expiredBefore) {
            DB::table('loyalty_customer_email_otps')
                ->where('purpose', 'device_registration')
                ->where('is_used', false)
                ->where('is_expired', false)
                ->where('created_at', '<', $expiredBefore)
                ->update([
                    'is_expired' => true,
                    'updated_at' => $now,
                ]);

            $otpRecord = DB::table('loyalty_customer_email_otps')
                ->where('purpose', 'device_registration')
                ->where('otp', $validated['otp'])
                ->where('is_used', false)
                ->where('is_expired', false)
                ->where('created_at', '>=', $expiredBefore)
                ->lockForUpdate()
                ->first(['id', 'email', 'registration_data']);

            if (!$otpRecord) {
                return response()->json([
                    'success' => false,
                    'message' => 'The OTP is invalid or expired.',
                ], 422);
            }

            $otpData = json_decode((string) $otpRecord->registration_data, true);
            if (!is_array($otpData) || empty($otpData['phone'])) {
                return response()->json([
                    'success' => false,
                    'message' => 'The OTP is invalid or expired.',
                ], 422);
            }

            $customer = DB::table('loyalty_customers')
                ->where('email', $otpRecord->email)
                ->where('phone', $otpData['phone'])
                ->where('status', 'active')
                ->where('is_verified', true)
                ->lockForUpdate()
                ->first(['id']);

            if (!$customer) {
                return response()->json([
                    'success' => false,
                    'message' => 'The OTP is invalid or expired.',
                ], 422);
            }

            $this->assertDeviceIdIsAvailable($deviceId, (int) $customer->id);

            DB::table('loyalty_customers')
                ->where('id', $customer->id)
                ->update([
                    'device_id' => $deviceId,
                    'updated_at' => $now,
                ]);

            DB::table('loyalty_customer_email_otps')
                ->where('id', $otpRecord->id)
                ->update([
                    'is_used' => true,
                    'updated_at' => $now,
                ]);
            DB::table('loyalty_customer_email_otps')
                ->where('purpose', 'device_registration')
                ->where('id', '!=', $otpRecord->id)
                ->where('is_used', false)
                ->where('is_expired', false)
                ->update([
                    'is_expired' => true,
                    'updated_at' => $now,
                ]);

            DB::table('loyalty_customer_access_tokens')
                ->where('customer_id', $customer->id)
                ->delete();

            return response()->json([
                'success' => true,
                'message' => 'New device registered successfully. Please log in again on the new device.',
                'data' => [
                    'customer_id' => (int) $customer->id,
                    'device_id' => $deviceId,
                ],
            ]);
        });
    }

    public function activeBanners(): JsonResponse
    {
        $banners = DB::table('loyalty_banners')
            ->where('status', 'active')
            ->orderByDesc('id')
            ->get(['id', 'image_path', 'status', 'created_at'])
            ->map(function ($banner) {
                return [
                    'id' => $banner->id,
                    'image_url' => asset($banner->image_path),
                    'status' => $banner->status,
                    'created_at' => $banner->created_at,
                ];
            });

        return response()->json([
            'success' => true,
            'data' => $banners,
        ]);
    }

    public function manageBanners(Request $request): JsonResponse
    {
        $this->authorizeLoyaltyPermission($request, 'read');

        $banners = DB::table('loyalty_banners')
            ->orderByDesc('id')
            ->get(['id', 'image_path', 'status', 'created_at'])
            ->map(function ($banner) {
                return [
                    'id' => $banner->id,
                    'image_url' => asset($banner->image_path),
                    'status' => $banner->status,
                    'created_at' => $banner->created_at,
                ];
            });

        return response()->json([
            'data' => $banners,
            'can_create' => $this->hasLoyaltyPermission($request, 'create'),
            'can_update' => $this->hasLoyaltyPermission($request, 'update'),
        ]);
    }

    public function storeBanner(Request $request): JsonResponse
    {
        $this->authorizeLoyaltyPermission($request, 'create');

        $validated = $request->validate([
            'image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'status' => ['required', 'in:active,inactive'],
        ]);

        $directory = public_path('uploads/banners');
        if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new \RuntimeException('Unable to create the banner upload directory.');
        }

        $image = $validated['image'];
        $fileName = Str::uuid()->toString() . '.' . $image->extension();
        $image->move($directory, $fileName);
        $imagePath = 'uploads/banners/' . $fileName;
        $now = now();

        $bannerId = DB::table('loyalty_banners')->insertGetId([
            'image_path' => $imagePath,
            'status' => $validated['status'],
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return response()->json([
            'message' => 'Banner created successfully.',
            'data' => [
                'id' => $bannerId,
                'image_url' => asset($imagePath),
                'status' => $validated['status'],
                'created_at' => $now,
            ],
        ], 201);
    }

    public function updateBannerStatus(Request $request, string $id): JsonResponse
    {
        $this->authorizeLoyaltyPermission($request, 'update');

        $validated = $request->validate([
            'status' => ['required', 'in:active,inactive'],
        ]);

        $banner = DB::table('loyalty_banners')->where('id', (int) $id);
        abort_unless($banner->exists(), 404, 'Banner not found.');
        $banner->update([
            'status' => $validated['status'],
            'updated_at' => now(),
        ]);

        return response()->json(['message' => 'Banner status updated successfully.']);
    }

    public function updateCoupon(Request $request, string $id): JsonResponse
    {
        $id = (int) $id;
        $this->authorizeLoyaltyPermission($request, 'update');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string'],
            'coupon_for' => ['required', 'in:welcome,all,specific,referall'],
            'coupon_type' => ['required', 'in:percent,flat'],
            'value' => ['required', 'numeric', 'gt:0'],
            'status' => ['required', 'in:active,inactive'],
            'valid_from' => ['required', 'date'],
            'valid_to' => ['required', 'date', 'after_or_equal:valid_from'],
        ]);

        if ($validated['coupon_type'] === 'percent' && (float) $validated['value'] > 100) {
            return response()->json([
                'message' => 'Validation failed.',
                'errors' => ['value' => ['Percentage discount cannot exceed 100%.']],
            ], 422);
        }

        $coupon = DB::table('coupons')->where('id', $id);
        abort_unless($coupon->exists(), 404, 'Coupon not found.');

        $coupon->update([
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'coupon_for' => $validated['coupon_for'],
            'coupon_type' => $validated['coupon_type'],
            'value' => $validated['value'],
            'status' => $validated['status'],
            'valid_from' => $validated['valid_from'],
            'valid_to' => $validated['valid_to'],
            'updated_at' => now(),
        ]);

        return response()->json(['message' => 'Coupon updated successfully.']);
    }

    public function updateCouponStatus(Request $request, string $id): JsonResponse
    {
        $id = (int) $id;
        $this->authorizeLoyaltyPermission($request, 'update');

        $validated = $request->validate([
            'status' => ['required', 'in:active,inactive'],
        ]);

        $coupon = DB::table('coupons')->where('id', $id);
        abort_unless($coupon->exists(), 404, 'Coupon not found.');

        $coupon->update([
            'status' => $validated['status'],
            'updated_at' => now(),
        ]);

        return response()->json(['message' => 'Coupon status updated successfully.']);
    }

    public function fuelDiscounts(Request $request): JsonResponse
    {
        $this->authorizeLoyaltyPermission($request, 'read');

        return response()->json([
            'data' => DB::table('fuel_discount')->orderByDesc('id')->get(),
            'can_create' => $this->hasLoyaltyPermission($request, 'create'),
            'can_update' => $this->hasLoyaltyPermission($request, 'update'),
        ]);
    }

    public function storeFuelDiscount(Request $request): JsonResponse
    {
        $this->authorizeLoyaltyPermission($request, 'create');
        $validated = $this->validateFuelDiscount($request);
        $now = now();

        $id = DB::table('fuel_discount')->insertGetId([
            'discountqty' => $validated['discountqty'],
            'discount_rate_per_liter' => $validated['discount_rate_per_liter'],
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return response()->json([
            'message' => 'Fuel coupon created successfully.',
            'data' => DB::table('fuel_discount')->where('id', $id)->first(),
        ], 201);
    }

    public function updateFuelDiscount(Request $request, string $id): JsonResponse
    {
        $this->authorizeLoyaltyPermission($request, 'update');
        $validated = $this->validateFuelDiscount($request);
        $discount = DB::table('fuel_discount')->where('id', (int) $id);
        abort_unless($discount->exists(), 404, 'Fuel coupon not found.');

        $discount->update([
            'discountqty' => $validated['discountqty'],
            'discount_rate_per_liter' => $validated['discount_rate_per_liter'],
            'updated_at' => now(),
        ]);

        return response()->json(['message' => 'Fuel coupon updated successfully.']);
    }

    public function updateFuelDiscountStatus(Request $request, string $id): JsonResponse
    {
        $this->authorizeLoyaltyPermission($request, 'update');
        $validated = $request->validate([
            'status' => ['required', 'in:active,inactive'],
        ]);
        $discount = DB::table('fuel_discount')->where('id', (int) $id);
        abort_unless($discount->exists(), 404, 'Fuel coupon not found.');

        $discount->update([
            'status' => $validated['status'],
            'updated_at' => now(),
        ]);

        return response()->json(['message' => 'Fuel coupon status updated successfully.']);
    }

    private function validateFuelDiscount(Request $request): array
    {
        return $request->validate([
            'discountqty' => ['required', 'numeric', 'gt:0', 'max:9999999999.99'],
            'discount_rate_per_liter' => ['required', 'numeric', 'gt:0', 'max:9999999999.99'],
        ]);
    }

    public function customers(Request $request): JsonResponse
    {
        $this->authorizeLoyaltyPermission($request, 'read', 'loyalty_customers');

        $customers = DB::table('loyalty_customers')
            ->select([
                'id',
                'player_id',
                'name',
                'phone',
                'email',
                'is_verified',
                'company',
                'device_id',
                'type',
                'referral_number',
                'status',
                'created_at',
                'updated_at',
            ])
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'data' => $customers,
            'can_create' => $this->hasLoyaltyPermission($request, 'create', 'loyalty_customers'),
            'can_update' => $this->hasLoyaltyPermission($request, 'update', 'loyalty_customers'),
            'can_delete' => $this->hasLoyaltyPermission($request, 'delete', 'loyalty_customers'),
        ]);
    }

    public function customer(Request $request, string $id): JsonResponse
    {
        $id = (int) $id;
        if ($this->authenticatedLoyaltyCustomerId($request) === $id) {
            $customer = $this->customerDetailsQuery()
                ->where('id', $id)
                ->first();
            $customer = $this->customerDetailsWithProfileUrl($customer);

            if (!$customer || $customer->status !== 'active') {
                $request->session()->forget('loyalty_customer_id');
                abort(401, 'Customer session is no longer valid.');
            }

            return response()->json(['data' => $customer]);
        }

        $this->authorizeLoyaltyPermission($request, 'read', 'loyalty_customers');

        $customer = $this->customerDetailsQuery()
            ->where('id', $id)
            ->first();
        $customer = $this->customerDetailsWithProfileUrl($customer);

        abort_unless($customer !== null, 404, 'Customer not found.');

        return response()->json(['data' => $customer]);
    }

    public function storeCustomer(Request $request): JsonResponse
    {
        $this->authorizeLoyaltyPermission($request, 'create', 'loyalty_customers');

        return $this->startCustomerEmailVerification($this->validateCustomer($request));
    }

    public function storeLubeSaleWithCoupon(Request $request): JsonResponse
    {
        $hasLoyaltyCustomerId = $request->filled('loyalty_customer_id');
        $validated = $request->validate([
            'loyalty_customer_id' => ['nullable', 'integer', 'exists:loyalty_customers,id'],
            'customer_id' => $hasLoyaltyCustomerId
                ? ['nullable', 'integer']
                : ['required', 'integer', 'exists:loyalty_customers,id'],
            'coupon_id' => ['required', 'integer', 'exists:coupons,id'],
            'station_id' => ['required', 'integer', 'exists:stations,id'],
            'shift_id' => ['required', 'integer'],
            'doc_type' => ['required', 'in:sale'],
            'account_id' => ['nullable', 'integer'],
            'invoice_no' => ['nullable', 'string'],
            'date' => ['required', 'date'],
            'payment_status' => ['required', 'in:paid,not_paid,partial'],
            'remarks' => ['nullable', 'string'],
            'created_by' => ['required', 'integer'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.product_id' => ['required', 'integer'],
            'lines.*.qty' => ['required', 'numeric', 'min:1'],
            'lines.*.unit_price' => ['required', 'numeric', 'min:0'],
            'lines.*.tax_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);
        $loyaltyCustomerId = (int) ($validated['loyalty_customer_id'] ?? $validated['customer_id']);
        $documentCustomerId = $validated['customer_id'] ?? null;

        return DB::transaction(function () use ($request, $validated, $loyaltyCustomerId, $documentCustomerId) {
            $customer = DB::table('loyalty_customers')
                ->where('id', $loyaltyCustomerId)
                ->lockForUpdate()
                ->first();

            if (!$customer || $customer->status !== 'active') {
                return response()->json([
                    'message' => 'Customer not found or inactive.',
                ], 422);
            }

            $coupon = DB::table('loyalty_customer_coupons as customer_coupon')
                ->join('coupons', 'coupons.id', '=', 'customer_coupon.coupon_id')
                ->where('customer_coupon.customer_id', $loyaltyCustomerId)
                ->where('customer_coupon.coupon_id', $validated['coupon_id'])
                ->where('customer_coupon.is_used', '0')
                ->where('coupons.status', 'active')
                ->whereDate('coupons.valid_from', '<=', now()->toDateString())
                ->whereDate('coupons.valid_to', '>=', now()->toDateString())
                ->lockForUpdate()
                ->first([
                    'coupons.id',
                    'coupons.name',
                    'coupons.coupon_type',
                    'coupons.value',
                ]);

            if (!$coupon) {
                return response()->json([
                    'message' => 'Coupon is not assigned to this customer, is already used, or is not currently valid.',
                ], 422);
            }

            $subtotal = 0.0;
            $originalAmount = 0.0;
            foreach ($validated['lines'] as $line) {
                $quantity = round((float) $line['qty'], 2);
                $unitPrice = round((float) $line['unit_price'], 2);
                $lineAmount = round($quantity * $unitPrice, 2);
                $taxPercent = round((float) ($line['tax_percent'] ?? 0), 2);

                $subtotal += (float) $line['qty'] * (float) $line['unit_price'];
                $originalAmount += $lineAmount + round($lineAmount * $taxPercent / 100, 2);
            }
            $originalAmount = round($originalAmount, 2);

            $couponValue = (float) $coupon->value;
            $discount = $coupon->coupon_type === 'percent'
                ? round($subtotal * $couponValue / 100, 2)
                : min($subtotal, $couponValue);
            $discountFactor = $subtotal > 0
                ? ($subtotal - $discount) / $subtotal
                : 1;
            $discountedLines = $validated['lines'];
            $discountedSubtotal = 0.0;

            foreach ($discountedLines as &$line) {
                $line['unit_price'] = round((float) $line['unit_price'] * $discountFactor, 2);
                $discountedSubtotal += (float) $line['qty'] * $line['unit_price'];
            }
            unset($line);

            $discount = round($subtotal - $discountedSubtotal, 2);
            $couponRemark = sprintf(
                'Coupon #%d (%s) applied; discount: %0.2f',
                $coupon->id,
                $coupon->name,
                $discount
            );
            $remarks = trim((string) ($validated['remarks'] ?? ''));
            $request->merge([
                'lines' => $discountedLines,
                'remarks' => $remarks === '' ? $couponRemark : $remarks . "\n" . $couponRemark,
            ]);

            $saleResponse = app(LubeController::class)->store($request);
            if ($saleResponse->getStatusCode() !== 201) {
                return $saleResponse;
            }

            $saleData = $saleResponse->getData(true);
            DB::table('lube_documents')
                ->where('id', $saleData['id'])
                ->update([
                    'customer_id' => $documentCustomerId,
                    'updated_at' => now(),
                ]);

            $updated = DB::table('loyalty_customer_coupons')
                ->where('customer_id', $loyaltyCustomerId)
                ->where('coupon_id', $validated['coupon_id'])
                ->where('is_used', '0')
                ->update([
                    'is_used' => '1',
                    'updated_at' => now(),
                ]);

            if ($updated !== 1) {
                abort(409, 'Coupon has already been used.');
            }

            $saleTotal = DB::table('lube_lines')
                ->where('document_id', $saleData['id'])
                ->selectRaw('COALESCE(SUM(line_amount + tax_amount), 0) as total_amount')
                ->value('total_amount');
            $saleTotal = round((float) $saleTotal, 2);
            $actualDiscount = round($originalAmount - $saleTotal, 2);
            $now = now();

            DB::table('loyalty_coupon_usage_logs')->insert([
                'coupon_id' => $coupon->id,
                'station_id' => $validated['station_id'],
                'customer_id' => $loyaltyCustomerId,
                'document_id' => $saleData['id'],
                'original_amount' => $originalAmount,
                'discount_amount' => $actualDiscount,
                'paid_amount' => $saleTotal,
                'used_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return response()->json(array_merge($saleData, [
                'coupon_id' => (int) $coupon->id,
                'original_amount' => $originalAmount,
                'discount_amount' => $actualDiscount,
                'paid_amount' => $saleTotal,
                'total_amount' => $saleTotal,
            ]), 201);
        });
    }

    public function payLoyaltyLubeSale(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate([
            'payment_status' => ['required', 'in:paid,not_paid,partial'],
            'shift_id' => ['required', 'integer', 'exists:shifts,id'],
            'payment_method' => ['nullable', 'in:bank,cash'],
            'account_id' => [
                'nullable',
                'required_if:payment_method,bank',
                'integer',
                'exists:accounts,id',
            ],
        ]);
        $paymentMethod = $validated['payment_method'] ?? 'cash';

        return DB::transaction(function () use ($validated, $id, $paymentMethod) {
            $document = DB::table('lube_documents')
                ->where('id', (int) $id)
                ->lockForUpdate()
                ->first();

            if (
                !$document
                || !DB::table('loyalty_coupon_usage_logs')
                    ->where('document_id', (int) $id)
                    ->exists()
            ) {
                return response()->json([
                    'message' => 'Loyalty coupon sale not found.',
                ], 404);
            }

            if ($document->payment_status === 'reverted') {
                return response()->json([
                    'message' => 'A reverted lube sale cannot have its payment status changed.',
                ], 409);
            }

            $totalAmount = round((float) DB::table('lube_lines')
                ->where('document_id', (int) $id)
                ->selectRaw('COALESCE(SUM(line_amount + tax_amount), 0) as total_amount')
                ->value('total_amount'), 2);

            $existingPayment = DB::table('ammount_paid')
                ->where('lube_id', (int) $id)
                ->where('type', 'debit')
                ->first();

            if (
                $paymentMethod === 'bank'
                && !empty($validated['account_id'])
                && !$existingPayment
            ) {
                $currentBalance = DB::table('site_total_ammount')
                    ->where('station_id', $document->station_id)
                    ->where('account_id', $validated['account_id'])
                    ->orderByDesc('created_at')
                    ->lockForUpdate()
                    ->first();
                $availableBalance = (float) ($currentBalance->amount ?? 0);

                if ($availableBalance < $totalAmount) {
                    return response()->json([
                        'message' => 'Insufficient balance for full payment',
                        'available_balance' => $availableBalance,
                        'required_amount' => $totalAmount,
                        'short_by' => $totalAmount - $availableBalance,
                    ], 400);
                }
            }

            DB::table('lube_documents')
                ->where('id', (int) $id)
                ->update([
                    'payment_status' => $validated['payment_status'],
                    'updated_at' => now(),
                ]);

            if (
                $paymentMethod === 'bank'
                && !empty($validated['account_id'])
                && !$existingPayment
            ) {
                $previousAmount = (float) (DB::table('site_total_ammount')
                    ->where('station_id', $document->station_id)
                    ->where('account_id', $validated['account_id'])
                    ->orderByDesc('created_at')
                    ->value('amount') ?? 0);

                DB::table('site_total_ammount')->insert([
                    'station_id' => $document->station_id,
                    'account_id' => $validated['account_id'],
                    'amount' => $previousAmount - $totalAmount,
                    'previous_amount' => $previousAmount,
                    'date' => now(),
                    'created_at' => now(),
                ]);
            }

            if ($validated['payment_status'] === 'paid' && !$existingPayment) {
                DB::table('ammount_paid')->insert([
                    'lube_id' => (int) $id,
                    'account_id' => $paymentMethod === 'bank'
                        ? $validated['account_id']
                        : null,
                    'shift_id' => $validated['shift_id'],
                    'type' => 'debit',
                    'method' => $paymentMethod,
                    'ammount' => $totalAmount,
                    'date' => now(),
                    'total_ammount' => $totalAmount,
                    'created_at' => now(),
                ]);
            }

            return response()->json([
                'message' => 'Payment status updated successfully',
                'payment_status' => $validated['payment_status'],
                'total_amount' => $totalAmount,
                'bank_balance_updated' => $paymentMethod === 'bank' ? 'yes' : 'no',
            ]);
        });
    }

    public function revertLoyaltyLubeSale(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        return DB::transaction(function () use ($validated, $id) {
            $documentId = (int) $id;
            $document = DB::table('lube_documents')
                ->where('id', $documentId)
                ->lockForUpdate()
                ->first();

            if (!$document || $document->doc_type !== 'sale') {
                return response()->json([
                    'success' => false,
                    'message' => 'Lube sale not found.',
                ], 404);
            }

            if ($document->payment_status === 'reverted') {
                return response()->json([
                    'success' => false,
                    'message' => 'This lube sale has already been reverted.',
                ], 409);
            }

            if (
                $document->payment_status === 'paid'
                || DB::table('ammount_paid')
                    ->where('lube_id', $documentId)
                    ->exists()
            ) {
                return response()->json([
                    'success' => false,
                    'message' => 'A paid lube sale cannot be reverted through this endpoint.',
                ], 409);
            }

            $usageLog = DB::table('loyalty_coupon_usage_logs')
                ->where('document_id', $documentId)
                ->lockForUpdate()
                ->first();

            if (!$usageLog) {
                return response()->json([
                    'success' => false,
                    'message' => 'Loyalty coupon sale not found.',
                ], 404);
            }

            $couponAssignment = DB::table('loyalty_customer_coupons')
                ->where('customer_id', $usageLog->customer_id)
                ->where('coupon_id', $usageLog->coupon_id)
                ->lockForUpdate()
                ->first();
            $latestUsageLog = DB::table('loyalty_coupon_usage_logs')
                ->where('customer_id', $usageLog->customer_id)
                ->where('coupon_id', $usageLog->coupon_id)
                ->orderByDesc('id')
                ->first(['id', 'document_id']);

            if (
                !$couponAssignment
                || (string) $couponAssignment->is_used !== '1'
                || !$latestUsageLog
                || (int) $latestUsageLog->id !== (int) $usageLog->id
            ) {
                return response()->json([
                    'success' => false,
                    'message' => 'The coupon is not currently assigned to this sale and cannot be restored.',
                ], 409);
            }

            $lines = DB::table('lube_lines')
                ->where('document_id', $documentId)
                ->get();
            if ($lines->isEmpty()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Lube sale has no line items to restore.',
                ], 409);
            }

            $quantitiesByProduct = $lines->groupBy('product_id')->map(function ($productLines) {
                return round((float) $productLines->sum('qty'), 2);
            });
            $inventories = DB::table('lube_inventory')
                ->where('station_id', $document->station_id)
                ->whereIn('product_id', $quantitiesByProduct->keys())
                ->lockForUpdate()
                ->get()
                ->keyBy('product_id');

            $missingInventoryProducts = $quantitiesByProduct->keys()
                ->diff($inventories->keys())
                ->values();
            if ($missingInventoryProducts->isNotEmpty()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Inventory is missing for one or more sale products; nothing was reverted.',
                    'product_ids' => $missingInventoryProducts,
                ], 409);
            }

            $inventoryChanges = [];
            foreach ($quantitiesByProduct as $productId => $quantityToRestore) {
                $inventory = $inventories[$productId];
                $oldQuantity = (float) $inventory->quantity;
                $newQuantity = round($oldQuantity + $quantityToRestore, 2);
                $oldTotalSold = (float) $inventory->total_sold;
                $newTotalSold = max(0, round($oldTotalSold - $quantityToRestore, 2));

                DB::table('lube_inventory')
                    ->where('id', $inventory->id)
                    ->update([
                        'quantity' => $newQuantity,
                        'total_sold' => $newTotalSold,
                        'last_updated' => now()->toDateString(),
                        'updated_at' => now(),
                    ]);

                $inventoryChanges[] = [
                    'inventory_id' => (int) $inventory->id,
                    'product_id' => (int) $productId,
                    'quantity_restored' => $quantityToRestore,
                    'old_quantity' => $oldQuantity,
                    'new_quantity' => $newQuantity,
                    'old_total_sold' => $oldTotalSold,
                    'new_total_sold' => $newTotalSold,
                ];
            }

            $now = now();
            DB::table('loyalty_customer_coupons')
                ->where('id', $couponAssignment->id)
                ->update([
                    'is_used' => '0',
                    'updated_at' => $now,
                ]);
            DB::table('lube_documents')
                ->where('id', $documentId)
                ->update([
                    'payment_status' => 'reverted',
                    'updated_at' => $now,
                ]);

            $revertLogId = DB::table('loyalty_coupon_revert_logs')->insertGetId([
                'usage_log_id' => $usageLog->id,
                'document_id' => $documentId,
                'coupon_id' => $usageLog->coupon_id,
                'customer_id' => $usageLog->customer_id,
                'station_id' => $usageLog->station_id,
                'previous_payment_status' => $document->payment_status,
                'reason' => $validated['reason'] ?? null,
                'inventory_changes' => json_encode($inventoryChanges, JSON_THROW_ON_ERROR),
                'reverted_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Lube sale reverted. Coupon is available for reuse.',
                'data' => [
                    'document_id' => $documentId,
                    'payment_status' => 'reverted',
                    'coupon_id' => (int) $usageLog->coupon_id,
                    'customer_id' => (int) $usageLog->customer_id,
                    'coupon_is_used' => false,
                    'revert_log_id' => $revertLogId,
                    'inventory_changes' => $inventoryChanges,
                ],
            ]);
        });
    }

    public function updateCustomer(Request $request, string $id): JsonResponse
    {
        $id = (int) $id;
        $this->authorizeLoyaltyPermission($request, 'update', 'loyalty_customers');

        $customer = DB::table('loyalty_customers')->where('id', $id);
        abort_unless($customer->exists(), 404, 'Customer not found.');

        $validated = $request->validate([
            'player_id' => [
                'required',
                'string',
                'max:191',
                Rule::unique('loyalty_customers', 'player_id')->ignore($id),
            ],
            'name' => ['required', 'string', 'max:150'],
            'phone' => [
                'required',
                'string',
                'max:30',
                Rule::unique('loyalty_customers', 'phone')->ignore($id),
            ],
            'email' => [
                'required',
                'email',
                'max:191',
                Rule::unique('loyalty_customers', 'email')->ignore($id),
            ],
            'company' => ['nullable', 'string', 'max:45'],
            'device_id' => [
                'required',
                'string',
                'max:191',
                Rule::unique('loyalty_customers', 'device_id')->ignore($id),
            ],
            'type' => ['required', 'in:new,referral'],
            'referral_number' => ['nullable', 'string', 'max:100'],
            'status' => ['required', 'in:active,inactive'],
        ]);
        $this->assertDeviceIdIsAvailable($validated['device_id'], $id);

        $customer->update([
            'player_id' => $validated['player_id'],
            'name' => $validated['name'],
            'phone' => $validated['phone'],
            'email' => $validated['email'],
            'company' => $validated['company'] ?? null,
            'device_id' => $validated['device_id'],
            'type' => $validated['type'],
            'referral_number' => $validated['type'] === 'referral'
                ? ($validated['referral_number'] ?? null)
                : null,
            'status' => $validated['status'],
            'updated_at' => now(),
        ]);

        return response()->json(['message' => 'Loyalty customer updated successfully.']);
    }

    public function updateCustomerStatus(Request $request, string $id): JsonResponse
    {
        $id = (int) $id;
        $this->authorizeLoyaltyPermission($request, 'update', 'loyalty_customers');

        $validated = $request->validate([
            'status' => ['required', 'in:active,inactive'],
        ]);

        $customer = DB::table('loyalty_customers')->where('id', $id);
        abort_unless($customer->exists(), 404, 'Customer not found.');

        $customer->update([
            'status' => $validated['status'],
            'updated_at' => now(),
        ]);

        return response()->json(['message' => 'Customer status updated successfully.']);
    }

    public function deleteCustomer(Request $request, string $id): JsonResponse
    {
        $id = (int) $id;
        $this->authorizeLoyaltyPermission($request, 'delete', 'loyalty_customers');

        DB::transaction(function () use ($id) {
            $customer = DB::table('loyalty_customers')
                ->where('id', $id)
                ->lockForUpdate()
                ->first(['id', 'email']);
            abort_unless($customer !== null, 404, 'Customer not found.');

            $referralCodeIds = DB::table('loyalty_customer_referral_codes')
                ->where('customer_id', $id)
                ->pluck('id');

            DB::table('loyalty_coupon_usage_logs')
                ->where('customer_id', $id)
                ->delete();

            DB::table('loyalty_customer_referral_code_usage_logs')
                ->where(function ($query) use ($id, $referralCodeIds) {
                    $query->where('referrer_customer_id', $id)
                        ->orWhere('referred_customer_id', $id);

                    if ($referralCodeIds->isNotEmpty()) {
                        $query->orWhereIn('referral_code_id', $referralCodeIds);
                    }
                })
                ->delete();
            DB::table('loyalty_customer_coupons')
                ->where('customer_id', $id)
                ->delete();
            DB::table('fuel_used')
                ->where('customer_id', $id)
                ->delete();
            DB::table('request_for_discount')
                ->where('customer_id', $id)
                ->delete();
            DB::table('fuel_discount_assignments')
                ->where('customer_id', $id)
                ->delete();
            DB::table('loyalty_customer_referral_codes')
                ->where('customer_id', $id)
                ->delete();
            DB::table('loyalty_customer_access_tokens')
                ->where('customer_id', $id)
                ->delete();
            DB::table('loyalty_customer_email_otps')
                ->where('email', $customer->email)
                ->delete();
            DB::table('loyalty_customers')->where('id', $id)->delete();
        });

        return response()->json([
            'message' => 'Loyalty customer and related history deleted successfully.',
        ]);
    }

    public function assignSpecificCoupon(Request $request, string $customerId): JsonResponse
    {
        $customerId = (int) $customerId;
        $request->merge([
            'customer_ids' => [$customerId],
            'coupon_ids' => [$request->input('coupon_id')],
        ]);

        return $this->assignSpecificCoupons($request);
    }

    public function assignSpecificCoupons(Request $request): JsonResponse
    {
        $this->authorizeLoyaltyPermission($request, 'update', 'loyalty_coupon_assignments');

        $validated = $request->validate([
            'customer_ids' => ['required', 'array', 'min:1'],
            'customer_ids.*' => ['required', 'integer', 'distinct'],
            'coupon_ids' => ['required', 'array', 'min:1'],
            'coupon_ids.*' => ['required', 'integer', 'distinct'],
        ]);

        $customerIds = array_map('intval', $validated['customer_ids']);
        $couponIds = array_map('intval', $validated['coupon_ids']);

        return DB::transaction(function () use ($customerIds, $couponIds) {
            $now = now();
            $activeCustomerIds = DB::table('loyalty_customers')
                ->whereIn('id', $customerIds)
                ->where('status', 'active')
                ->orderBy('id')
                ->lockForUpdate()
                ->pluck('id')
                ->map(function ($id) {
                    return (int) $id;
                })
                ->all();

            if (\count($activeCustomerIds) !== \count($customerIds)) {
                return response()->json([
                    'message' => 'All selected customers must exist and be active.',
                ], 422);
            }

            $eligibleCouponIds = DB::table('coupons')
                ->whereIn('id', $couponIds)
                ->where('coupon_for', 'specific')
                ->where('status', 'active')
                ->whereDate('valid_to', '>=', $now->toDateString())
                ->orderBy('id')
                ->lockForUpdate()
                ->pluck('id')
                ->map(function ($id) {
                    return (int) $id;
                })
                ->all();

            if (\count($eligibleCouponIds) !== \count($couponIds)) {
                return response()->json([
                    'message' => 'Select only active, unexpired specific coupons.',
                ], 422);
            }

            $existingAssignments = DB::table('loyalty_customer_coupons')
                ->whereIn('customer_id', $customerIds)
                ->whereIn('coupon_id', $couponIds)
                ->get(['customer_id', 'coupon_id'])
                ->mapWithKeys(function ($assignment) {
                    return ["{$assignment->customer_id}:{$assignment->coupon_id}" => true];
                });

            $newAssignments = [];
            $alreadyAssignedCount = 0;
            foreach ($customerIds as $customerId) {
                foreach ($couponIds as $couponId) {
                    $key = "{$customerId}:{$couponId}";
                    if ($existingAssignments->has($key)) {
                        $alreadyAssignedCount++;
                        continue;
                    }

                    $newAssignments[] = [
                        'customer_id' => $customerId,
                        'coupon_id' => $couponId,
                        'is_used' => '0',
                        'assigned_at' => $now,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }

            if ($newAssignments !== []) {
                DB::table('loyalty_customer_coupons')->insert($newAssignments);
            }

            $assignedCount = \count($newAssignments);

            return response()->json([
                'message' => "Assigned {$assignedCount} customer-coupon pair(s); {$alreadyAssignedCount} were already assigned.",
                'assigned_count' => $assignedCount,
                'already_assigned_count' => $alreadyAssignedCount,
            ], $assignedCount > 0 ? 201 : 200);
        });
    }

    public function specificCouponAssignments(Request $request): JsonResponse
    {
        $this->authorizeLoyaltyPermission($request, 'read', 'loyalty_coupon_assignments');

        $validated = $request->validate([
            'customer_ids' => ['required', 'array', 'min:1'],
            'customer_ids.*' => ['required', 'integer', 'distinct', 'exists:loyalty_customers,id'],
        ]);

        $today = now()->toDateString();
        $assignments = DB::table('loyalty_customer_coupons as customer_coupon')
            ->join('loyalty_customers as customer', 'customer.id', '=', 'customer_coupon.customer_id')
            ->join('coupons', 'coupons.id', '=', 'customer_coupon.coupon_id')
            ->whereIn('customer_coupon.customer_id', $validated['customer_ids'])
            ->where('coupons.coupon_for', 'specific')
            ->select([
                'customer_coupon.customer_id',
                'customer.name as customer_name',
                'coupons.id as coupon_id',
                'coupons.name',
                'coupons.coupon_type',
                'coupons.value',
                'coupons.status',
                'coupons.valid_from',
                'coupons.valid_to',
                'customer_coupon.is_used',
                'customer_coupon.assigned_at',
            ])
            ->selectSub(function ($query) {
                $query->from('loyalty_coupon_usage_logs')
                    ->selectRaw('MAX(used_at)')
                    ->whereColumn('coupon_id', 'customer_coupon.coupon_id')
                    ->whereColumn('customer_id', 'customer_coupon.customer_id');
            }, 'last_used_at')
            ->orderBy('customer.name')
            ->orderBy('customer_coupon.assigned_at')
            ->get()
            ->map(function ($assignment) use ($today) {
                $assignment->is_used = (string) ($assignment->is_used ?? '0');
                $assignment->usable = $assignment->is_used === '0'
                    && $assignment->status === 'active'
                    && $assignment->valid_from <= $today
                    && $assignment->valid_to >= $today;

                return $assignment;
            });

        return response()->json([
            'data' => $assignments,
        ]);
    }

    public function registerCustomer(Request $request): JsonResponse
    {
        return $this->startCustomerEmailVerification($this->validateCustomer($request));
    }

    public function generateCustomerReferralCode(Request $request, string $id): JsonResponse
    {
        $customerId = (int) $id;

        abort_unless(
            $this->authenticatedLoyaltyCustomerId($request) === $customerId,
            401,
            'Unauthenticated customer session.'
        );

        $customer = DB::table('loyalty_customers')
            ->where('id', $customerId)
            ->where('status', 'active')
            ->first(['id']);

        abort_unless($customer, 401, 'Customer session is no longer valid.');

        $referralCode = DB::transaction(function () use ($customerId) {
            DB::table('loyalty_customers')
                ->where('id', $customerId)
                ->lockForUpdate()
                ->first();

            do {
                $referralNumber = Str::upper(Str::random(12));
            } while (DB::table('loyalty_customer_referral_codes')
                ->where('referral_number', $referralNumber)
                ->exists());

            $now = now();
            $codeId = DB::table('loyalty_customer_referral_codes')->insertGetId([
                'customer_id' => $customerId,
                'referral_number' => $referralNumber,
                'is_used' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return DB::table('loyalty_customer_referral_codes')
                ->where('id', $codeId)
                ->first();
        });
        $referralCode->is_used = (bool) $referralCode->is_used;

        return response()->json([
            'success' => true,
            'message' => 'Referral code generated successfully.',
            'data' => $referralCode,
        ], 201);
    }

    public function customerReferralHistory(Request $request, string $id): JsonResponse
    {
        $customerId = (int) $id;

        abort_unless(
            $this->authenticatedLoyaltyCustomerId($request) === $customerId,
            401,
            'Unauthenticated customer session.'
        );

        $customerExists = DB::table('loyalty_customers')
            ->where('id', $customerId)
            ->where('status', 'active')
            ->exists();

        abort_unless($customerExists, 401, 'Customer session is no longer valid.');

        $history = DB::table('loyalty_customer_referral_codes as referral_code')
            ->leftJoin(
                'loyalty_customer_referral_code_usage_logs as usage',
                'usage.referral_code_id',
                '=',
                'referral_code.id'
            )
            ->leftJoin(
                'loyalty_customers as referred_customer',
                'referred_customer.id',
                '=',
                'usage.referred_customer_id'
            )
            ->where('referral_code.customer_id', $customerId)
            ->select([
                'usage.id as usage_id',
                'referral_code.id as referral_code_id',
                'referral_code.referral_number',
                'referral_code.customer_id as referrer_customer_id',
                'referral_code.is_used',
                'referral_code.created_at as referral_created_at',
                'usage.referred_customer_id',
                'referred_customer.name as referred_customer_name',
                'referred_customer.phone as referred_customer_phone',
                'usage.used_at',
            ])
            ->orderByDesc('referral_code.created_at')
            ->orderByDesc('referral_code.id')
            ->get()
            ->map(function ($item) {
                $item->is_used = (bool) $item->is_used;

                return $item;
            });

        return response()->json([
            'success' => true,
            'data' => $history,
        ]);
    }

    public function requestFuelDiscount(Request $request, string $id): JsonResponse
    {
        $customerId = (int) $id;
        abort_unless(
            $this->authenticatedLoyaltyCustomerId($request) === $customerId,
            401,
            'Unauthenticated customer session.'
        );

        $customer = DB::table('loyalty_customers')
            ->where('id', $customerId)
            ->where('status', 'active')
            ->first(['id', 'name']);
        abort_unless($customer !== null, 401, 'Customer session is no longer valid.');

        return DB::transaction(function () use ($customer, $customerId) {
            DB::table('loyalty_customers')
                ->where('id', $customerId)
                ->lockForUpdate()
                ->first(['id']);

            $assignment = DB::table('fuel_discount_assignments as assignment')
                ->join('fuel_discount as discount', 'discount.id', '=', 'assignment.fuel_discount_id')
                ->where('assignment.customer_id', $customerId)
                ->where('discount.status', 'active')
                ->whereColumn('assignment.qty_used', '<', 'assignment.qty_assigned')
                ->orderBy('assignment.id')
                ->lockForUpdate()
                ->first([
                    'assignment.fuel_discount_id',
                    'assignment.qty_assigned',
                    'assignment.qty_used',
                    'discount.discount_rate_per_liter',
                ]);

            abort_unless(
                $assignment !== null,
                422,
                'No active assigned fuel discount with remaining quantity was found.'
            );

            $fuelDiscountId = (int) $assignment->fuel_discount_id;
            $remainingQuantity = round(
                (float) $assignment->qty_assigned - (float) $assignment->qty_used,
                2
            );
            abort_if($remainingQuantity <= 0, 422, 'No fuel discount quantity remains.');

            $now = now();
            DB::table('request_for_discount')
                ->where('customer_id', $customerId)
                ->where('fuel_discount_id', $fuelDiscountId)
                ->where('is_expire', false)
                ->where('expires_at', '<=', $now)
                ->update([
                    'is_expire' => true,
                    'expired_at' => DB::raw('expires_at'),
                ]);

            $fuelRequest = DB::table('request_for_discount')
                ->where('customer_id', $customerId)
                ->where('fuel_discount_id', $fuelDiscountId)
                ->where('is_expire', false)
                ->where('expires_at', '>', $now)
                ->whereNull('redeemed_at')
                ->lockForUpdate()
                ->first();

            $created = false;
            if (!$fuelRequest) {
                $requestId = DB::table('request_for_discount')->insertGetId([
                    'fuel_discount_id' => $fuelDiscountId,
                    'customer_id' => $customerId,
                    'is_expire' => false,
                    'created_at' => $now,
                    'expired_at' => null,
                    'expires_at' => $now->copy()->addMinutes(5),
                ]);
                $fuelRequest = DB::table('request_for_discount')
                    ->where('id', $requestId)
                    ->first();
                $created = true;
            }

            $requestData = [
                'request_id' => (int) $fuelRequest->id,
                'fuel_discount_id' => (int) $fuelRequest->fuel_discount_id,
                'customer_id' => $customerId,
                'customer_name' => $customer->name,
                'qty_assigned' => (float) $assignment->qty_assigned,
                'qty_used' => (float) $assignment->qty_used,
                'qty_remaining' => $remainingQuantity,
                'discount_rate_per_liter' => (float) $assignment->discount_rate_per_liter,
                'request_created_at' => $fuelRequest->created_at,
                'expires_at' => $fuelRequest->expires_at,
                'is_expire' => (bool) $fuelRequest->is_expire,
            ];
            $requestData['qr_payload'] = $this->fuelDiscountRequestQrPayload($fuelRequest);

            return response()->json([
                'success' => true,
                'message' => $created
                    ? 'Fuel discount request created. Show this QR code to the dealer within 5 minutes.'
                    : 'An active fuel discount request already exists.',
                'data' => $requestData,
            ], $created ? 201 : 200);
        });
    }

    public function createFuelTransaction(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'qr_payload' => ['required', 'string', 'max:2048'],
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'station_id' => ['sometimes', 'nullable', 'integer', 'exists:stations,id'],
            'liters_consumed' => ['required', 'numeric', 'gt:0', 'max:9999999999.99'],
            'fuel_price' => ['required', 'numeric', 'min:0', 'max:9999999999.99'],
        ]);

        try {
            $qrPayload = json_decode($validated['qr_payload'], true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'qr_payload' => ['The QR payload is invalid.'],
            ]);
        }

        if (
            !is_array($qrPayload)
            || !isset(
                $qrPayload['request_id'],
                $qrPayload['customer_id'],
                $qrPayload['fuel_discount_id'],
                $qrPayload['expires_at'],
                $qrPayload['signature']
            )
            || !is_numeric($qrPayload['request_id'])
            || !is_numeric($qrPayload['customer_id'])
            || !is_numeric($qrPayload['fuel_discount_id'])
            || !is_string($qrPayload['expires_at'])
            || !is_string($qrPayload['signature'])
        ) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'qr_payload' => ['The QR payload is invalid.'],
            ]);
        }

        $signatureData = implode('|', [
            (int) $qrPayload['request_id'],
            (int) $qrPayload['customer_id'],
            (int) $qrPayload['fuel_discount_id'],
            $qrPayload['expires_at'],
        ]);
        $expectedSignature = hash_hmac('sha256', $signatureData, (string) config('app.key'));
        if (!hash_equals($expectedSignature, $qrPayload['signature'])) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'qr_payload' => ['The QR payload signature is invalid.'],
            ]);
        }

        $litersConsumed = round((float) $validated['liters_consumed'], 2);
        abort_if($litersConsumed <= 0, 422, 'Liters consumed must be greater than zero.');

        $fuelPrice = round((float) $validated['fuel_price'], 2);

        return DB::transaction(function () use ($validated, $qrPayload, $litersConsumed, $fuelPrice) {
            $fuelRequest = DB::table('request_for_discount')
                ->where('id', (int) $qrPayload['request_id'])
                ->where('customer_id', (int) $qrPayload['customer_id'])
                ->where('fuel_discount_id', (int) $qrPayload['fuel_discount_id'])
                ->lockForUpdate()
                ->first();

            if (
                !$fuelRequest
                || (bool) $fuelRequest->is_expire
                || $fuelRequest->redeemed_at !== null
                || (string) $fuelRequest->expires_at !== $qrPayload['expires_at']
                || now()->greaterThanOrEqualTo($fuelRequest->expires_at)
            ) {
                return response()->json([
                    'success' => false,
                    'message' => 'The fuel discount QR is invalid, expired, or already used.',
                ], 422);
            }

            $product = DB::table('products')
                ->where('id', $validated['product_id'])
                ->where('category', 'fuel')
                ->first(['id', 'name']);
            if (!$product) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'product_id' => ['Select a valid fuel product.'],
                ]);
            }

            $assignment = DB::table('fuel_discount_assignments as assignment')
                ->join('fuel_discount as discount', 'discount.id', '=', 'assignment.fuel_discount_id')
                ->where('assignment.customer_id', $fuelRequest->customer_id)
                ->where('assignment.fuel_discount_id', $fuelRequest->fuel_discount_id)
                ->where('discount.status', 'active')
                ->lockForUpdate()
                ->first([
                    'assignment.id',
                    'assignment.qty_assigned',
                    'assignment.qty_used',
                    'discount.discount_rate_per_liter',
                ]);

            if (!$assignment) {
                return response()->json([
                    'success' => false,
                    'message' => 'No active assigned fuel discount was found for this QR.',
                ], 422);
            }

            $remainingQuantity = round(
                (float) $assignment->qty_assigned - (float) $assignment->qty_used,
                2
            );
            if ($litersConsumed > $remainingQuantity) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'liters_consumed' => [
                        "Only {$remainingQuantity} liters remain on this fuel discount assignment.",
                    ],
                ]);
            }

            $discountRate = round((float) $assignment->discount_rate_per_liter, 2);
            $afterDiscount = round($fuelPrice - $discountRate, 2);
            if ($afterDiscount < 0) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'fuel_price' => ['Fuel price per liter cannot be lower than the discount per liter.'],
                ]);
            }

            $discountAmount = round($litersConsumed * $discountRate, 2);
            $now = now();

            $fuelUsageId = DB::table('fuel_used')->insertGetId([
                'customer_id' => $fuelRequest->customer_id,
                'product_id' => $product->id,
                'station_id' => $validated['station_id'] ?? null,
                'liters_consumed' => $litersConsumed,
                'request_id' => $fuelRequest->id,
                'discount_rate_per_liter' => $discountRate,
                'discount_amount' => $discountAmount,
                'fuel_price' => number_format($fuelPrice, 2, '.', ''),
                'after_discount' => number_format($afterDiscount, 2, '.', ''),
                'created_at' => $now,
            ]);

            DB::table('fuel_discount_assignments')
                ->where('id', $assignment->id)
                ->update([
                    'qty_used' => round((float) $assignment->qty_used + $litersConsumed, 2),
                    'updated_at' => $now,
                ]);
            DB::table('request_for_discount')
                ->where('id', $fuelRequest->id)
                ->update([
                    'is_expire' => true,
                    'redeemed_at' => $now,
                ]);

            return response()->json([
                'success' => true,
                'message' => 'Fuel discount transaction recorded successfully.',
                'data' => [
                    'transaction_id' => $fuelUsageId,
                    'request_id' => (int) $fuelRequest->id,
                    'customer_id' => (int) $fuelRequest->customer_id,
                    'station_id' => isset($validated['station_id'])
                        ? (int) $validated['station_id']
                        : null,
                    'product_id' => (int) $product->id,
                    'product_name' => $product->name,
                    'liters_consumed' => $litersConsumed,
                    'discount_rate_per_liter' => $discountRate,
                    'discount_amount' => $discountAmount,
                    'fuel_price' => $fuelPrice,
                    'after_discount' => $afterDiscount,
                    'original_total' => round($fuelPrice * $litersConsumed, 2),
                    'after_discount_total' => round($afterDiscount * $litersConsumed, 2),
                    'qty_remaining' => round($remainingQuantity - $litersConsumed, 2),
                    'created_at' => $now->toDateTimeString(),
                ],
            ], 201);
        });
    }

    public function customerFuelTransactions(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ]);

        if (
            !empty($validated['from'])
            && !empty($validated['to'])
            && $validated['to'] < $validated['from']
        ) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'to' => ['The to date must be on or after the from date.'],
            ]);
        }

        if (!$request->bearerToken()) {
            abort(401, 'Customer access token is required.');
        }

        $customerId = $this->authenticatedLoyaltyCustomerId($request);
        abort_unless($customerId !== null, 401, 'Unauthenticated customer session.');

        $customer = DB::table('loyalty_customers')
            ->where('id', $customerId)
            ->where('status', 'active')
            ->first(['id', 'name']);
        abort_unless($customer !== null, 401, 'Customer session is no longer valid.');

        $transactions = DB::table('fuel_used as usage')
            ->leftJoin('products as product', 'product.id', '=', 'usage.product_id')
            ->where('usage.customer_id', $customerId)
            ->when($validated['from'] ?? null, function ($query, $from) {
                $query->whereDate('usage.created_at', '>=', $from);
            })
            ->when($validated['to'] ?? null, function ($query, $to) {
                $query->whereDate('usage.created_at', '<=', $to);
            })
            ->select([
                'usage.id as transaction_id',
                'usage.request_id',
                'usage.customer_id',
                'usage.product_id',
                'product.name as product_name',
                'usage.liters_consumed',
                'usage.fuel_price',
                'usage.after_discount',
                'usage.discount_rate_per_liter',
                'usage.discount_amount',
                'usage.created_at',
            ])
            ->orderByDesc('usage.created_at')
            ->orderByDesc('usage.id')
            ->get();

        $transactions = $transactions->map(function ($transaction) {
            $litersConsumed = (float) $transaction->liters_consumed;
            $hasPrices = $transaction->fuel_price !== null && $transaction->after_discount !== null;
            $fuelPrice = $transaction->fuel_price !== null
                ? (float) $transaction->fuel_price
                : null;
            $afterDiscount = $transaction->after_discount !== null
                ? (float) $transaction->after_discount
                : null;

            $transaction->fuel_price = $fuelPrice;
            $transaction->after_discount = $afterDiscount;
            $transaction->original_total = $hasPrices
                ? round($fuelPrice * $litersConsumed, 2)
                : null;
            $transaction->after_discount_total = $hasPrices
                ? round($afterDiscount * $litersConsumed, 2)
                : null;

            return $transaction;
        });

        return response()->json([
            'success' => true,
            'header' => [
                'customer_name' => $customer->name,
                'total_discount_count' => $transactions->count(),
                'total_liters_consumed' => round(
                    $transactions->sum(function ($transaction) {
                        return (float) $transaction->liters_consumed;
                    }),
                    2
                ),
                'total_original_price' => round($transactions->sum('original_total'), 2),
                'total_after_discount' => round($transactions->sum('after_discount_total'), 2),
                'total_discount_amount' => round(
                    $transactions->sum('original_total') - $transactions->sum('after_discount_total'),
                    2
                ),
            ],
            'data' => $transactions,
        ]);
    }

    public function dealerFuelTransactions(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'station_id' => ['required', 'integer', 'exists:stations,id'],
            'from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ]);

        if (
            !empty($validated['from'])
            && !empty($validated['to'])
            && $validated['to'] < $validated['from']
        ) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'to' => ['The to date must be on or after the from date.'],
            ]);
        }

        $transactions = DB::table('fuel_used as usage')
            ->leftJoin('products as product', 'product.id', '=', 'usage.product_id')
            ->leftJoin('loyalty_customers as customer', 'customer.id', '=', 'usage.customer_id')
            ->leftJoin('stations as station', 'station.id', '=', 'usage.station_id')
            ->where('usage.station_id', $validated['station_id'])
            ->when($validated['from'] ?? null, function ($query, $from) {
                $query->whereDate('usage.created_at', '>=', $from);
            })
            ->when($validated['to'] ?? null, function ($query, $to) {
                $query->whereDate('usage.created_at', '<=', $to);
            })
            ->select([
                'usage.id as transaction_id',
                'usage.request_id',
                'usage.customer_id',
                'customer.name as customer_name',
                'usage.station_id',
                'station.name as station_name',
                'usage.product_id',
                'product.name as product_name',
                'usage.liters_consumed',
                'usage.fuel_price',
                'usage.after_discount',
                'usage.discount_rate_per_liter',
                'usage.discount_amount',
                'usage.created_at',
            ])
            ->orderByDesc('usage.created_at')
            ->orderByDesc('usage.id')
            ->get()
            ->map(function ($transaction) {
                $litersConsumed = (float) $transaction->liters_consumed;
                $hasPrices = $transaction->fuel_price !== null && $transaction->after_discount !== null;
                $fuelPrice = $transaction->fuel_price !== null
                    ? (float) $transaction->fuel_price
                    : null;
                $afterDiscount = $transaction->after_discount !== null
                    ? (float) $transaction->after_discount
                    : null;

                $transaction->fuel_price = $fuelPrice;
                $transaction->after_discount = $afterDiscount;
                $transaction->original_total = $hasPrices
                    ? round($fuelPrice * $litersConsumed, 2)
                    : null;
                $transaction->after_discount_total = $hasPrices
                    ? round($afterDiscount * $litersConsumed, 2)
                    : null;

                return $transaction;
            });

        return response()->json([
            'success' => true,
            'header' => [
                'total_discount_count' => $transactions->count(),
                'total_liters_consumed' => round(
                    $transactions->sum(function ($transaction) {
                        return (float) $transaction->liters_consumed;
                    }),
                    2
                ),
                'total_original_price' => round($transactions->sum('original_total'), 2),
                'total_after_discount' => round($transactions->sum('after_discount_total'), 2),
                'total_discount_amount' => round(
                    $transactions->sum('original_total') - $transactions->sum('after_discount_total'),
                    2
                ),
            ],
            'data' => $transactions,
        ]);
    }

    public function dealerSalesDashboard(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'station_id' => ['required', 'integer', 'exists:stations,id'],
            'from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ]);

        if (
            !empty($validated['from'])
            && !empty($validated['to'])
            && $validated['to'] < $validated['from']
        ) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'to' => ['The to date must be on or after the from date.'],
            ]);
        }

        $trendData = $this->buildDealerSalesTrend(
            (int) $validated['station_id'],
            $validated['from'] ?? null,
            $validated['to'] ?? null
        );

        $lineTotals = DB::table('lube_lines')
            ->selectRaw('document_id, COALESCE(SUM(line_amount + tax_amount), 0) as lines_total')
            ->groupBy('document_id');
        $latestUsageLogs = DB::table('loyalty_coupon_usage_logs')
            ->selectRaw('document_id, MAX(id) as latest_log_id')
            ->whereNotNull('document_id')
            ->groupBy('document_id');

        $fuelRecords = DB::table('fuel_used as usage')
            ->leftJoin('products as product', 'product.id', '=', 'usage.product_id')
            ->leftJoin('loyalty_customers as customer', 'customer.id', '=', 'usage.customer_id')
            ->leftJoin('stations as station', 'station.id', '=', 'usage.station_id')
            ->where('usage.station_id', $validated['station_id'])
            ->when($validated['from'] ?? null, function ($query, $from) {
                $query->whereDate('usage.created_at', '>=', $from);
            })
            ->when($validated['to'] ?? null, function ($query, $to) {
                $query->whereDate('usage.created_at', '<=', $to);
            })
            ->select([
                'usage.id as transaction_id',
                'usage.station_id',
                'station.name as station_name',
                'usage.customer_id',
                'customer.name as customer_name',
                'usage.product_id',
                'product.name as product_name',
                'usage.liters_consumed as quantity',
                'usage.fuel_price',
                'usage.after_discount',
                'usage.discount_amount',
                'usage.created_at as sale_date',
            ])
            ->orderByDesc('usage.created_at')
            ->orderByDesc('usage.id')
            ->get()
            ->map(function ($record) {
                $hasPrice = $record->after_discount !== null;
                $record->type = 'fuel';
                $record->quantity = (float) $record->quantity;
                $record->fuel_price = $record->fuel_price !== null
                    ? (float) $record->fuel_price
                    : null;
                $record->after_discount = $record->after_discount !== null
                    ? (float) $record->after_discount
                    : null;
                $record->discount_amount = $record->discount_amount !== null
                    ? (float) $record->discount_amount
                    : null;
                $record->after_discount_total = $hasPrice
                    ? round($record->after_discount * $record->quantity, 2)
                    : null;

                return $record;
            });

        $lubeRecords = DB::table('lube_documents as document')
            ->leftJoin('stations as station', 'station.id', '=', 'document.station_id')
            ->leftJoin('loyalty_customers as customer', 'customer.id', '=', 'document.customer_id')
            ->leftJoinSub($lineTotals, 'line_totals', function ($join) {
                $join->on('line_totals.document_id', '=', 'document.id');
            })
            ->leftJoinSub($latestUsageLogs, 'latest_usage_log', function ($join) {
                $join->on('latest_usage_log.document_id', '=', 'document.id');
            })
            ->leftJoin('loyalty_coupon_usage_logs as usage_log', 'usage_log.id', '=', 'latest_usage_log.latest_log_id')
            ->where('document.station_id', $validated['station_id'])
            ->where('document.doc_type', 'sale')
            ->where(function ($query) {
                $query->whereNull('document.payment_status')
                    ->orWhere('document.payment_status', '!=', 'reverted');
            })
            ->when($validated['from'] ?? null, function ($query, $from) {
                $query->whereDate('document.date', '>=', $from);
            })
            ->when($validated['to'] ?? null, function ($query, $to) {
                $query->whereDate('document.date', '<=', $to);
            })
            ->select([
                'document.id as transaction_id',
                'document.station_id',
                'station.name as station_name',
                'document.customer_id',
                'customer.name as customer_name',
                'document.date as sale_date',
            ])
            ->selectSub(function ($query) {
                $query->from('lube_lines as line')
                    ->join('products as product', 'product.id', '=', 'line.product_id')
                    ->select('product.name')
                    ->whereColumn('line.document_id', 'document.id')
                    ->orderBy('line.id')
                    ->limit(1);
            }, 'product_name')
            ->selectRaw('COALESCE(usage_log.paid_amount, line_totals.lines_total, 0) as after_discount_total')
            ->selectRaw('COALESCE(usage_log.original_amount, line_totals.lines_total, 0) as original_total')
            ->orderByDesc('document.date')
            ->orderByDesc('document.id')
            ->get()
            ->map(function ($record) {
                $record->type = 'lube';
                $record->quantity = null;
                $record->after_discount_total = round((float) $record->after_discount_total, 2);
                $record->original_total = round((float) $record->original_total, 2);
                $record->discount_amount = round(
                    $record->original_total - $record->after_discount_total,
                    2
                );

                return $record;
            });

        $records = $fuelRecords
            ->concat($lubeRecords)
            ->sortByDesc('sale_date')
            ->values();
        $totalUniqueCustomers = $fuelRecords->pluck('customer_id')
            ->merge($lubeRecords->pluck('customer_id'))
            ->filter(function ($customerId) {
                return $customerId !== null && $customerId !== '';
            })
            ->map(function ($customerId) {
                return (int) $customerId;
            })
            ->unique()
            ->count();

        $summary = $trendData['summary'];

        return response()->json([
            'success' => true,
            'station_id' => (int) $validated['station_id'],
            'filters' => [
                'from' => $validated['from'] ?? null,
                'to' => $validated['to'] ?? null,
            ],
            'summary' => [
                'fuel_sales_count' => $summary['fuel_sales_count'],
                'lube_sales_count' => $summary['lube_sales_count'],
                'total_sales_count' => $summary['total_sales_count'],
                'total_unique_customers' => $totalUniqueCustomers,
                'fuel_after_discount_total' => $summary['fuel_after_discount_total'],
                'lube_after_discount_total' => $summary['lube_after_discount_total'],
                'total_after_discount' => $summary['total_after_discount'],
            ],
            'sales_trend' => $trendData['sales_trend'],
            'records' => $records,
        ]);
    }

    public function dealerSalesTrend(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'station_id' => ['required', 'integer', 'exists:stations,id'],
            'from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ]);

        if (
            !empty($validated['from'])
            && !empty($validated['to'])
            && $validated['to'] < $validated['from']
        ) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'to' => ['The to date must be on or after the from date.'],
            ]);
        }

        return response()->json([
            'success' => true,
            'station_id' => (int) $validated['station_id'],
            'filters' => [
                'from' => $validated['from'] ?? null,
                'to' => $validated['to'] ?? null,
            ],
            'sales_trend' => $this->buildDealerSalesTrend(
                (int) $validated['station_id'],
                $validated['from'] ?? null,
                $validated['to'] ?? null
            )['sales_trend'],
        ]);
    }

    private function buildDealerSalesTrend(int $stationId, ?string $from, ?string $to): array
    {
        $fuelDaily = DB::table('fuel_used as usage')
            ->where('usage.station_id', $stationId)
            ->when($from, function ($query, $from) {
                $query->whereDate('usage.created_at', '>=', $from);
            })
            ->when($to, function ($query, $to) {
                $query->whereDate('usage.created_at', '<=', $to);
            })
            ->selectRaw('DATE(usage.created_at) as sale_date')
            ->selectRaw('COUNT(*) as sales_count')
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN usage.after_discount IS NOT NULL ' .
                'THEN CAST(usage.after_discount AS DECIMAL(12, 2)) * usage.liters_consumed ' .
                'ELSE 0 END), 0) as after_discount_total'
            )
            ->groupByRaw('DATE(usage.created_at)')
            ->get()
            ->keyBy('sale_date');

        $lineTotals = DB::table('lube_lines')
            ->selectRaw('document_id, COALESCE(SUM(line_amount + tax_amount), 0) as lines_total')
            ->groupBy('document_id');
        $latestUsageLogs = DB::table('loyalty_coupon_usage_logs')
            ->selectRaw('document_id, MAX(id) as latest_log_id')
            ->whereNotNull('document_id')
            ->groupBy('document_id');

        $lubeDaily = DB::table('lube_documents as document')
            ->leftJoinSub($lineTotals, 'line_totals', function ($join) {
                $join->on('line_totals.document_id', '=', 'document.id');
            })
            ->leftJoinSub($latestUsageLogs, 'latest_usage_log', function ($join) {
                $join->on('latest_usage_log.document_id', '=', 'document.id');
            })
            ->leftJoin('loyalty_coupon_usage_logs as usage_log', 'usage_log.id', '=', 'latest_usage_log.latest_log_id')
            ->where('document.station_id', $stationId)
            ->where('document.doc_type', 'sale')
            ->where(function ($query) {
                $query->whereNull('document.payment_status')
                    ->orWhere('document.payment_status', '!=', 'reverted');
            })
            ->when($from, function ($query, $from) {
                $query->whereDate('document.date', '>=', $from);
            })
            ->when($to, function ($query, $to) {
                $query->whereDate('document.date', '<=', $to);
            })
            ->selectRaw('DATE(document.date) as sale_date')
            ->selectRaw('COUNT(*) as sales_count')
            ->selectRaw(
                'COALESCE(SUM(COALESCE(usage_log.paid_amount, line_totals.lines_total, 0)), 0) ' .
                'as after_discount_total'
            )
            ->groupByRaw('DATE(document.date)')
            ->get()
            ->keyBy('sale_date');

        $trendDates = $fuelDaily->keys()
            ->merge($lubeDaily->keys())
            ->unique()
            ->sort()
            ->values();
        $salesTrend = $trendDates->map(function ($date) use ($fuelDaily, $lubeDaily) {
            $fuelCount = (int) ($fuelDaily[$date]->sales_count ?? 0);
            $lubeCount = (int) ($lubeDaily[$date]->sales_count ?? 0);
            $fuelTotal = round((float) ($fuelDaily[$date]->after_discount_total ?? 0), 2);
            $lubeTotal = round((float) ($lubeDaily[$date]->after_discount_total ?? 0), 2);

            return [
                'date' => $date,
                'fuel_sales_count' => $fuelCount,
                'lube_sales_count' => $lubeCount,
                'total_sales_count' => $fuelCount + $lubeCount,
                'fuel_after_discount_total' => $fuelTotal,
                'lube_after_discount_total' => $lubeTotal,
                'total_after_discount' => round($fuelTotal + $lubeTotal, 2),
            ];
        });

        $fuelSalesCount = (int) $fuelDaily->sum('sales_count');
        $lubeSalesCount = (int) $lubeDaily->sum('sales_count');
        $fuelAfterDiscountTotal = round((float) $fuelDaily->sum('after_discount_total'), 2);
        $lubeAfterDiscountTotal = round((float) $lubeDaily->sum('after_discount_total'), 2);

        return [
            'summary' => [
                'fuel_sales_count' => $fuelSalesCount,
                'lube_sales_count' => $lubeSalesCount,
                'total_sales_count' => $fuelSalesCount + $lubeSalesCount,
                'fuel_after_discount_total' => $fuelAfterDiscountTotal,
                'lube_after_discount_total' => $lubeAfterDiscountTotal,
                'total_after_discount' => round(
                    $fuelAfterDiscountTotal + $lubeAfterDiscountTotal,
                    2
                ),
            ],
            'sales_trend' => $salesTrend->all(),
        ];
    }

    public function loginCustomer(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'identifier' => ['required', 'string', 'max:191'],
            'password' => ['required', 'string'],
            'device_id' => ['nullable', 'string', 'max:191'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $customer = DB::table('loyalty_customers')
            ->where(function ($query) use ($validated) {
                $query->where('email', $validated['identifier'])
                    ->orWhere('phone', $validated['identifier']);
            })
            ->first();

        $requestedDeviceId = trim((string) ($validated['device_id'] ?? ''));
        $storedDeviceId = trim((string) ($customer->device_id ?? ''));

        if (
            !$customer
            || !Hash::check($validated['password'], $customer->password)
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid phone/email, password, or device ID.',
            ], 401);
        }

        if ($storedDeviceId !== '' && !hash_equals($storedDeviceId, $requestedDeviceId)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid phone/email, password, or device ID.',
            ], 401);
        }

        if ($storedDeviceId === '' && $requestedDeviceId !== '') {
            $deviceIdIsUsed = DB::table('loyalty_customers')
                ->where('device_id', $requestedDeviceId)
                ->where('id', '!=', $customer->id)
                ->exists();

            if ($deviceIdIsUsed) {
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid phone/email, password, or device ID.',
                ], 401);
            }

            DB::table('loyalty_customers')
                ->where('id', $customer->id)
                ->update([
                    'device_id' => $requestedDeviceId,
                    'updated_at' => now(),
                ]);
            $customer->device_id = $requestedDeviceId;
        }

        if ($customer->status !== 'active') {
            return response()->json([
                'success' => false,
                'message' => 'Customer account is inactive.',
            ], 403);
        }

        if (!(bool) $customer->is_verified) {
            return response()->json([
                'success' => false,
                'email_verification_required' => true,
                'message' => 'Please verify your email before logging in.',
            ], 403);
        }

        $request->session()->regenerate(true);
        $request->session()->put('loyalty_customer_id', (int) $customer->id);

        $plainTextToken = Str::random(80);
        $expiresAt = now()->addDays(90);
        DB::table('loyalty_customer_access_tokens')->insert([
            'customer_id' => (int) $customer->id,
            'token_hash' => hash('sha256', $plainTextToken),
            'name' => $validated['device_name'] ?? 'loyalty-app',
            'last_used_at' => now(),
            'expires_at' => $expiresAt,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $customerDetails = $this->customerDetailsQuery()
            ->where('id', $customer->id)
            ->first();
        $customerDetails = $this->customerDetailsWithProfileUrl($customerDetails);

        return response()->json([
            'success' => true,
            'message' => 'Login successful.',
            'access_token' => $plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $expiresAt->toDateTimeString(),
            'data' => $customerDetails,
        ]);
    }

    public function customerDetailsForApp(Request $request, string $id): JsonResponse
    {
        $id = (int) $id;
        $customer = DB::table('loyalty_customers')
            ->where('id', $id)
            ->first();

        abort_unless($customer !== null, 404, 'Customer not found.');

        $sessionCustomerId = $this->authenticatedLoyaltyCustomerId($request);
        if ($sessionCustomerId === $id) {
            abort_unless($customer->status === 'active', 401, 'Customer session is no longer valid.');
        } else {
            if ($request->bearerToken()) {
                abort(401, 'Invalid or expired customer access token.');
            }

            $validated = $request->validate([
                'password' => ['required', 'string'],
            ]);

            abort_unless(
                Hash::check($validated['password'], $customer->password),
                401,
                'Invalid customer ID or password.'
            );
        }

        unset($customer->password);
        $customer->profile = $this->customerProfileUrl($customer->profile ?? null);

        return response()->json(['data' => $customer]);
    }

    public function updateCustomerProfile(Request $request, string $id): JsonResponse
    {
        $customerId = (int) $id;
        abort_unless(
            $this->authenticatedLoyaltyCustomerId($request) === $customerId,
            401,
            'Unauthenticated customer session.'
        );

        $customer = DB::table('loyalty_customers')
            ->where('id', $customerId)
            ->where('status', 'active')
            ->first(['id']);
        abort_unless($customer !== null, 401, 'Customer session is no longer valid.');

        $profileFields = ['name', 'phone', 'company', 'email'];
        $validated = $request->validate([
            'password' => ['required', 'string'],
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'phone' => [
                'sometimes',
                'required',
                'string',
                'max:30',
                Rule::unique('loyalty_customers', 'phone')->ignore($customerId),
            ],
            'company' => ['sometimes', 'nullable', 'string', 'max:45'],
            'email' => [
                'sometimes',
                'required',
                'email',
                'max:191',
                Rule::unique('loyalty_customers', 'email')->ignore($customerId),
            ],
        ]);

        if (!$request->hasAny($profileFields)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'profile' => ['At least one profile field must be provided.'],
            ]);
        }

        $customerPassword = DB::table('loyalty_customers')
            ->where('id', $customerId)
            ->value('password');
        if (!Hash::check($validated['password'], (string) $customerPassword)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'password' => ['The provided password is incorrect.'],
            ]);
        }

        unset($validated['password']);

        DB::table('loyalty_customers')
            ->where('id', $customerId)
            ->update(array_merge($validated, ['updated_at' => now()]));

        $updatedProfile = DB::table('loyalty_customers')
            ->where('id', $customerId)
            ->first(['id', 'name', 'phone', 'company', 'email']);

        return response()->json([
            'success' => true,
            'message' => 'Customer profile updated successfully.',
            'data' => $updatedProfile,
        ]);
    }

    public function uploadCustomerProfileImage(Request $request): JsonResponse
    {
        if (!$request->bearerToken()) {
            abort(401, 'Customer access token is required.');
        }

        $customerId = $this->authenticatedLoyaltyCustomerId($request);
        if ($customerId === null) {
            abort(401, 'Unauthenticated customer session.');
        }

        $customer = DB::table('loyalty_customers')
            ->where('id', $customerId)
            ->where('status', 'active')
            ->first(['id', 'profile']);
        abort_unless($customer !== null, 401, 'Customer session is no longer valid.');

        $validated = $request->validate([
            'profile' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $directory = public_path('uploads/profile');
        File::ensureDirectoryExists($directory);

        $image = $validated['profile'];
        $fileName = Str::uuid()->toString() . '.' . strtolower($image->extension());
        $image->move($directory, $fileName);
        $profilePath = 'uploads/profile/' . $fileName;

        try {
            DB::table('loyalty_customers')
                ->where('id', $customerId)
                ->update([
                    'profile' => $profilePath,
                    'updated_at' => now(),
                ]);
        } catch (\Throwable $exception) {
            File::delete(public_path($profilePath));
            throw $exception;
        }

        $this->deleteCustomerProfileImage($customer->profile);
        $profileUrl = $this->customerProfileUrl($profilePath);

        return response()->json([
            'success' => true,
            'message' => 'Customer profile photo uploaded successfully.',
            'data' => [
                'profile' => $profileUrl,
            ],
        ]);
    }

    public function customerCouponsForApp(Request $request, string $id): JsonResponse
    {
        $id = (int) $id;
        abort_unless(
            $this->authenticatedLoyaltyCustomerId($request) === $id,
            401,
            'Unauthenticated customer session.'
        );

        $customer = DB::table('loyalty_customers')
            ->where('id', $id)
            ->where('status', 'active')
            ->first();

        if (!$customer) {
            $request->session()->forget('loyalty_customer_id');
            return response()->json([
                'success' => false,
                'message' => 'Customer session is no longer valid.',
            ], 401);
        }

        $today = now()->toDateString();
        $coupons = DB::table('loyalty_customer_coupons as customer_coupon')
            ->join('coupons', 'coupons.id', '=', 'customer_coupon.coupon_id')
            ->where('customer_coupon.customer_id', $id)
            ->select([
                'coupons.id',
                'coupons.name',
                'coupons.description',
                'coupons.coupon_for',
                'coupons.coupon_type',
                'coupons.value',
                'coupons.status',
                'coupons.valid_from',
                'coupons.valid_to',
                'customer_coupon.is_used',
                'customer_coupon.assigned_at',
            ])
            ->selectSub(function ($query) {
                $query->from('loyalty_coupon_usage_logs')
                    ->selectRaw('MAX(used_at)')
                    ->whereColumn('coupon_id', 'customer_coupon.coupon_id')
                    ->whereColumn('customer_id', 'customer_coupon.customer_id');
            }, 'last_used_at')
            ->orderBy('customer_coupon.assigned_at')
            ->get()
            ->map(function ($coupon) use ($today) {
                $coupon->is_used = (string) ($coupon->is_used ?? '0');
                $coupon->usable = $coupon->is_used === '0'
                    && $coupon->status === 'active'
                    && $coupon->valid_from <= $today
                    && $coupon->valid_to >= $today;

                return $coupon;
            });

        return response()->json([
            'success' => true,
            'data' => $coupons,
        ]);
    }

    public function customerCouponUsageHistory(Request $request, string $id): JsonResponse
    {
        $id = (int) $id;
        $validated = $request->validate([
            'from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ]);

        if (
            !empty($validated['from'])
            && !empty($validated['to'])
            && $validated['to'] < $validated['from']
        ) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'to' => ['The to date must be on or after the from date.'],
            ]);
        }

        abort_unless(
            $this->authenticatedLoyaltyCustomerId($request) === $id,
            401,
            'Unauthenticated customer session.'
        );

        $customer = DB::table('loyalty_customers')
            ->where('id', $id)
            ->where('status', 'active')
            ->first(['id', 'name']);

        abort_unless($customer, 401, 'Customer session is no longer valid.');

        $historyQuery = DB::table('loyalty_coupon_usage_logs as usage')
            ->join('coupons', 'coupons.id', '=', 'usage.coupon_id')
            ->join('stations', 'stations.id', '=', 'usage.station_id')
            ->join('loyalty_customers as customer', 'customer.id', '=', 'usage.customer_id')
            ->leftJoin('loyalty_coupon_revert_logs as revert', 'revert.usage_log_id', '=', 'usage.id')
            ->leftJoin('lube_documents as document', 'document.id', '=', 'usage.document_id')
            ->where('usage.customer_id', $id)
            ->when($validated['from'] ?? null, function ($query, $from) {
                $query->whereDate('usage.created_at', '>=', $from);
            })
            ->when($validated['to'] ?? null, function ($query, $to) {
                $query->whereDate('usage.created_at', '<=', $to);
            })
            ->select([
                'usage.id as usage_id',
                'usage.customer_id',
                'customer.name as customer_name',
                'usage.coupon_id',
                'coupons.name as coupon_name',
                'coupons.coupon_type',
                'coupons.value as coupon_value',
                'usage.station_id',
                'stations.name as station_name',
                'stations.location as station_address',
                'stations.city as station_city',
                'usage.original_amount',
                'usage.discount_amount',
                'usage.paid_amount',
                'usage.used_at',
                'usage.created_at',
                'usage.document_id',
                'document.payment_status',
                'revert.reverted_at',
                'revert.reason as revert_reason',
            ])
            ->selectRaw('CASE WHEN revert.id IS NULL THEN 1 ELSE 0 END as is_used')
            ->selectRaw("CASE WHEN revert.id IS NULL THEN 'used' ELSE 'reverted' END as status")
            ->selectRaw('CASE WHEN revert.id IS NULL THEN 0 ELSE 1 END as is_reverted')
            ->orderByDesc('usage.created_at')
            ->orderByDesc('usage.id');
        $history = $historyQuery->get();

        return response()->json([
            'success' => true,
            'data' => $history,
        ]);
    }

    public function logoutCustomer(Request $request): JsonResponse
    {
        $this->revokePresentedCustomerToken($request);
        $request->session()->forget('loyalty_customer_id');
        $request->session()->regenerate(true);

        return response()->json([
            'success' => true,
            'message' => 'Customer logged out successfully.',
        ]);
    }

    private function authenticatedLoyaltyCustomerId(Request $request): ?int
    {
        $plainTextToken = $request->bearerToken();
        if ($plainTextToken) {
            $token = DB::table('loyalty_customer_access_tokens')
                ->where('token_hash', hash('sha256', $plainTextToken))
                ->where(function ($query) {
                    $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
                })
                ->first();

            if (!$token) {
                return null;
            }

            DB::table('loyalty_customer_access_tokens')
                ->where('id', $token->id)
                ->update(['last_used_at' => now(), 'updated_at' => now()]);

            return (int) $token->customer_id;
        }

        $sessionCustomerId = (int) $request->session()->get('loyalty_customer_id');
        return $sessionCustomerId > 0 ? $sessionCustomerId : null;
    }

    private function fuelDiscountRequestQrPayload(object $fuelRequest): string
    {
        $requestId = (int) $fuelRequest->id;
        $customerId = (int) $fuelRequest->customer_id;
        $fuelDiscountId = (int) $fuelRequest->fuel_discount_id;
        $expiresAt = (string) $fuelRequest->expires_at;
        $signatureData = implode('|', [
            $requestId,
            $customerId,
            $fuelDiscountId,
            $expiresAt,
        ]);

        return json_encode([
            'request_id' => $requestId,
            'customer_id' => $customerId,
            'fuel_discount_id' => $fuelDiscountId,
            'expires_at' => $expiresAt,
            'signature' => hash_hmac('sha256', $signatureData, (string) config('app.key')),
        ], JSON_THROW_ON_ERROR);
    }

    private function revokePresentedCustomerToken(Request $request): void
    {
        $plainTextToken = $request->bearerToken();
        if (!$plainTextToken) {
            return;
        }

        DB::table('loyalty_customer_access_tokens')
            ->where('token_hash', hash('sha256', $plainTextToken))
            ->delete();
    }

    public function changeCustomerPassword(Request $request, string $id): JsonResponse
    {
        $id = (int) $id;
        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:6', 'max:255', 'confirmed'],
        ]);

        $customer = DB::table('loyalty_customers')
            ->where('id', $id)
            ->where('status', 'active')
            ->first();

        abort_unless(
            $customer && Hash::check($validated['current_password'], $customer->password),
            401,
            'Invalid customer ID or current password.'
        );

        DB::table('loyalty_customers')
            ->where('id', $id)
            ->update([
                'password' => Hash::make($validated['password']),
                'updated_at' => now(),
            ]);

        return response()->json(['message' => 'Customer password updated successfully.']);
    }

    private function validateCustomer(Request $request): array
    {
        if ($request->filled('email')) {
            $request->merge([
                'email' => strtolower(trim((string) $request->input('email'))),
            ]);
        }

        return $request->validate([
            'player_id' => ['required', 'string', 'max:191', 'unique:loyalty_customers,player_id'],
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['required', 'string', 'max:30', 'unique:loyalty_customers,phone'],
            'email' => ['required', 'email', 'max:191', 'unique:loyalty_customers,email'],
            'company' => ['nullable', 'string', 'max:45'],
            'password' => ['required', 'string', 'min:6', 'max:255'],
            'device_id' => ['required', 'string', 'max:191', 'unique:loyalty_customers,device_id'],
            'type' => ['required', 'in:new,referral'],
            'referral_number' => [
                'nullable',
                'string',
                'max:100',
                Rule::requiredIf($request->input('type') === 'referral'),
                Rule::exists('loyalty_customer_referral_codes', 'referral_number')
                    ->where('is_used', 0),
            ],
            'status' => ['sometimes', 'in:active,inactive'],
        ]);
    }

    private function startCustomerEmailVerification(array $validated): JsonResponse
    {
        $mailDeliveryError = $this->mailDeliveryError();
        if ($mailDeliveryError) {
            return $mailDeliveryError;
        }

        $registrationData = $validated;
        $registrationData['password'] = Hash::make($validated['password']);

        if (!$this->sendCustomerEmailOtp($validated['email'], $registrationData)) {
            return response()->json([
                'success' => false,
                'message' => 'Unable to start email verification for this customer.',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'OTP sent to the customer email. Customer will be created after verification.',
            'email_verification_required' => true,
            'email' => $validated['email'],
        ], 202);
    }

    private function mailDeliveryError(): ?JsonResponse
    {
        if (
            app()->environment('testing')
            || !in_array(config('mail.default'), ['log', 'array'], true)
        ) {
            return null;
        }

        return response()->json([
            'success' => false,
            'message' => 'Email delivery is not configured. Set MAIL_MAILER to a deliverable mail transport on this server.',
        ], 503);
    }

    private function createCustomerRecord(
        array $validated,
        bool $isVerified = true,
        bool $passwordIsHashed = false
    ): JsonResponse {
        $customerId = DB::transaction(function () use ($validated, $isVerified, $passwordIsHashed) {
                $this->assertDeviceIdIsAvailable($validated['device_id']);

                $now = now();
                $referralCode = null;
                if ($validated['type'] === 'referral') {
                    $referralCode = DB::table('loyalty_customer_referral_codes')
                        ->where('referral_number', $validated['referral_number'])
                        ->where('is_used', false)
                        ->lockForUpdate()
                        ->first();

                    if (!$referralCode) {
                        throw \Illuminate\Validation\ValidationException::withMessages([
                            'referral_number' => ['This referral code is invalid or has already been used.'],
                        ]);
                    }
                }

                $customerId = DB::table('loyalty_customers')->insertGetId([
                    'player_id' => $validated['player_id'],
                    'name' => $validated['name'],
                    'phone' => $validated['phone'],
                    'email' => $validated['email'],
                    'is_verified' => $isVerified,
                    'company' => $validated['company'] ?? null,
                    'password' => $passwordIsHashed
                        ? $validated['password']
                        : Hash::make($validated['password']),
                    'device_id' => $validated['device_id'],
                    'type' => $validated['type'],
                    'referral_number' => $referralCode->referral_number ?? null,
                    'status' => $validated['status'] ?? 'active',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                $couponFor = ['all', 'welcome'];
                if ($validated['type'] === 'referral') {
                    $couponFor[] = 'referall';
                }

                $couponIds = DB::table('coupons')
                    ->where('status', 'active')
                    ->whereDate('valid_to', '>=', $now->toDateString())
                    ->whereIn('coupon_for', $couponFor)
                    ->pluck('id');

                if ($couponIds->isNotEmpty()) {
                    DB::table('loyalty_customer_coupons')->insert(
                        $couponIds->map(function ($couponId) use ($customerId, $now) {
                            return [
                                'customer_id' => $customerId,
                                'coupon_id' => $couponId,
                                'is_used' => '0',
                                'assigned_at' => $now,
                                'created_at' => $now,
                                'updated_at' => $now,
                            ];
                        })->all()
                    );
                }

                $fuelDiscounts = DB::table('fuel_discount')
                    ->where('status', 'active')
                    ->get(['id', 'discountqty']);

                if ($fuelDiscounts->isNotEmpty()) {
                    DB::table('fuel_discount_assignments')->insert(
                        $fuelDiscounts->map(function ($fuelDiscount) use ($customerId, $now) {
                            return [
                                'customer_id' => $customerId,
                                'fuel_discount_id' => $fuelDiscount->id,
                                'qty_assigned' => $fuelDiscount->discountqty,
                                'qty_used' => 0,
                                'created_at' => $now,
                                'updated_at' => $now,
                            ];
                        })->all()
                    );
                }

                if ($referralCode) {
                    $updatedReferralCode = DB::table('loyalty_customer_referral_codes')
                        ->where('id', $referralCode->id)
                        ->where('is_used', false)
                        ->update([
                            'is_used' => true,
                            'updated_at' => $now,
                        ]);

                    if ($updatedReferralCode !== 1) {
                        throw \Illuminate\Validation\ValidationException::withMessages([
                            'referral_number' => ['This referral code has already been used.'],
                        ]);
                    }

                    DB::table('loyalty_customer_referral_code_usage_logs')->insert([
                        'referral_code_id' => $referralCode->id,
                        'referrer_customer_id' => $referralCode->customer_id,
                        'referred_customer_id' => $customerId,
                        'used_at' => $now,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }

            return $customerId;
        });

        $customer = $this->customerDetailsQuery()
            ->where('id', $customerId)
            ->first();
        $customer = $this->customerDetailsWithProfileUrl($customer);

        return response()->json([
            'message' => 'Loyalty customer created successfully.',
            'data' => $customer,
        ], 201);
    }

    private function sendCustomerEmailOtp(string $email, ?array $registrationData = null): bool
    {
        $otpRecord = DB::transaction(function () use ($email, $registrationData) {
            $customer = DB::table('loyalty_customers')
                ->where('email', $email)
                ->lockForUpdate()
                ->first(['id', 'is_verified']);

            if ($customer && (bool) $customer->is_verified) {
                return null;
            }

            $previousRegistrationData = DB::table('loyalty_customer_email_otps')
                ->where('email', $email)
                ->where('purpose', 'email_verification')
                ->whereNotNull('registration_data')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->value('registration_data');
            if ($registrationData !== null) {
                $storedRegistrationData = json_encode($registrationData);
                if ($storedRegistrationData === false) {
                    throw new \RuntimeException('Could not encode pending customer registration data.');
                }
            } else {
                $storedRegistrationData = $previousRegistrationData;
            }

            if (!$customer && !$storedRegistrationData) {
                return null;
            }

            $now = now();
            DB::table('loyalty_customer_email_otps')
                ->where('email', $email)
                ->where('purpose', 'email_verification')
                ->where('is_expired', false)
                ->update([
                    'is_expired' => true,
                    'registration_data' => null,
                    'updated_at' => $now,
                ]);

            $otp = str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
            $otpId = DB::table('loyalty_customer_email_otps')->insertGetId([
                'email' => $email,
                'otp' => $otp,
                'purpose' => 'email_verification',
                'is_used' => false,
                'is_expired' => false,
                'registration_data' => $storedRegistrationData,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return [
                'id' => $otpId,
                'otp' => $otp,
            ];
        });

        if (!$otpRecord) {
            return false;
        }

        try {
            Mail::to($email)->send(new LoyaltyCustomerEmailOtp($otpRecord['otp']));
        } catch (\Throwable $exception) {
            DB::table('loyalty_customer_email_otps')
                ->where('id', $otpRecord['id'])
                ->update([
                    'is_expired' => true,
                    'updated_at' => now(),
                ]);

            throw $exception;
        }

        return true;
    }

    private function sendCustomerPasswordResetOtp(string $email, string $phone): bool
    {
        $otpRecord = DB::transaction(function () use ($email, $phone) {
            $customer = DB::table('loyalty_customers')
                ->where('email', $email)
                ->where('phone', $phone)
                ->where('status', 'active')
                ->where('is_verified', true)
                ->lockForUpdate()
                ->first(['id']);

            if (!$customer) {
                return null;
            }

            $now = now();
            DB::table('loyalty_customer_email_otps')
                ->where('email', $email)
                ->where('purpose', 'password_reset')
                ->where('is_expired', false)
                ->update([
                    'is_expired' => true,
                    'updated_at' => $now,
                ]);

            $otp = str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
            $otpId = DB::table('loyalty_customer_email_otps')->insertGetId([
                'email' => $email,
                'otp' => $otp,
                'purpose' => 'password_reset',
                'is_used' => false,
                'is_expired' => false,
                'registration_data' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return [
                'id' => $otpId,
                'otp' => $otp,
            ];
        });

        if (!$otpRecord) {
            return false;
        }

        try {
            Mail::to($email)->send(new LoyaltyCustomerPasswordResetOtp($otpRecord['otp']));
        } catch (\Throwable $exception) {
            DB::table('loyalty_customer_email_otps')
                ->where('id', $otpRecord['id'])
                ->update([
                    'is_expired' => true,
                    'updated_at' => now(),
                ]);

            throw $exception;
        }

        return true;
    }

    private function sendCustomerDeviceRegistrationOtp(string $email, string $phone): bool
    {
        $otpRecord = DB::transaction(function () use ($email, $phone) {
            $customer = DB::table('loyalty_customers')
                ->where('email', $email)
                ->where('phone', $phone)
                ->where('status', 'active')
                ->where('is_verified', true)
                ->lockForUpdate()
                ->first(['id']);

            if (!$customer) {
                return null;
            }

            $now = now();
            DB::table('loyalty_customer_email_otps')
                ->where('email', $email)
                ->where('purpose', 'device_registration')
                ->where('is_expired', false)
                ->update([
                    'is_expired' => true,
                    'updated_at' => $now,
                ]);

            do {
                $otp = str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
                $otpAlreadyInUse = DB::table('loyalty_customer_email_otps')
                    ->where('purpose', 'device_registration')
                    ->where('otp', $otp)
                    ->where('is_used', false)
                    ->where('is_expired', false)
                    ->where('created_at', '>=', $now->copy()->subMinutes(self::CUSTOMER_EMAIL_OTP_TTL_MINUTES))
                    ->exists();
            } while ($otpAlreadyInUse);

            $otpId = DB::table('loyalty_customer_email_otps')->insertGetId([
                'email' => $email,
                'otp' => $otp,
                'purpose' => 'device_registration',
                'is_used' => false,
                'is_expired' => false,
                'registration_data' => json_encode(['phone' => $phone], JSON_THROW_ON_ERROR),
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return [
                'id' => $otpId,
                'otp' => $otp,
            ];
        });

        if (!$otpRecord) {
            return false;
        }

        try {
            Mail::to($email)->send(new LoyaltyCustomerDeviceRegistrationOtp($otpRecord['otp']));
        } catch (\Throwable $exception) {
            DB::table('loyalty_customer_email_otps')
                ->where('id', $otpRecord['id'])
                ->update([
                    'is_expired' => true,
                    'updated_at' => now(),
                ]);

            throw $exception;
        }

        return true;
    }

    private function customerDetailsQuery()
    {
        return DB::table('loyalty_customers')
            ->select([
                'id',
                'player_id',
                'name',
                'phone',
                'email',
                'is_verified',
                'company',
                'profile',
                'device_id',
                'type',
                'referral_number',
                'status',
                'created_at',
                'updated_at',
            ]);
    }

    private function customerDetailsWithProfileUrl(?object $customer): ?object
    {
        if ($customer) {
            $customer->profile = $this->customerProfileUrl($customer->profile ?? null);
        }

        return $customer;
    }

    private function customerProfileUrl(?string $profilePath): ?string
    {
        if (!$profilePath) {
            return null;
        }

        if (filter_var($profilePath, FILTER_VALIDATE_URL)) {
            return $profilePath;
        }

        return asset(ltrim($profilePath, '/'));
    }

    private function deleteCustomerProfileImage(?string $profilePath): void
    {
        $uploadPrefix = 'uploads/profile/';
        if (!$profilePath || !Str::startsWith($profilePath, $uploadPrefix)) {
            return;
        }

        $path = public_path($uploadPrefix . basename($profilePath));
        if (File::exists($path)) {
            File::delete($path);
        }
    }

    private function assertDeviceIdIsAvailable(string $deviceId, ?int $ignoreCustomerId = null): void
    {
        $query = DB::table('loyalty_customers')->where('device_id', $deviceId);

        if ($ignoreCustomerId !== null) {
            $query->where('id', '!=', $ignoreCustomerId);
        }

        if ($query->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'device_id' => ['This device ID is already registered.'],
            ]);
        }
    }

    private function authorizeLoyaltyPermission(
        Request $request,
        string $action,
        string $permission = 'loyalty_coupons'
    ): void {
        $user = $request->user();
        abort_unless($user, 401, 'Unauthenticated.');

        abort_unless(
            $this->hasLoyaltyPermission($request, $action, $permission),
            403,
            'You do not have permission to access Loyalty.'
        );
    }

    private function hasLoyaltyPermission(
        Request $request,
        string $action,
        string $permission = 'loyalty_coupons'
    ): bool {
        $user = $request->user();
        if (!$user || !in_array($action, ['read', 'create', 'update', 'delete'], true)) {
            return false;
        }

        $roleName = strtolower((string) $user->role);
        if ($roleName === 'employee') {
            $roleName = strtolower((string) DB::table('employees')
                ->where('user_id', $user->id)
                ->value('role'));
        }

        $roleId = DB::table('roles')
            ->whereRaw('LOWER(name) = ?', [$roleName])
            ->value('id');
        if (!$roleId) {
            return false;
        }

        return DB::table('role_has_permissions as rp')
            ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where('rp.role_id', $roleId)
            ->where('p.name', $permission)
            ->where("rp.{$action}", 1)
            ->exists();
    }
}

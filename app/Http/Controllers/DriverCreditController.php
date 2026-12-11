<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use App\Support\StationAccess;

class DriverCreditController extends Controller
{
    // Store driver credit data
    public function store(Request $request)
    {
        $validated = $request->validate([
            'driver_data' => 'required|array',
            'driver_data.*.shift_id' => 'required|integer|exists:shifts,id',
            'driver_data.*.station_id' => 'required|integer|exists:stations,id',
            'driver_data.*.account_id' => 'required|integer|exists:accounts,id',
            'driver_data.*.amount_given_to' => 'required|in:Driver,Vehicle',
            'driver_data.*.vehicle_number' => 'required_if:amount_given_to,Vehicle|nullable|string|max:45',
            'driver_data.*.cnic' => [
                'required_if:amount_given_to,Driver',
                'nullable',
                'string',
                'max:13',
                'min:13',
                'regex:/^[0-9]{13}$/'
            ],
            'driver_data.*.amount' => 'required|numeric|min:0',
            'driver_data.*.created_by' => 'required|integer|exists:users,id',
        ]);

        $savedIds = [];
        $existingRecords = [];

        DB::beginTransaction();
        try {
            foreach ($validated['driver_data'] as $data) {
                // âœ… CHECK IF RECORD ALREADY EXISTS
                $existing = DB::table('credit_driver')
                    ->where('shift_id', $data['shift_id'])
                    ->where('amount_given_to', $data['amount_given_to'])
                    ->where(function ($query) use ($data) {
                        if ($data['amount_given_to'] === 'Driver') {
                            $query->where('cnic', $data['cnic']);
                        } else {
                            $query->where('vehicle_number', $data['vehicle_number']);
                        }
                    })
                    ->where('amount', $data['amount'])
                    ->first();

                if ($existing) {
                    $existingRecords[] = $existing->id;
                    continue; // Skip insertion
                }

                $id = DB::table('credit_driver')->insertGetId([
                    'shift_id' => $data['shift_id'],
                    'station_id' => $data['station_id'],
                    'account_id' => $data['account_id'],
                    'amount_given_to' => $data['amount_given_to'],
                    'vehicle_number' => $data['vehicle_number'] ?? null,
                    'cnic' => $data['cnic'] ?? null,
                    'amount' => $data['amount'],
                    'created_by' => $data['created_by'],
                    'created_at' => now()
                ]);

                $savedIds[] = $id;
            }

            DB::commit();

            $message = 'Driver credits saved successfully';
            if (!empty($existingRecords)) {
                $message .= ' (some records already existed)';
            }

            return response()->json([
                'message' => $message,
                'ids' => $savedIds,
                'existing_ids' => $existingRecords
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Error saving driver credits', [
                'error' => $e->getMessage(),
                'data' => $validated
            ]);

            return response()->json([
                'message' => 'Error saving driver credits',
                'error' => env('APP_DEBUG') ? $e->getMessage() : 'An error occurred'
            ], 500);
        }
    }

    // Get driver credits by shift
    public function getByShift($shiftId)
    {
        $credits = DB::table('credit_driver as cd')
            ->join('stations as s', 'cd.station_id', '=', 's.id')
            ->join('accounts as a', 'cd.account_id', '=', 'a.id')
            ->join('users as u', 'cd.created_by', '=', 'u.id')
            ->where('cd.shift_id', $shiftId)
            ->select(
                'cd.*',
                's.name as station_name',
                'a.name as customer_name',
                'a.phone as customer_phone',
                'u.full_name as created_by_name'
            )
            ->orderBy('cd.created_at', 'desc')
            ->get();

        return response()->json($credits);
    }
	
	
public function getByShift1($shiftId)
{
    $credits = DB::table('credit_driver as cd')
        ->join('stations as s', 'cd.station_id', '=', 's.id')
        ->join('accounts as a', 'cd.account_id', '=', 'a.id')
        ->join('users as u', 'cd.created_by', '=', 'u.id')
        ->where('cd.shift_id', $shiftId)
        ->where('cd.is_paid', 1) 
        ->select(
            'cd.*',
            's.name as station_name',
            'a.name as customer_name',
            'a.phone as customer_phone',
            'u.full_name as created_by_name'
        )
        ->orderBy('cd.created_at', 'desc')
        ->get();

    return response()->json($credits);
}
	public function getAdminData()
    {
        try {
	        $credits = $this->driverCreditDataQuery()
	            ->orderByDesc('cd.created_at')
	            ->get();
            
            return response()->json($credits);
        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * Get driver credit data for owner
     */
    public function getOwnerData($userId)
    {
        try {
            $credits = $this->driverCreditDataQuery()
                ->where('st.user_id', $userId)
                ->orderByDesc('cd.created_at')
                ->get();
            
            return response()->json($credits);
        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * Get driver credit data for employee
     */
    public function getEmployeeData($userId)
    {
        try {
            $employee = DB::select("
                SELECT station_id FROM employees WHERE user_id = ? LIMIT 1
            ", [$userId]);
            
            if (empty($employee)) {
                return response()->json([]);
            }
            
            $stationId = $employee[0]->station_id;
            
            $credits = $this->driverCreditDataQuery()
                ->where('cd.station_id', $stationId)
                ->orderByDesc('cd.created_at')
                ->get();
            
            return response()->json($credits);
        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    public function getManagerData($userId)
    {
        $user = Auth::user();
        abort_unless(
            $user
            && in_array($user->role, ['rm', 'tm'], true)
            && (int) $user->id === (int) $userId,
            403
        );

        $stationIds = StationAccess::ids($user);
        if (empty($stationIds)) {
            return response()->json([]);
        }

        try {
            $credits = $this->driverCreditDataQuery()
                ->whereIn('cd.station_id', $stationIds)
                ->orderByDesc('cd.created_at')
                ->get();

            return response()->json($credits);
        } catch (\Exception $e) {
            \Log::error('getManagerData Error: ' . $e->getMessage(), [
                'user_id' => $user->id,
            ]);

            return response()->json(['error' => 'Failed to fetch data'], 500);
        }
    }

    private function driverCreditDataQuery()
    {
        $paymentTotals = DB::table('credit_driver_payment_logs')
            ->select('credit_driver_id')
            ->selectRaw('SUM(amount_received) as total_received')
            ->selectRaw('COUNT(*) as payment_count')
            ->groupBy('credit_driver_id');

        return DB::table('credit_driver as cd')
            ->leftJoin('shifts as s', 'cd.shift_id', '=', 's.id')
            ->leftJoin('accounts as a', 'cd.account_id', '=', 'a.id')
            ->leftJoin('stations as st', 'cd.station_id', '=', 'st.id')
            ->leftJoinSub($paymentTotals, 'payment_totals', function ($join) {
                $join->on('payment_totals.credit_driver_id', '=', 'cd.id');
            })
            ->select([
                'cd.id',
                'cd.station_id',
                'cd.amount_given_to',
                'cd.vehicle_number',
                'cd.cnic',
                'cd.amount',
                'cd.is_paid',
                'cd.created_at',
                'cd.account_id',
                'a.name',
                's.shift_no',
                's.start_time',
                's.end_time',
                'st.name as station_name',
            ])
            ->selectRaw('COALESCE(payment_totals.total_received, 0) as received_amount_total')
            ->selectRaw(
                'CASE WHEN cd.is_paid = 1 THEN 0 ' .
                'WHEN cd.amount - COALESCE(payment_totals.total_received, 0) > 0 ' .
                'THEN cd.amount - COALESCE(payment_totals.total_received, 0) ELSE 0 END as remaining_amount'
            )
            ->selectRaw(
                'CASE WHEN COALESCE(payment_totals.payment_count, 0) > 0 THEN 1 ELSE 0 END as has_payment_history'
            );
    }

    public function receivePayment(Request $request)
    {
        $validated = $request->validate([
            'driver_credit_id' => ['required', 'integer'],
            'station_id' => ['required', 'integer'],
            'shift_id' => ['nullable', 'integer', 'exists:shifts,id'],
            'payment_method' => ['required', 'in:cash,bank'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'bank_account_id' => ['nullable', 'required_if:payment_method,bank', 'integer', 'exists:accounts,id'],
        ]);

        return DB::transaction(function () use ($validated) {
            $credit = DB::table('credit_driver')
                ->where('id', $validated['driver_credit_id'])
                ->lockForUpdate()
                ->first();

            if (!$credit) {
                return response()->json(['message' => 'Driver credit record not found'], 404);
            }
            if ((int) $credit->station_id !== (int) $validated['station_id']) {
                return response()->json(['message' => 'Driver credit station does not match'], 422);
            }

            $shift = !empty($validated['shift_id'])
                ? DB::table('shifts')->where('id', $validated['shift_id'])->first(['id', 'shift_no'])
                : null;
            $receivedBefore = (float) DB::table('credit_driver_payment_logs')
                ->where('credit_driver_id', $credit->id)
                ->sum('amount_received');
            $remainingBefore = max(0, round((float) $credit->amount - $receivedBefore, 2));
            $amountReceived = round((float) $validated['amount'], 2);

            if ($remainingBefore <= 0 || (int) $credit->is_paid === 1) {
                return response()->json(['message' => 'This credit has already been paid'], 409);
            }
            if ($amountReceived > $remainingBefore) {
                return response()->json([
                    'message' => 'Received amount cannot exceed the remaining credit balance.',
                    'remaining_amount' => $remainingBefore,
                ], 422);
            }

            if ($validated['payment_method'] === 'bank') {
                if (!$this->bankAccountBelongsToStation($validated['bank_account_id'], $credit->station_id)) {
                    return response()->json(['message' => 'Selected bank account does not belong to this station'], 422);
                }
                $this->addBankReceipt(
                    (int) $credit->station_id,
                    (int) $validated['bank_account_id'],
                    $amountReceived
                );
            }

            $pendingAfter = round($remainingBefore - $amountReceived, 2);
            $now = now();
            DB::table('credit_driver_payment_logs')->insert([
                'credit_driver_id' => $credit->id,
                'station_id' => $credit->station_id,
                'account_id' => $credit->account_id,
                'shift_id' => $validated['shift_id'] ?? null,
                'amount_received' => $amountReceived,
                'pending_amount' => $pendingAfter,
                'payment_method' => $validated['payment_method'],
                'bank_account_id' => $validated['bank_account_id'] ?? null,
                'batch_id' => null,
                'received_by' => Auth::id(),
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('credit_driver')
                ->where('id', $credit->id)
                ->update([
                    'is_paid' => $pendingAfter <= 0 ? 1 : 0,
                    'method' => $validated['payment_method'],
                    'bank_acc_id' => $validated['bank_account_id'] ?? null,
                    'updated_at' => $now,
                ]);

            return response()->json([
                'message' => 'Driver credit payment received successfully',
                'payment_method' => $validated['payment_method'],
                'amount' => $amountReceived,
                'pending_amount' => $pendingAfter,
                'shift_no' => $shift ? $shift->shift_no : null,
            ]);
        });
    }

    public function receiveBulkPayment(Request $request)
    {
        $validated = $request->validate([
            'driver_credit_ids' => ['required', 'array', 'min:1'],
            'driver_credit_ids.*' => ['required', 'integer', 'distinct'],
            'shift_id' => ['nullable', 'integer', 'exists:shifts,id'],
            'payment_method' => ['required', 'in:cash,bank'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'bank_account_id' => ['nullable', 'required_if:payment_method,bank', 'integer', 'exists:accounts,id'],
        ]);

        return DB::transaction(function () use ($validated) {
            $credits = DB::table('credit_driver')
                ->whereIn('id', $validated['driver_credit_ids'])
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($credits->count() !== count($validated['driver_credit_ids'])) {
                return response()->json(['message' => 'One or more driver credit records were not found'], 404);
            }

            $stationIds = $credits->pluck('station_id')->unique()->values();
            if ($validated['payment_method'] === 'bank' && $stationIds->count() !== 1) {
                return response()->json(['message' => 'Bank payments must belong to a single station'], 422);
            }

            $balances = [];
            foreach ($credits as $credit) {
                $receivedBefore = (float) DB::table('credit_driver_payment_logs')
                    ->where('credit_driver_id', $credit->id)
                    ->sum('amount_received');
                $remaining = (int) $credit->is_paid === 1
                    ? 0
                    : max(0, round((float) $credit->amount - $receivedBefore, 2));
                if ($remaining > 0) {
                    $balances[] = [
                        'credit' => $credit,
                        'remaining' => $remaining,
                    ];
                }
            }

            $totalDue = round(array_sum(array_column($balances, 'remaining')), 2);
            $amountReceived = round((float) $validated['amount'], 2);
            if ($totalDue <= 0 || count($balances) !== $credits->count()) {
                return response()->json(['message' => 'Selected credits have no remaining balance'], 409);
            }
            if ($amountReceived > $totalDue) {
                return response()->json([
                    'message' => 'Received amount cannot exceed the selected total.',
                    'total_due' => $totalDue,
                ], 422);
            }

            $accountStationKeys = collect($balances)->map(function ($balance) {
                return $balance['credit']->account_id . ':' . $balance['credit']->station_id;
            })->unique()->values();
            if ($amountReceived < $totalDue && $accountStationKeys->count() !== 1) {
                return response()->json([
                    'message' => 'Partial bulk receive requires rows for one customer/account and station.',
                ], 422);
            }

            $singleStationId = $stationIds->count() === 1 ? (int) $stationIds->first() : null;
            if ($validated['payment_method'] === 'bank') {
                if (!$this->bankAccountBelongsToStation($validated['bank_account_id'], $singleStationId)) {
                    return response()->json(['message' => 'Selected bank account does not belong to this station'], 422);
                }
                $this->addBankReceipt(
                    $singleStationId,
                    (int) $validated['bank_account_id'],
                    $amountReceived
                );
            }

            $remainingToAllocate = $amountReceived;
            $batchId = (string) Str::uuid();
            $now = now();
            foreach ($balances as $balance) {
                $credit = $balance['credit'];
                $receivedForCredit = min($balance['remaining'], $remainingToAllocate);
                $pendingAfter = round($balance['remaining'] - $receivedForCredit, 2);
                $remainingToAllocate = round($remainingToAllocate - $receivedForCredit, 2);

                DB::table('credit_driver_payment_logs')->insert([
                    'credit_driver_id' => $credit->id,
                    'station_id' => $credit->station_id,
                    'account_id' => $credit->account_id,
                    'shift_id' => $validated['shift_id'] ?? null,
                    'amount_received' => $receivedForCredit,
                    'pending_amount' => $pendingAfter,
                    'payment_method' => $validated['payment_method'],
                    'bank_account_id' => $validated['bank_account_id'] ?? null,
                    'batch_id' => $batchId,
                    'received_by' => Auth::id(),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                DB::table('credit_driver')
                    ->where('id', $credit->id)
                    ->update([
                        'is_paid' => $pendingAfter <= 0 ? 1 : 0,
                        'method' => $validated['payment_method'],
                        'bank_acc_id' => $validated['bank_account_id'] ?? null,
                        'updated_at' => $now,
                    ]);
            }

            return response()->json([
                'success' => true,
                'message' => 'Bulk driver credit payment received successfully',
                'batch_id' => $batchId,
                'total_due' => $totalDue,
                'amount_received' => $amountReceived,
                'pending_amount' => round($totalDue - $amountReceived, 2),
                'payment_method' => $validated['payment_method'],
                'records_updated' => count($balances),
            ]);
        });
    }

    private function bankAccountBelongsToStation(int $bankAccountId, int $stationId): bool
    {
        return DB::table('accounts')
            ->where('id', $bankAccountId)
            ->where('station_id', $stationId)
            ->where('type', 'bank')
            ->exists();
    }

    private function addBankReceipt(int $stationId, int $bankAccountId, float $amount): void
    {
        $latest = DB::table('site_total_ammount')
            ->where('station_id', $stationId)
            ->where('account_id', $bankAccountId)
            ->orderByDesc('id')
            ->lockForUpdate()
            ->first();
        $previousAmount = (float) ($latest->amount ?? 0);
        $now = now();

        DB::table('site_total_ammount')->insert([
            'station_id' => $stationId,
            'account_id' => $bankAccountId,
            'amount' => round($previousAmount + $amount, 2),
            'previous_amount' => $previousAmount,
            'date' => $now,
            'created_by' => Auth::id(),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
    /**
     * Get open shifts for a station
     */
    public function getOpenShifts($stationId)
    {
        try {
            $shifts = DB::select("
                SELECT id, shift_no, start_time, end_time, status
                FROM shifts
                WHERE station_id = ? AND status = 'open'
                ORDER BY id DESC
            ", [$stationId]);
            
            return response()->json([
                'data' => $shifts
            ]);
        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }
/**
 * Get bank accounts for a station
 */
public function getBankAccounts($stationId)
{
    try {
        $accounts = DB::select("
            SELECT id, name, bank_name, account_number 
            FROM accounts 
            WHERE station_id = ? AND type = 'bank'
            ORDER BY name ASC
        ", [$stationId]);
        
        return response()->json([
            'data' => $accounts
        ]);
    } catch (\Exception $e) {
        return response()->json(['error' => $e->getMessage()], 500);
    }
}
}
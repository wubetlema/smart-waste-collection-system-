<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Collection;
use App\Models\DisposalCenter;
use App\Models\WasteTransfer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WasteTransferController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $transfers = $this->filteredTransfers($request)->with([
            'collection.bin:id,bin_code,location_description',
            'disposalCenter:id,name,code',
            'collector:id,first_name,last_name',
        ])->latest('delivered_at')->paginate(100);

        return response()->json($transfers);
    }

    public function weightComparison(Request $request): JsonResponse
    {
        $query = $this->filteredTransfers($request)
            ->join('collections', 'collections.id', '=', 'waste_transfers.collection_id');
        $weight = 'COALESCE(waste_transfers.collection_weight_kg, collections.waste_weight_kg)';
        $totals = $query->selectRaw("COUNT(*) AS transfer_count,
            SUM(CASE WHEN {$weight} IS NULL THEN 1 ELSE 0 END) AS unknown_count,
            SUM(CASE WHEN {$weight} IS NOT NULL THEN {$weight} ELSE 0 END) AS collected_kg,
            SUM(CASE WHEN {$weight} IS NOT NULL THEN waste_transfers.weight_kg ELSE 0 END) AS comparable_delivered_kg,
            SUM(waste_transfers.weight_kg) AS delivered_kg")->first();
        $collected = (float) ($totals->collected_kg ?? 0);
        $comparableDelivered = (float) ($totals->comparable_delivered_kg ?? 0);

        return response()->json(['data' => [
            'transfer_count' => (int) ($totals->transfer_count ?? 0),
            'unknown_weight_count' => (int) ($totals->unknown_count ?? 0),
            'collected_kg' => round($collected, 2),
            'comparable_delivered_kg' => round($comparableDelivered, 2),
            'delivered_kg' => round((float) ($totals->delivered_kg ?? 0), 2),
            'difference_kg' => round($comparableDelivered - $collected, 2),
        ]]);
    }

    private function filteredTransfers(Request $request): Builder
    {
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', ...($request->filled('from') ? ['after_or_equal:from'] : [])],
            'center_id' => ['nullable', 'integer'],
            'collector_id' => ['nullable', 'integer'],
        ]);
        $query = WasteTransfer::query();
        if (! empty($data['from'])) {
            $query->whereDate('waste_transfers.delivered_at', '>=', $data['from']);
        }
        if (! empty($data['to'])) {
            $query->whereDate('waste_transfers.delivered_at', '<=', $data['to']);
        }
        if (! empty($data['center_id'])) {
            $query->where('waste_transfers.disposal_center_id', $data['center_id']);
        }
        if (! empty($data['collector_id'])) {
            $query->where('waste_transfers.collector_id', $data['collector_id']);
        }

        return $query;
    }

    public function eligibleCollections(Request $request): JsonResponse
    {
        $collections = Collection::where('collector_id', $request->user()->id)
            ->whereDoesntHave('transfer')
            ->with('bin:id,bin_code,location_description')
            ->latest('collected_at')
            ->paginate(100);

        return response()->json($collections);
    }

    public function collectorIndex(Request $request): JsonResponse
    {
        $transfers = WasteTransfer::where('collector_id', $request->user()->id)
            ->with(['collection.bin:id,bin_code,location_description', 'disposalCenter:id,name,code', 'collector:id,first_name,last_name'])
            ->latest('delivered_at')->paginate(100);

        return response()->json($transfers);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'collection_id' => ['required', 'integer', 'exists:collections,id'],
            'disposal_center_id' => ['required', 'integer', 'exists:disposal_centers,id'],
            'weight_kg' => ['required', 'numeric', 'gt:0', 'max:100000'],
            'confirm_over_capacity' => ['sometimes', 'boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $transfer = DB::transaction(function () use ($data, $request): WasteTransfer|JsonResponse {
                $collection = Collection::lockForUpdate()->findOrFail($data['collection_id']);
                if ($collection->collector_id !== $request->user()->id) {
                    abort(403, 'You can only deliver waste from your own collections.');
                }
                if (WasteTransfer::where('collection_id', $collection->id)->exists()) {
                    abort(409, 'This collection has already been delivered to a disposal center.');
                }

                $center = DisposalCenter::lockForUpdate()->findOrFail($data['disposal_center_id']);
                if ($center->status !== 'active') {
                    abort(422, 'The selected disposal center is inactive.');
                }

                // Capacity is lifetime received weight (the same basis exposed by
                // the disposal-center utilization metrics). Locking the center
                // prevents concurrent transfers bypassing this confirmation.
                $receivedKg = (float) $center->transfers()->sum('weight_kg');
                $incomingKg = (float) $data['weight_kg'];
                $capacityKg = $center->capacity_tons === null ? null : (float) $center->capacity_tons * 1000;
                $projectedKg = $receivedKg + $incomingKg;
                if ($capacityKg !== null && $projectedKg > $capacityKg && ! ($data['confirm_over_capacity'] ?? false)) {
                    return response()->json([
                        'code' => 'disposal_center_capacity_exceeded',
                        'message' => 'This delivery will exceed the disposal center’s configured capacity. Confirm to record it anyway.',
                        'capacity' => [
                            'capacity_kg' => round($capacityKg, 2),
                            'received_kg' => round($receivedKg, 2),
                            'incoming_kg' => round($incomingKg, 2),
                            'projected_kg' => round($projectedKg, 2),
                        ],
                    ], 409);
                }

                $collectionWeight = $collection->waste_weight_kg === null ? null : (float) $collection->waste_weight_kg;
                $weightDifference = $collectionWeight === null ? null : round($incomingKg - $collectionWeight, 2);
                $differencePercent = $collectionWeight > 0
                    ? round(abs((float) $weightDifference) / $collectionWeight * 100, 2)
                    : null;
                // Flag a mismatch only when it is both at least 1 kg and at
                // least 10% of the recorded collection weight.
                $hasSignificantDiscrepancy = $weightDifference !== null
                    && abs($weightDifference) >= 1
                    && $differencePercent >= 10;

                $transferData = $data;
                unset($transferData['confirm_over_capacity']);
                $transfer = WasteTransfer::create([
                    ...$transferData,
                    'collector_id' => $request->user()->id,
                    'delivered_at' => now(),
                    'collection_weight_kg' => $collectionWeight,
                    'weight_difference_kg' => $weightDifference,
                    'weight_difference_percent' => $differencePercent,
                    'has_weight_discrepancy' => $hasSignificantDiscrepancy,
                ]);
                AuditLog::record('waste_transfer.delivered', $transfer,
                    "Delivered collection {$collection->id} to {$center->name}.", [], $transfer->only([
                        'collection_id', 'disposal_center_id', 'collector_id', 'weight_kg', 'delivered_at',
                    ]));

                return $transfer;
            });
        } catch (UniqueConstraintViolationException) {
            return response()->json(['message' => 'This collection has already been delivered to a disposal center.'], 409);
        }

        if ($transfer instanceof JsonResponse) {
            return $transfer;
        }

        return response()->json([
            'message' => 'Waste delivery recorded.',
            'data' => $transfer->load(['collection.bin', 'disposalCenter', 'collector']),
        ], 201);
    }
}

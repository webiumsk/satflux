<?php

namespace App\Http\Controllers;

use App\Models\Store;
use App\Services\BtcPay\Exceptions\BtcPayException;
use App\Services\Tickets\TicketBookingPreviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class TicketBookingController extends Controller
{
    public function __construct(private TicketBookingPreviewService $booking) {}

    public function policy(Store $store, string $eventId): JsonResponse
    {
        try {
            $policy = $this->booking->policy($store, $eventId);

            return response()->json(['data' => $policy])->header('Cache-Control', 'no-store');
        } catch (BtcPayException $e) {
            return $this->failure($e);
        }
    }

    public function quote(Request $request, Store $store, string $eventId): JsonResponse
    {
        $data = $request->validate([
            'tickets' => ['required', 'array', 'list', 'min:1', 'max:100'],
            'tickets.*' => ['required', 'array:ticketTypeId,quantity'],
            'tickets.*.ticketTypeId' => ['required', 'string', 'max:128', 'distinct:strict'],
            'tickets.*.quantity' => ['required', 'integer', 'between:1,100'],
        ]);
        if (array_sum(array_column($data['tickets'], 'quantity')) > 100) {
            throw ValidationException::withMessages(['tickets' => 'Select up to 100 tickets in one order.']);
        }

        try {
            $quote = $this->booking->quote($store, $eventId, $data['tickets']);

            return response()->json(['data' => $quote])->header('Cache-Control', 'no-store');
        } catch (BtcPayException $e) {
            return $this->failure($e);
        }
    }

    private function failure(BtcPayException $exception): JsonResponse
    {
        [$status, $code] = match ($exception->getStatusCode()) {
            401, 403 => [403, 'booking_forbidden'],
            404 => match ($exception->getErrorCode()) {
                'event-not-found' => [404, 'booking_event_not_found'],
                null => [404, 'booking_unsupported'],
                default => [502, 'booking_provider_unavailable'],
            },
            422 => $exception->getErrorCode() === 'booking-unavailable'
                ? [422, 'booking_unavailable'] : [502, 'booking_provider_unavailable'],
            default => [502, 'booking_provider_unavailable'],
        };

        return response()->json(['code' => $code], $status)->header('Cache-Control', 'no-store');
    }
}

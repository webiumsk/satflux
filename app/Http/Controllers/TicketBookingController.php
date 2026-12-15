<?php

namespace App\Http\Controllers;

use App\Models\Store;
use App\Services\BtcPay\Exceptions\BtcPayException;
use App\Services\Tickets\TicketBookingEditorDocument;
use App\Services\Tickets\TicketBookingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use JsonException;
use UnexpectedValueException;

class TicketBookingController extends Controller
{
    public function __construct(private TicketBookingService $booking) {}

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

    public function editor(Store $store, string $eventId): JsonResponse
    {
        try {
            return response()->json(['data' => $this->booking->editor($store, $eventId)])->header('Cache-Control', 'no-store');
        } catch (BtcPayException $e) {
            return $this->failure($e);
        }
    }

    public function saveEditor(Request $request, Store $store, string $eventId): JsonResponse
    {
        return $this->submitDraft($request, $store, $eventId, false);
    }

    public function previewEditor(Request $request, Store $store, string $eventId): JsonResponse
    {
        return $this->submitDraft($request, $store, $eventId, true);
    }

    private function submitDraft(Request $request, Store $store, string $eventId, bool $preview): JsonResponse
    {
        try {
            if (! $request->isJson()) {
                throw new UnexpectedValueException('Expected a JSON booking editor document.');
            }
            $draft = TicketBookingEditorDocument::readRequest($request->getContent(), $preview);
            $result = $preview ? $this->booking->previewDraft($store, $eventId, $draft) : $this->booking->editor($store, $eventId, $draft);

            return response()->json(['data' => $result])->header('Cache-Control', 'no-store');
        } catch (JsonException|UnexpectedValueException) {
            return response()->json(['code' => 'booking_invalid'], 422)->header('Cache-Control', 'no-store');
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
            409 => $exception->getErrorCode() === 'BookingConflict'
                ? [409, 'booking_conflict'] : [502, 'booking_provider_unavailable'],
            422 => match ($exception->getErrorCode()) {
                'booking-unavailable', 'BookingUnavailable' => [422, 'booking_unavailable'],
                'BookingInvalid' => [422, 'booking_invalid'],
                'BookingPending' => [422, 'booking_pending'],
                'BookingLegacySales' => [422, 'booking_legacy_sales'],
                'BookingMappingInUse' => [422, 'booking_mapping_in_use'],
                'BookingInventoryInUse' => [422, 'booking_inventory_in_use'],
                'BookingSearchLimit' => [422, 'booking_search_limit'],
                'PreviewQuantities' => [422, 'preview_quantities'],
                'PreviewCapacity' => [422, 'preview_capacity'],
                'PreviewInactive' => [422, 'preview_inactive'],
                default => [502, 'booking_provider_unavailable'],
            },
            default => [502, 'booking_provider_unavailable'],
        };

        return response()->json(['code' => $code], $status)->header('Cache-Control', 'no-store');
    }
}

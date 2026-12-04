<?php

namespace App\Services\Tickets;

use App\Models\Store;
use App\Models\User;
use App\Services\BtcPay\BtcPayClient;
use App\Services\BtcPay\Exceptions\BtcPayException;
use Illuminate\Support\Arr;

class TicketBookingPreviewService
{
    public function __construct(private BtcPayClient $client) {}

    public function policy(Store $store, string $eventId): array
    {
        $response = $this->request($store, $eventId);
        if (! is_bool($response['enabled'] ?? null) || ! is_array($response['typeSummaries'] ?? null)) {
            throw $this->invalidResponse();
        }

        $summaries = [];
        foreach ($response['typeSummaries'] as $id => $summary) {
            if (! is_array($summary) || strlen((string) $id) > 128 || (string) $id === ''
                || ! in_array($summary['role'] ?? null, ['standard', 'adult', 'child'], true)
                || ! is_int($summary['freeChildren'] ?? null) || $summary['freeChildren'] < 0
                || ! is_bool($summary['perAdult'] ?? null) || ! is_bool($summary['includeLodging'] ?? null)
                || ! is_int($summary['available'] ?? null) || $summary['available'] < 0
                || ! $this->isAmount($summary['basePrice'] ?? null) || ! $this->isAmount($summary['lodgingPrice'] ?? null)) {
                throw $this->invalidResponse();
            }
            $fields = Arr::only($summary, ['role', 'freeChildren', 'perAdult', 'includeLodging', 'available', 'basePrice', 'lodgingPrice']);
            foreach (['groupName', 'poolName', 'startNight', 'endNightExclusive'] as $field) {
                $value = $summary[$field] ?? null;
                if ($value !== null && ! is_string($value)) {
                    throw $this->invalidResponse();
                }
                $fields[$field] = $value;
            }
            $start = $fields['startNight'];
            $end = $fields['endNightExclusive'];
            if (($start === null) !== ($end === null) || ($start !== null &&
                (! $this->isCivilDate($start) || ! $this->isCivilDate($end) || $start >= $end))) {
                throw $this->invalidResponse();
            }
            $fields['maxAge'] = $summary['maxAge'] ?? null;
            $fields['poolKind'] = $summary['poolKind'] ?? null;
            if (($fields['maxAge'] !== null && (! is_int($fields['maxAge']) || $fields['maxAge'] < 0 || $fields['maxAge'] > 120))
                || ! in_array($fields['poolKind'], [null, 'beds', 'room'], true)) {
                throw $this->invalidResponse();
            }
            $summaries[$id] = $fields;
        }

        return ['version' => 1, 'enabled' => $response['enabled'], 'currency' => $response['currency'], 'typeSummaries' => (object) $summaries];
    }

    public function quote(Store $store, string $eventId, array $tickets): array
    {
        $tickets = array_map(fn ($ticket) => ['ticketTypeId' => $ticket['ticketTypeId'], 'quantity' => (int) $ticket['quantity']], $tickets);
        $response = $this->request($store, $eventId, $tickets);
        $expected = array_column($tickets, 'quantity', 'ticketTypeId');
        if (! $this->isAmount($response['total'] ?? null) || ! is_string($response['totalText'] ?? null)
            || ! is_numeric($response['totalText']) || (float) $response['totalText'] !== (float) $response['total']
            || ! is_array($response['lines'] ?? null) || ! array_is_list($response['lines']) || count($response['lines']) !== count($expected)) {
            throw $this->invalidResponse();
        }
        $lines = [];
        foreach ($response['lines'] as $line) {
            $id = $line['ticketTypeId'] ?? null;
            if (! is_string($id) || ! isset($expected[$id]) || $expected[$id] !== ($line['quantity'] ?? null)
                || ! $this->isAmount($line['total'] ?? null) || ! $this->isAmount($line['discount'] ?? null)
                || ! is_int($line['discountedQuantity'] ?? null) || ! is_int($line['freeQuantity'] ?? null)
                || $line['freeQuantity'] < 0 || $line['freeQuantity'] > $line['discountedQuantity'] || $line['discountedQuantity'] > $expected[$id]) {
                throw $this->invalidResponse();
            }
            unset($expected[$id]);
            $lines[] = Arr::only($line, ['ticketTypeId', 'quantity', 'total', 'discount', 'discountedQuantity', 'freeQuantity']);
        }

        return Arr::only($response, ['currency', 'total', 'totalText']) + ['lines' => $lines];
    }

    /** Fetch the saved policy or request a read-only quote using the store owner's credentials. */
    private function request(Store $store, string $eventId, ?array $tickets = null): array
    {
        /** @var User $owner */
        $owner = $store->user;
        $key = $owner->getBtcPayApiKeyOrFail();
        $path = '/api/v1/stores/'.rawurlencode($store->btcpay_store_id).'/satflux-tickets/events/'.rawurlencode($eventId);
        $response = $this->client->withUserKey($key, fn () => $tickets === null
            ? $this->client->get($path.'/booking-policy')
            : $this->client->post($path.'/booking-quote', ['tickets' => $tickets], false));
        if (($response['version'] ?? null) !== 1 || ! is_string($response['currency'] ?? null) || trim($response['currency']) === '') {
            throw $this->invalidResponse();
        }

        return $response;
    }

    private function isCivilDate(string $value): bool
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $parts) === 1
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    }

    private function isAmount(mixed $value): bool
    {
        return (is_float($value) || is_int($value)) && is_finite($value) && $value >= 0;
    }

    private function invalidResponse(): BtcPayException
    {
        return new BtcPayException('BTCPay returned an invalid ticket booking response.');
    }
}

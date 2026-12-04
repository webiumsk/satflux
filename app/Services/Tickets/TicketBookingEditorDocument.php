<?php

namespace App\Services\Tickets;

use Illuminate\Support\Arr;
use stdClass;
use UnexpectedValueException;

/** Project the editable Greenfield document without forwarding store, order or checkout metadata. */
final class TicketBookingEditorDocument
{
    private const DRAFT_FIELDS = ['enabled', 'revision', 'groups', 'pools', 'offers'];

    public static function readRequest(string $json, bool $preview): array
    {
        self::check(strlen($json) <= 524288);
        // Keep JSON objects distinct from lists, including {} versus [], on full replacements.
        $payload = json_decode($json, false, 32, JSON_THROW_ON_ERROR);
        $data = self::fields($payload, $preview ? [...self::DRAFT_FIELDS, 'tickets'] : self::DRAFT_FIELDS, true);
        $draft = self::draft($data, true);
        if ($preview) {
            $tickets = self::rows($data['tickets'], 100, static function ($item) {
                $ticket = self::fields($item, ['ticketTypeId', 'quantity'], true);
                self::check(self::id($ticket['ticketTypeId']) && self::integer($ticket['quantity'], 1, 10));

                return $ticket;
            });
            self::check($tickets !== [] && self::unique($tickets, 'ticketTypeId') && array_sum(array_column($tickets, 'quantity')) <= 100);
            $draft['tickets'] = $tickets;
        }

        return $draft;
    }

    public static function readResponse(stdClass $document): array
    {
        $data = self::fields($document, [...self::DRAFT_FIELDS, 'version', 'currency', 'ticketTypes']);
        $draft = self::draft($data, false);
        self::check(($data['version'] ?? null) === 1 && is_string($data['currency'] ?? null) && trim($data['currency']) !== '');
        $types = self::rows($data['ticketTypes'] ?? null, 200, static function ($item) {
            $type = self::fields($item, ['id', 'name', 'price', 'active']);
            self::check(self::id($type['id']) && is_string($type['name']) && self::amount($type['price']) && is_bool($type['active']));

            return $type;
        });
        $ticketIds = array_column($types, 'id');
        $offerIds = array_column($draft['offers'], 'ticketTypeId');
        self::check(self::unique($types, 'id') && count($ticketIds) === count($offerIds) && array_diff($ticketIds, $offerIds) === []);

        return ['version' => 1, 'currency' => $data['currency'], 'ticketTypes' => $types] + $draft;
    }

    private static function draft(array $data, bool $writing): array
    {
        self::check(is_bool($data['enabled']) && is_string($data['revision']) && preg_match('/^[A-Fa-f0-9]{64}$/D', $data['revision']) === 1);
        $data['groups'] = self::rows($data['groups'], 64, static function ($item) use ($writing) {
            $group = self::fields($item, ['id', 'name', 'arrival', 'departure', 'freeChildren', 'perAdult', 'includeLodging'], $writing);
            self::check(self::id($group['id']) && self::name($group['name']) && self::integer($group['freeChildren'], 0, 100)
                && is_bool($group['perAdult']) && is_bool($group['includeLodging']));
            if ($group['arrival'] !== null || $group['departure'] !== null) {
                self::check(self::civilDate($group['arrival']) && self::civilDate($group['departure']) && $group['arrival'] < $group['departure']);
            }

            return $group;
        });
        $data['pools'] = self::rows($data['pools'], 64, static function ($item) use ($writing) {
            $pool = self::fields($item, ['id', 'name', 'kind', 'units'], $writing);
            self::check(self::id($pool['id']) && self::name($pool['name']) && in_array($pool['kind'], ['beds', 'room'], true));
            $pool['units'] = self::rows($pool['units'], 500, static function ($item) use ($writing) {
                $unit = self::fields($item, ['id', 'capacity'], $writing);
                self::check(self::id($unit['id']) && self::integer($unit['capacity'], 1, 1000));

                return $unit;
            });
            self::check(self::unique($pool['units'], 'id'));

            return $pool;
        });
        $data['offers'] = self::rows($data['offers'], 200, static function ($item) use ($writing) {
            $offer = self::fields($item, ['ticketTypeId', 'groupId', 'role', 'maxAge', 'poolId', 'lodgingPrice'], $writing);
            self::check(self::id($offer['ticketTypeId']) && ($offer['groupId'] === null || self::id($offer['groupId']))
                && ($offer['poolId'] === null || self::id($offer['poolId']))
                && in_array($offer['role'], ['standard', 'adult', 'child'], true)
                && ($offer['maxAge'] === null || self::integer($offer['maxAge'], 0, 120))
                && self::lodgingPrice($offer['lodgingPrice']));

            return $offer;
        });
        self::check(self::unique($data['groups'], 'id') && self::unique($data['pools'], 'id') && self::unique($data['offers'], 'ticketTypeId'));

        return Arr::only($data, self::DRAFT_FIELDS);
    }

    private static function fields(mixed $value, array $keys, bool $writing = false): array
    {
        self::check($value instanceof stdClass);
        $value = get_object_vars($value);
        if ($writing) {
            self::check(array_diff(array_keys($value), $keys) === []);
        }
        self::check(array_diff($keys, array_keys($value)) === []);

        return Arr::only($value, $keys);
    }

    private static function rows(mixed $list, int $maximum, callable $project): array
    {
        self::check(is_array($list) && array_is_list($list) && count($list) <= $maximum);

        return array_map($project, $list);
    }

    private static function unique(array $rows, string $key): bool
    {
        return count(array_unique(array_column($rows, $key))) === count($rows);
    }

    private static function id(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[A-Za-z0-9._-]{1,128}$/D', $value) === 1;
    }

    private static function name(mixed $value): bool
    {
        return is_string($value) && trim($value) !== '' && mb_strlen($value) <= 128 && ! preg_match('/\p{Cc}/u', $value);
    }

    private static function civilDate(mixed $value): bool
    {
        return is_string($value) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $parts) === 1
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    }

    /** Compare the bounded decimal without converting money to a binary floating-point value. */
    private static function lodgingPrice(mixed $value): bool
    {
        return is_string($value) && preg_match('/^(?:(?:0|[1-9][0-9]{0,8})(?:\.[0-9]{1,28})?|1000000000(?:\.0{1,28})?)$/D', $value) === 1;
    }

    private static function amount(mixed $value): bool
    {
        return (is_int($value) || is_float($value)) && is_finite($value) && $value >= 0;
    }

    private static function integer(mixed $value, int $min, int $max): bool
    {
        return is_int($value) && $min <= $value && $value <= $max;
    }

    private static function check(bool $valid): void
    {
        if (! $valid) {
            throw new UnexpectedValueException('Invalid booking editor document.');
        }
    }
}

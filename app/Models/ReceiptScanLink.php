<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Support\Carbon;

/**
 * Lets a phone add scanned receipts for a user, without signing in. The token is only in the QR code.
 *
 * @property string $id
 * @property int $user_id
 * @property string $token_hash
 * @property Carbon $expires_at
 * @property Carbon $created_at
 */
class ReceiptScanLink extends Model
{
    use HasUuids, Prunable;

    /** Every added receipt starts this time again, up to the limit below. */
    public const MINUTES = 60;

    public const MAX_HOURS = 12;

    protected $fillable = ['user_id', 'token_hash', 'expires_at'];

    protected $hidden = ['token_hash'];

    protected $casts = ['expires_at' => 'datetime'];

    /** Without local-first invoicing the page that takes the receipts over is closed, so none may be sent. */
    public static function enabled(): bool
    {
        return config('invoicing.local_first') && config('invoicing.receipt_scan_phone');
    }

    /**
     * Links that accept receipts now; none while phone scanning is switched off.
     *
     * @return Builder<self>
     */
    public static function active(): Builder
    {
        return self::query()->where('expires_at', '>', now())->unless(self::enabled(), fn (Builder $none) => $none->whereKey([]));
    }

    /** @return Builder<self> */
    public static function activeFor(string $token): Builder
    {
        return self::active()->where('token_hash', hash('sha256', $token));
    }

    public function extend(): void
    {
        $this->update(['expires_at' => now()->addMinutes(self::MINUTES)->min($this->created_at->copy()->addHours(self::MAX_HOURS))]);
    }

    /**
     * Only links that expired a while ago: an upload may be extending one that expires at this moment.
     *
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        return self::query()->where('expires_at', '<', now()->subHour());
    }
}

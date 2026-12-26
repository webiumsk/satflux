<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Support\Carbon;

/**
 * A receipt sent by a phone, sealed to a key that only the user's browser derives from the recovery phrase.
 *
 * @property int $id
 * @property int $user_id
 * @property string|null $link_id
 * @property string $client_id
 * @property array{v: int, epkB64: string, ivB64: string, ctB64: string} $sealed
 * @property int $size
 * @property Carbon $created_at
 */
class ReceiptScanItem extends Model
{
    use Prunable;

    public const UPDATED_AT = null;

    public const KEEP_DAYS = 7;

    protected $fillable = ['user_id', 'link_id', 'client_id', 'sealed', 'size'];

    protected $casts = ['sealed' => 'array'];

    /**
     * Receipts not taken over yet; a taken one leaves an empty row.
     *
     * @return Builder<self>
     */
    public static function waitingFor(int|string|null $userId): Builder
    {
        return self::query()->where('user_id', $userId)->where('size', '>', 0);
    }

    /** @return Builder<self> */
    public function prunable(): Builder
    {
        return self::query()->where('created_at', '<', now()->subDays(self::KEEP_DAYS));
    }
}

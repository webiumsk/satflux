<?php

namespace App\Http\Controllers\Invoicing;

use App\Http\Controllers\Controller;
use App\Models\ReceiptScanItem;
use App\Models\ReceiptScanLink;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Hands receipts scanned by a phone over to the computer that shows the QR code.
 *
 * The phone has no account: it proves itself by the token from the QR code and can only add items. The server
 * stores ciphertext and learns neither the receipts nor the company they belong to.
 */
class ReceiptScanInboxController extends Controller
{
    private const TOKEN_HEADER = 'X-Receipt-Scan-Token';

    private const PAGE = 10;

    private const MAX_ITEMS = 300;

    private const MAX_BYTES = 60 * 1024 * 1024;

    /** Computer: a new link replaces the previous one, so an old QR code stops working. */
    public function openLink(Request $request): JsonResponse
    {
        abort_unless((bool) config('invoicing.receipt_scan_phone'), 503, 'receipt_scan_phone_off');
        /** @var User $user */
        $user = $request->user();
        $token = Str::random(40);
        $link = DB::transaction(function () use ($user, $token): ReceiptScanLink {
            // Two tabs opening a link at once must not leave both of them working. A plain FOR UPDATE could deadlock with
            // an upload, which holds the link while the foreign key of its item asks for the user row.
            User::query()->whereKey($user->id)->lock('for no key update')->firstOrFail();
            ReceiptScanLink::query()->where('user_id', $user->id)->delete();

            return ReceiptScanLink::create([
                'user_id' => $user->id,
                'token_hash' => hash('sha256', $token),
                'expires_at' => now()->addMinutes(ReceiptScanLink::MINUTES),
            ]);
        });

        return response()->json(['data' => ['id' => $link->id, 'token' => $token, 'expires_at' => $link->expires_at->toIso8601String()]], 201);
    }

    /**
     * Computer: stop accepting receipts through the shown link, not through one that replaced it in the meantime.
     * Those already sent stay until they are taken over.
     */
    public function closeLink(Request $request, string $link): Response
    {
        ReceiptScanLink::query()->where('user_id', $request->user()?->getAuthIdentifier())->whereKey($link)->delete();

        return response()->noContent();
    }

    /** Computer: receipts waiting after the given one, the oldest first. */
    public function items(Request $request): JsonResponse
    {
        $data = $request->validate(['after' => ['nullable', 'integer', 'min:0']]);
        $userId = $request->user()?->getAuthIdentifier();
        $items = ReceiptScanItem::waitingFor($userId)->where('id', '>', (int) ($data['after'] ?? 0))
            ->orderBy('id')->limit(self::PAGE + 1)->get(['id', 'link_id', 'sealed']);

        return response()->json([
            'data' => $items->take(self::PAGE)->map(fn (ReceiptScanItem $item): array => ['id' => $item->id, 'link' => $item->link_id, 'sealed' => $item->sealed])->values(),
            'more' => $items->count() > self::PAGE,
            'link' => ReceiptScanLink::active()->where('user_id', $userId)->value('id'),
        ])->header('Cache-Control', 'no-store');
    }

    /**
     * Computer: the receipt was added to expenses or removed by the user. The emptied row remembers the id until it is
     * pruned, because a phone that missed the answer may still repeat the upload.
     */
    public function deleteItem(Request $request, int $item): Response
    {
        ReceiptScanItem::query()->where('user_id', $request->user()?->getAuthIdentifier())->whereKey($item)
            ->update(['sealed' => '[]', 'size' => 0]);

        return response()->noContent();
    }

    /** Phone: whether the scanned QR code still works. */
    public function link(Request $request): Response
    {
        abort_unless(ReceiptScanLink::activeFor($this->token($request))->exists(), 410, 'receipt_scan_link_expired');

        return response()->noContent();
    }

    /** Phone: add one receipt. The id chosen by the phone makes a repeated request harmless. */
    public function addItem(Request $request): Response
    {
        $token = $this->token($request);
        abort_unless(ReceiptScanLink::activeFor($token)->exists(), 410, 'receipt_scan_link_expired');
        $data = $request->validate([
            'id' => ['required', 'uuid'],
            'sealed' => ['required', 'array:v,epkB64,ivB64,ctB64'],
            'sealed.v' => ['required', 'integer', 'in:1'],
            'sealed.epkB64' => ['required', 'string', 'max:64'],
            'sealed.ivB64' => ['required', 'string', 'max:32'],
            'sealed.ctB64' => ['required', 'string', 'max:1500000'],
        ]);

        DB::transaction(function () use ($token, $data): void {
            // The lock keeps the ids in the order in which the computer can see them.
            $link = ReceiptScanLink::activeFor($token)->lockForUpdate()->first();
            abort_if($link === null, 410, 'receipt_scan_link_expired');
            if (ReceiptScanItem::query()->where('user_id', $link->user_id)->where('client_id', $data['id'])->exists()) {
                return;
            }
            $waiting = ReceiptScanItem::waitingFor($link->user_id);
            $size = strlen($data['sealed']['ctB64']);
            abort_if((clone $waiting)->count() >= self::MAX_ITEMS || (int) (clone $waiting)->sum('size') + $size > self::MAX_BYTES,
                409, 'receipt_scan_inbox_full');
            ReceiptScanItem::create(['user_id' => $link->user_id, 'link_id' => $link->id, 'client_id' => $data['id'], 'sealed' => $data['sealed'], 'size' => $size]);
            $link->extend();
        });

        return response()->noContent(201);
    }

    private function token(Request $request): string
    {
        return (string) $request->header(self::TOKEN_HEADER);
    }
}

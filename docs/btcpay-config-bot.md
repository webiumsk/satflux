# BTCPay Config Bot

The privileged browser bot handles Aqua/Boltz descriptors only. Blink, Blitz, Flash, Lightning addresses, and NWC use store-authorized merchant APIs. The bot refuses these wallet types and the poller excludes them. See [2.4.5 implementation and deployment](BTCPAY_2_4_5_IMPLEMENTATION.md).

For Aqua/Boltz, the bot:

1. Reveals the connection secret (and type) from the panel API (support auth)
2. Logs into BTCPay and configures Lightning according to connection type:
   - **Aqua (Boltz)**: Configure Boltz → Continue → Import a wallet → Enter core descriptor → fill Wallet Name + Core descriptor → Import
3. Marks the connection as connected in the panel

## Recommended: Run on host (poller)

**Run the bot on the host**, not in Docker. This avoids Docker network and permission issues.

### Setup

1. **Node.js 18+** on the host (not only in Docker)
2. **Install dependencies** (on host):

```bash
cd scripts/btcpay-config-bot
npm install
```

`npm install` pulls Playwright’s Chromium build, but **Chromium still needs host OS libraries**. On a minimal VPS/Docker-host image, the browser may fail immediately with errors like **`libnspr4.so: cannot open shared object file`** (exit code 127).

### Panel account and API token

The bot signs in to the panel with a Sanctum personal access token named `btcpay-config-bot`. Treat that token like a password:

- **Give the bot account the `support` role, not `admin`.** It only calls `/api/support/wallet-connections/*`. The admin API (`/api/admin/*`) refuses personal access tokens altogether, so a leaked token can never manage users or roles.
- **Issue the token with the command, never by hand:**

  ```bash
  docker exec -it satflux_php_standalone php artisan user:set-role bot@example.com support
  docker exec -it satflux_php_standalone php artisan bot:issue-token bot@example.com --days=90
  ```

  The command prints the new token once and sets its expiry. Put it straight into `PANEL_BOT_TOKEN` in the bot environment and restart the poller.

  It revokes only that account's own tokens named `btcpay-config-bot`. A token with any other name, or one that belongs to another account, is left untouched and stays valid - that keeps unrelated integrations working, and it means such a token has to be revoked on its own (next point).
- **Revoke a legacy or leaked token by its id.** The System Health `tokens` check lists every problem token as `name #id`. Check which account and name the id belongs to, then delete exactly that row:

  ```bash
  docker exec -it satflux_php_standalone php artisan tinker --execute='Laravel\Sanctum\PersonalAccessToken::whereKey(<id>)->get(["id", "name", "tokenable_id", "expires_at"])->dump();'
  docker exec -it satflux_php_standalone php artisan tinker --execute='Laravel\Sanctum\PersonalAccessToken::whereKey(<id>)->delete();'
  ```

  When a token has leaked, revoke that id first and only then issue the replacement - do not rely on `bot:issue-token` to have removed it.
- **Never write a real token into documentation, an issue, a commit or a chat.** This repository is public and Git history is permanent - a token that was ever committed must be rotated, removing the file is not enough.
- **Rotate before expiry.** The admin System Health page has a `tokens` check that fails when any API token has no expiry, has expired, or expires within 14 days. An expired token makes the bot stop configuring wallets.

**Password protection of reveals depends on the account type.** The bot itself always sends `PANEL_BOT_PASSWORD` with a reveal request and refuses to start without it, and the panel checks any password it is sent - a wrong one is rejected for every account. What differs is a request that sends **no** password: it is refused for an account that signs in with a password, but accepted for an account that has enrolled a recovery phrase (`canUsePasswordLogin()` returns false), because that account has no password to ask for. For such an account, anyone holding the token can read wallet secrets by leaving the password out. Use a password-login account for the bot whenever the password is meant to be a second factor next to the token; `bot:issue-token` prints a warning when the account is not one.

### Lightning wallet recovery

A rejected replacement keeps the previous local wallet. A lost response creates a durable hold until `btcpay:reconcile-wallet-updates` confirms the desired configuration. Seeing the previous configuration after a timeout does not release the hold; an operator must first verify that no write remains in flight and explicitly use `--store=LOCAL_ID --confirm-rejected`. Do not use the browser bot to bypass an API rejection.

### Run poller (continuous)

```bash
cd scripts/btcpay-config-bot
npm run poll
```

Polls every 2 minutes for **`pending`** wallet connections (`GET .../support/wallet-connections?status=pending`) and configures each. Status `needs_support` is for manual handling; the poller does not fetch it.

Options:

```bash
npm run poll:once       # run once and exit
node poll.js --interval 60   # poll every 60 seconds
```

### Run for one connection (testing)

```bash
cd scripts/btcpay-config-bot
node index.js <connection_uuid>
```

### Cron (optional)

Cron uses a minimal `PATH`; `node` may not resolve to the same binary as in your login shell. Use the full path from `command -v node` on the server (often `/usr/bin/node` after a system Node install).

```cron
*/2 * * * * cd /path/to/satflux/scripts/btcpay-config-bot && /usr/bin/node poll.js --once >> /tmp/btcpay-bot.log 2>&1
```

Ensure **`npm install`** has been run in `scripts/btcpay-config-bot` on that host. The bot reads `/path/to/satflux/.env` plus `.env.production` and **`.env.standalone`** at the project root-not only files inside Docker.

## Alternative: Laravel job (Docker)

If you prefer the Laravel job in Docker:

1. Set `BTCPAY_BOT_USE_JOB=true` in `.env`
2. Set `BTCPAY_BOT_PANEL_URL` so the container can reach the panel (e.g. `http://nginx:80` or `http://172.17.0.1:8080`)
3. Run queue worker: `docker compose exec php php artisan queue:work --queue=btcpay-config`

The poller on host is simpler and avoids Docker networking.

## Logging

- **stdout** - JSON lines
- **Log file** - `BTCPAY_BOT_LOG_FILE` or `/tmp/btcpay-config-bot.log`

If you redirect cron output to another file (e.g. `/tmp/btcpay-bot.log`), shell errors and bot JSON may appear there in addition to the logger file above.

## BTCPay UI assumptions

- No 2FA, no CAPTCHA
- **Blink**: Lightning setup page has "Use custom node" tab; bot fills `#ConnectionString` and clicks Save
- **Aqua/Bull (Boltz)**: When the merchant has a BTCPay API key, Satflux first tries the Boltz plugin **Greenfield API** (`POST .../boltz/wallets` with `coreDescriptor`, then `POST .../boltz/setup`). If that succeeds, the connection is marked `connected` and Playwright is skipped.
- **Aqua/Bull (Boltz) fallback**: Lightning setup → Configure Boltz → wizard (Standalone → Continue → Import wallet → Enter core descriptor). Descriptors with a `#checksum` suffix are stripped before import (Bull Bitcoin and BTCPay plugin v2.3+).

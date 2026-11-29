# Klasmeyt Reverb integration

## Architecture and delivery contract

The existing Laravel 11 / PHP 8.2 application remains the source of truth. Browser
clients use React, Inertia, Laravel Echo, and Pusher JS. The shared-hosting app sends
signed HTTPS broadcasts to the existing VPS at `ws-klasmeyt.agrify-connect.com:443`.
Nginx terminates TLS and forwards to the existing Reverb listener at
`127.0.0.1:8080`. Do not start Reverb on shared hosting.

All application events use `ShouldBroadcastNow`; these broadcasts do not need a
queue worker or Redis. The safe dispatcher waits for the outermost database
transaction to commit, discards callbacks on rollback, and logs transport failures
without exception messages, credentials, or message bodies. HTTP operations remain
successful when broadcast delivery fails. There is no durable WebSocket replay;
HTTP resynchronization restores current state after reconnect or a visible-tab /
online transition. Existing unrelated queued jobs retain their current behavior.

## Authentication and channels

| Endpoint | Client | Requirements |
| --- | --- | --- |
| POST `/broadcasting/auth` | Browser | Web session, active account, custom session validity, CSRF token |
| POST `/api/broadcasting/auth` | Future Flutter client | Sanctum bearer access token and active account |

Both endpoints are limited to 120 requests per minute per authenticated user.
Body: `socket_id` (for example `123.456`) and `channel_name` (the full
`private-...` wire name). Authorized requests return Pusher's signed `auth` value.
The App Secret never goes to clients. Authentication failures return 401;
account/channel denial returns 403; invalid input returns 422; CSRF failure returns
419; throttling returns 429. HTTP GET is not supported for authorization.

| Logical channel (Echo `private()` argument) | Authorized subscriber |
| --- | --- |
| `App.Models.User.{id}` | That active user only |
| `shop-conversation.{id}` | Customer owning the conversation, assigned vendor, matching Agrivet owner-manager, or matching farm owner-manager |
| `shop.{id}` | Assigned vendor or matching Agrivet owner-manager |
| `farm.{id}` | Matching farm owner-manager |

IDs must be positive integers. Missing organizations never match each other.
Admin roles do not receive an implicit bypass. Channel rules load through the
service provider, including when HTTP routes are cached. No private business data
uses public channels.

## Event contract and Flutter preparation

Listen with a leading dot in Echo, for example `.shop.message.sent`. Native
Pusher-protocol clients listen to the wire event name without that dot.

- `shop.message.sent`: existing explicit payload with `conversation_id`, nullable
  `shop_id` / `farm_id`, `last_seen`, `read_cursors`, `message`, and `preview`.
  The message has a stable `id`, `type`, `sender_user_id`, `sender_role`, `sent_by`,
  display time/date fields, and ISO `created_at`. Type-specific fields remain
  `body`, image URLs and caption, file metadata/URL, product snapshot, or order
  update products/total. Existing consumers remain compatible.
- `shop.conversation.read`: existing `conversation_id`, nullable `shop_id` /
  `farm_id`, `reader_user_id`, `reader_role`, ISO `last_read_at`, and `last_seen`.
- `notifications.changed`: `user_id`, nullable `notification_id`, `change`, and
  ISO `occurred_at`. Changes are `created`, `updated`, `deleted`, `bulk_read`, or
  `clear_read`. Notification bodies and payment data are intentionally omitted.

Chat events retain the existing conversation, recipient-user, shop, and farm
private destinations. Notification events use only the recipient's private user
channel. The database notification schema and existing API response shapes are
unchanged. Individual model changes use an observer; bulk notification controller
operations publish explicitly because query-builder writes bypass observers.

For Flutter:

1. Connect with the existing public App Key to `wss://ws-klasmeyt.agrify-connect.com`
   using a Pusher-protocol-compatible client. Do not embed the App Secret.
2. Send the socket ID and full private channel name to the main application's
   `/api/broadcasting/auth` endpoint with `Authorization: Bearer <access-token>`.
   Authentication belongs on the main app, not the WebSocket server.
3. Use the existing refresh-token flow when an access token expires. Retry once
   with a refreshed token; logout if refresh fails. Do not retry forbidden channels.
4. Reauthorize on reconnect. Fetch `/api/messages`, `/api/messages/{id}`,
   `/api/messages/unread-count`, `/api/notifications`, and/or
   `/api/notifications/unread-count` as appropriate. Deduplicate messages by ID;
   do not assume transport delivery order or replay.
5. Disconnect and discard subscriptions on logout/account change. For native
   clients, configure the WebSocket Origin header to an approved application
   origin supported by the chosen library. The deployed Reverb origin policy
   must be tested with that library; native clients are not authorized by Origin.
   Flutter Web sends its actual browser origin, which must be allowlisted.

No Flutter source changes were made: this checkout contains mobile documentation,
not the mobile application source.

## Browser lifecycle and failure behavior

Echo is created only for authenticated users after Axios setup. HTTPS settings
enable secure WebSocket transport only. Missing/invalid public connection settings
disable realtime with a diagnostic warning while HTTP continues to work.

The shared client owns channel subscriptions. Each hook removes only its own
callbacks, and a channel is left when its last consumer leaves. Account changes
disconnect the previous transport. Stale authorization responses cannot affect a
new identity. Pusher handles connection retries. Successful subscriptions and
online/visible-tab transitions refresh affected Inertia props, coalesced over
400 ms. Network/429/5xx authorization failures get up to three subscription retries
after 1, 4, and 10 seconds; retry timers are cleared on teardown. Failed
authorizations may also be retried on returning online/visible;
403-denied channels are excluded until the client identity is reset or reloaded.
401/419 and inactive-account auth failures disconnect and route to login.
The existing session checker also disconnects on detected session loss.

Refreshes preserve scroll/state, serialize concurrent changes, and cancel stale
requests during navigation. Existing message-ID deduplication and read-receipt
logic remain in place. Existing header notification data now covers authenticated
roles using the shared dashboard header, rather than admins alone.

Private channel authorization is checked when subscribing, not on every outbound
event. Token expiry/revocation or permission changes do not forcibly terminate
already-connected malicious clients. Browser logout/session-loss cleanup is not a
server-side revocation guarantee. Immediate forced socket termination requires a
separate authenticated-connection/revocation design. Origin filtering does not
replace authorization, and non-browser clients can forge Origin headers.

## Deployment: shared-hosting application (manual)

No deployment, secret rotation, or VPS changes were performed by this implementation.

1. Back up the current release and configuration securely. Do not commit `.env`.
   Keep any pre-existing asset changes separate from this source change.
2. Keep Laravel/PHP/dependencies at the existing versions. Do not run Reverb's
   installer or update Tinker/PsySH. No new migration is required.
3. In the appropriate environment, retain the existing credential variables and
   configure the connection below. Remove duplicate broadcasting declarations.
   Verify the application's own HTTPS `APP_URL` and secure session-cookie settings.

   ```dotenv
   BROADCAST_CONNECTION=reverb
   REVERB_HOST=ws-klasmeyt.agrify-connect.com
   REVERB_PORT=443
   REVERB_SCHEME=https
   VITE_REVERB_APP_KEY="${REVERB_APP_KEY}"
   VITE_REVERB_HOST="${REVERB_HOST}"
   VITE_REVERB_PORT="${REVERB_PORT}"
   VITE_REVERB_SCHEME="${REVERB_SCHEME}"
   ```

4. Build with the target environment's public settings using `npm ci` and
   `npm run build` on the build machine. Deploy the complete generated
   `public/build` directory and matching manifest together. `VITE_*` values are
   compiled into assets. Never define `VITE_REVERB_APP_SECRET`.
5. Deploy source and assets together. From the shared-hosting application directory
   (`staging-klasmeyt` for staging), run `php artisan config:cache`. If route caching
   is used, rebuild it with `php artisan route:cache`. Verify
   `php artisan route:list --path=broadcasting -v` shows exactly the two POST routes
   with their respective middleware. Do not run database reset/migration commands.
6. Test staging before production using the acceptance checklist below. Keep
   `BROADCAST_CONNECT_TIMEOUT=2` and `BROADCAST_TIMEOUT=5` unless measured hosting
   limits justify different values; delivery is synchronous and adds request time.

For local development, use the desired local endpoint settings and rebuild Vite.
Do not add localhost to the hosted VPS allowlist unless that access is approved.

## Outstanding VPS tasks (separate approval required)

All four items remain pending verification. The repository configuration does not
establish the state of `/var/www/reverb` on the VPS.

### Rotate the exposed App Secret

Generate a new strong secret through a secure administrative channel. Keep the App
ID and public App Key unchanged. Coordinate a brief maintenance window: update
`REVERB_APP_SECRET` in both servers' protected environment files, rebuild each
configuration cache, then restart the long-running Reverb process through its
existing Supervisor service or `php artisan reverb:restart` with Supervisor managing
the replacement. Do not paste secrets into chat, logs, shell history, or Git.
Verify new private authorization and server-to-server broadcasts. The exposed
secret must not be restored as a rollback strategy.

### Restrict origins on the actual VPS

Apply the environment-driven `allowed_origins` configuration from this change (or
the equivalent explicit array) to `/var/www/reverb/config/reverb.php`, then set:

```dotenv
REVERB_ALLOWED_ORIGINS=dev-klasmeyt.agrify-connect.com,staging-klasmeyt.agrify-connect.com,klasmeyt.agrify-connect.com
```

These are browser source hostnames; `ws-klasmeyt.agrify-connect.com` is the
destination and is not added unless it also serves an authorized frontend. Reverb
1.11 matches Origin hostnames rather than full URLs, schemes, or ports. Refresh the
VPS config cache and restart Reverb after applying the allowlist. Keep the existing
loopback listener, TLS proxy, firewall, and Supervisor topology unchanged.

### Verify automatic startup

Inspect `systemctl is-enabled supervisor`, `systemctl is-active supervisor`, and
`supervisorctl status`. Inspect the existing Reverb program's `autostart=true` and
`autorestart=true` settings and actual command path under `/var/www/reverb`.
Confirm it runs as the intended service user and listens on `127.0.0.1:8080`.
A controlled service-recovery or reboot verification requires separate operational
approval; do not reboot the VPS merely to run application tests.

### Verify SSL renewal

Identify the installed certificate/renewal mechanism first. If it is Certbot,
inspect its timer/cron job and certificate coverage for the WebSocket hostname;
run `certbot renew --dry-run` in an approved maintenance session. Verify the renewal
hook reloads Nginx and `nginx -t` succeeds. If another ACME client is installed,
use its equivalent checks. Do not reinstall SSL tooling or replace Nginx config.

## Acceptance tests, checks, and rollback

Automated commands (isolated test database; no live Reverb credentials required):

```text
php vendor/bin/phpunit --do-not-cache-result tests/Feature/ReverbIntegrationTest.php tests/Unit/ShopMessagingTimeDisplayTest.php tests/Unit/OrderStatusCustomerMessageServiceTest.php tests/Feature/OrderStatusHistoryTest.php tests/Feature/SettingsLastLoginTest.php
npm run test:realtime
npm run build -- --outDir storage/framework/reverb-build --emptyOutDir
```

The alternate build directory verifies compilation without replacing existing
public assets; deploy using a normal target-environment production build instead.
The test configuration forces SQLite `:memory:` and the null broadcaster. Reverb
auth tests inject fake credentials locally and do not contact the VPS.

Implementation verification: the targeted messaging/session suite passes. Including
payment security, pending-payment reminder, and QR Ph webhook checks gives **93
PHP tests, 826 assertions, 2 skipped** (the skipped checks require an explicitly
enabled disposable MySQL concurrency database). All **15 JavaScript tests** pass.
The Vite verification build passes; existing browser-data age and large-chunk
warnings remain. An additional farm-checkout run encounters **59 fixture failures**
because its isolated schema omits `gamefowl_lookups`, queried by unchanged pricing
code. That unrelated fixture issue is not repaired by this integration. No live
staging/VPS end-to-end test or infrastructure verification has been performed.

Manual staging acceptance after approved deployment:

- Open two separately authenticated browsers. Verify customer/vendor/owner-manager
  messages, product/file/image/order cards, read receipts, branch counts, and badges.
- Verify farm threads separately. Attempt another user's channel and unrelated
  shop/farm channels; authorization must fail. Verify expired sessions and invalid
  bearer tokens cannot authorize.
- Create/read/delete notifications and exercise read-all/clear-read; a second tab
  must update without a full-page refresh. Confirm only the recipient receives data.
- Disconnect networking, create messages elsewhere, reconnect, and verify current
  state restores without duplicates. Navigate while refreshes are pending, then
  logout/login as a different user; no previous user's listeners may remain.
- Verify the three approved browser hosts connect and an unapproved Origin is
  rejected by the VPS. Verify startup and certificate-renewal checks separately.
- Review sanitized broadcast-failure logs and browser diagnostics. There is no
  added paid monitoring service or automatic deployment.

Rollback: restore the previous application release and its matching compiled assets,
then refresh application config/route caches. No schema rollback is required.
Keep the rotated secret and approved security configuration; do not restore exposed
credentials or a wildcard origin policy. HTTP remains the recovery path during an
outage; persisted records do not require transport delivery to remain accessible.

## Modified-file inventory

| Files | Purpose |
| --- | --- |
| `bootstrap/app.php`, `routes/web.php`, `routes/api.php`, `routes/channels.php` | Single explicit auth endpoint per client, CSRF/session protections, one channel registration path; numeric notification deletion IDs also prevent `clear-read` being shadowed. |
| `app/Http/Controllers/BroadcastAuthorizationController.php`, `app/Support/BroadcastChannelAccess.php` | Validate auth input and enforce user/conversation/shop/farm access. |
| `app/Http/Middleware/CheckSessionValidity.php`, `EnsureUserIsActive.php` | JSON expiry responses, correct inactivity comparison, machine-readable inactive-account response. |
| `app/Services/SafeBroadcastDispatcher.php`, `ShopMessagingService.php` | Synchronous after-commit delivery and sanitized failures. Existing chat event classes remain unchanged. |
| `app/Events/NotificationsChanged.php`, `app/Observers/NotificationObserver.php`, `app/Providers/AppServiceProvider.php`, `app/Http/Controllers/NotificationController.php` | Private notification invalidation events and bulk-operation support. |
| `app/Http/Middleware/HandleInertiaRequests.php`, `resources/js/Components/Dashboard/DashboardHeader.jsx` | Current-user notification props and live header updates. |
| `resources/js/app.jsx`, `bootstrap.js`, `echo.js`, `realtime/client.js`, `realtime/options.js` | Authenticated connection lifecycle, validated public options, error handling, shared subscriptions, recovery, stale-auth protection. |
| `resources/js/realtime/reloadScheduler.js`, `resources/js/messaging/scheduleMessagingReload.js` | Coalesced refreshes and cancellation across navigation. |
| `resources/js/hooks/useMessagingUnread.js`, `useShopBranchUnread.js`, `useShopConversationMessages.js`, `useShopConversationsList.js`, `useNotificationUpdates.js`, `useDashboardSession.js` | Shared subscription consumers, state recovery, and session-loss cleanup. |
| `config/reverb.php`, `.env.example` | Environment-driven hostname allowlist and dedicated-server examples, without real credentials. |
| `phpunit.xml`, `package.json`, `.gitignore` | Isolated tests, dependency-free JavaScript test command, narrow test/doc tracking exceptions, ignored verification output. |
| `tests/Feature/ReverbIntegrationTest.php`, `tests/Feature/SettingsLastLoginTest.php`, `tests/js/realtime.test.js`, `tests/js/reloadScheduler.test.js`, `tests/js/reverbOptions.test.js` | Access, auth, transactions, transport failure, notification ownership, lifecycle, scheduler, secure transport settings, and compatible settings fixtures. |
| `docs/reverb-integration.md` | This deployment, event, Flutter, verification, and rollback guide. |

Framework reference: https://laravel.com/docs/11.x/broadcasting and
https://laravel.com/docs/11.x/reverb. Tinker/PsySH compatibility remains deferred.

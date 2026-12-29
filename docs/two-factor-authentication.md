# Two-factor authentication (2FA)

[← Back to the README](../README.md)

2FA is an **optional module**. It is switched on when `wlindabla_user.classes.two_factor_code` is set.
After a correct password, the user must complete one or more second factors before reaching the protected
area: a one-time code sent by email (always available), and optionally a TOTP authenticator app (Google
Authenticator, Authy, ...) and backup codes as a fallback. The module also re-asks for a factor when the user
has been idle for too long, or when too much time has passed since the last validation.

Unlike the v1 design, nothing here relies on a PHP session flag. The pending state lives entirely in
`TokenStorage`, wrapped in a `TwoFactorToken` — this is what survives a worker restart, a remember-me
re-authentication, or a session id change, and what a reverse proxy or load balancer can never desynchronise
from the real session.

## Contents

- [Enable it](#enable-it)
- [Providers: email, TOTP, and multi-factor mode](#providers-email-totp-and-multi-factor-mode)
- [The flow step by step](#the-flow-step-by-step)
- [TwoFactorToken](#twofactortoken)
- [Freshness rules](#freshness-rules)
- [TOTP (authenticator app)](#totp-authenticator-app)
- [Backup codes](#backup-codes)
- [Self-service settings page](#self-service-settings-page)
- [Limits built into the code](#limits-built-into-the-code)
- [Behaviour worth knowing](#behaviour-worth-knowing)
- [Tuning advice](#tuning-advice)

---

## Enable it

Minimum steps (details in the other pages):

1. Create the `TwoFactorCode` entity and its repository ([entities](entities-and-migrations.md#other-entities)).
2. Make sure your `User` has the two freshness columns (they come with `BaseUser`) and run a migration.
3. Configure the bundle:

```yaml
wlindabla_user:
    classes:
        two_factor_code: App\Entity\TwoFactorCode
    two_factor:
        firewall_name: main
        allowed_routes_while_pending:
            - wlindabla_user_two_factor_show
            - wlindabla_user_two_factor_verify
            - wlindabla_user_two_factor_resend
```

4. Define the `two_factor_resend` rate limiter ([installation](installation.md#3-rate-limiters)).
5. Run a Messenger worker, because the code is generated and sent asynchronously
   ([installation](installation.md#messenger-and-the-async-dispatcher)).

The 2FA routes, the password-reset routes and your configured login/logout routes are added to
`allowed_routes_while_pending` automatically — you only need to list your own extra routes there.

---

## Providers: email, TOTP, and multi-factor mode

```yaml
wlindabla_user:
    two_factor:
        providers: ['email', 'totp']   # ordered list; default: ['email']
        multi_factor: false            # false (default): one provider is enough. true: ALL must be completed.
        totp:
            enabled: true              # requires classes.two_factor_code to be set too
```

- **`providers`** is the list of factors the bundle is *allowed* to use, in order. Only `email` and `totp`
  exist today.
- **`multi_factor: false`** (the default, like Scheb/2FA): one completed provider is enough to clear the
  challenge. `TwoFactorProviderDecider` picks the single best one *for that specific user* — it prefers
  `totp` over `email` when the user has actually enrolled an authenticator app, and falls back to `email`
  otherwise (even if `totp` is listed in `providers` but the user never enrolled it).
- **`multi_factor: true`**: every provider the user has available must be completed, in order, before the
  real token is restored.
- **`totp.enabled`** turns on the TOTP module (entity-free: its state lives on `BaseUser`, not a separate
  table). It requires `classes.two_factor_code` because TOTP reuses the core challenge screen and
  controller — it is not a standalone factor you can enable alone.

You can swap `TwoFactorProviderDeciderInterface` for your own implementation if you need a different policy
(e.g. always require TOTP for admin roles).

---

## The flow step by step

```mermaid
sequenceDiagram
    participant B as Browser
    participant S as Symfony firewall
    participant L as LoginSubscriber
    participant W as Messenger worker
    participant A as TwoFactorAccessListener
    participant C as TwoFactorAuthController

    B->>S: POST login (email + password)
    S->>L: INTERACTIVE_LOGIN
    L->>L: pendingProviders = ProviderDecider.decide(user, providers, multiFactor)
    L->>L: TokenStorage.setToken(new TwoFactorToken(...))
    L->>W: generateAndSendAsync(user, ip, "login")  — only if "email" is the current provider
    W-->>B: email with the code
    B->>A: any request to the protected area
    A-->>B: AccessDeniedException (TokenStorage holds a TwoFactorToken)
    B->>C: GET /admin/2fa/show
    C-->>B: form matching currentToken.getCurrentProvider()
    B->>C: POST /admin/2fa/verify or /admin/2fa/totp/verify
    C->>C: verify the code, migrate session id
    C->>C: currentToken.markProviderComplete(provider)
    alt all providers complete
        C->>C: TokenStorage.setToken(currentToken.getAuthenticatedToken())
    else more providers pending (multi_factor: true)
        C->>C: TokenStorage.setToken(currentToken) — stays wrapped
    end
    C->>C: user.markTwoFactorValidated() and save
    C-->>B: redirect to the saved target page (or home)
```

In words:

1. **Login.** After a correct password, `LoginSubscriber::onRequireTwoFactor` asks `TwoFactorProviderDecider`
   which providers this specific user must complete, wraps the real, already-authenticated token inside a
   new `TwoFactorToken` and puts it straight into `TokenStorage`. If `email` is the current provider, it also
   dispatches `TwoFactorCodeManagerInterface::generateAndSendAsync()` (context `login`).
2. **Code creation (email provider).** `TwoFactorCodeManager` first checks the per-account send limit,
   invalidates the user's previous `PENDING` codes, generates a new code with `MfaCodeGeneratorInterface`,
   stores **only its hash** (`TokenHasherInterface`), saves a row with a 10-minute expiry and sends the
   email with the template `two_factor_code_email`.
3. **Blocking.** On each request of the guarded firewall, `TwoFactorAccessListener` (priority 7) checks
   whether `TokenStorage` currently holds a `TwoFactorToken`. If it does, the request is blocked with an
   `AccessDeniedException`, except for routes in `allowed_routes_while_pending`. There is no database lookup
   and no session flag involved — this check alone is what blocks access, which is also why it works
   identically for a TOTP challenge, which has no database row at all.
4. **Verification.** `POST /admin/2fa/verify` (email code) or `POST /admin/2fa/totp/verify` (authenticator
   app) checks the matching CSRF token and the submitted code.
5. **Success.** The PHP session id is regenerated (`migrate(true)`), `currentToken->markProviderComplete(...)`
   is called for the provider just validated. If every provider is now complete, the real token replaces the
   `TwoFactorToken` in `TokenStorage` — this swap *is* the unblock, `TwoFactorAccessListener` has nothing
   else to check. The user's `twoFactorValidatedAt`/`twoFactorLastCheckedAt` are set to *now* (UTC) and
   saved, and the cached user is invalidated. The user is sent to the page they originally asked for (the
   saved *target path*), or to the home route.

---

## TwoFactorToken

`Wlindabla\UserBundle\Infrastructure\Security\Token\TwoFactorToken` is a decorator: it `extends AbstractToken`
(so `TokenStorage::setToken()` accepts it like any other token) while also holding the real, fully-privileged
token (`getAuthenticatedToken()`), to be restored once every pending provider is cleared.

- `getRoleNames()` always returns `[]` — a `TwoFactorToken` natively carries no roles, so `access_control` and
  voters deny it everywhere on their own, with no extra code needed anywhere in the bundle.
- `getPendingProviders()` / `getCurrentProvider()` / `markProviderComplete(string $provider)` /
  `allProvidersComplete()` manage the queue built by `TwoFactorProviderDecider` at login time.
- It is only ever constructed from an already-authenticated token — the constructor rejects a token with no
  user.

---

## Freshness rules

When `TokenStorage` holds the real token (no `TwoFactorToken` pending), `TwoFactorFreshnessListener` (priority
6, right after `TwoFactorAccessListener`) still does not simply trust it forever. It checks two dates stored
on the **account** (not in the PHP session, so they survive a new session or a remember-me login):

| Rule | Field used | Setting | Default | Meaning |
|---|---|---|---|---|
| Sliding inactivity window | `twoFactorLastCheckedAt` | `inactivity_threshold_seconds` | 7200 (2 h) | If `now − lastCheckedAt` is bigger, the user must complete a new challenge. |
| Absolute cap | `twoFactorValidatedAt` | `absolute_cap_seconds` | 86400 (24 h) | If `now − validatedAt` is bigger, a new challenge is required **even if the user was always active**. |
| Heartbeat throttle | `twoFactorLastCheckedAt` | `activity_touch_throttle_seconds` | 300 (5 min) | `lastCheckedAt` is updated at most this often, to avoid a database write on every request. |

The first rule to fail makes the state *stale*. **If either date is missing**, the state is also stale
(fail closed). When the state goes stale, `TwoFactorFreshnessListener::reopenChallenge()` recomputes
`pendingProviders` via `TwoFactorProviderDecider`, re-wraps the current token into a brand-new
`TwoFactorToken`, puts it in `TokenStorage`, dispatches a new code if `email` is the current provider
(context `remember_me_refresh`) — **and only then** throws the `AccessDeniedException` that blocks the
request. The order matters: mutating `TokenStorage` before throwing means the very next request (the
redirect the exception triggers) already finds the pending challenge in place.

A failure while writing the heartbeat is logged and ignored: it never blocks an already-legitimate request.

---

## TOTP (authenticator app)

### Enrollment

Enrollment is **self-service**, from the account settings page (see below), not an admin action:

1. `POST /account/2fa/totp/enroll` calls `TotpManager::startEnrollment()`, which generates a fresh secret
   (`spomky-labs/otphp`), builds the provisioning URI (`otpauth://totp/...`), encrypts it with
   `IdEncryptionInterface` and stores it as **pending** (`totpPendingProvisioningUriEncrypted`,
   `totpPendingCreatedAt`). The plaintext URI is returned to the controller exactly once, to render the QR
   code — it is never logged, never otherwise persisted.
2. The QR code is rendered **locally**, with `endroid/qr-code`, as a `data:image/png;base64,...` URI embedded
   directly in the enrollment page (`EndroidQrCodeGenerator`). The bundle deliberately never uses otphp's own
   `getQrCodeUri()`: that method returns a link to a third-party image-rendering service and would leak the
   plaintext secret to it. The enrollment response also sets `Cache-Control: no-store` — this page is the
   only place the raw secret and its QR code ever appear.
3. `POST /account/2fa/totp/confirm` calls `TotpManager::confirmEnrollment()`, which checks the pending
   enrollment hasn't expired (`pending_ttl_minutes`, default 10) or been locked out
   (`pending_max_attempts`, default 5 wrong confirmations), decrypts the pending URI, verifies the submitted
   code against it, and on success promotes it to the active secret
   (`totpProvisioningUriEncrypted`) and records the confirmation code's own time-step counter as already
   used (so it can never be replayed).

### Verification at login

`POST /admin/2fa/totp/verify` is rate-limited **per user** (not per IP, via the `two_factor_totp_verify`
limiter) — unlike the email code, a TOTP secret never expires on its own, so this limiter is the only thing
standing between an authenticated attacker and unlimited guesses against it, forever, from however many IPs
they rotate through. `TotpManager::verify()` rejects outright any code whose time-step counter is less than
or equal to the last one successfully consumed (`totpLastUsedCounter`), independent of `otphp`'s own
drift-window matching — this blocks replay of a code sniffed or shoulder-surfed moments earlier.

### The `IdEncryptionInterface` key — a deliberate, documented coupling

The TOTP secret is encrypted at rest with `Wlindabla\ShareServiceBundle\Security\Encryption\IdEncryptionInterface`
— the **same** service and the **same** single 256-bit key (`.env` / `APP_ID_ENCRYPTION_KEY`) your
application already uses to obfuscate IDs, codes and slugs in URLs. This is a conscious reuse, not an
oversight: a dedicated second key was considered and rejected in favour of one key to manage.

**Consequence you must plan for:** rotating `APP_ID_ENCRYPTION_KEY` for any reason invalidates every
encrypted value protected by it at once — including every user's TOTP secret. After a key rotation, every
enrolled user's authenticator app stops working and they must disable and re-enroll TOTP from scratch. If
your application rotates this key on a schedule, either exclude TOTP users from that schedule or warn them
in advance; this bundle has no migration path for re-encrypting under a new key.

### Disabling TOTP

`POST /account/2fa/totp/disable` clears both the active and any pending secret. Like disabling email 2FA
entirely, it requires the current password to be re-confirmed, and is blocked outright for accounts with no
password (`hasPassword() === false`) — only an administrator can change this for such accounts.

---

## Backup codes

An optional fallback for the **email** provider, not a standalone factor: `classes.two_factor_backup_code`
requires `classes.two_factor_code` to be set. Generated from the self-service settings page
(`POST /account/2fa/backup-codes/regenerate`, password re-confirmation required), the plain codes are
rendered exactly once, directly in the HTTP response (`two_factor_backup_codes_generated` template) — never
through a redirect, a flash message or the session, since any of those could leak into a later page load or
survive longer than intended. Each code is single-use, hashed the same way as the email code
(`TokenHasherInterface`, one-way), and consumed by linear comparison since the hash cannot be reversed to
look one up directly.

---

## Self-service settings page

`GET /account/2fa/settings` (`TwoFactorSettingsController::show()`) renders one page covering every factor:
the email-code toggle, the TOTP enroll/disable forms, and backup-code regeneration — each section only shown
when its underlying module is actually configured (`backup_codes_remaining` is `null`, and the section
hidden, when `classes.two_factor_backup_code` isn't set; the TOTP section's enroll/disable forms depend on
`totp.enabled`).

This page is deliberately **not** listed in `allowed_routes_while_pending`: changing 2FA settings while a
challenge is already pending would itself be a way to bypass the mechanism being challenged, so
`TwoFactorAccessListener` blocks it like any other protected page until the pending challenge is cleared.

Turning a factor **on** never asks for the password again (it only raises security). Turning one **off**,
or regenerating backup codes, always re-confirms the current password first — the same UX as Google
re-prompting before disabling 2-Step Verification — and is refused outright for accounts with no password,
which only an administrator can change.

---

## Limits built into the code

These are constants of `TwoFactorCodeInterface` (email code) and the `two_factor.totp.*` config node (TOTP);
the email-code ones are not configurable in YAML.

| Limit | Value |
|---|---|
| Email code lifetime | 10 minutes |
| Wrong attempts per email code | 5, then the code is `LOCKED` |
| Email codes sent per account | 3 per 15 minutes |
| Per-IP email resend limit | Whatever you configure in the `two_factor_resend` limiter |
| Per-user TOTP verify limit | Whatever you configure in the `two_factor_totp_verify` limiter |
| TOTP pending-enrollment TTL | `two_factor.totp.pending_ttl_minutes`, default 10 |
| TOTP pending-enrollment lockout | `two_factor.totp.pending_max_attempts`, default 5 |

Code statuses (`TwoFactorCodeStatus`): `pending`, `verified`, `expired`, `locked`.

Exceptions and their HTTP effect:

| Exception | Used when | Response |
|---|---|---|
| `InvalidTwoFactorCodeException` | No pending email code, expired code, wrong code | `422` (AJAX) or flash + redirect |
| `TwoFactorCodeLockedException` | The email code reached 5 wrong attempts | `423` (AJAX) or flash + redirect |
| `TwoFactorSendThrottledException` | More than 3 email sends in 15 minutes | `429` |
| `InvalidTotpCodeException` | Wrong, replayed, or out-of-window TOTP code | `422` (AJAX) or flash + redirect |
| `TotpEnrollmentExpiredException` | No pending enrollment, expired, or locked out | Flash + redirect to settings |
| `TooManyRequestsHttpException` | A per-IP or per-user rate limiter refuses | `429`, `Retry-After: 60` |

---

## Behaviour worth knowing

These points come from reading the code. They are observations, not promises.

1. **A locked email code is replaced by asking for a new one.** After 5 wrong attempts the row becomes
   `LOCKED`. The message says "contact an administrator", but the bundle has no unlock command. Plan your
   own policy if you need a hard lock.
2. **Resend reports a failed send.** `TwoFactorCodeManager::createCodeAndSend()` catches every exception,
   logs it at `critical` level and returns `null`; `TwoFactorAuthController::resend()` checks the result and
   reports `two_factor.send_failed` (HTTP `503` for AJAX) instead of a false success.
3. **Codes are sent asynchronously at login.** If your Messenger worker is down, users will not receive an
   email code, but they are still blocked — the `TwoFactorToken` is set before dispatching. The *resend*
   button sends synchronously.
4. **Unexpected user class.** If the logged-in user does not implement the bundle's `UserInterface` (which
   composes `TwoFactorCodeForUserInterface` and `TotpCodeForUserInterface`), the relevant subscriber/listener
   returns early (fail closed).
5. **Session id change.** After a successful verification the PHP session id is regenerated.
   `SessionControlListener` then finds no row for the new id and, if no registration is pending, creates one
   silently. See [session control](session-control.md).
6. **User cache and freshness.** `UserProvider` can serve a cached copy of the user. The 2FA freshness dates
   are part of the cached data. The controller invalidates the cache after a successful validation. The
   heartbeat write does **not** invalidate it.
7. **TOTP is entity-free.** Unlike every other optional module, TOTP has no `classes.*` entry of its own —
   its state lives directly on `BaseUser`. Only `two_factor.totp.enabled` turns it on.

---

## Tuning advice

- Keep `activity_touch_throttle_seconds` **much smaller** than `inactivity_threshold_seconds`
  (defaults: 300 s vs 7200 s).
- Keep `security.user_cache_ttl` **much smaller** than `inactivity_threshold_seconds` too (point 6 above: a
  long cache lifetime could serve an old `twoFactorLastCheckedAt`).
- `allowed_routes_while_pending` only needs **your own extra routes**: the 2FA routes, the password-reset
  routes and your login/logout routes are added by the bundle.
- If you enable TOTP, define the `two_factor_totp_verify` rate limiter alongside `two_factor_resend`
  ([installation](installation.md#3-rate-limiters)) — per-user, not per-IP.
- Customise the pages with the `two_factor_show`, `two_factor_settings`, `two_factor_totp_enroll` and
  `two_factor_backup_codes_generated` templates, and the email with `two_factor_code_email`
  ([templates](events-and-extensibility.md#templates)).
- If you rotate `APP_ID_ENCRYPTION_KEY` (via `wlindabla/share-service-bundle`), read the TOTP section above
  first — it invalidates every enrolled user's authenticator app at once.

Back to: [README](../README.md) · Next: [Session control](session-control.md)

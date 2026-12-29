# Frontend integration and AJAX requests

[← Back to the README](../README.md)

This page explains what your JavaScript must do when a request is blocked by **two-factor authentication**
(pending first factor challenge or a mid-session re-challenge) or by the **single-session policy**.

> **These examples are generic.** They use the native `fetch` API (and plain `XMLHttpRequest` for the second
> version). They do not depend on any JavaScript library or framework, so you can adapt them to React, Vue,
> jQuery, Stimulus or any other stack. The code is plain JavaScript, not TypeScript.

## Contents

- [The problem in one minute](#the-problem-in-one-minute)
- [How the server detects an AJAX request](#how-the-server-detects-an-ajax-request)
- [What the frontend receives while 2FA is pending](#what-the-frontend-receives-while-2fa-is-pending)
- [Forcing a full page load](#forcing-a-full-page-load)
- [Session revoked responses](#session-revoked-responses)
- [The 2FA code form with fetch](#the-2fa-code-form-with-fetch)
- [Other JSON responses you may meet](#other-json-responses-you-may-meet)

---

## The problem in one minute

A normal page navigation that is blocked simply gets a redirect and the browser follows it. An AJAX request is
different: it is made by your JavaScript, in the middle of a page. If the server answers "go to the 2FA page",
your code must decide what to do. The code-entry page must always be a **full page navigation**. It must never
be injected into a part of the page (a SPA view, a modal, a fragment).

Since v2 there is **one behaviour only** (the old `support_ajax_json_response` option, and its two "modes",
no longer exist). While a second factor is pending, `TwoFactorAccessListener` /
`TwoFactorFreshnessListener` throw an `AccessDeniedException`; the bundle's `AccessDeniedSubscriber` recognises
that a `TwoFactorToken` is pending and answers according to the kind of request:

| Situation | Normal navigation | AJAX / JSON request |
|---|---|---|
| 2FA pending (first login or mid-session re-challenge) | `302` → `/admin/2fa/show` | `401` + JSON `{success:false, twoFactorRequired:true, message, redirect:"/admin/2fa/show"}` |
| Session revoked | Redirect to conflict page or logout | JSON `401` `{error, message}` |
| Access denied (authenticated, no pending 2FA) | 403 HTML page | JSON `403` `{title, message}` |
| Entity in use | Flash + redirect | JSON `409` `{title, message}` |

---

## How the server detects an AJAX request

The bundle treats a request as AJAX/JSON when **either** of these is true:

- it carries the header `X-Requested-With: XMLHttpRequest` (`$request->isXmlHttpRequest()`), or
- its preferred format is JSON (`Accept: application/json`, `$request->getPreferredFormat() === 'json'`).

Native `fetch()` sends neither by default (jQuery and many HTTP libraries add the first one automatically).
**If you send neither, the bundle treats the request as a normal navigation** and answers with a redirect.
Always add at least one:

```js
fetch('/api/orders', {
  headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
  credentials: 'same-origin',
});
```

---

## What the frontend receives while 2FA is pending

For a request that is detected as AJAX/JSON (see above):

```
HTTP/1.1 401 Unauthorized
Content-Type: application/json

{
  "success": false,
  "twoFactorRequired": true,
  "message": "…translated text (two_factor.pending_required)…",
  "redirect": "/admin/2fa/show"
}
```

`redirect` is generated from the route `wlindabla_user_two_factor_show` (an absolute **path**, including your
route `prefix` if you use one). Requests without AJAX/JSON markers get the normal `302` redirect to that same
URL; `fetch` then follows it silently and you receive the HTML of the 2FA page with status `200`
(`response.redirected === true`), which is why sending the header above is strongly recommended.

**What your code must do.** Look at the status and the `twoFactorRequired` field, then load `redirect` as a full
page.

```js
// ---- native fetch ----
async function apiFetch(url, options = {}) {
  const response = await fetch(url, {
    credentials: 'same-origin',
    ...options,
    headers: {
      'X-Requested-With': 'XMLHttpRequest',   // REQUIRED, otherwise you get a 302 instead of JSON
      'Accept': 'application/json',
      ...(options.headers || {}),
    },
  });

  if (response.status === 401) {
    // Read the body without consuming the original response.
    const data = await response.clone().json().catch(() => null);

    if (data && data.twoFactorRequired === true) {
      window.location.assign(data.redirect);         // full page navigation to the 2FA page
      return new Promise(() => {});
    }
  }

  return response;
}

// usage
apiFetch('/admin/orders/42/approve', { method: 'POST' })
  .then((response) => response.json())
  .then((data) => console.log(data));
```

With `XMLHttpRequest`:

```js
// ---- XMLHttpRequest ----
function apiXhr(method, url, body, onSuccess) {
  const xhr = new XMLHttpRequest();
  xhr.open(method, url);
  xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
  xhr.setRequestHeader('Accept', 'application/json');
  xhr.onload = function () {
    if (xhr.status === 401) {
      try {
        const data = JSON.parse(xhr.responseText);
        if (data.twoFactorRequired === true) {
          window.location.assign(data.redirect);    // full page navigation
          return;
        }
      } catch (e) { /* not JSON: fall through */ }
    }
    onSuccess(xhr);
  };
  xhr.send(body || null);
}
```

The "target path" (the page to return to after validation) is saved only for **non-AJAX** requests.

> **The same rule applies to a mid-session re-challenge.** After an inactivity timeout or the absolute cap,
> `TwoFactorFreshnessListener` re-wraps the token and the very same `401` + `twoFactorRequired` answer is
> returned to your next AJAX call, so one handler covers both cases.

---

## Forcing a full page load

Use one of these. A full page load is required because the 2FA code page must run as a normal document with its
own CSRF tokens and scripts.

```js
window.location.assign(url);    // adds a history entry (user can press Back)
window.location.replace(url);   // no history entry
window.location.href = url;     // same as assign()
```

For SPA routers (React Router, Vue Router, …) **do not** call the router's `navigate()` / `push()` for this
URL. Those only change the view inside your app. Use `window.location.assign(url)` instead.

---

## Session revoked responses

When the single-session policy revokes a session (see [session control](session-control.md)), an AJAX request
gets:

```
HTTP/1.1 401 Unauthorized
{ "error": "conflict", "message": "…translated text…" }
```

`error` is one of: `conflict`, `expired_inactivity`, `expired_max_duration`, `manual_logout`,
`security_email_changed`. The server does **not** invalidate the PHP session for an AJAX request, so your code
should load a full page; the next normal navigation applies the rule (conflict page, or logout + flash message).

```js
// Add this next to the 2FA check inside apiFetch().
const REVOKED = ['conflict', 'expired_inactivity', 'expired_max_duration',
                 'manual_logout', 'security_email_changed'];

if (response.status === 401) {
  const data = await response.clone().json().catch(() => null);

  if (data && data.twoFactorRequired === true) {
    window.location.assign(data.redirect);          // 2FA pending
    return new Promise(() => {});
  }
  if (data && REVOKED.includes(data.error)) {
    alert(data.message);                            // optional: show the message
    window.location.reload();                       // a normal navigation: the server will redirect/log out
    return new Promise(() => {});
  }
}
```

---

## The 2FA code form with fetch

You can use the default `two_factor_show` template, or build your own form and call the endpoints yourself.

**Verify the code** — form-encoded `POST /admin/2fa/verify` for the email code (CSRF token id
`two_factor_verify`), or `POST /admin/2fa/totp/verify` for the authenticator app (CSRF token id
`two_factor_totp_verify`). Same fields (`code`, `_csrf_token`), same answers:

```js
async function verifyCode(code, csrfToken) {
  const body = new URLSearchParams({ code, _csrf_token: csrfToken });

  const response = await fetch('/admin/2fa/verify', {
    method: 'POST',
    credentials: 'same-origin',
    headers: { 'X-Requested-With': 'XMLHttpRequest' },
    body,
  });
  const data = await response.json();

  if (response.ok && data.success) {
    window.location.assign(data.redirect);          // saved target page, or home
    return;
  }

  // 422 = wrong/expired code, 423 = code locked, 401 = session lost (data.redirect = login page)
  if (response.status === 401 && data.redirect) {
    window.location.assign(data.redirect);
    return;
  }
  showError(data.errorMessage || data.message);     // your own UI function
}
```

**Resend a code** — `POST /admin/2fa/resend`, CSRF token id `two_factor_resend` in the `X-CSRF-Token` header:

```js
async function resendCode(csrfToken) {
  const response = await fetch('/admin/2fa/resend', {
    method: 'POST',
    credentials: 'same-origin',
    headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': csrfToken },
  });
  const data = await response.json().catch(() => ({}));
  // 200 {success:true,message} | 429 {success:false,errorMessage} | 401 {success:false,message,redirect}
  return { ok: response.ok, data };
}
```

How you obtain the two CSRF tokens (Twig `csrf_token('two_factor_verify')` and `csrf_token('two_factor_resend')`)
is up to your template.

---

## Other JSON responses you may meet

| Where | Status | Body |
|---|---|---|
| Any protected request while 2FA is pending | `401` | `{"success": false, "twoFactorRequired": true, "message": "…", "redirect": "<2fa page>"}` |
| 2FA verify, wrong or expired code | `422` | `{"success": false, "errorMessage": "…"}` |
| 2FA TOTP verify, wrong or replayed code | `422` | `{"success": false, "errorMessage": "…"}` (too many attempts: `429`, `Retry-After`) |
| 2FA verify, code locked | `423` | `{"success": false, "errorMessage": "…"}` |
| 2FA verify/resend, session expired | `401` | `{"success": false, "message": "…", "redirect": "<login url>"}` |
| 2FA verify, success | `200` | `{"success": true, "message": "…", "redirect": "<target url>"}` |
| 2FA resend, success | `200` | `{"success": true, "message": "…"}` |
| 2FA resend, throttled | `429` | `{"success": false, "errorMessage": "…"}` |
| 2FA resend, the email could not be sent | `503` | `{"success": false, "errorMessage": "…"}` (translation key `two_factor.send_failed`) |
| Access denied | `403` | `{"title": "…", "message": "…"}` |
| Entity in use | `409` | `{"title": "…", "message": "…"}` |

Back to: [README](../README.md) · Next: [Console commands](console-commands.md)

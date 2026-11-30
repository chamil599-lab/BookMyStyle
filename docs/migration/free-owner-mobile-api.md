# Free owner access: Android API contract

The Laravel backend supports free owner access with `SUBSCRIPTIONS_ENABLED=false`.
The native Android project is not in this repository. Backend tests cannot confirm
the behavior of an installed APK; the client changes and device checks below must
be completed in that project before claiming end-to-end compatibility.

## Owner overview

`GET /api/v1/owner/overview` retains existing fields and adds:

```json
{
  "data": {
    "subscriptions_enabled": false,
    "access_mode": "free",
    "capabilities": {
      "manage": true,
      "analytics": true,
      "calendar": true,
      "create_salon": true
    }
  }
}
```

This is a partial response example. Existing `account`, `summary`, `subscription`
and `today` fields remain. `subscription` can be null or contain an existing active
plan; its presence, expiry date or package flags do not determine free access.
Today's appointments remain available without a subscription.

Use server capabilities for navigation and action availability. When
`subscriptions_enabled` is false, hide plan selection, checkout, trial countdowns,
renewal banners and upgrade prompts. Do not create a fake paid subscription in the
client. Server authorization still decides whether an operation is permitted.

## Subscription endpoints

`GET /api/v1/owner/subscriptions` remains HTTP 200 with `data.history` and
`data.packages` arrays. It adds `data.subscriptions_enabled`. In free mode,
`packages` is empty and the owner's existing history is preserved.

`POST /api/v1/owner/subscriptions` returns HTTP 403 in free mode, including for an
empty or outdated request body:

```json
{
  "success": false,
  "code": "subscriptions_disabled",
  "message": "BookMyStyle is currently free. A subscription is not required."
}
```

Handle this code as a disabled billing feature. It is not a login failure or a
reason to send the owner to checkout. Authentication, approval and role middleware
run first; unauthorized callers still receive the applicable access response.
When subscriptions are enabled, existing plan lists and payment validation remain.

## Authentication and client checks

Device sign-in endpoints, token response shapes, token expiry and owner approval
requirements are unchanged. Verified email, owner role and admin approval remain
mandatory. Existing endpoint URLs, booking version checks and pagination remain.

Update and test the Android app with: no subscription, active subscription with
calendar/analytics disabled, expired subscription, and pending subscription.
Each approved owner should reach the dashboard, calendar and reports, create a
salon/service, create and approve a booking, and see today's appointments. Test
unapproved/unverified owners, revoked approval, expired tokens and foreign salon
IDs as denied. Confirm old billing links do not open checkout and that a
`subscriptions_disabled` response does not log the user out.

Check that the client's JSON parser tolerates additive fields and nullable
`subscription`. Older builds that require a non-null subscription or check package
flags locally need an app update; a backend-only deployment cannot fix those
client-side conditions. Refresh overview after sign-in and on return to the app
instead of relying on cached subscription eligibility.

# CampusMarket API: authorisation table (Chapter 7)

Every route of `routes/api.php`, checked at the three levels of section 7.2:
**function** (may this role call it?), **object** (may this user touch this record?), **property** (may he read or write this field?).
Base URL: `/api/v1`. Legend: guest = not logged in; member = logged-in user; token = Sanctum API token with abilities.

| Route | Method | Who may call it | Function check | Object check | Property check | Test |
| --- | --- | --- | --- | --- | --- | --- |
| `/api/health` (unversioned) | GET | guest | public on purpose | none | returns `status` only | `ApiHardeningTest::test_the_old_unversioned_routes_are_gone_but_health_stays` |
| `/categories` | GET | guest | public, limit 60/min/IP | none | `CategoryResource` (id, name) | `ApiHardeningTest::test_public_routes_are_rate_limited_per_address` |
| `/listings` | GET | guest | public, limit 60/min/IP | none | `ListingResource`; `per_page` capped at 100; `sort` and `dir` allow-listed | `ApiHardeningTest::test_per_page_is_capped_and_validated`, `SqlInjectionTest` |
| `/listings/{listing}` | GET | guest | public | `ListingPolicy::view` | seller shown as id + name only | `ValidationTest::test_listing_json_does_not_leak_the_seller_email_phone_or_password` |
| `/listings/{listing}/comments` | GET | guest | public | `ListingPolicy::view` | `CommentResource` | `Comment.test.jsx` (display) |
| `/mobile/token` | POST | guest (credentials) | limit 5/min per e-mail+IP and `LoginGuard` | none | unknown fields refused (cannot ask for abilities) | `TokenAbilityTest` |
| `/mobile/token` | DELETE | token | logged in | only the token used by the request | none | `TokenAbilityTest::test_real_bearer_token_works_and_stops_working_after_revocation` |
| `/user` | GET | member, token | logged in | own record | `UserResource` | `AuthSecurityTest` |
| `/orders` | GET | member, token with `orders:read` | logged in + ability | own purchases only (`buyer_id`) | `OrderResource`; `pickup_code` only for the buyer of a paid order | `ApiHardeningTest::test_order_lists_are_limited_too` |
| `/orders/sales` | GET | member, token with `orders:read` | logged in + ability | own sales only | `OrderResource`; no pickup code | `CryptoAndPickupTest` |
| `/orders/{order}` | GET | buyer or seller | logged in + ability | `OrderPolicy::view` (stranger: 404) | `OrderResource` | `ApiHardeningTest::test_buyer_and_seller_can_read_an_order_but_a_stranger_gets_404` |
| `/orders` | POST | member, token with `orders:create` | ability + 10/min | listing must be available and not own | only `listing_id`; price copied from the listing | `TokenAbilityTest`, `OrderSecurityTest` |
| `/orders/{order}/pay` | POST | buyer (cookie login only) | `session.only`, 10/min | `OrderPolicy::pay` (seller 403, stranger 404) | no body; `Idempotency-Key` header validated | `PaymentRaceTest`, `OrderSecurityTest` |
| `/orders/{order}/pickup` | POST | seller (cookie login only) | `session.only`, 10/min | `OrderPolicy::confirmPickup` (buyer 403, stranger 404) | only `code`, HMAC checked with `hash_equals` | `CryptoAndPickupTest` |
| `/me` | PATCH | member (cookie login only) | `session.only` | only himself (no id in the URL) | only `name` and `phone`; `role`, `email`, `status` refused with 422 | `ApiHardeningTest::test_profile_update_changes_only_name_and_phone` |
| `/listings` | POST | member (cookie login only) | `session.only`, `ListingPolicy::create` | owner = the session user | allow-list; image checked; `image_url` through `SsrfGuard` | `ValidationTest`, `SsrfGuardTest` |
| `/listings/{listing}` | PUT | owner | `session.only` | `ListingPolicy::update` (other user: 403) | allow-list; price 100 to 5 000 000 | `ListingSecurityTest` |
| `/listings/{listing}` | DELETE | owner or admin | `session.only` | `ListingPolicy::delete` | none | `ListingSecurityTest` |
| `/listings/{listing}/comments` | POST | member (cookie login only) | `session.only`, `CommentPolicy::create` | author = the session user | only `body`, 1 to 500 characters, 10 per hour | `ValidationTest` |
| `/wallet` | GET | member (cookie login only) | `session.only` | own wallet (`WalletPolicy::view`) | `WalletTransactionResource` | `ApiSecurityTest::test_every_non_public_route_refuses_a_guest` (guest 401); the wallet is always the logged-in user's own (no id in the URL, so no object-level attack is possible) |
| `/wallet/deposit` | POST | member (cookie login only) | `session.only`, 10/min, `WalletPolicy::deposit` | own wallet | only `amount`, 100 to 1 000 000, daily cap | `ValidationTest`, `TokenAbilityTest` |
| `/admin/overview` | GET | admin (cookie login only) | `session.only` + `UserPolicy::manage` | n/a | `AdminUserResource` | `AdminAccessTest` |
| `/admin/security` | GET | admin (cookie login only) | `session.only` + `UserPolicy::manage` | n/a | no e-mail hashes, no user agents | `AdminAccessTest` |
| `/admin/lockouts/{lockout}` | DELETE | admin (cookie login only) | `session.only` + `UserPolicy::manage` | n/a | none | `AdminAccessTest` |
| `/admin/users/{user}/role` | PATCH | admin, not on himself | `session.only` + `UserPolicy::changeRole` | target user | only `role` in `member`, `admin` | `AdminAccessTest` |
| `/admin/users/{user}/status` | PATCH | admin, not on himself | `session.only` + `UserPolicy::changeStatus` | target user | only `status` in `active`, `suspended` | `AdminAccessTest` |

Web routes (cookie login, CSRF token required, section 6.3): `POST /register`, `POST /login`, `POST /logout`.

Endpoint inventory rule: when a route is added, removed or renamed, update this table in the same pull request.

<!-- SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com> -->
<!-- SPDX-License-Identifier: GPL-3.0-or-later -->

# Slice 238 — Books: a pass for the plugin Othergate

Status: **documented (2026-12-31), then coded** (automated tests only; never tried with Othergate, Gotenberg or on a real WordPress). Dependencies: 220 (the PDF job), 228 (`address_of`), 403 (the private link). Requested on 2026-12-31 by the session of `evlist/wp-othergate`, at Eric's request, with Eric's go ("documente la slice 238 puis code-la"). The other half is `evlist/wp-othergate`, `docs/slices/002-pass-for-another-plugin.md` (documented there, **not coded**).

## Why

With Othergate active ("the site is for logged-in users only"), the rendering server (Gotenberg), which asks for the page without a session, would get the login page, so the PDF would hold the login page. Deduced from the code of both plugins, **not reproduced**.

## The contract (Othergate's proposal, kept)

Othergate applies `apply_filters( 'othergate_allow_anonymous', false, $stage )` for a request that it would send to the login page, at two stages, and both answers must be `true` (only the value `true` opens):

- `'gate'` (`init`, priority 0): only the address is known;
- `'page'` (`template_redirect`, priority 0): the main query is known.

Without Othergate the filter is never applied: nothing changes.

## What Otherguise does

1. **A token** (`Render\PassToken`): `<post id>.<expiry>.<hmac>`, valid **one hour**, `hmac` = HMAC-SHA256 of `books-pass|<id>|<expiry>` with `wp_salt( 'auth' )`. The label `books-pass` is its own: the token of the merge (`books_merge_token`, `MergeAccess`, signed over `<section>|<expiry>`) cannot stand for it, nor the other way round.
2. **The address** given to the rendering server gets one more query argument, `books_pass` (`PdfJobs::address_of()`), next to `books_project`, `books_merge_token` and `books_pages`. It is **not** part of the cache key of the PDF (the key does not depend on the address).
3. **A provider** (`Render\PassProvider`) of the filter, added when the module boots (`plugins_loaded`, before the gate on `init`):
   - no `books_pass` in the address, or one that is not well formed or not signed or expired: it returns the value it **received** (never `false`: another provider may say yes);
   - `'gate'`: a valid token → `true`;
   - `'page'`: a valid token **and** `get_queried_object_id()` equal to the post of the token → `true` (the post shown must be the one of the token: a token for one post does not open another);
   - any other stage: the value received.

## Limits and doubts

- **The token shows in the logs of the web server**; hence the short life. Whoever copies it reads that one page until it expires.
- For a post that is not published the address is the private link (`?shared=...`, slice 403) plus the arguments that exist already (`books_merge_token`, ...): Access wants `shared` among the query variables; **whether one more argument is accepted was not tried** (an argument that is not a registered query variable should not count).
- What the page's JavaScript asks of the REST API or `admin-ajax.php` stays closed by Othergate, so it is missing from the PDF; the files of `uploads` and the other requests of the site to itself (the harvest of the Index module) are not covered.
- A provider is fully trusted by Othergate: a wrong one opens pages. The HMAC key is the site's `auth` salt.

## Tests (PHPUnit, stand-ins)

The token (valid, expired, another post, altered signature, malformed, not the merge token); the provider (both stages, a token for another post, no token, a value received is kept, an unknown stage); the address of the job carries `books_pass` and the cache key does not change. To try with Eric (famille.vli.st) when both halves are coded: a real PDF through Gotenberg with Othergate active, for a published post and for one that is not.

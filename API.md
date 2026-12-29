# Writer API (v1)

REST/JSON API for the Writer app. It exposes everything the web app does, plus a delta-sync endpoint so a native iOS/macOS client can cache stories locally and sync when online.

- **Base URL:** `https://<server-host>/api/v1` (every path below is relative to this)
- **Format:** JSON in and out. Send `Accept: application/json` and `Content-Type: application/json` (except image uploads, see [Images](#images)).
- **Auth:** bearer token (Laravel Sanctum). There is no registration endpoint; accounts are created by the server admin.
- **Timestamps:** ISO 8601 in UTC, e.g. `2026-12-26T18:30:05.000000Z`.
- **IDs:** integers, assigned by the server.

---

## 1. Authentication

### `POST /auth/login`

```json
{ "email": "me@example.com", "password": "…", "device_name": "Hans's iPhone" }
```

`200`:

```json
{ "token": "12|AbC…", "user": { "id": 1, "name": "Hans", "email": "me@example.com" } }
```

Store the token in the Keychain and send it on every other request:

```
Authorization: Bearer 12|AbC…
```

Tokens do not expire; each device gets its own (named by `device_name`). Login is throttled to 10 attempts/minute. Wrong credentials return `422` with `errors.email`.

### Other account endpoints

| Method & path | Body | Result |
|---|---|---|
| `POST /auth/logout` | – (`?all=true` revokes every device's token) | `204` |
| `GET /me` | – | `{ "data": { id, name, email } }` |
| `PATCH /me` | `name`, `email` | updated user |
| `PUT /me/password` | `current_password`, `password`, `password_confirmation` | `204` |
| `DELETE /me` | `password` | `204` – deletes the account and **all its stories** |

A `401` on any request means the token is missing or revoked: send the user back to login. Password reset is only available on the website.

---

## 2. Conventions

### Responses

- Single resource: `{ "data": { … } }`. Lists: `{ "data": [ … ] }` (no pagination in v1).
- Create returns `201` with the new resource. Delete returns `204` with no body.
- Reorder endpoints return the full, re-ordered list.

### Errors

| Status | Meaning |
|---|---|
| `401` | Missing/invalid token |
| `403` | Resource belongs to another user |
| `404` | Not found, or already deleted |
| `409` | Edit conflict (see [Conflicts](#conflict-detection)) |
| `422` | Validation error: `{ "message": "…", "errors": { "field": ["…"] } }` |
| `429` | Rate limited (300 requests/minute per user) |

### Partial updates

`PATCH` accepts any subset of fields; omitted fields are unchanged. (`PUT` behaves identically.)

### Content format

Paragraph/scratchpad `content` is **HTML** produced by the web editor (Trix): e.g. `<div>Hello <strong>world</strong><br>second line</div>`. The server stores it as-is. A native client should render/produce this subset (`div`, `br`, `strong`, `em`, `del`, `a`, `h1`, `ul/ol/li`, `blockquote`, `pre`) or convert to and from `NSAttributedString`. `word_count` is computed server-side from the text.

### Ordering

Chapters, sections, paragraphs, scratchpads have an integer `order` (0-based). New items are appended. To reorder, `POST` the full list of sibling IDs in the new order; the server rewrites `order`.

---

## 3. Data model

```
User
 └─ Story ── Chapter ── Section ── Paragraph ──┬─ links to Characters
     │                                          ├─ links to Locations
     ├─ Scratchpad                              └─ links to References
     ├─ Character
     ├─ Location
     └─ Reference
```

Every resource also has `created_at`, `updated_at` and `deleted_at` (`null` unless soft-deleted; only non-null in sync responses).

**Story**: `id, title, description, order, word_count, grammar_prompt` (+ `chapters` when `?include=tree`)
**Chapter**: `id, story_id, title, description, order, word_count`
**Section**: `id, chapter_id, title, order, word_count`
**Paragraph**: `id, section_id, content, order, word_count, character_ids[], location_ids[], reference_ids[]`
**Scratchpad**: `id, story_id, title (nullable), content, order`
**Character / Location**: `id, story_id, name, description, image_url, status` (+ `paragraph_ids[]` on `GET` by id)
**Reference**: `id, story_id, title, content, url, image_url, status` (+ `paragraph_ids[]` on `GET` by id)

`status` (characters/locations/references) is `confirmed`, `ai_created` (suggested by AI, awaiting review) or `rejected` (hidden). The web app hides `rejected` items; do the same.

`word_count` values are maintained by the server (paragraph → section → chapter → story). Don't send them.

---

## 4. Endpoints

`{id}` placeholders are integers.

### Stories

| Method & path | Notes |
|---|---|
| `GET /stories` | Your stories ordered by `order`. `?include=tree` nests the full content. |
| `POST /stories` | `title` (required), `description`, `grammar_prompt` |
| `GET /stories/{id}` | `?include=tree` returns chapters → sections → paragraphs (with link ID arrays) |
| `PATCH /stories/{id}` | `title`, `description`, `grammar_prompt` |
| `DELETE /stories/{id}` | Deletes the story and everything in it |
| `POST /stories/{id}/reorder-chapters` | `{ "chapters": [3, 1, 2] }` |
| `GET /stories/{id}/export/pdf` | Binary PDF download |
| `GET /stories/{id}/export/docx` | Binary Word download |

`grammar_prompt` is the per-story instruction used by the AI grammar suggestions (web: "Grammar AI" page).

### Chapters, sections, paragraphs

| Method & path | Body / notes |
|---|---|
| `GET /stories/{id}/chapters` | |
| `POST /stories/{id}/chapters` | `title` (required), `description` |
| `GET /chapters/{id}` | Includes nested sections and paragraphs |
| `PATCH /chapters/{id}` | `title`, `description` |
| `DELETE /chapters/{id}` | Deletes its sections and paragraphs |
| `POST /chapters/{id}/reorder-sections` | `{ "sections": [ids…] }` |
| `GET /chapters/{id}/sections` | |
| `POST /chapters/{id}/sections` | `title` (required) |
| `GET /sections/{id}` | Includes paragraphs with link ID arrays |
| `PATCH /sections/{id}` | `title` |
| `DELETE /sections/{id}` | |
| `POST /sections/{id}/reorder-paragraphs` | `{ "paragraphs": [ids…] }` |
| `GET /sections/{id}/paragraphs` | |
| `POST /sections/{id}/paragraphs` | see below |
| `GET /paragraphs/{id}` | |
| `PATCH /paragraphs/{id}` | see below |
| `DELETE /paragraphs/{id}` | Remaining paragraphs are renumbered 0…n-1 |
| `POST /paragraphs/{id}/merge-with-previous` | Appends this paragraph to the previous one (joined with `<br><br>`), deletes it, returns the merged paragraph. `422` if it is the first paragraph. |

**Create / update paragraph body**

```json
{
  "content": "<div>Anna walked into the café.</div>",
  "characters": [4],
  "locations": [2],
  "references": [],
  "analyze": false
}
```

- `characters`, `locations`, `references`: arrays of IDs from the *same story*. If a key is **sent**, that link list is replaced; if **omitted**, it's untouched (so sending `[]` clears it).
- `analyze` (default `false`): when `true` the server asks the AI to detect mentioned characters/locations/references (and may create new `ai_created` ones for you to confirm). This is slow (seconds) and costs tokens, so don't set it on every keystroke-save. Use it on explicit "analyze" actions, or call `POST /paragraphs/{id}/analyze`. When AI analysis runs, its result **replaces** the link lists.
- Unlike the website, the API does **not** split text into several paragraphs on triple line breaks. One request = one paragraph.

**AI endpoints**

| Method & path | Result |
|---|---|
| `POST /paragraphs/{id}/analyze` | Re-detects characters/locations/references, returns the paragraph. |
| `POST /paragraphs/{id}/ai-suggestions` | Grammar/style suggestions for the paragraph using the story's `grammar_prompt`. Returns the AI service's JSON as-is. `400` with `{ "error": … }` if no grammar prompt is set or the server has no AI key. Needs to be online. |

### Scratchpads

Free-form notes attached to a story, outside the chapter structure.

| Method & path | Body / notes |
|---|---|
| `GET /stories/{id}/scratchpads` | |
| `POST /stories/{id}/scratchpads` | `content` (required), `title` |
| `GET /scratchpads/{id}` | |
| `PATCH /scratchpads/{id}` | `title`, `content` |
| `DELETE /scratchpads/{id}` | |
| `POST /scratchpads/{id}/move` | `{ "section_id": 7 }`: appends the content as a new paragraph in that section (must be in the same story) and deletes the scratchpad. Returns the new paragraph (`201`). |

### Characters, locations, references

The three types share identical endpoints. Replace `{type}` with `characters`, `locations` or `references`.

| Method & path | Body / notes |
|---|---|
| `GET /stories/{id}/{type}` | Optional `?status=confirmed\|ai_created\|rejected` |
| `POST /stories/{id}/{type}` | See fields below |
| `GET /{type}/{id}` | Includes `paragraph_ids` (paragraphs that mention it) |
| `GET /{type}/{id}/usage` | "Used in" list: every live paragraph that mentions it, in reading order. `{ "data": [ { "paragraph_id", "paragraph_number" (1-based position in its section), "section_id", "section_title", "chapter_id", "chapter_title", "excerpt", … } ] }`. Computed from your local cache too: filter paragraphs by `paragraph_ids`. |
| `PATCH /{type}/{id}` | Same fields, all optional |
| `DELETE /{type}/{id}` | |
| `POST /{type}/{id}/confirm` | Sets `status` to `confirmed` |
| `POST /{type}/{id}/reject` | Sets `status` to `rejected` |
| `POST /{type}/{id}/convert-to-{other}` | e.g. `POST /characters/5/convert-to-location`. Creates a **new** entity (new ID) with the same data and paragraph links, deletes the old one. `201` with `{ "data": <new>, "replaced": { "type": "character", "id": 5 } }` |

Fields: characters & locations: `name` (required), `description`, `image`. References: `title` (required), `content`, `url` (valid URL), `image`. Optional `status`.

### Images

`image_url` is an absolute URL (public, no token needed) or `null`. To set one, send `multipart/form-data` with an `image` file (≤ 2 MB, any common image type). Because PHP cannot parse multipart on `PATCH`, **update with `POST` and add the field `_method=PATCH`**. To clear an image, send `remove_image=true` (JSON is fine for this).

### Profile and exports

See [Authentication](#1-authentication) and the story export endpoints above.

---

## 5. Offline caching & sync

### Delta pull: `GET /sync`

Returns everything for your account in one flat payload, including soft-deleted rows, so you can mirror the server.

| Query param | Meaning |
|---|---|
| `since` | ISO 8601 timestamp. Returns rows with `updated_at >= since`, **including deleted ones** (`deleted_at` non-null). Omit it for a full download, which returns only live rows. |
| `story_ids[]` | Limit to specific stories (e.g. the ones the user chose to keep offline). Omit for all. |

Response:

```json
{
  "server_time": "2026-12-26T18:30:05+00:00",
  "data": {
    "stories": [ … ], "chapters": [ … ], "sections": [ … ], "paragraphs": [ … ],
    "scratchpads": [ … ], "characters": [ … ], "locations": [ … ], "references": [ … ]
  }
}
```

Each array holds the same resource objects described in [Data model](#3-data-model).

**Recommended algorithm**

1. First launch: `GET /sync` (optionally with `story_ids[]`). Save everything. Save `server_time`.
2. Every later sync: first push local changes (below), then `GET /sync?since=<saved server_time>`. For each returned row: if `deleted_at != null` → delete it locally (and its descendants); otherwise upsert by `id`. Then save the new `server_time`. Always use the server's clock value, never the device's.
3. `since` is inclusive (`>=`), so a row may be returned twice. Upserts are idempotent; that is expected.
4. To pick up **new stories** after step 1 with `story_ids`, call without the filter now and then.

**Things to know**

- **Deleting a parent deletes its children**, and the server marks them all deleted in sync, but your local cache should also cascade (story → chapters → sections → paragraphs, and story → scratchpads/characters/locations/references).
- **Link lists live on paragraphs.** When a character/location/reference is deleted, the paragraph's `*_ids` array stops including it but the paragraph's `updated_at` does **not** change. When a sync row arrives with `deleted_at` set (or after a `convert-to-…`), also remove that ID from your local paragraph link arrays. (Converting an entity does bump affected paragraphs' `updated_at`.)
- **Word counts** (`word_count`) on parents change as children change; they come back as updated rows in sync, so don't compute them locally except for display.
- **Large stories:** the payload is not paginated. Use `story_ids[]` so a sync only transfers the stories being worked on.

### Pushing offline edits

Queue local mutations while offline and replay them in order when online:

- **Creating** things offline: give them temporary local IDs, then `POST` them parent-first (story → chapter → section → paragraph). The response contains the real server `id`; map your temporary IDs to it before sending children. There is no server-side idempotency key in v1, so after a network failure on a `POST` with an unknown outcome, run `GET /sync?since=…` before retrying to see whether it already exists.
- **Editing**: `PATCH` the resource.
- **Deleting**: `DELETE` the resource (a `404` means it's already gone, treat as success).
- **Reordering**: replay the `reorder-…` call with the current full ID list.

### Conflict detection

To avoid silently overwriting changes made elsewhere (e.g. on the website or another device), include **`base_updated_at`** in `PATCH` bodies: the `updated_at` of the version your edit was based on.

```json
PATCH /paragraphs/42
{ "content": "<div>edited offline</div>", "base_updated_at": "2026-12-26T18:00:00.000000Z" }
```

- If the server copy hasn't changed since, the update applies (`200`).
- If the server copy is **newer**, nothing is changed and you get `409`:

```json
{ "message": "The resource was changed on the server after the version you edited.",
  "data": { …current server version… } }
```

The client then decides: keep the server version, re-apply the edit on top of it (send again with the new `updated_at` from `data`), or let the user pick/merge. Omit `base_updated_at` for last-write-wins.

Applies to `PATCH` on stories, chapters, sections, paragraphs, scratchpads, characters, locations and references.

---

## 6. Undo and redo

Every edit to a story's content is recorded server-side: edits, creates, deletes, reorders, merges, scratchpad moves, entity confirm/reject/convert, grammar-prompt changes, and deleting a whole story. This works for edits from the API **and** from the website, using one shared history per story. The last **50** changes per story are kept.

| Method & path | Notes |
|---|---|
| `GET /stories/{id}/changes` | Newest first. Each item: `id, action, summary, affected_rows, undone, undone_at, created_at`. `undone: true` items can be redone. |
| `POST /stories/{id}/undo` | Reverts the most recent change that has not been undone. Repeat to step further back. |
| `POST /stories/{id}/redo` | Re-applies the most recently undone change. |

Both undo and redo return `{ "data": <change> }`. `summary` is display-ready, e.g. `Edited paragraph “It was a dark night…”`, `Reordered chapters`, `Deleted story “My Novel”`.

Behavior:

- **History is linear.** Making a new edit after an undo discards the redo history.
- **A deleted story can be restored.** `POST /stories/{id}/undo` works on a story you just deleted, even though `GET /stories/{id}` now returns 404. The same applies to `…/changes` and `…/redo`.
- **Undo is a normal data change as far as sync is concerned.** Restored rows get a fresh `updated_at` and appear in `GET /sync`. Undoing a create shows up as a deletion (`deleted_at` set), and undoing a delete clears `deleted_at`. After undo/redo, run a delta sync (or re-fetch the story) to refresh the local cache. One undo can touch several rows (e.g. a paragraph plus the chapter and story word counts).
- **Safety check.** Undo/redo refuse with `409` if a row they would restore has been changed by something that isn't in the history. The body is `{ "message": "…", "conflicts": [{ "table": "paragraphs", "id": 42 }] }`. Send `{ "force": true }` to override.
- `404` with `{ "message": "There is nothing to undo." }` (or redo) when the history is empty.
- Requests that change nothing (validation failures, identical content) are not recorded.
- Undo is an **online-only** feature. For offline editing the client should keep its own local undo stack; once offline edits are pushed they appear in the server history as individual changes.
- Replaced or removed images stay on the server so that undo can bring them back.

---

## 7. Quick start

```bash
# log in
curl -s -X POST https://HOST/api/v1/auth/login \
  -H 'Accept: application/json' -H 'Content-Type: application/json' \
  -d '{"email":"me@example.com","password":"secret","device_name":"curl"}'

# list stories with the whole tree
curl -s https://HOST/api/v1/stories?include=tree \
  -H 'Accept: application/json' -H "Authorization: Bearer $TOKEN"

# add a paragraph
curl -s -X POST https://HOST/api/v1/sections/7/paragraphs \
  -H 'Accept: application/json' -H 'Content-Type: application/json' -H "Authorization: Bearer $TOKEN" \
  -d '{"content":"<div>It was a dark night.</div>"}'

# everything that changed since the last sync
curl -s "https://HOST/api/v1/sync?since=2026-12-26T18:30:05%2B00:00" \
  -H 'Accept: application/json' -H "Authorization: Bearer $TOKEN"
```

(URL-encode `+` as `%2B` in `since`.)

## 8. Not in the API (v1)

- Registration and password reset (website only).
- The "Magic Timeline" page (a story-specific web view).
- Reordering stories (the web app has no UI for it either).
- Splitting one text blob into several paragraphs (see paragraph notes above); the client sends one paragraph per request.
